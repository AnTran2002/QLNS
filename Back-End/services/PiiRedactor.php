<?php

/**
 * Che thông tin nhạy cảm trong CV TRƯỚC khi gửi cho AI chấm.
 * Chỉ dùng để chấm kỹ năng, học vấn, kinh nghiệm. Thông tin liên hệ vẫn được trích riêng ở EmailIntake để HR liên lạc.
 *  - Quê quán, nơi sinh, tuổi, ngày/năm sinh, giới tính, tình trạng hôn nhân, tôn giáo, dân tộc: ẩn cả dòng.
 *  - Địa chỉ, số CCCD/CMND/hộ chiếu, số điện thoại, email, số tài khoản: ẩn giá trị.
 */
final class PiiRedactor
{
    public const MASK = '[đã ẩn]';

    /** Dòng có nhãn các thông tin không được dùng để chấm điểm: ẩn toàn bộ dòng. */
    private const LINE_LABELS = [
        '/quê\s*quán|nguyên\s*quán|nơi\s*sinh|hometown|place\s+of\s+(origin|birth)/iu',
        '/ngày\s*sinh|năm\s*sinh|sinh\s*năm|sinh\s*ngày|date\s+of\s+birth|year\s+of\s+birth|\bage\b/iu',
        '/giới\s*tính|gender|\bsex\b/iu',
        '/hôn\s*nhân|marital|tình\s*trạng\s*gia\s*đình/iu',
        '/tôn\s*giáo|religion|dân\s*tộc|ethnic/iu',
        '/địa\s*chỉ|address|thường\s*trú|tạm\s*trú|nơi\s*ở/iu',
        '/cccd|cmnd|căn\s*cước|chứng\s*minh\s*nhân\s*dân|passport|hộ\s*chiếu|số\s*tài\s*khoản|bank\s*account/iu',
    ];

    /** Mẫu giá trị nhạy cảm đứng riêng: thay bằng MASK. */
    private const VALUE_PATTERNS = [
        '/[\w.+-]+@[\w-]+(\.[\w-]+)+/u', // email
        '/(\+?84|0)[\s.\-]?\d{2,3}[\s.\-]?\d{3}[\s.\-]?\d{3,4}\b/u', // số điện thoại
        '/\b\d{9}(\d{3})?\b/u', // CMND/CCCD 9 hoặc 12 số
        '/\b\d{2}\s*tuổi\b/iu', // "25 tuổi"
        '/\b(19|20)\d{2}\b(?=\s*[-–]\s*\d{0,4}\s*(tuổi|sinh))/u', // năm sinh kèm chữ
    ];

    /** @return array{text: string, masked_lines: int, masked_values: int} */
    public static function redact(string $text): array
    {
        $maskedLines = 0;
        $maskedValues = 0;
        $out = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            $hit = false;
            foreach (self::LINE_LABELS as $pattern) {
                if (preg_match($pattern, $line)) {
                    $hit = true;
                    break;
                }
            }
            if ($hit) {
                $out[] = self::MASK;
                $maskedLines++;
                continue;
            }
            foreach (self::VALUE_PATTERNS as $pattern) {
                $line = preg_replace($pattern, self::MASK, $line, -1, $count);
                $maskedValues += $count;
            }
            $out[] = $line;
        }
        return ['text' => implode("\n", $out), 'masked_lines' => $maskedLines, 'masked_values' => $maskedValues];
    }

    /** Lấy số điện thoại đầu tiên trong CV gốc (chỉ để HR liên lạc, không gửi cho AI). */
    public static function firstPhone(string $text): ?string
    {
        if (preg_match('/(\+?84|0)[\s.\-]?\d{2,3}[\s.\-]?\d{3}[\s.\-]?\d{3,4}\b/u', $text, $m)) {
            return preg_replace('/[\s.\-]/', '', $m[0]);
        }
        return null;
    }

    /** Lấy email đầu tiên trong CV gốc (chỉ dùng khi email gửi không có). */
    public static function firstEmail(string $text): ?string
    {
        return preg_match('/[\w.+-]+@[\w-]+(\.[\w-]+)+/u', $text, $m) ? $m[0] : null;
    }
}
