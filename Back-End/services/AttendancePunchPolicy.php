<?php

/**
 * Chấm công vào/ra tại văn phòng: IP văn phòng + khuôn mặt. Hàm thuần để kiểm thử độc lập.
 *  - Mạng văn phòng: so IP kết nối (REMOTE_ADDR) với danh sách CIDR. Không tin tiêu đề X-Forwarded-For.
 *  - Khuôn mặt: so khoảng cách Euclid giữa đặc trưng gửi lên và đặc trưng đã đăng ký (ngưỡng 0,6 theo chuẩn face-api.js).
 *  - Giờ: vào sau 08:30 là đi muộn; giờ làm = (ra − vào) trong ca, trừ 1 giờ nghỉ trưa, tối đa 8 giờ; OT = 0 (chỉ từ phiếu duyệt).
 */
final class AttendancePunchPolicy
{
    /**
     * Ngưỡng khoảng cách (chấm vào/ra và kiểm tra trùng). Đo trên camera laptop với mô hình 68 điểm:
     * cùng người 0,11–0,16 (3 lần), người khác 0,49. Đặt 0,3 ở giữa hai nhóm. Cần kiểm chứng thêm với nhiều người.
     */
    public const FACE_THRESHOLD = 0.3;
    /** Ngưỡng khi đăng ký lại (cùng người): cùng ngưỡng với chấm công. */
    public const RE_ENROLL_THRESHOLD = 0.3;
    public const DESCRIPTOR_SIZE = 128;
    public const SHIFT_START = '08:30';
    public const SHIFT_END = '17:30';
    /** Hết hạn chấm vào trong ngày. Sau mốc này, ngày đó không được tính công. */
    public const CHECKIN_DEADLINE = '09:30';

    /**
     * Ngày $date có phải ngày làm việc theo hợp đồng không.
     * Chủ nhật luôn nghỉ; thứ Bảy chỉ làm khi hợp đồng có từ 6 ngày/tuần; ngày lễ nghỉ.
     */
    public static function isWorkingDay(string $date, float $workingDaysPerWeek, bool $isHoliday): bool
    {
        if ($isHoliday) {
            return false;
        }
        $weekday = (int) date('N', strtotime($date)); // 1 = thứ Hai ... 7 = Chủ nhật
        if ($weekday === 7) {
            return false;
        }
        if ($weekday === 6) {
            return $workingDaysPerWeek >= 6;
        }
        return true;
    }

    /** IP $ip có nằm trong một trong các CIDR không. Hỗ trợ IPv4 và IPv6 cơ bản (::1). */
    public static function ipInNetworks(string $ip, array $cidrs): bool
    {
        foreach ($cidrs as $cidr) {
            if (self::ipInCidr($ip, $cidr)) {
                return true;
            }
        }
        return false;
    }

    public static function ipInCidr(string $ip, string $cidr): bool
    {
        if (!str_contains($cidr, '/')) {
            return $ip === $cidr;
        }
        [$net, $bits] = explode('/', $cidr, 2);
        $ipBin = @inet_pton($ip);
        $netBin = @inet_pton($net);
        if ($ipBin === false || $netBin === false || strlen($ipBin) !== strlen($netBin)) {
            return false;
        }
        $bits = (int) $bits;
        $fullBytes = intdiv($bits, 8);
        $rem = $bits % 8;
        if (substr($ipBin, 0, $fullBytes) !== substr($netBin, 0, $fullBytes)) {
            return false;
        }
        if ($rem === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rem)) & 0xFF;
        return (ord($ipBin[$fullBytes]) & $mask) === (ord($netBin[$fullBytes]) & $mask);
    }

    /** Khoảng cách Euclid giữa hai đặc trưng khuôn mặt. Trả về null nếu sai kích thước. */
    public static function faceDistance(array $a, array $b): ?float
    {
        if (count($a) !== self::DESCRIPTOR_SIZE || count($b) !== self::DESCRIPTOR_SIZE) {
            return null;
        }
        $sum = 0.0;
        for ($i = 0; $i < self::DESCRIPTOR_SIZE; $i++) {
            if (!is_numeric($a[$i]) || !is_numeric($b[$i])) {
                return null;
            }
            $d = (float) $a[$i] - (float) $b[$i];
            $sum += $d * $d;
        }
        return sqrt($sum);
    }

    public static function faceMatches(?float $distance, float $threshold = self::FACE_THRESHOLD): bool
    {
        return $distance !== null && $distance < $threshold;
    }

    /** Trạng thái đi làm theo giờ vào: LATE nếu vào sau 08:30 (và không quá 09:30). */
    public static function statusForCheckIn(string $time): string
    {
        return self::toMinutes($time) > self::toMinutes(self::SHIFT_START) ? 'LATE' : 'PRESENT';
    }

    /** Còn được chấm vào không: đến hết 09:30 (kể cả 09:30:00). */
    public static function checkInOpen(string $time): bool
    {
        // So theo giây: 09:30:00 còn hạn, 09:30:01 đã quá hạn.
        $parts = array_map('intval', explode(':', $time));
        $seconds = $parts[0] * 3600 + ($parts[1] ?? 0) * 60 + ($parts[2] ?? 0);
        return $seconds <= self::toMinutes(self::CHECKIN_DEADLINE) * 60;
    }

    /**
     * Giờ hiện tại để chấm công. Chỉ dùng khi kiểm thử: nếu biến môi trường QLNS_TEST_CLOCK_FILE
     * trỏ tới một file, giờ lấy từ file đó. Môi trường thật không đặt biến này.
     */
    public static function clock(): string
    {
        $file = getenv('QLNS_TEST_CLOCK_FILE');
        if ($file !== false && $file !== '' && is_file($file)) {
            return trim((string) file_get_contents($file));
        }
        return date('H:i:s');
    }

    /** Giờ làm trong ca, trừ 1 giờ nghỉ trưa, tối đa 8 giờ. */
    public static function workHours(string $checkIn, string $checkOut): float
    {
        $start = max(self::toMinutes($checkIn), self::toMinutes(self::SHIFT_START));
        $end = min(self::toMinutes($checkOut), self::toMinutes(self::SHIFT_END));
        return round(min(8.0, max(0.0, ($end - $start) / 60 - 1)), 2);
    }

    private static function toMinutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($time, 0, 5)));
        return $h * 60 + $m;
    }
}
