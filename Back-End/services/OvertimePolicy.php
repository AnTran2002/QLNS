<?php

/**
 * Giờ làm thêm (OT) tính từ giờ ra thực tế — hàm thuần để kiểm thử độc lập.
 *
 * Nguyên tắc an toàn pháp lý (BLLĐ 2019, Điều 98 và Điều 107):
 *  - Không bỏ qua phút làm thêm nào: mọi phút sau giờ kết thúc ca đều được tính.
 *  - Nếu phải làm tròn, chỉ làm tròn LÊN (có lợi cho người lao động), đến 0,01 giờ.
 *  - Giới hạn 40 giờ/tháng và 300 giờ/năm được kiểm tra riêng (PayrollConfig).
 *  - Ngày nghỉ hằng tuần và ngày lễ KHÔNG dùng hàm này: toàn bộ thời gian làm việc là OT, cần đối chiếu thủ công.
 */
final class OvertimePolicy
{
    /** Số phút sau giờ kết thúc ca (0 nếu ra trước hoặc đúng giờ). */
    public static function minutesAfterShift(string $shiftEnd, string $checkOut): int
    {
        return max(0, self::toMinutes($checkOut) - self::toMinutes($shiftEnd));
    }

    /** Số giờ OT đến 0,01 giờ, làm tròn lên: trần(phút × 100 ÷ 60) / 100. */
    public static function hoursFromCheckout(string $shiftEnd, string $checkOut): float
    {
        $minutes = self::minutesAfterShift($shiftEnd, $checkOut);
        $hundredths = intdiv($minutes * 100 + 59, 60);
        return $hundredths / 100;
    }

    /**
     * Số phút giao nhau giữa khung giờ đã duyệt [aStart, aEnd] và thời gian thực tế [bStart, bEnd].
     * Chỉ phần giao nhau mới là OT: giờ ở lại không có phiếu duyệt không được tính.
     */
    public static function overlapMinutes(string $aStart, string $aEnd, string $bStart, string $bEnd): int
    {
        $start = max(self::toMinutes($aStart), self::toMinutes($bStart));
        $end = min(self::toMinutes($aEnd), self::toMinutes($bEnd));
        return max(0, $end - $start);
    }

    /** Giờ OT từ một khoảng phút, làm tròn lên 0,01 giờ. */
    public static function hoursFromMinutes(int $minutes): float
    {
        return intdiv(max(0, $minutes) * 100 + 59, 60) / 100;
    }

    /** Giới hạn một phiếu: giờ kết thúc sau giờ bắt đầu, tối đa 4 giờ (50% giờ làm bình thường trong một ngày). */
    public const MAX_REQUEST_MINUTES = 240;

    /** @return string|null lỗi, hoặc null nếu khung giờ hợp lệ */
    public static function validateWindow(string $start, string $end): ?string
    {
        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $start) || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $end)) {
            return 'Giờ bắt đầu và kết thúc phải có dạng HH:MM';
        }
        $minutes = self::toMinutes($end) - self::toMinutes($start);
        if ($minutes <= 0) {
            return 'Giờ kết thúc phải sau giờ bắt đầu';
        }
        if ($minutes > self::MAX_REQUEST_MINUTES) {
            return 'Một phiếu làm thêm tối đa 4 giờ (không quá 50% giờ làm bình thường trong một ngày)';
        }
        return null;
    }

    /** Hạn tạo phiếu làm thêm: số ngày kể từ ngày làm thêm (quy định nội bộ, cần công ty xác nhận). */
    public const REQUEST_DEADLINE_DAYS = 7;

    /** Ngày cuối cùng nhân viên được tạo phiếu cho ngày làm thêm $workDate. */
    public static function requestDeadline(string $workDate): string
    {
        return (new DateTimeImmutable($workDate))->modify('+' . self::REQUEST_DEADLINE_DAYS . ' days')->format('Y-m-d');
    }

    /** Còn trong hạn tạo phiếu hay không (so với ngày hôm nay). */
    public static function withinRequestDeadline(string $workDate, string $today): bool
    {
        return $today <= self::requestDeadline($workDate);
    }

    /** Giới hạn OT mỗi tháng theo phút (40 giờ). */
    /** Sai số cho phép giữa giờ ra thực tế và giờ kết thúc khung OT trên phiếu (phút). */
    public const CHECKOUT_TOLERANCE_MINUTES = 10;

    /**
     * Phiếu chỉ tạo được sau khi giờ kết thúc khung OT đã qua (tính đến giây, theo giờ thực tế).
     * $endAt: "Y-m-d HH:MM:SS" của giờ kết thúc phiếu; $now: "Y-m-d HH:MM:SS".
     */
    public static function windowHasEnded(string $endAt, string $now): bool
    {
        return strtotime($endAt) <= strtotime($now);
    }

    /**
     * Giờ ra thực tế khớp khung OT: không sớm hơn giờ kết thúc phiếu quá CHECKOUT_TOLERANCE_MINUTES.
     * Ra muộn hơn vẫn hợp lệ (phiếu chỉ tính tới giờ kết thúc phiếu, tối đa theo giờ ra thật).
     * Ví dụ: phiếu 17:30–19:00 hợp lệ với giờ ra 18:50 hoặc 19:10; không hợp lệ với giờ ra 17:35.
     */
    public static function checkoutMatchesWindow(string $checkOut, string $windowEnd): bool
    {
        // Tính theo giây để sai số 10 phút chính xác tuyệt đối (ví dụ 18:50:00 đúng, 18:49:59 không).
        $out = strtotime('1970-01-01 ' . $checkOut);
        $end = strtotime('1970-01-01 ' . $windowEnd);
        return $out >= $end - self::CHECKOUT_TOLERANCE_MINUTES * 60;
    }

    public const MONTHLY_LIMIT_MINUTES = 2400;

    /** Thứ Hai đến thứ Sáu (quy tắc OT theo ca chỉ áp dụng cho ngày này). */
    public static function isWeekday(string $date): bool
    {
        return (int) (new DateTimeImmutable($date))->format('N') <= 5;
    }

    public static function toMinutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($time, 0, 5)));
        return $h * 60 + $m;
    }
}
