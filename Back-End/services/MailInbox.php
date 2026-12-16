<?php

/**
 * Đọc hộp thư nhận hồ sơ (Gmail dùng chung) qua IMAP. Chỉ đọc email chưa xem (UNSEEN).
 * Cấu hình trong configs/env.php:
 *   IMAP_USER  địa chỉ Gmail nhận hồ sơ
 *   IMAP_PASS  MẬT KHẨU ỨNG DỤNG của Gmail (không phải mật khẩu đăng nhập)
 *   IMAP_HOST  mặc định imap.gmail.com; IMAP_PORT mặc định 993
 * Cần bật extension imap trong php.ini. Yêu cầu bật IMAP trong cài đặt Gmail.
 * Trả về các email đã chuẩn hoá: không lưu gì ở đây, nơi gọi quyết định lưu gì.
 */
final class MailInbox
{
    public const ALLOWED_EXT = ['pdf', 'docx'];
    public const MAX_ATTACHMENT_BYTES = 5 * 1024 * 1024;

    public static function configured(): bool
    {
        return function_exists('imap_open') && defined('IMAP_USER') && IMAP_USER !== '' && defined('IMAP_PASS') && IMAP_PASS !== '';
    }

    /**
     * @return array<int, array{message_id: string, from_email: string, from_name: string, subject: string,
     *     received_at: string, body: string, attachments: array<int, array{name: string, ext: string, content: string}>, uid: int}>
     * @throws RuntimeException
     */
    public static function fetchUnseen(int $limit = 50): array
    {
        if (!self::configured()) {
            throw new RuntimeException('Chưa cấu hình hộp thư (cần extension imap, IMAP_USER, IMAP_PASS)');
        }
        $host = defined('IMAP_HOST') ? IMAP_HOST : 'imap.gmail.com';
        $port = defined('IMAP_PORT') ? (int) IMAP_PORT : 993;
        $mbox = @imap_open("{{$host}:{$port}/imap/ssl}INBOX", IMAP_USER, IMAP_PASS, OP_READONLY, 1);
        if ($mbox === false) {
            error_log('IMAP: không mở được hộp thư: ' . imap_last_error());
            throw new RuntimeException('Không kết nối được hộp thư ứng tuyển');
        }
        try {
            $uids = imap_search($mbox, 'UNSEEN', SE_UID) ?: [];
            $out = [];
            foreach (array_slice($uids, 0, $limit) as $uid) {
                $out[] = self::read($mbox, (int) $uid);
            }
            return $out;
        } finally {
            imap_close($mbox);
        }
    }

    /** Đánh dấu email đã xem (sau khi đã ghi nhận vào nhật ký). Mở kết nối riêng, không đọc lại nội dung. */
    public static function markSeen(int $uid): void
    {
        if (!self::configured()) {
            return;
        }
        $host = defined('IMAP_HOST') ? IMAP_HOST : 'imap.gmail.com';
        $port = defined('IMAP_PORT') ? (int) IMAP_PORT : 993;
        $mbox = @imap_open("{{$host}:{$port}/imap/ssl}INBOX", IMAP_USER, IMAP_PASS, 0, 1);
        if ($mbox === false) {
            throw new RuntimeException('Không mở được hộp thư để đánh dấu đã xem');
        }
        imap_setflag_full($mbox, (string) $uid, '\\Seen', ST_UID);
        imap_close($mbox);
    }

    private static function read($mbox, int $uid): array
    {
        $ov = imap_fetch_overview($mbox, (string) $uid, FT_UID)[0] ?? null;
        $header = imap_rfc822_parse_adrlist($ov->from ?? '', '') [0] ?? null;
        $structure = imap_fetchstructure($mbox, $uid, FT_UID);
        $body = '';
        $attachments = [];
        self::walk($mbox, $uid, $structure, '', $body, $attachments);
        return [
            'uid' => $uid,
            'message_id' => trim((string) ($ov->message_id ?? '')) ?: ('uid-' . $uid),
            'from_email' => strtolower((string) ($header->mailbox ?? '') . '@' . (string) ($header->host ?? '')),
            'from_name' => trim(imap_utf8((string) ($header->personal ?? ''))),
            'subject' => trim(imap_utf8((string) ($ov->subject ?? ''))),
            'received_at' => date('Y-m-d H:i:s', strtotime((string) ($ov->date ?? 'now'))),
            'body' => $body,
            'attachments' => $attachments,
        ];
    }

    /** Duyệt cây MIME: lấy phần text/plain và các tệp đính kèm PDF/DOCX. */
    private static function walk($mbox, int $uid, $part, string $section, string &$body, array &$attachments): void
    {
        if (!empty($part->parts)) {
            foreach ($part->parts as $i => $sub) {
                self::walk($mbox, $uid, $sub, $section === '' ? (string) ($i + 1) : $section . '.' . ($i + 1), $body, $attachments);
            }
            return;
        }
        $name = self::filename($part);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $raw = imap_fetchbody($mbox, $uid, $section === '' ? '1' : $section, FT_UID | FT_PEEK);
        $content = self::decode($raw, (int) $part->encoding);
        if ($name !== '' && in_array($ext, self::ALLOWED_EXT, true)) {
            if (strlen($content) <= self::MAX_ATTACHMENT_BYTES) {
                $attachments[] = ['name' => $name, 'ext' => $ext, 'content' => $content];
            }
            return;
        }
        if ($name === '' && $part->type === 0 && strtolower($part->subtype ?? '') === 'plain' && $body === '') {
            $body = $content;
        }
    }

    private static function filename($part): string
    {
        foreach (array_merge($part->dparameters ?? [], $part->parameters ?? []) as $p) {
            if (in_array(strtolower($p->attribute), ['filename', 'name'], true)) {
                return imap_utf8($p->value);
            }
        }
        return '';
    }

    private static function decode(string $raw, int $encoding): string
    {
        return match ($encoding) {
            3 => base64_decode($raw) ?: '', // BASE64
            4 => quoted_printable_decode($raw), // QUOTED-PRINTABLE
            default => $raw,
        };
    }
}
