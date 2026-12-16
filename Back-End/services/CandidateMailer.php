<?php

require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Gửi thư cho ứng viên từ hộp thư tuyển dụng (Gmail).
 * Chỉ được gọi khi HR bấm nút gửi trong màn hình ứng viên (mỗi lần gửi là một lần xác nhận).
 *
 * Các loại thư:
 *  - sendInterviewInvite: thông báo CV đạt sàng lọc và mời phỏng vấn (kèm thời gian, địa điểm)
 *  - sendPassNotice: thông báo đạt phỏng vấn (kèm bước tiếp theo, nếu HR nhập)
 *  - sendRejectNotice: thư cảm ơn khi không tiếp nhận
 *
 * Cấu hình trong configs/env.php (mặc định dùng cùng tài khoản IMAP):
 *  - CANDIDATE_SMTP_HOST / CANDIDATE_SMTP_PORT / CANDIDATE_SMTP_SECURE: mặc định smtp.gmail.com / 587 / tls
 *  - IMAP_USER, IMAP_PASS: tài khoản Gmail và app password dùng để gửi
 */
final class CandidateMailer
{
    private const SIGNATURE = 'Phòng Nhân sự - PeopleOS';

    public static function configured(): bool
    {
        return self::cfg('IMAP_USER', '') !== '' && self::cfg('IMAP_PASS', '') !== '';
    }

    /**
     * @throws RuntimeException khi không gửi được (thông báo chung; chi tiết ghi vào log)
     */
    public static function sendInterviewInvite(array $candidate, string $time, string $location): void
    {
        $name = (string) $candidate['full_name'];
        $position = self::position($candidate);
        $subject = 'Kết quả sàng lọc hồ sơ và thư mời phỏng vấn - vị trí ' . $position;
        $text = "Kính gửi anh/chị {$name},\n\n"
            . "Cảm ơn anh/chị đã dành thời gian ứng tuyển vị trí {$position}.\n\n"
            . "Sau khi xem xét hồ sơ, chúng tôi vui mừng thông báo hồ sơ (CV) của anh/chị đã đạt vòng sàng lọc. "
            . "Chúng tôi trân trọng mời anh/chị tham gia buổi phỏng vấn với thông tin như sau:\n\n"
            . "  Vị trí:          {$position}\n"
            . "  Thời gian:       {$time}\n"
            . "  Địa điểm/hình thức: {$location}\n\n"
            . "Đề nghị anh/chị:\n"
            . "  - Phản hồi email này để xác nhận anh/chị có thể tham dự đúng thời gian trên.\n"
            . "  - Có mặt trước giờ hẹn khoảng 10 phút (nếu phỏng vấn trực tiếp), hoặc kiểm tra trước đường truyền và thiết bị (nếu phỏng vấn trực tuyến).\n"
            . "  - Mang theo CV bản in và giấy tờ tùy thân.\n\n"
            . "Nếu thời gian trên không phù hợp, vui lòng cho chúng tôi biết để sắp xếp lại. "
            . "Mọi thắc mắc, anh/chị có thể trả lời trực tiếp email này.\n\n"
            . "Một lần nữa, cảm ơn anh/chị đã quan tâm đến cơ hội làm việc cùng chúng tôi. Chúc anh/chị một ngày tốt lành.\n\n"
            . "Trân trọng,\n" . self::SIGNATURE;

        $e = self::esc();
        $row = fn (string $label, string $value): string =>
            '<tr><td style="padding:8px 12px;color:#6b7280;width:150px;vertical-align:top;">' . $label . '</td>'
            . '<td style="padding:8px 12px;font-weight:600;color:#111827;">' . $e($value) . '</td></tr>';
        $html = self::wrap(
            '<p style="margin:0 0 16px;">Kính gửi anh/chị <strong>' . $e($name) . '</strong>,</p>'
            . '<p style="margin:0 0 16px;">Cảm ơn anh/chị đã dành thời gian ứng tuyển vị trí <strong>' . $e($position) . '</strong>.</p>'
            . '<p style="margin:0 0 16px;">Sau khi xem xét hồ sơ, chúng tôi vui mừng thông báo <strong>hồ sơ (CV) của anh/chị đã đạt vòng sàng lọc</strong>. '
            . 'Chúng tôi trân trọng mời anh/chị tham gia buổi phỏng vấn với thông tin như sau:</p>'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:6px;margin:0 0 20px;">'
            . $row('Vị trí', $position)
            . $row('Thời gian', $time)
            . $row('Địa điểm / hình thức', $location)
            . '</table>'
            . '<p style="margin:0 0 8px;font-weight:bold;">Anh/chị vui lòng:</p>'
            . '<ul style="margin:0 0 20px;padding-left:20px;">'
            . '<li>Phản hồi email này để xác nhận anh/chị có thể tham dự đúng thời gian trên.</li>'
            . '<li>Có mặt trước giờ hẹn khoảng 10 phút (phỏng vấn trực tiếp), hoặc kiểm tra đường truyền và thiết bị trước giờ hẹn (phỏng vấn trực tuyến).</li>'
            . '<li>Mang theo CV bản in và giấy tờ tùy thân.</li>'
            . '</ul>'
            . '<p style="margin:0 0 16px;">Nếu thời gian trên chưa phù hợp, vui lòng cho chúng tôi biết để sắp xếp lại. '
            . 'Mọi thắc mắc, anh/chị có thể trả lời trực tiếp email này.</p>'
            . '<p style="margin:0 0 24px;">Một lần nữa, cảm ơn anh/chị đã quan tâm đến cơ hội làm việc cùng chúng tôi. Chúc anh/chị một ngày tốt lành.</p>'
            . self::signatureHtml()
        );
        self::send((string) $candidate['email'], $subject, $text, $html);
    }

