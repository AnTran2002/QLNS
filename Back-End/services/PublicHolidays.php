<?php

/**
 * Ngày nghỉ lễ, Tết hưởng nguyên lương theo Điều 112 Bộ luật Lao động 2019.
 *  - Dương lịch: Tết Dương lịch 01/01; Ngày Chiến thắng 30/4; Quốc tế Lao động 01/5; Quốc khánh 02/9;
 *    Ngày Văn hóa Việt Nam 24/11 (nghỉ hưởng lương, theo quy định bổ sung mới).
 *  - Âm lịch: Tết Nguyên đán 05 ngày (30 Tết đến mùng 4); Giỗ Tổ Hùng Vương 10/3 âm lịch.
 * Ngày âm lịch được đổi sang dương lịch bằng thuật toán lịch âm Việt Nam (múi giờ UTC+7).
 */
final class PublicHolidays
{
    private const TIMEZONE = 7;

    /** @return array<string, string> ['YYYY-MM-DD' => tên ngày nghỉ] */
    public static function forYear(int $year): array
    {
        $holidays = [
            sprintf('%d-01-01', $year) => 'Tết Dương lịch',
            sprintf('%d-04-30', $year) => 'Ngày Chiến thắng',
            sprintf('%d-05-01', $year) => 'Quốc tế Lao động',
            sprintf('%d-09-02', $year) => 'Quốc khánh',
            sprintf('%d-11-24', $year) => 'Ngày Văn hóa Việt Nam',
        ];

        // Tết Nguyên đán: từ 30 Tết (ngày trước mùng 1) đến mùng 4.
        [$lunarNewYearDay, $lunarNewYearMonth] = [1, 1];
        $newYear = self::lunarToSolar($lunarNewYearDay, $lunarNewYearMonth, $year);
        if ($newYear !== null) {
            $start = (new DateTimeImmutable($newYear))->modify('-1 day');
            for ($i = 0; $i < 5; $i++) {
                $holidays[$start->modify('+' . $i . ' days')->format('Y-m-d')] = 'Tết Nguyên đán';
            }
        }

        $hungKings = self::lunarToSolar(10, 3, $year);
        if ($hungKings !== null) {
            $holidays[$hungKings] = 'Giỗ Tổ Hùng Vương';
        }

        // Điều 112 khoản 2: ngày lễ trùng ngày nghỉ hằng tuần (thứ Bảy, Chủ Nhật) thì nghỉ bù vào ngày làm việc kế tiếp.
        foreach (array_keys($holidays) as $date) {
            $day = new DateTimeImmutable($date);
            if ((int) $day->format('N') < 6) {
                continue;
            }
            $substitute = $day->modify('+1 day');
            while ((int) $substitute->format('N') >= 6 || isset($holidays[$substitute->format('Y-m-d')])) {
                $substitute = $substitute->modify('+1 day');
            }
            $holidays[$substitute->format('Y-m-d')] = $holidays[$date] . ' (nghỉ bù)';
        }

        ksort($holidays);
        return $holidays;
    }

    /** Ghi ngày nghỉ lễ của năm vào bảng public_holidays (chỉ thêm dòng còn thiếu, không ghi đè dữ liệu có sẵn). */
    public static function ensureYear(PDO $db, int $year): void
    {
        $stmt = $db->prepare('INSERT IGNORE INTO public_holidays (holiday_date, name) VALUES (:date, :name)');
        foreach (self::forYear($year) as $date => $name) {
            $stmt->execute(['date' => $date, 'name' => $name]);
        }
    }

    /** Số ngày công chuẩn của tháng: thứ 2–6 trừ ngày nghỉ lễ. */
    public static function workdaysInMonth(PDO $db, string $month): int
    {
        $year = (int) substr($month, 0, 4);
        self::ensureYear($db, $year);
        $stmt = $db->prepare('SELECT holiday_date FROM public_holidays WHERE holiday_date BETWEEN :s AND :e');
        $start = $month . '-01';
        $end = (new DateTimeImmutable($start))->modify('last day of this month')->format('Y-m-d');
        $stmt->execute(['s' => $start, 'e' => $end]);
        $holidays = array_flip(array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'holiday_date'));

