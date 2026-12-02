<?php

require_once __DIR__ . '/PayrollInputs.php';
require_once __DIR__ . '/../models/PayrollModel.php';
require_once __DIR__ . '/LeavePolicy.php';
require_once __DIR__ . '/../models/LeaveRequestModel.php';
require_once __DIR__ . '/../models/UserModel.php';

/**
 * Trả lời câu hỏi về dữ liệu cá nhân bằng MẪU NỘI BỘ, không gửi dữ liệu ra dịch vụ AI bên ngoài.
 * Chỉ đọc dữ liệu của chính người đăng nhập (userId lấy từ phiên, không từ câu hỏi).
 */
final class PersonalAnswers
{
    public const INTENT_ATTENDANCE = 'attendance';
    public const INTENT_LEAVE = 'leave';
    public const INTENT_PAYSLIP = 'payslip';
    public const INTENT_INCOME = 'income';
    public const INTENT_TEAM = 'team';
    public const INTENT_HR = 'hr';
    public const INTENT_OT = 'ot';
    public const INTENT_REMOTE = 'remote';

    /**
     * Phân loại câu hỏi cá nhân. Trả về null nếu không phải câu hỏi về dữ liệu của chính người hỏi.
     * Cần vừa có từ về dữ liệu, vừa có từ sở hữu ("của tôi", "của mình", "còn bao nhiêu"...), để tránh nhầm với câu chính sách.
     */
    public static function classify(string $question): ?string
    {
        $q = mb_strtolower($question);
        $owned = (bool) preg_match('/(của tôi|của mình|của em|tôi đã|mình đã|tôi nhận|tôi làm|tôi kiếm|tôi được|còn bao nhiêu|tôi còn|mình còn|tháng này tôi|tôi có)/u', $q);
        if (!$owned) {
            // Câu hỏi tổng hợp (số nhân viên, đơn chờ duyệt) không thuộc về một người: chỉ HR được xem.
            return preg_match('/bao nhiêu nhân viên|số nhân viên|tổng nhân viên|nhân viên đang làm|chờ duyệt/u', $q) ? self::INTENT_HR : null;
        }
        if (preg_match('/phiếu lương|lương tháng|lương của|thực nhận|net/u', $q)) {
            return self::INTENT_PAYSLIP;
        }
        // Đồng nghiệp cùng phòng: chỉ tên, mã, chức danh (đúng với trang Đồng nghiệp), không có lương hay email.
        if (preg_match('/đồng nghiệp|cùng phòng|trong phòng|cùng nhóm/u', $q)) {
            return self::INTENT_TEAM;
        }
        // Hỏi số tiền đã làm được / nhận được / thu nhập trong tháng.
        if (preg_match('/bao nhiêu tiền|làm được|thu nhập|nhận được|kiếm được|lương/u', $q)) {
            return self::INTENT_INCOME;
        }
        if (preg_match('/làm thêm|\bot\b|tăng ca/u', $q)) {
            return self::INTENT_OT;
        }
        if (preg_match('/từ xa|công tác/u', $q)) {
            return self::INTENT_REMOTE;
        }
        if (preg_match('/nghỉ phép|phép năm|ngày phép/u', $q)) {
            return self::INTENT_LEAVE;
        }
        if (preg_match('/chấm công|ngày công|đi muộn|đi làm/u', $q)) {
            return self::INTENT_ATTENDANCE;
        }
        return null;
    }

    /** Tạo câu trả lời mẫu từ dữ liệu của người dùng. */
    public static function answer(PDO $db, int $userId, string $intent, string $month, bool $isHr = false): string
    {
        return match ($intent) {
            self::INTENT_HR => $isHr
                ? self::hrSummary($db)
                : 'Chỉ tài khoản HR mới xem được số liệu tổng hợp này. Bạn có thể hỏi về dữ liệu của chính mình.',
            self::INTENT_ATTENDANCE => self::attendance($db, $userId, $month),
            self::INTENT_LEAVE => self::leave($db, $userId),
            self::INTENT_PAYSLIP => self::payslip($db, $userId),
            self::INTENT_INCOME => self::income($db, $userId, $month),
            self::INTENT_TEAM => self::team($db, $userId),
            self::INTENT_OT => self::ot($db, $userId, $month),
            self::INTENT_REMOTE => self::remote($db, $userId, $month),
            default => 'Tôi chưa hiểu câu hỏi này. Bạn thử hỏi về ngày công, nghỉ phép, phiếu lương, làm thêm giờ hoặc làm từ xa.',
        };
    }

