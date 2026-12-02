<?php

/**
 * Quy tắc OTP chấm công từ xa/công tác. Thuần logic, không đụng DB hay mạng.
 */
final class OtpPolicy
{
    public const CODE_LENGTH = 6;
    public const TTL_SECONDS = 300;
    public const MAX_ATTEMPTS = 5;
    public const RESEND_SECONDS = 60;

    /** Mã 6 chữ số ngẫu nhiên (có thể có số 0 đầu). */
    public static function generateCode(): string
    {
        return str_pad((string) random_int(0, 999999), self::CODE_LENGTH, '0', STR_PAD_LEFT);
    }

    public static function hashCode(string $code): string
    {
        return password_hash($code, PASSWORD_DEFAULT);
    }

    /**
     * Kết quả kiểm tra mã nhập vào:
     * USED (đã dùng) → LOCKED (sai quá số lần) → EXPIRED (hết hạn) → OK hoặc WRONG.
     */
    public static function check(string $input, string $hash, int $attempts, int $expiresAt, bool $consumed, int $now): string
    {
        if ($consumed) {
            return 'USED';
        }
        if ($attempts >= self::MAX_ATTEMPTS) {
            return 'LOCKED';
        }
        if ($now > $expiresAt) {
            return 'EXPIRED';
        }
        return password_verify($input, $hash) ? 'OK' : 'WRONG';
    }

    /** Chỉ cho gửi lại sau RESEND_SECONDS kể từ lần gửi trước. */
    public static function canResend(int $lastSentAt, int $now): bool
    {
        return $now - $lastSentAt >= self::RESEND_SECONDS;
    }

    /** a***@gmail.com — để hiển thị nơi đã gửi mà không lộ email đầy đủ. */
    public static function maskEmail(string $email): string
    {
        $at = strpos($email, '@');
        if ($at === false || $at === 0) {
            return '***';
        }
        return substr($email, 0, 1) . '***' . substr($email, $at);
    }
}
