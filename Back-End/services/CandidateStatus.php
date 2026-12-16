<?php

/**
 * Quy tắc chuyển trạng thái ứng viên.
 *  - Nhân sự chuyển tay: INTERVIEWING → PASSED → OFFER_SENT, hoặc REJECTED từ bước chưa ký.
 *  - Hệ thống tự chuyển: CONTRACT_DRAFTED (khi tạo hợp đồng nháp), SIGNED (khi tải scan), HIRED (khi duyệt tạo tài khoản).
 */
final class CandidateStatus
{
    public const LABELS = [
        'INTERVIEWING' => 'Đang phỏng vấn',
        'PASSED' => 'Đạt phỏng vấn',
        'OFFER_SENT' => 'Đã gửi thư thông báo',
        'CONTRACT_DRAFTED' => 'Đã tạo hợp đồng nháp',
        'SIGNED' => 'Đã ký hợp đồng',
        'HIRED' => 'Đã có tài khoản',
        'REJECTED' => 'Không tiếp nhận',
    ];

    /** Bước nhân sự được chuyển tay, và các bước đi tới từ trạng thái hiện tại. */
    private const MANUAL = [
        'INTERVIEWING' => ['PASSED', 'REJECTED'],
        'PASSED' => ['OFFER_SENT', 'REJECTED'],
        'OFFER_SENT' => ['REJECTED'],
    ];

    /** Trạng thái cho phép tạo hợp đồng nháp. */
    public const DRAFTABLE = ['PASSED', 'OFFER_SENT'];

    public static function canSetManually(string $from, string $to): bool
    {
        return in_array($to, self::MANUAL[$from] ?? [], true);
    }
}