    private static function attendance(PDO $db, int $userId, string $month): string
    {
        // Cùng nguồn với bảng lương: ngày đi làm, ngày vắng không phép (kể cả ngày thiếu chấm công).
        $inputs = new PayrollInputs($month);
        $worked = (int) round($inputs->actualDays($userId));
        $unexcused = count($inputs->unexcusedAbsentDates($userId));

        $stmt = $db->prepare(
            "SELECT SUM(status = 'LATE') AS late, SUM(status = 'LEAVE') AS leave_days, SUM(status = 'ABSENT') AS absent
             FROM attendance_records WHERE user_id = :u AND DATE_FORMAT(work_date, '%Y-%m') = :m"
        );
        $stmt->execute(['u' => $userId, 'm' => $month]);
        $r = $stmt->fetch() ?: [];
        return sprintf(
            'Tháng %s, bạn có %d ngày đi làm (trong đó %d ngày đi muộn), %d ngày nghỉ phép và %d ngày vắng không phép. Số liệu lấy từ chấm công của bạn, cùng cách tính với bảng lương.',
            self::monthLabel($month),
            $worked,
            (int) ($r['late'] ?? 0),
            (int) ($r['leave_days'] ?? 0),
            (int) ($r['absent'] ?? 0) + $unexcused
        );
    }

    /** Quỹ phép năm hiện tại, cùng cách tính với màn hình nghỉ phép (LeavePolicy + LeaveRequestModel). */
    private static function leave(PDO $db, int $userId): string
    {
        $year = (int) date('Y');
        $user = (new UserModel())->findById($userId);
        $quota = LeavePolicy::annualQuota($user['joined_at'] ?? null, $year);
        $usage = (new LeaveRequestModel())->annualUsage($userId, $year);
        $remaining = max(0, $quota - $usage['used'] - $usage['pending']);
        return sprintf(
            'Năm %d, quỹ phép năm của bạn là %s ngày: đã nghỉ %s ngày, đang chờ duyệt %s ngày, còn lại %s ngày.',
            $year,
            self::num((float) $quota),
            self::num($usage['used']),
            self::num($usage['pending']),
            self::num((float) $remaining)
        );
    }

