<?php

class PayrollPeriodPolicy
{
    /**
     * Khoá sổ chỉ được làm khi kỳ lương đã kết thúc: từ ngày 01 của tháng sau trở đi.
     * Trả về thông báo lỗi, hoặc null nếu được phép khoá.
     */
    public static function lockBlockedReason(string $monthYear, string $today): ?string
    {
        $lastDay = (new DateTimeImmutable($monthYear . '-01'))->format('Y-m-t');
        if ($today <= $lastDay) {
            return 'Chỉ được khóa sổ khi kỳ lương ' . substr($monthYear, 5, 2) . '/' . substr($monthYear, 0, 4)
                . ' đã kết thúc (từ ngày 01/' . (new DateTimeImmutable($monthYear . '-01 +1 month'))->format('m/Y') . ').';
        }
        return null;
    }

    public static function validateCreationMonth(string $monthYear, ?DateTimeImmutable $today = null): ?string
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $monthYear) !== 1) {
            return 'month_year phải có định dạng YYYY-MM';
        }

        $currentMonth = ($today ?? new DateTimeImmutable('today'))->format('Y-m');
        if ($monthYear < $currentMonth) {
            return 'Không thể tạo kỳ lương cho tháng đã qua';
        }

        return null;
    }
}
