<?php

require_once __DIR__ . '/CvTextExtractor.php';
require_once __DIR__ . '/CvRedactedDocx.php';
require_once __DIR__ . '/PiiRedactor.php';
require_once __DIR__ . '/CvStorage.php';

/**
 * Đường vào chung cho mọi CV (tải tay hoặc từ email):
 *  - Đọc chữ từ file gốc (file gốc chỉ tồn tại trong bộ nhớ/tệp tạm, không được lưu).
 *  - Che thông tin nhạy cảm; văn bản đã che là thứ duy nhất được gửi cho AI và được lưu.
 *  - Lưu bản DOCX đã che vào kho CV.
 */
final class CvIntake
{
    /**
     * @return array{redacted: string, phone: ?string, email: ?string, stored_path: string, masked_lines: int, masked_values: int}
     * @throws RuntimeException
     */
    public static function prepare(string $sourcePath, string $ext): array
    {
        $original = CvTextExtractor::extract($sourcePath, $ext);
        $redaction = PiiRedactor::redact($original);
        $bytes = CvRedactedDocx::build($redaction['text']);
        $stored = CvStorage::storeBytes($bytes);
        return [
            'redacted' => $redaction['text'],
            'phone' => PiiRedactor::firstPhone($original),
            'email' => PiiRedactor::firstEmail($original),
            'stored_path' => $stored,
            'masked_lines' => $redaction['masked_lines'],
            'masked_values' => $redaction['masked_values'],
        ];
    }
}
