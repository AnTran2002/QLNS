<?php

/**
 * Chính sách mật khẩu — hàm thuần để kiểm thử độc lập.
 * Mật khẩu tạm do hệ thống cấp khi duyệt hợp đồng là ngẫu nhiên, không còn dùng mật khẩu cố định.
 */
final class PasswordPolicy
{
    public const MIN_LENGTH = 8;
    public const MAX_LENGTH = 72; // giới hạn của bcrypt
    /** Mật khẩu ban đầu của mọi tài khoản mới (khi duyệt hợp đồng). Nhân viên phải đổi ở lần đăng nhập đầu. */
    public const INITIAL_PASSWORD = '123456';

    /** Trả về thông báo lỗi, hoặc null nếu mật khẩu mới hợp lệ. */
    public static function validateNew(string $newPassword, string $currentPassword): ?string
    {
        $length = mb_strlen($newPassword, 'UTF-8');
        if ($length < self::MIN_LENGTH) {
            return 'Mật khẩu mới phải có ít nhất ' . self::MIN_LENGTH . ' ký tự';
        }
        if (strlen($newPassword) > self::MAX_LENGTH) {
            return 'Mật khẩu mới không được vượt quá ' . self::MAX_LENGTH . ' byte';
        }
        if (!preg_match('/[A-Za-z]/', $newPassword) || !preg_match('/[0-9]/', $newPassword)) {
            return 'Mật khẩu mới phải gồm cả chữ cái và chữ số';
        }
        if ($newPassword === '123456') {
            return 'Mật khẩu mới không được là mật khẩu mặc định';
        }
        if ($newPassword === $currentPassword) {
            return 'Mật khẩu mới phải khác mật khẩu hiện tại';
        }
        return null;
    }

    /** Mật khẩu tạm 12 ký tự, chữ + số, không có ký tự dễ nhầm (0/O, 1/l/I). */
    public static function generateTemporary(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        $max = strlen($alphabet) - 1;
        do {
            $out = '';
            for ($i = 0; $i < 12; $i++) {
                $out .= $alphabet[random_int(0, $max)];
            }
        } while (!preg_match('/[A-Za-z]/', $out) || !preg_match('/[0-9]/', $out));
        return $out;
    }
}
