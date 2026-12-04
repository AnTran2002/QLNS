<?php

/**
 * Biên bản chấm dứt hợp đồng: bắt buộc có file đã ký của cả hai bên trước khi chấm dứt.
 * Hệ thống không tự xác minh chữ ký; HR xác nhận bằng hai cờ và lưu file để đối chiếu.
 */
final class TerminationMinutesPolicy
{
    public const MAX_BYTES = 10 * 1024 * 1024;
    public const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png'];

    /** Trả về thông báo lỗi, hoặc null nếu biên bản hợp lệ. */
    public static function validate(?array $file, bool $companySigned, bool $employeeSigned): ?string
    {
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return 'Cần tải lên biên bản chấm dứt hợp đồng đã ký (PDF, JPG hoặc PNG)';
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            return 'Không tải được biên bản chấm dứt, vui lòng thử lại';
        }
        if (($file['size'] ?? 0) > self::MAX_BYTES) {
            return 'Biên bản vượt quá 10 MB';
        }
        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            return 'Biên bản phải là file PDF, JPG hoặc PNG';
        }
        if (!$companySigned) {
            return 'Biên bản chưa có chữ ký của công ty (xác nhận đã ký)';
        }
        if (!$employeeSigned) {
            return 'Biên bản chưa có chữ ký của người lao động (xác nhận đã ký)';
        }
        return null;
    }
}
