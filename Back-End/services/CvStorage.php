<?php

require_once __DIR__ . '/CvTextExtractor.php';

/** Lưu file CV tải lên (thư mục không truy cập trực tiếp được qua web). */
final class CvStorage
{
    public static function dir(): string
    {
        $dir = PATH_ASSETS_UPLOADS . 'cv/';
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
            file_put_contents($dir . '.htaccess', "Require all denied\n");
        }
        return $dir;
    }

    /** Lưu nội dung đã xử lý (ví dụ DOCX đã che). Trả về tên file lưu. */
    public static function storeBytes(string $bytes): string
    {
        $stored = bin2hex(random_bytes(16)) . '.docx';
        if (file_put_contents(self::dir() . $stored, $bytes) === false) {
            throw new RuntimeException('Không lưu được file CV');
        }
        return $stored;
    }

    /** @return array{0: string, 1: string} [tên gốc đã làm sạch, đường dẫn lưu] */
    public static function store(array $file): array
    {
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'docx'], true)) {
            throw new RuntimeException('CV phải là PDF hoặc DOCX');
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('Tải lên CV không thành công');
        }
        if ($file['size'] > CvTextExtractor::MAX_BYTES) {
            throw new RuntimeException('CV vượt quá 5MB');
        }
        $name = mb_substr(preg_replace('/[^\p{L}\p{N}._ -]+/u', '_', basename((string) $file['name'])), 0, 200);
        $stored = bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], self::dir() . $stored)) {
            throw new RuntimeException('Không lưu được file CV');
        }
        return [$name, $stored];
    }
}