    /** Thông báo đạt phỏng vấn. $nextStep: HR ghi bước tiếp theo (tùy chọn), không có thì dùng nội dung mặc định. */
    public static function sendPassNotice(array $candidate, ?string $nextStep): void
    {
        $name = (string) $candidate['full_name'];
        $position = self::position($candidate);
        $next = $nextStep !== null && $nextStep !== ''
            ? $nextStep
            : 'Phòng Nhân sự sẽ liên hệ với anh/chị trong thời gian sớm nhất để trao đổi về các bước tiếp theo, bao gồm hợp đồng và thủ tục nhận việc.';
        $subject = 'Kết quả phỏng vấn - vị trí ' . $position;
        $text = "Kính gửi anh/chị {$name},\n\n"
            . "Cảm ơn anh/chị đã tham gia phỏng vấn vị trí {$position} và dành thời gian chia sẻ với chúng tôi.\n\n"
            . "Chúng tôi vui mừng thông báo anh/chị đã đạt vòng phỏng vấn.\n\n"
            . "Bước tiếp theo:\n{$next}\n\n"
            . "Vui lòng phản hồi email này để xác nhận đã nhận thông tin. Mọi thắc mắc, anh/chị có thể trả lời trực tiếp email này.\n\n"
            . "Chúc mừng anh/chị và rất mong sớm được làm việc cùng nhau.\n\n"
            . "Trân trọng,\n" . self::SIGNATURE;

        $e = self::esc();
        $html = self::wrap(
            '<p style="margin:0 0 16px;">Kính gửi anh/chị <strong>' . $e($name) . '</strong>,</p>'
            . '<p style="margin:0 0 16px;">Cảm ơn anh/chị đã tham gia phỏng vấn vị trí <strong>' . $e($position) . '</strong> và dành thời gian chia sẻ với chúng tôi.</p>'
            . '<p style="margin:0 0 16px;">Chúng tôi vui mừng thông báo <strong>anh/chị đã đạt vòng phỏng vấn</strong>.</p>'
            . '<div style="background:#eff6ff;border-left:4px solid #1d4ed8;border-radius:4px;padding:14px 16px;margin:0 0 20px;">'
            . '<p style="margin:0 0 6px;font-weight:bold;color:#1e3a8a;">Bước tiếp theo</p>'
            . '<p style="margin:0;white-space:pre-line;">' . $e($next) . '</p></div>'
            . '<p style="margin:0 0 16px;">Vui lòng phản hồi email này để xác nhận đã nhận thông tin. Mọi thắc mắc, anh/chị có thể trả lời trực tiếp email này.</p>'
            . '<p style="margin:0 0 24px;">Chúc mừng anh/chị và rất mong sớm được làm việc cùng nhau.</p>'
            . self::signatureHtml()
        );
        self::send((string) $candidate['email'], $subject, $text, $html);
    }

