<?php

/**
 * Đọc chữ từ CV tải lên (PDF có lớp chữ, hoặc DOCX). Ảnh scan không có lớp chữ thì không đọc được.
 * PDF dùng pdftotext (poppler). Đường dẫn lấy từ biến môi trường PDFTOTEXT_BIN; mặc định dùng pdftotext của Git for Windows.
 */
final class CvTextExtractor
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    public const MAX_CHARS = 15000;

    /** @throws RuntimeException khi không đọc được */
    public static function extract(string $path, string $ext): string
    {
        $text = match (strtolower($ext)) {
            'docx' => self::docx($path),
            'pdf' => self::pdf($path),
            default => throw new RuntimeException('CV phải là PDF hoặc DOCX'),
        };
        $text = trim(preg_replace("/[ \t]+/u", ' ', preg_replace("/\R{3,}/u", "\n\n", $text)));
        if (mb_strlen($text) < 50) {
            throw new RuntimeException('Không đọc được chữ trong CV (có thể là ảnh scan). Hãy tải lên bản PDF có chữ hoặc DOCX.');
        }
        return mb_substr($text, 0, self::MAX_CHARS);
    }

    private static function docx(string $path): string
    {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('File DOCX không mở được');
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if ($xml === false) {
            throw new RuntimeException('File DOCX không có nội dung');
        }
        $xml = preg_replace('/<\/w:p>/', "\n", $xml);
        $xml = preg_replace('/<w:tab\/>/', "\t", $xml);
        return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private static function pdf(string $path): string
    {
        $bin = getenv('PDFTOTEXT_BIN') ?: (is_file('C:\\Program Files\\Git\\mingw64\\bin\\pdftotext.exe')
            ? 'C:\\Program Files\\Git\\mingw64\\bin\\pdftotext.exe'
            : 'pdftotext');
        $proc = proc_open(
            [$bin, '-layout', '-enc', 'UTF-8', $path, '-'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($proc)) {
            throw new RuntimeException('Máy chủ chưa có pdftotext (cấu hình PDFTOTEXT_BIN)');
        }
        $out = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        if ($code !== 0) {
            throw new RuntimeException('Không mở được file PDF (file hỏng hoặc có mật khẩu)');
        }
        return (string) $out;
    }
}
