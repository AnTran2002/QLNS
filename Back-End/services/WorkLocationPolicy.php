<?php

require_once __DIR__ . '/LeavePolicy.php';

/**
 * Phiếu làm việc từ xa và công tác (migration 024). Hàm thuần để kiểm thử độc lập.
 *  - REMOTE: tối đa 4 ngày làm việc mỗi tháng (kể cả phiếu đang chờ duyệt). Phiếu nằm trong một tháng.
 *  - BUSINESS_TRIP: mỗi ngày làm việc trong phiếu được tính đủ ngày công. Tối đa 31 ngày làm việc mỗi phiếu.
 *  - Phiếu phải được tạo trước ngày bắt đầu (không duyệt công đã xảy ra).
 */
final class WorkLocationPolicy
{
    public const TYPES = ['REMOTE', 'BUSINESS_TRIP'];
    public const REMOTE_MONTHLY_DAYS = 4;
    public const MAX_TRIP_WORKDAYS = 31;

    /** @return array{0: ?string, 1: ?array} [lỗi | null, ['days' => int, 'dates' => string[]] | null] */
    public static function validate(string $type, string $start, string $end, string $purpose, string $today): array
    {
        if (!in_array($type, self::TYPES, true)) {
            return ['Loại phiếu không hợp lệ', null];
        }
        $dates = LeavePolicy::workdays($start, $end);
        if ($dates === []) {
            return ['Ngày bắt đầu/kết thúc không hợp lệ hoặc không có ngày làm việc', null];
        }
        if ($start < $today) {
            return ['Phiếu phải được tạo trước ngày bắt đầu', null];
        }
        $len = mb_strlen(trim($purpose), 'UTF-8');
        if ($len < 10 || $len > 500) {
            return ['Mục đích cần từ 10 đến 500 ký tự', null];
        }
        if ($type === 'REMOTE') {
            if (substr($start, 0, 7) !== substr($end, 0, 7)) {
                return ['Phiếu làm từ xa phải nằm trong một tháng', null];
            }
            if (count($dates) > self::REMOTE_MONTHLY_DAYS) {
                return ['Mỗi phiếu làm từ xa tối đa ' . self::REMOTE_MONTHLY_DAYS . ' ngày', null];
            }
        } elseif (count($dates) > self::MAX_TRIP_WORKDAYS) {
            return ['Phiếu công tác tối đa ' . self::MAX_TRIP_WORKDAYS . ' ngày làm việc', null];
        }
        return [null, ['days' => count($dates), 'dates' => $dates]];
    }

    /** Còn được đăng ký thêm bao nhiêu ngày làm từ xa trong tháng, sau các ngày đã có. */
    public static function remoteDaysLeft(int $alreadyUsed): int
    {
        return max(0, self::REMOTE_MONTHLY_DAYS - $alreadyUsed);
    }
}