    private static function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
    }

    /**
     * Thu nhập của tháng: nếu kỳ đã chi thì trả số đã chi; nếu chưa thì trả số tạm tính theo cùng cách với màn hình lương.
     */
    private static function income(PDO $db, int $userId, string $month): string
    {
        $stmt = $db->prepare(
            "SELECT pp.status, pi.gross_salary, pi.net_salary
             FROM payroll_items pi JOIN payroll_periods pp ON pp.id = pi.period_id
             WHERE pi.user_id = :u AND pp.month_year = :m"
        );
        $stmt->execute(['u' => $userId, 'm' => $month]);
        $item = $stmt->fetch();
        $label = self::monthLabel($month);
        if ($item && $item['status'] === 'PAID') {
            return sprintf(
                'Tháng %s bạn nhận được thực nhận %s đồng (lương gross %s đồng). Đây là số đã chi trả.',
                $label,
                number_format((float) $item['net_salary'], 0, ',', '.'),
                number_format((float) $item['gross_salary'], 0, ',', '.')
            );
        }

        $payrollModel = new PayrollModel();
        $row = $payrollModel->getPayrollInputsByUserIds([$userId], $month)[$userId] ?? null;
        if (!$row || $row['contract_id'] === null) {
            return "Tháng {$label} chưa có hợp đồng lương để tính thu nhập của bạn. Liên hệ HR.";
        }
        $inputs = new PayrollInputs($month);
        $calc = $inputs->calculate($row, $inputs->standardDays(), $inputs->otHours($userId));
        return sprintf(
            'Tháng %s (tính đến %s), thu nhập tạm tính: lương gross %s đồng, thực nhận %s đồng. Đây là số tạm tính; số chính thức theo phiếu lương khi kỳ được chốt.',
            $label,
            date('d/m/Y', strtotime($inputs->throughDate())),
            number_format((float) $calc['gross_salary'], 0, ',', '.'),
            number_format((float) $calc['net_salary'], 0, ',', '.')
        );
    }

    /**
     * Số liệu tổng hợp cho HR: chỉ ĐẾM, không có tên hay dữ liệu từng người.
     */
    private static function hrSummary(PDO $db): string
    {
        $total = (int) $db->query("SELECT COUNT(*) FROM users WHERE status <> 'Đã thôi việc'")->fetchColumn();
        $byDept = $db->query(
            "SELECT COALESCE(NULLIF(department, ''), 'Chưa có phòng') AS d, COUNT(*) AS n
             FROM users WHERE status <> 'Đã thôi việc' GROUP BY d ORDER BY n DESC, d"
        )->fetchAll();
        $deptText = implode(', ', array_map(fn (array $r) => "{$r['d']} {$r['n']}", $byDept));

        $pending = fn (string $table) => (int) $db->query("SELECT COUNT(*) FROM {$table} WHERE status = 'PENDING'")->fetchColumn();
        return sprintf(
            'Hiện có %d nhân viên đang làm việc (%s). Đang chờ duyệt: %d đơn nghỉ phép, %d phiếu làm thêm giờ, %d phiếu từ xa/công tác.',
            $total,
            $deptText ?: 'chưa có dữ liệu phòng ban',
            $pending('leave_requests'),
            $pending('overtime_requests'),
            $pending('work_location_requests')
        );
    }

    /** Danh sách đồng nghiệp cùng phòng ban (không gồm chính người hỏi, không có lương hay email). */
    private static function team(PDO $db, int $userId): string
    {
        $stmt = $db->prepare('SELECT department FROM users WHERE id = :u');
        $stmt->execute(['u' => $userId]);
        $dept = trim((string) $stmt->fetchColumn());
        if ($dept === '') {
            return 'Hồ sơ của bạn chưa có phòng ban. Liên hệ HR để được cập nhật.';
        }
        $stmt = $db->prepare(
            "SELECT full_name, employee_code, position FROM users
             WHERE department = :d AND id <> :u AND status <> 'Đã thôi việc'
             ORDER BY full_name LIMIT 30"
        );
        $stmt->execute(['d' => $dept, 'u' => $userId]);
        $rows = $stmt->fetchAll();
        if ($rows === []) {
            return "Phòng {$dept} hiện chỉ có mình bạn.";
        }
        $lines = array_map(
            fn (array $r) => "- {$r['full_name']} ({$r['employee_code']}" . ($r['position'] ? ", {$r['position']}" : '') . ')',
            $rows
        );
        return "Phòng {$dept} có " . count($rows) . " đồng nghiệp:\n" . implode("\n", $lines);
    }

    private static function payslip(PDO $db, int $userId): string
    {
        $stmt = $db->prepare(
            "SELECT pp.month_year, pi.gross_salary, pi.net_salary
             FROM payroll_items pi JOIN payroll_periods pp ON pp.id = pi.period_id
             WHERE pi.user_id = :u AND pp.status = 'PAID'
             ORDER BY pp.month_year DESC LIMIT 1"
        );
        $stmt->execute(['u' => $userId]);
        $r = $stmt->fetch();
        if (!$r) {
            return 'Hiện chưa có phiếu lương đã chi trả cho bạn. Xem thêm ở mục Phiếu lương khi có kỳ lương được chi.';
        }
        return sprintf(
            'Phiếu lương gần nhất đã chi trả là kỳ %s: lương gross %s đồng, thực nhận %s đồng. Chi tiết xem ở mục Phiếu lương.',
            self::monthLabel($r['month_year']),
            number_format((float) $r['gross_salary'], 0, ',', '.'),
            number_format((float) $r['net_salary'], 0, ',', '.')
        );
    }

    private static function ot(PDO $db, int $userId, string $month): string
    {
        $stmt = $db->prepare(
            "SELECT COUNT(*) AS n,
                    COALESCE(SUM(TIME_TO_SEC(TIMEDIFF(end_time, start_time))), 0) AS secs
             FROM overtime_requests
             WHERE user_id = :u AND status = 'APPROVED' AND DATE_FORMAT(work_date, '%Y-%m') = :m"
        );
        $stmt->execute(['u' => $userId, 'm' => $month]);
        $r = $stmt->fetch();
        return sprintf(
            'Tháng %s bạn có %d phiếu làm thêm giờ đã được duyệt, tổng khung giờ đăng ký khoảng %s giờ. Giờ OT tính lương là phần thực tế nằm trong khung đã duyệt.',
            self::monthLabel($month),
            (int) $r['n'],
            rtrim(rtrim(number_format(((float) $r['secs']) / 3600, 2, '.', ''), '0'), '.')
        );
    }

    private static function remote(PDO $db, int $userId, string $month): string
    {
        $stmt = $db->prepare(
            "SELECT
                SUM(status = 'REMOTE') AS remote_days,
                SUM(status = 'BUSINESS_TRIP') AS trip_days
             FROM attendance_records WHERE user_id = :u AND DATE_FORMAT(work_date, '%Y-%m') = :m"
        );
        $stmt->execute(['u' => $userId, 'm' => $month]);
        $r = $stmt->fetch() ?: [];
        return sprintf(
            'Tháng %s bạn có %d ngày làm từ xa và %d ngày công tác đã được duyệt. Hạn mức làm từ xa là 4 ngày mỗi tháng.',
            self::monthLabel($month),
            (int) ($r['remote_days'] ?? 0),
            (int) ($r['trip_days'] ?? 0)
        );
    }

    private static function monthLabel(string $ym): string
    {
        return substr($ym, 5, 2) . '/' . substr($ym, 0, 4);
    }
}
