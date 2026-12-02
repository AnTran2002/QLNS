<?php

/**
 * Trần số ngày hưởng trợ cấp ốm đau BHXH trong một năm theo số năm đóng BHXH (điều kiện làm việc bình thường).
 * Căn cứ: Luật BHXH — dưới 15 năm: 30 ngày; từ 15 đến dưới 30 năm: 40 ngày; từ 30 năm trở lên: 60 ngày.
 * Hàm thuần để kiểm thử độc lập. Cần kế toán đối chiếu với văn bản hiện hành trước khi áp dụng thật.
 */
final class SickLeavePolicy
{
    /** Số ngày tối đa trong năm. Chưa có số năm đóng → áp mức thấp nhất (30 ngày). */
    public static function maxDays(?int $insuredYears): int
    {
        if ($insuredYears === null || $insuredYears < 15) {
            return 30;
        }
        return $insuredYears >= 30 ? 60 : 40;
    }

    /** Số ngày ốm còn được hưởng trong tháng này, sau khi trừ số ngày đã hưởng trước đó trong năm. */
    public static function allowedThisMonth(int $cap, float $priorDaysInYear, float $thisMonthDays): float
    {
        return max(0.0, min($thisMonthDays, $cap - $priorDaysInYear));
    }
}