    /** Thư cảm ơn khi không tiếp nhận ứng viên. Nêu rõ thời hạn lưu hồ sơ theo chính sách 6 tháng. */
    public static function sendRejectNotice(array $candidate): void
    {
        $name = (string) $candidate['full_name'];
        $position = self::position($candidate);
        $subject = 'Kết quả ứng tuyển - vị trí ' . $position;
        $retention = 'Hồ sơ của anh/chị sẽ được lưu giữ tối đa 6 tháng kể từ ngày có kết quả này, sau đó sẽ được xóa theo chính sách bảo mật dữ liệu của chúng tôi.';
        $text = "Kính gửi anh/chị {$name},\n\n"
            . "Cảm ơn anh/chị đã dành thời gian ứng tuyển và tham gia quy trình tuyển dụng vị trí {$position}.\n\n"
            . "Sau khi cân nhắc kỹ lưỡng, chúng tôi rất tiếc phải thông báo chưa thể tiếp nhận anh/chị cho vị trí này. "
            . "Quyết định này không phủ nhận những nỗ lực và năng lực của anh/chị.\n\n"
            . "{$retention}\n\n"
            . "Một lần nữa, chúng tôi cảm ơn anh/chị đã quan tâm đến công ty và chúc anh/chị sớm tìm được cơ hội phù hợp.\n\n"
            . "Trân trọng,\n" . self::SIGNATURE;

        $e = self::esc();
        $html = self::wrap(
            '<p style="margin:0 0 16px;">Kính gửi anh/chị <strong>' . $e($name) . '</strong>,</p>'
            . '<p style="margin:0 0 16px;">Cảm ơn anh/chị đã dành thời gian ứng tuyển và tham gia quy trình tuyển dụng vị trí <strong>' . $e($position) . '</strong>.</p>'
            . '<p style="margin:0 0 16px;">Sau khi cân nhắc kỹ lưỡng, chúng tôi rất tiếc phải thông báo chưa thể tiếp nhận anh/chị cho vị trí này. '
            . 'Quyết định này không phủ nhận những nỗ lực và năng lực của anh/chị.</p>'
            . '<p style="margin:0 0 16px;font-size:13.5px;color:#4b5563;">' . $e($retention) . '</p>'
            . '<p style="margin:0 0 24px;">Một lần nữa, chúng tôi cảm ơn anh/chị đã quan tâm đến công ty và chúc anh/chị sớm tìm được cơ hội phù hợp.</p>'
            . self::signatureHtml()
        );
        self::send((string) $candidate['email'], $subject, $text, $html);
    }

    /**
     * Thư trúng tuyển, mời ký hợp đồng thử việc.
     * $signing: thời gian và địa điểm ký (HR nhập, bắt buộc). $note: nội dung bổ sung (tùy chọn).
     */
    public static function sendOfferNotice(array $candidate, string $signing, ?string $note): void
    {
        $name = (string) $candidate['full_name'];
        $position = self::position($candidate);
        $subject = 'Thư thông báo trúng tuyển - vị trí ' . $position;
        $docs = [
            'Căn cước công dân (bản gốc và 01 bản photo)',
            'Sổ bảo hiểm xã hội (nếu đã có)',
            'Mã số thuế cá nhân (nếu đã có)',
            'Thông tin tài khoản ngân hàng để nhận lương',
        ];
        $noteText = $note !== null && $note !== '' ? "\n\nThông tin bổ sung:\n{$note}" : '';
        $text = "Kính gửi anh/chị {$name},\n\n"
            . "Chúng tôi vui mừng thông báo anh/chị đã trúng tuyển vị trí {$position}. "
            . "Cảm ơn anh/chị đã tham gia quy trình tuyển dụng và tin tưởng lựa chọn chúng tôi.\n\n"
            . "Bước tiếp theo là ký hợp đồng thử việc:\n"
            . "  - Thời gian và địa điểm: {$signing}\n\n"
            . "Anh/chị vui lòng mang theo:\n"
            . '  - ' . implode("\n  - ", $docs) . "\n\n"
            . "Hợp đồng thử việc sẽ ghi rõ thời gian thử việc và mức lương thử việc theo quy định của pháp luật lao động."
            . $noteText . "\n\n"
            . "Vui lòng phản hồi email này để xác nhận anh/chị sẽ đến ký đúng thời gian trên. "
            . "Mọi thắc mắc, anh/chị có thể trả lời trực tiếp email này.\n\n"
            . "Chúc mừng anh/chị và rất mong sớm được chào đón anh/chị.\n\n"
            . "Trân trọng,\n" . self::SIGNATURE;

        $e = self::esc();
        $list = '';
        foreach ($docs as $d) {
            $list .= '<li>' . $e($d) . '</li>';
        }
        $noteHtml = $note !== null && $note !== ''
            ? '<p style="margin:0 0 16px;white-space:pre-line;"><strong>Thông tin bổ sung:</strong><br>' . $e($note) . '</p>'
            : '';
        $html = self::wrap(
            '<p style="margin:0 0 16px;">Kính gửi anh/chị <strong>' . $e($name) . '</strong>,</p>'
            . '<p style="margin:0 0 16px;">Chúng tôi vui mừng thông báo <strong>anh/chị đã trúng tuyển vị trí ' . $e($position) . '</strong>. '
            . 'Cảm ơn anh/chị đã tham gia quy trình tuyển dụng và tin tưởng lựa chọn chúng tôi.</p>'
            . '<div style="background:#eff6ff;border-left:4px solid #1d4ed8;border-radius:4px;padding:14px 16px;margin:0 0 20px;">'
            . '<p style="margin:0 0 6px;font-weight:bold;color:#1e3a8a;">Ký hợp đồng thử việc</p>'
            . '<p style="margin:0;white-space:pre-line;">' . $e($signing) . '</p></div>'
            . '<p style="margin:0 0 8px;font-weight:bold;">Anh/chị vui lòng mang theo:</p>'
            . '<ul style="margin:0 0 20px;padding-left:20px;">' . $list . '</ul>'
            . '<p style="margin:0 0 16px;">Hợp đồng thử việc sẽ ghi rõ thời gian thử việc và mức lương thử việc theo quy định của pháp luật lao động.</p>'
            . $noteHtml
            . '<p style="margin:0 0 16px;">Vui lòng phản hồi email này để xác nhận anh/chị sẽ đến ký đúng thời gian trên. '
            . 'Mọi thắc mắc, anh/chị có thể trả lời trực tiếp email này.</p>'
            . '<p style="margin:0 0 24px;">Chúc mừng anh/chị và rất mong sớm được chào đón anh/chị.</p>'
            . self::signatureHtml()
        );
        self::send((string) $candidate['email'], $subject, $text, $html);
    }