        $count = 0;
        for ($d = new DateTimeImmutable($start); $d->format('Y-m-d') <= $end; $d = $d->modify('+1 day')) {
            if ((int) $d->format('N') <= 5 && !isset($holidays[$d->format('Y-m-d')])) {
                $count++;
            }
        }
        return $count;
    }

    /* ------------------------------------------------------------ lịch âm (Hồ Ngọc Đức) */

    /** Đổi ngày âm lịch sang dương lịch 'YYYY-MM-DD' (null nếu không hợp lệ). */
    public static function lunarToSolar(int $lunarDay, int $lunarMonth, int $lunarYear): ?string
    {
        if ($lunarMonth < 11) {
            $a11 = self::lunarMonth11($lunarYear - 1);
            $b11 = self::lunarMonth11($lunarYear);
        } else {
            $a11 = self::lunarMonth11($lunarYear);
            $b11 = self::lunarMonth11($lunarYear + 1);
        }
        $k = (int) floor(0.5 + ($a11 - 2415021.076998695) / 29.530588853);
        $off = $lunarMonth - 11;
        if ($off < 0) {
            $off += 12;
        }
        // Năm có tháng nhuận: các tháng sau tháng nhuận lùi thêm một tháng. Ngày lễ không rơi vào tháng nhuận.
        if ($b11 - $a11 > 365 && $off >= self::leapMonthOffset($a11)) {
            $off += 1;
        }
        $monthStart = self::newMoon($k + $off);
        return self::jdToDate($monthStart + $lunarDay - 1);
    }

    private static function jdFromDate(int $dd, int $mm, int $yy): int
    {
        $a = intdiv(14 - $mm, 12);
        $y = $yy + 4800 - $a;
        $m = $mm + 12 * $a - 3;
        return $dd + intdiv(153 * $m + 2, 5) + 365 * $y + intdiv($y, 4) - intdiv($y, 100) + intdiv($y, 400) - 32045;
    }

    private static function jdToDate(int $jd): string
    {
        $a = $jd + 32044;
        $b = intdiv(4 * $a + 3, 146097);
        $c = $a - intdiv(146097 * $b, 4);
        $d = intdiv(4 * $c + 3, 1461);
        $e = $c - intdiv(1461 * $d, 4);
        $m = intdiv(5 * $e + 2, 153);
        $day = $e - intdiv(153 * $m + 2, 5) + 1;
        $month = $m + 3 - 12 * intdiv($m, 10);
        $year = 100 * $b + $d - 4800 + intdiv($m, 10);
        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    private static function newMoon(int $k): int
    {
        $t = $k / 1236.85;
        $t2 = $t * $t;
        $t3 = $t2 * $t;
        $dr = M_PI / 180;
        $jd1 = 2415020.75933 + 29.53058868 * $k + 0.0001178 * $t2 - 0.000000155 * $t3;
        $jd1 += 0.00033 * sin((166.56 + 132.87 * $t - 0.009173 * $t2) * $dr);
        $m = 359.2242 + 29.10535608 * $k - 0.0000333 * $t2 - 0.00000347 * $t3;
        $mpr = 306.0253 + 385.81691806 * $k + 0.0107306 * $t2 + 0.00001236 * $t3;
        $f = 21.2964 + 390.67050646 * $k - 0.0016528 * $t2 - 0.00000239 * $t3;
        $c1 = (0.1734 - 0.000393 * $t) * sin($m * $dr) + 0.0021 * sin(2 * $dr * $m);
        $c1 -= 0.4068 * sin($mpr * $dr) + 0.0161 * sin($dr * 2 * $mpr);
        $c1 -= 0.0004 * sin($dr * 3 * $mpr);
        $c1 += 0.0104 * sin($dr * 2 * $f) - 0.0051 * sin($dr * ($m + $mpr));
        $c1 -= 0.0074 * sin($dr * ($m - $mpr)) + 0.0004 * sin($dr * (2 * $f + $m));
        $c1 -= 0.0004 * sin($dr * (2 * $f - $m)) - 0.0006 * sin($dr * (2 * $f + $mpr));
        $c1 += 0.0010 * sin($dr * (2 * $f - $mpr)) + 0.0005 * sin($dr * (2 * $m + $mpr));
        $deltat = $t < -11
            ? 0.001 + 0.000839 * $t + 0.0002261 * $t2 - 0.00000845 * $t3 - 0.000000081 * $t * $t3
            : -0.000278 + 0.000265 * $t + 0.000262 * $t2;
        return (int) floor($jd1 + $c1 - $deltat + 0.5 + self::TIMEZONE / 24);
    }

    /** Kinh độ mặt trời theo đơn vị 30°, 0–11. */
    private static function sunLongitude(int $jdn): int
    {
        $t = ($jdn - 2451545.0) / 36525;
        $t2 = $t * $t;
        $dr = M_PI / 180;
        $m = 357.52910 + 35999.05030 * $t - 0.0001559 * $t2 - 0.00000048 * $t * $t2;
        $l0 = 280.46645 + 36000.76983 * $t + 0.0003032 * $t2;
        $dl = (1.914600 - 0.004817 * $t - 0.000014 * $t2) * sin($dr * $m);
        $dl += (0.019993 - 0.000101 * $t) * sin($dr * 2 * $m) + 0.000290 * sin($dr * 3 * $m);
        $l = fmod(($l0 + $dl) * $dr, 2 * M_PI);
        if ($l < 0) {
            $l += 2 * M_PI;
        }
        return (int) floor($l / M_PI * 6);
    }

    /** Ngày khởi đầu tháng 11 âm lịch của năm (jdn). */
    private static function lunarMonth11(int $yy): int
    {
        $off = self::jdFromDate(31, 12, $yy) - 2415021;
        $k = (int) floor($off / 29.530588853);
        $nm = self::newMoon($k);
        if (self::sunLongitude($nm) >= 9) {
            $nm = self::newMoon($k - 1);
        }
        return $nm;
    }

    /** Số tháng nhuận tính từ tháng 11 đầu năm (a11). */
    private static function leapMonthOffset(int $a11): int
    {
        $k = (int) floor(($a11 - 2415021.076998695) / 29.530588853 + 0.5);
        $last = 0;
        $i = 1;
        $arc = self::sunLongitude(self::newMoon($k + $i));
        do {
            $last = $arc;
            $i++;
            $arc = self::sunLongitude(self::newMoon($k + $i));
        } while ($arc !== $last && $i < 14);
        return $i - 1;
    }
}
