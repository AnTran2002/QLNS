<?php

require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Gửi mã OTP chấm công từ xa/công tác. Chọn driver bằng OTP_DRIVER trong configs/env.php:
 *  - 'smtp' (khuyến nghị): gửi qua PHPMailer tới SMTP_HOST:SMTP_PORT. Demo: Mailpit (localhost:1025).
 *  - 'mail': gửi bằng mail() của máy chủ (mặc định nếu không khai báo).
 *  - 'demo': KHÔNG gửi gì, trả mã về giao diện. Chỉ dùng khi trình diễn, không dùng trên môi trường thật.
 */
final class OtpSender
{
    public static function driver(): string
    {
        return defined('OTP_DRIVER') ? (string) OTP_DRIVER : 'mail';
    }

    /**
     * @return array{channel: string, demo_code: ?string}
     * @throws RuntimeException khi không gửi được email (thông báo chung, chi tiết ghi vào log)
     */
    public static function send(string $to, string $code, string $purpose, string $validUntil): array
    {
        $driver = self::driver();
        if ($driver === 'demo') {
            return ['channel' => 'demo', 'demo_code' => $code];
        }
        $subject = 'Mã OTP chấm công QLNS';
        $body = self::body($code, $purpose, $validUntil);
        return $driver === 'smtp'
            ? self::sendSmtp($to, $subject, $body)
            : self::sendMail($to, $subject, $body);
    }

    private static function body(string $code, string $purpose, string $validUntil): string
    {
        return "Mã OTP của bạn: {$code}\n"
            . "Mã chỉ dùng để chấm vào, có hiệu lực đến {$validUntil}. Không chia sẻ mã này cho ai.\n"
            . "Mục đích: {$purpose}\n";
    }

    private static function sendSmtp(string $to, string $subject, string $body): array
    {
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = (string) self::cfg('SMTP_HOST', 'localhost');
            $mail->Port = (int) self::cfg('SMTP_PORT', 1025);
            $user = (string) self::cfg('SMTP_USER', '');
            $mail->SMTPAuth = $user !== '';
            if ($mail->SMTPAuth) {
                $mail->Username = $user;
                $mail->Password = (string) self::cfg('SMTP_PASS', '');
            }
            $secure = (string) self::cfg('SMTP_SECURE', '');
            if ($secure !== '') {
                $mail->SMTPSecure = $secure;
            }
            $mail->CharSet = 'UTF-8';
            $mail->setFrom((string) self::cfg('MAIL_FROM', 'no-reply@qlns.local'), (string) self::cfg('MAIL_FROM_NAME', 'QLNS'));
            $mail->addAddress($to);
            $mail->Subject = $subject;
            $mail->Body = $body;
            $mail->send();
        } catch (MailException $e) {
            error_log('[OTP SMTP] ' . $mail->ErrorInfo);
            throw new RuntimeException('Không gửi được email OTP. Thử lại sau hoặc liên hệ HR.');
        }
        return ['channel' => 'email', 'demo_code' => null];
    }

    private static function sendMail(string $to, string $subject, string $body): array
    {
        $encoded = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        if (!mail($to, $encoded, $body, "Content-Type: text/plain; charset=UTF-8\r\n")) {
            throw new RuntimeException('Không gửi được email OTP. Kiểm tra cấu hình mail của máy chủ.');
        }
        return ['channel' => 'email', 'demo_code' => null];
    }

    /** Đọc hằng số cấu hình nếu có, không thì dùng giá trị mặc định. */
    private static function cfg(string $name, $default)
    {
        return defined($name) ? constant($name) : $default;
    }
}