    private static function position(array $candidate): string
    {
        return (string) ($candidate['job_title'] ?? $candidate['position'] ?? 'ứng tuyển');
    }

    private static function esc(): callable
    {
        return fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function signatureHtml(): string
    {
        return '<p style="margin:0;">Trân trọng,<br><strong>' . self::SIGNATURE . '</strong></p>';
    }

    /** Khung HTML chung: thanh tiêu đề PeopleOS, nội dung, chân thư. */
    private static function wrap(string $content): string
    {
        return '<!DOCTYPE html><html lang="vi"><head><meta charset="UTF-8"></head>'
            . '<body style="margin:0;padding:0;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f5f7;padding:24px 0;"><tr><td align="center">'
            . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:8px;overflow:hidden;">'
            . '<tr><td style="background:#1d4ed8;padding:20px 28px;color:#ffffff;font-size:18px;font-weight:bold;">PeopleOS</td></tr>'
            . '<tr><td style="padding:28px;color:#111827;font-size:15px;line-height:1.6;">' . $content . '</td></tr>'
            . '<tr><td style="padding:14px 28px;background:#f9fafb;color:#6b7280;font-size:12px;line-height:1.5;">'
            . 'Đây là email tự động gửi từ hệ thống tuyển dụng. Vui lòng không chia sẻ thông tin này cho bên thứ ba.'
            . '</td></tr>'
            . '</table></td></tr></table></body></html>';
    }

    private static function send(string $to, string $subject, string $text, string $html): void
    {
        if (!self::configured()) {
            throw new RuntimeException('Chưa cấu hình hộp thư gửi. Liên hệ quản trị viên.');
        }
        $from = (string) self::cfg('IMAP_USER', '');
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = (string) self::cfg('CANDIDATE_SMTP_HOST', 'smtp.gmail.com');
            $mail->Port = (int) self::cfg('CANDIDATE_SMTP_PORT', 587);
            $mail->SMTPAuth = true;
            $mail->Username = $from;
            $mail->Password = (string) self::cfg('IMAP_PASS', '');
            $mail->SMTPSecure = (string) self::cfg('CANDIDATE_SMTP_SECURE', 'tls');
            $mail->CharSet = 'UTF-8';
            $mail->setFrom($from, self::SIGNATURE);
            $mail->addAddress($to);
            $mail->Subject = $subject;
            $mail->isHTML(true);
            $mail->Body = $html;
            $mail->AltBody = $text;
            $mail->send();
        } catch (MailException $e) {
            error_log('[CANDIDATE MAIL] ' . $mail->ErrorInfo);
            throw new RuntimeException('Không gửi được email tới ứng viên. Thử lại sau.');
        }
    }

    private static function cfg(string $name, $default)
    {
        return defined($name) ? (string) constant($name) : (string) $default;
    }
}
