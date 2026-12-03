<?php

/**
 * Quy tắc trạng thái ngày công. Thuần logic, không đụng DB.
 *
 * Quy định: không có giờ chấm vào và giờ ra thì mặc định là nghỉ không phép,
 * trừ khi đã có phiếu nghỉ phép hoặc phiếu làm từ xa/công tác được duyệt từ trước.
 */
final class AttendanceDayPolicy
{
    /** Trạng thái làm việc tại chỗ: cần có giờ chấm mới được tính là đi làm. */
    private const NEEDS_TIME = ['PRESENT', 'LATE'];

    /**
     * Trạng thái thực tế của một bản ghi.
     * PRESENT/LATE không có cả giờ vào lẫn giờ ra → ABSENT (nghỉ không phép).
     * Các trạng thái khác (LEAVE, REMOTE, BUSINESS_TRIP, ABSENT...) giữ nguyên.
     */
    public static function effectiveStatus(string $status, ?string $checkIn, ?string $checkOut): string
    {
        $noTime = ($checkIn === null || $checkIn === '') && ($checkOut === null || $checkOut === '');
        return in_array($status, self::NEEDS_TIME, true) && $noTime ? 'ABSENT' : $status;
    }

    /**
     * Có được tính 1 ngày công không.
     * Làm tại văn phòng hoặc từ xa: chỉ tính khi đã có đủ giờ vào VÀ giờ ra (chưa chấm ra thì chưa hoàn thành ngày công).
     * Công tác: tính đủ ngày công theo quy định (8 giờ), không cần giờ vào/ra.
     */
    public static function countsAsWorked(string $status, ?string $checkIn, ?string $checkOut): bool
    {
        if ($status === 'BUSINESS_TRIP') {
            return true;
        }
        if (!in_array($status, ['PRESENT', 'LATE', 'REMOTE'], true)) {
            return false;
        }
        return $checkIn !== null && $checkIn !== '' && $checkOut !== null && $checkOut !== '';
    }

    /**
     * Số giờ lương bị trừ vì đi muộn (tính từ 08:30). Quy định:
     *  · đi muộn 1–30 phút: trừ 0,5 giờ lương;
     *  · đi muộn 31–60 phút: trừ 1 giờ lương.
     * Đi muộn sau 09:30 không tính công nên không nằm trong quy định này. Đúng 08:30 hoặc sớm hơn: không trừ.
     */
    public static function lateDeductionHours(string $checkIn): float
    {
        $seconds = strtotime('1970-01-01 ' . $checkIn) - strtotime('1970-01-01 08:30:00');
        if ($seconds <= 0) {
            return 0.0;
        }
        $minutes = (int) ceil($seconds / 60);
        if ($minutes <= 30) {
            return 0.5;
        }
        return 1.0;
    }

    /**
     * Ngày làm việc không có bản ghi nào: nghỉ không phép, trừ khi đã được duyệt nghỉ/từ xa/công tác.
     */
    public static function isUnexcusedMissingDay(bool $hasRecord, bool $coveredByApproval): bool
    {
        return !$hasRecord && !$coveredByApproval;
    }
}
