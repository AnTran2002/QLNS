<?php

require_once __DIR__ . '/PayrollInputs.php';
require_once __DIR__ . '/PublicHolidays.php';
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
    public const INTENT_CONTRACT = 'contract';
    public const INTENT_TEAM = 'team';
    public const INTENT_HR = 'hr';
    public const INTENT_HR_CONTACTS = 'hr_contacts';
    public const INTENT_APPROVAL = 'approval';
    public const INTENT_HOLIDAYS = 'holidays';
    public const INTENT_OT = 'ot';
    public const INTENT_REMOTE = 'remote';
    public const INTENT_LATE = 'late';
    public const INTENT_TODAY = 'today';
    public const INTENT_REPORT = 'report';
    public const INTENT_INSURANCE = 'insurance';

    /**
     * Phân loại câu hỏi cá nhân. Trả về null nếu không phải câu hỏi về dữ liệu của chính người hỏi.
     * Cần vừa có từ về dữ liệu, vừa có từ sở hữu ("của tôi", "của mình", "còn bao nhiêu"...), để tránh nhầm với câu chính sách.
     */
    public static function classify(string $question): ?string
    {
        $q = mb_strtolower($question);
        // Mức lương ghi trong hợp đồng của chính người hỏi (không phải lương tạm tính theo tháng).
        if (preg_match('/hợp đồng|phụ cấp/u', $q) && preg_match('/lương|phụ cấp/u', $q)
            && preg_match('/(tôi|mình|của tôi|của mình|hợp đồng của)/u', $q)) {
            return self::INTENT_CONTRACT;
        }
        // Lịch ngày nghỉ lễ (thông tin chung, lấy từ bảng ngày lễ). Câu hỏi về tính lương ngày lễ để AI xử lý.
        if (preg_match('/ngày nghỉ lễ|nghỉ lễ|ngày lễ|lễ tết|nghỉ tết|ngày tết/u', $q)
            && !preg_match('/lương|thù lao|tính|làm thêm|trả/u', $q)) {
            return self::INTENT_HOLIDAYS;
        }
        // Hỏi người hỏi là HR nào để liên hệ (kể cả khi có "của tôi").
        if (preg_match('/ai là hr|hr nào|hr của|ai duyệt|liên hệ.*(hr|nhân sự)|nhân sự.*(ai|liên hệ)/u', $q)) {
            return self::INTENT_HR_CONTACTS;
        }
        // Quy định: "làm thêm / nghỉ phép / từ xa ... có cần duyệt không" (không phải câu hỏi danh sách "nào/gì").
        if (preg_match('/(làm thêm|nghỉ phép|từ xa|công tác|tăng ca)[^?]*(có )?(cần|phải) (được )?duyệt/u', $q)
            && !preg_match('/\b(nào|gì)\b/u', $q)) {
            return self::INTENT_APPROVAL;
        }
        // Hỏi quy định: mình cần xin duyệt việc gì (có "tôi/mình" đứng trước việc duyệt).
        if (preg_match('/(tôi|mình)[^?]{0,20}(cần|phải) (được )?duyệt|xin duyệt|(tôi|mình) (có )?(cần|phải) (phải )?(được )?duyệt|phải (được )?duyệt|duyệt (qua )?(gì|điều gì|những gì)/u', $q)) {
            return self::INTENT_APPROVAL;
        }
        // Hỏi các mục đang chờ duyệt, kể cả khi người hỏi là người duyệt ("có gì đang chờ tôi duyệt").
        if (preg_match('/chờ (tôi|mình) duyệt|(tôi|mình) duyệt|cần duyệt|đang chờ duyệt|chờ duyệt|chờ xử lý/u', $q)
            && !preg_match('/(đơn|phiếu|hồ sơ|hợp đồng)[^?]*(của (tôi|mình))/u', $q)) {
            return self::INTENT_HR;
        }
        // Số liệu hôm nay (đi muộn, vắng) của cả công ty: chỉ HR xem, không có tên.
        if (!preg_match('/của tôi|của mình|tôi/u', $q) && preg_match('/hôm nay/u', $q) && preg_match('/đi muộn|vắng|đi làm/u', $q)) {
            return self::INTENT_HR;
        }
        $owned = (bool) preg_match('/(của tôi|của mình|của em|tôi đã|mình đã|tôi nhận|tôi làm|tôi đi|tôi nghỉ|tôi đang|tôi kiếm|tôi được|còn bao nhiêu|tôi còn|mình còn|tháng này tôi|tôi có|tôi nộp|nộp chưa|tôi chưa|chấm chưa|tôi bị)/u', $q);
        if (!$owned) {
            // Câu hỏi tổng hợp (số nhân viên, đơn chờ duyệt) không thuộc về một người: chỉ HR được xem.
            if (preg_match('/\bhr\b|liên hệ.*(ai|nào|đâu)|ai là hr|nhân sự/u', $q) && !preg_match('/chờ duyệt|bao nhiêu nhân viên|số nhân viên|tổng nhân viên/u', $q)) {
                return self::INTENT_HR_CONTACTS;
            }
            return preg_match('/bao nhiêu nhân viên|số nhân viên|tổng nhân viên|nhân viên đang làm|chờ duyệt|cần duyệt|hồ sơ.*duyệt|hợp đồng.*duyệt/u', $q) ? self::INTENT_HR : null;
        }
        if (preg_match('/phiếu lương|lương tháng|lương của|thực nhận|net/u', $q)) {
            return self::INTENT_PAYSLIP;
        }
        if (preg_match('/bảo hiểm|bhxh|bhyt|bhtn/u', $q)) {
            return self::INTENT_INSURANCE;
        }
        if (preg_match('/báo cáo (công việc )?tuần|báo cáo tuần/u', $q)) {
            return self::INTENT_REPORT;
        }
        if (preg_match('/hôm nay/u', $q) && preg_match('/chấm|vào làm|giờ vào|check|đã vào/u', $q)) {
            return self::INTENT_TODAY;
        }
        if (preg_match('/đi muộn|muộn/u', $q)) {
            return self::INTENT_LATE;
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
    public static function answer(PDO $db, int $userId, string $intent, string $month, bool $isHr = false, string $question = ''): string
    {
        return match ($intent) {
            self::INTENT_HR_CONTACTS => self::hrContacts($db),
            self::INTENT_HOLIDAYS => self::holidays($db, $month),
            self::INTENT_APPROVAL => $isHr
                ? self::hrSummary($db, '')
                : 'Bạn cần được HR duyệt trước khi nghỉ phép, làm thêm giờ, làm từ xa hoặc đi công tác. Tạo đơn trong mục tương ứng của menu. Chấm công khuôn mặt và chấm OTP đúng ngày đã được duyệt không cần duyệt thêm.',
            self::INTENT_HR => $isHr
                ? self::hrSummary($db, $question)
                : 'Chỉ tài khoản HR mới xem được số liệu tổng hợp này. Bạn có thể hỏi về dữ liệu của chính mình.',
            self::INTENT_ATTENDANCE => self::attendance($db, $userId, $month),
            self::INTENT_LEAVE => self::leave($db, $userId),
            self::INTENT_PAYSLIP => self::payslip($db, $userId),
            self::INTENT_INCOME => self::income($db, $userId, $month, $question),
            self::INTENT_CONTRACT => self::contract($db, $userId),
            self::INTENT_TEAM => self::team($db, $userId),
            self::INTENT_OT => self::ot($db, $userId, $month),
            self::INTENT_REMOTE => self::remote($db, $userId, $month),
            self::INTENT_LATE => self::late($db, $userId, $month),
            self::INTENT_TODAY => self::today($db, $userId),
            self::INTENT_REPORT => self::report($db, $userId),
            self::INTENT_INSURANCE => self::insurance($db, $userId),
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
    private static function income(PDO $db, int $userId, string $month, string $question = ""): string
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
        $standardDays = $inputs->standardDays();
        $otHours = $inputs->otHours($userId);
        // Câu hỏi về ước lượng đến cuối tháng: cộng thêm các ngày làm việc còn lại, cùng cách với Tổng quan.
        if (self::asksMonthEnd($question)) {
            $calc = $inputs->calculate($row, $standardDays, $otHours, $inputs->remainingWorkdays());
            return sprintf(
                'Ước lượng thu nhập tháng %s đến cuối tháng (cộng thêm các ngày làm việc còn lại): lương gross khoảng %s đồng, thực nhận khoảng %s đồng. Đây là số ước lượng; số chính thức theo phiếu lương khi kỳ được chốt.',
                $label,
                number_format((float) $calc['gross_salary'], 0, ',', '.'),
                number_format((float) $calc['net_salary'], 0, ',', '.')
            );
        }
        $calc = $inputs->calculate($row, $standardDays, $otHours);
        return sprintf(
            'Tháng %s (tính đến %s), thu nhập tạm tính: lương gross %s đồng, thực nhận %s đồng. Đây là số tạm tính; số chính thức theo phiếu lương khi kỳ được chốt.',
            $label,
            date('d/m/Y', strtotime($inputs->throughDate())),
            number_format((float) $calc['gross_salary'], 0, ',', '.'),
            number_format((float) $calc['net_salary'], 0, ',', '.')
        );
    }

    /** Câu hỏi có yêu cầu ước lượng đến cuối tháng không (ví dụ "tới ngày 31/12", "cuối tháng", "dự kiến"). */
    private static function asksMonthEnd(string $question): bool
    {
        return (bool) preg_match('/cuối tháng|hết tháng|(đến|tới|cho đến)\s*(ngày\s*)?(31|30|28|29)\b|dự kiến|ước (lượng|tính)/u', mb_strtolower($question));
    }

    /** Danh sách HR để liên hệ: chỉ tên, chức danh, phòng ban (không có lương, email hay điện thoại). */
    private static function hrContacts(PDO $db): string
    {
        $rows = $db->query("SELECT DISTINCT u.full_name, u.position, u.department FROM user_roles r JOIN users u ON u.id = r.user_id WHERE r.role_key = 'HR' AND u.status <> 'Đã thôi việc' ORDER BY u.full_name")->fetchAll();
        if ($rows === []) {
            return 'Hiện chưa có thông tin người phụ trách nhân sự trong hệ thống. Bạn liên hệ bộ phận Nhân sự chung của công ty.';
        }
        $lines = array_map(fn (array $r) => "- {$r['full_name']}" . ($r['position'] ? ", {$r['position']}" : '') . ($r['department'] ? " ({$r['department']})" : ''), $rows);
        return "Người phụ trách nhân sự (HR) của bạn:
" . implode("
", $lines) . "
Bạn có thể liên hệ trực tiếp với một trong các bạn này hoặc qua mục Đồng nghiệp.";
    }

    /**
     * Số liệu tổng hợp cho HR: chỉ ĐẾM, không có tên hay dữ liệu từng người.
     * Chỉ trả lời đúng mục người hỏi quan tâm; câu hỏi chung chỉ liệt kê các mục còn việc chờ duyệt.
     */
    private static function hrSummary(PDO $db, string $question): string
    {
        $q = mb_strtolower($question);
        $contracts = (int) $db->query("SELECT COUNT(*) FROM contract_documents WHERE status = 'PENDING_REVIEW'")->fetchColumn();
        $leave = (int) $db->query("SELECT COUNT(*) FROM leave_requests WHERE status = 'PENDING'")->fetchColumn();
        $ot = (int) $db->query("SELECT COUNT(*) FROM overtime_requests WHERE status = 'PENDING'")->fetchColumn();
        $remote = (int) $db->query("SELECT COUNT(*) FROM work_location_requests WHERE status = 'PENDING'")->fetchColumn();

        if (preg_match('/hồ sơ|hợp đồng/u', $q)) {
            return $contracts > 0
                ? "Hiện có {$contracts} hồ sơ hợp đồng nhân viên mới đang chờ duyệt."
                : 'Hiện không có hồ sơ hợp đồng nhân viên mới nào đang chờ duyệt.';
        }
        if (preg_match('/nghỉ phép|đơn nghỉ/u', $q)) {
            return $leave > 0
                ? "Hiện có {$leave} đơn nghỉ phép đang chờ duyệt."
                : 'Hiện không có đơn nghỉ phép nào đang chờ duyệt.';
        }
        if (preg_match('/làm thêm|\bot\b|tăng ca/u', $q)) {
            return $ot > 0
                ? "Hiện có {$ot} phiếu làm thêm giờ đang chờ duyệt."
                : 'Hiện không có phiếu làm thêm giờ nào đang chờ duyệt.';
        }
        if (preg_match('/từ xa|công tác/u', $q)) {
            return $remote > 0
                ? "Hiện có {$remote} phiếu từ xa hoặc công tác đang chờ duyệt."
                : 'Hiện không có phiếu từ xa hoặc công tác nào đang chờ duyệt.';
        }
        if (preg_match('/hôm nay/u', $q) && preg_match('/đi muộn|vắng|đi làm/u', $q)) {
            $stmt = $db->prepare("SELECT SUM(status IN ('PRESENT', 'LATE', 'REMOTE')) AS present, SUM(status = 'LATE') AS late, SUM(status = 'ABSENT') AS absent FROM attendance_records WHERE work_date = :d");
            $stmt->execute(['d' => date('Y-m-d')]);
            $r = $stmt->fetch() ?: [];
            return sprintf(
                'Hôm nay có %d người đi làm (trong đó %d người đi muộn) và %d người vắng không phép. Số liệu đếm theo bản ghi chấm công hôm nay.',
                (int) ($r['present'] ?? 0),
                (int) ($r['late'] ?? 0),
                (int) ($r['absent'] ?? 0)
            );
        }
        if (preg_match('/bao nhiêu nhân viên|số nhân viên|tổng nhân viên|nhân viên đang làm/u', $q)) {
            $total = (int) $db->query("SELECT COUNT(*) FROM users WHERE status <> 'Đã thôi việc'")->fetchColumn();
            return "Hiện công ty có {$total} nhân viên đang làm việc.";
        }

        // Câu hỏi chung về việc chờ duyệt: chỉ liệt kê các mục còn việc.
        $pending = [];
        if ($contracts > 0) $pending[] = "{$contracts} hồ sơ hợp đồng nhân viên mới";
        if ($leave > 0) $pending[] = "{$leave} đơn nghỉ phép";
        if ($ot > 0) $pending[] = "{$ot} phiếu làm thêm giờ";
        if ($remote > 0) $pending[] = "{$remote} phiếu từ xa hoặc công tác";
        return $pending === []
            ? 'Hiện không có mục nào đang chờ duyệt.'
            : 'Đang chờ duyệt: ' . implode(', ', $pending) . '.';
    }

    /** Mức lương và phụ cấp ghi trong hợp đồng mới nhất của người hỏi (không phải lương tạm tính). */
    private static function contract(PDO $db, int $userId): string
    {
        $stmt = $db->prepare(
            "SELECT base_salary, insurance_salary, allowance, allowance_items, start_date, contract_type, end_date
             FROM contracts WHERE user_id = :u ORDER BY created_at DESC, id DESC LIMIT 1"
        );
        $stmt->execute(['u' => $userId]);
        $c = $stmt->fetch();
        if (!$c) {
            return 'Hồ sơ của bạn chưa có hợp đồng lương. Liên hệ HR để được kiểm tra.';
        }
        $money = fn ($v) => number_format((float) $v, 0, ',', '.') . ' đồng';
        $items = is_string($c['allowance_items']) ? json_decode($c['allowance_items'], true) : null;
        $labels = ['meal' => 'ăn trưa', 'transport' => 'đi lại', 'phone' => 'điện thoại/internet', 'other' => 'khác'];
        $allowanceText = '';
        if (is_array($items)) {
            $parts = [];
            foreach ($labels as $key => $label) {
                if (!empty($items[$key])) {
                    $parts[] = "{$label} {$money($items[$key])}";
                }
            }
            $allowanceText = $parts ? ' Phụ cấp: ' . implode(', ', $parts) . '.' : '';
        }
        $since = !empty($c['start_date']) ? ' (từ ngày ' . date('d/m/Y', strtotime($c['start_date'])) . ')' : '';
        $type = match ($c['contract_type']) {
            'INDEFINITE' => 'loại không xác định thời hạn',
            'FIXED_TERM' => 'loại xác định thời hạn' . (!empty($c['end_date']) ? ' đến ' . date('d/m/Y', strtotime($c['end_date'])) : ''),
            default => 'chưa có loại hợp đồng trong hồ sơ',
        };
        return sprintf(
            'Theo hợp đồng hiện tại (%s)%s, lương cơ bản của bạn là %s. Mức lương đóng bảo hiểm là %s.%s',
            $type,
            $since,
            $money($c['base_salary']),
            $money($c['insurance_salary']),
            $allowanceText
        );
    }

    /** Các ngày nghỉ lễ trong tháng (thông tin chung của công ty). */
    private static function holidays(PDO $db, string $month): string
    {
        $year = (int) substr($month, 0, 4);
        PublicHolidays::ensureYear($db, $year);
        $stmt = $db->prepare('SELECT holiday_date, name FROM public_holidays WHERE holiday_date BETWEEN :s AND :e ORDER BY holiday_date');
        $stmt->execute(['s' => $month . '-01', 'e' => date('Y-m-t', strtotime($month . '-01'))]);
        $rows = $stmt->fetchAll();
        $label = self::monthLabel($month);
        if ($rows === []) {
            return "Tháng {$label} không có ngày nghỉ lễ.";
        }
        $lines = array_map(
            fn (array $r) => '- ' . date('d/m/Y', strtotime($r['holiday_date'])) . ': ' . $r['name'],
            $rows
        );
        return "Các ngày nghỉ lễ trong tháng {$label}:\n" . implode("\n", $lines);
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

        // Phiếu của tháng hiện tại (đang nháp, chưa chốt) nếu đã có, để không trả nhầm kỳ cũ khi người dùng hỏi "hiện tại".
        $current = date('Y-m');
        $draft = $db->prepare(
            "SELECT pp.status, pi.gross_salary, pi.net_salary
             FROM payroll_items pi JOIN payroll_periods pp ON pp.id = pi.period_id
             WHERE pi.user_id = :u AND pp.month_year = :m"
        );
        $draft->execute(['u' => $userId, 'm' => $current]);
        $d = $draft->fetch();
        $draftText = '';
        if ($d && $d['status'] !== 'PAID') {
            $draftText = sprintf(
                'Phiếu lương tháng %s đang ở trạng thái nháp, chưa chốt: lương gross %s đồng, thực nhận %s đồng (số tạm, có thể thay đổi). ',
                self::monthLabel($current),
                number_format((float) $d['gross_salary'], 0, ',', '.'),
                number_format((float) $d['net_salary'], 0, ',', '.')
            );
        }

        if (!$r) {
            return $draftText !== ''
                ? $draftText . 'Chưa có kỳ lương nào đã chi trả cho bạn.'
                : 'Hiện chưa có phiếu lương đã chi trả cho bạn. Xem thêm ở mục Phiếu lương khi có kỳ lương được chi.';
        }
        return $draftText . sprintf(
            'Phiếu lương đã chi trả gần nhất là kỳ %s: lương gross %s đồng, thực nhận %s đồng. Chi tiết xem ở mục Phiếu lương.',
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

    /** Số buổi đi muộn trong tháng của chính người hỏi. */
    private static function late(PDO $db, int $userId, string $month): string
    {
        $stmt = $db->prepare("SELECT COUNT(*) FROM attendance_records WHERE user_id = :u AND status = 'LATE' AND DATE_FORMAT(work_date, '%Y-%m') = :m");
        $stmt->execute(['u' => $userId, 'm' => $month]);
        $n = (int) $stmt->fetchColumn();
        return $n === 0
            ? 'Tháng ' . self::monthLabel($month) . ' bạn không đi muộn buổi nào. Giờ vào sau 08:30 được tính là đi muộn.'
            : sprintf('Tháng %s bạn đi muộn %d buổi. Giờ vào sau 08:30 được tính là đi muộn; sau 09:30 thì ngày đó không được tính công.', self::monthLabel($month), $n);
    }

    /** Trạng thái chấm công hôm nay của chính người hỏi. */
    private static function today(PDO $db, int $userId): string
    {
        $stmt = $db->prepare('SELECT check_in, check_out, status FROM attendance_records WHERE user_id = :u AND work_date = :d');
        $stmt->execute(['u' => $userId, 'd' => date('Y-m-d')]);
        $r = $stmt->fetch();
        if (!$r) {
            return 'Hôm nay bạn chưa có bản ghi chấm công vào. Chấm công khuôn mặt tại văn phòng, hoặc chấm bằng OTP nếu hôm nay làm từ xa hoặc công tác đã được duyệt.';
        }
        if ($r['status'] === 'LEAVE') {
            return 'Hôm nay bạn có đơn nghỉ phép đã duyệt, không cần chấm công.';
        }
        $in = substr((string) $r['check_in'], 0, 5);
        $out = $r['check_out'] ? substr((string) $r['check_out'], 0, 5) : null;
        $text = $in !== '' ? "Hôm nay bạn đã chấm vào lúc {$in}" : 'Hôm nay bạn có bản ghi chấm công';
        $text .= $out !== null ? ", chấm ra lúc {$out}." : ', chưa chấm ra.';
        if ($r['status'] === 'LATE') {
            $text .= ' Lần vào này được ghi là đi muộn.';
        }
        return $text;
    }

    /**
     * Báo cáo công việc tuần này của chính người hỏi: chỉ bắt buộc khi tuần có ngày làm từ xa đã duyệt
     * (cùng quy tắc với FR-07.13).
     */
    private static function report(PDO $db, int $userId): string
    {
        $monday = date('Y-m-d', strtotime('monday this week'));
        $sunday = date('Y-m-d', strtotime($monday . ' +6 days'));
        $label = date('d/m', strtotime($monday)) . ' đến ' . date('d/m', strtotime($sunday));

        $stmt = $db->prepare("SELECT COUNT(*) FROM attendance_records WHERE user_id = :u AND status = 'REMOTE' AND work_date BETWEEN :s AND :e");
        $stmt->execute(['u' => $userId, 's' => $monday, 'e' => $sunday]);
        $remoteDays = (int) $stmt->fetchColumn();

        $stmt = $db->prepare('SELECT submitted_at FROM weekly_work_reports WHERE user_id = :u AND week_start = :w');
        $stmt->execute(['u' => $userId, 'w' => $monday]);
        $submitted = $stmt->fetchColumn();

        if ($remoteDays === 0) {
            return "Tuần {$label} bạn không có ngày làm từ xa đã duyệt, nên không bắt buộc nộp báo cáo tuần.";
        }
        return $submitted
            ? "Bạn đã nộp báo cáo công việc tuần {$label}."
            : "Bạn chưa nộp báo cáo công việc tuần {$label}, dù tuần này có {$remoteDays} ngày làm từ xa. Hãy nộp trong mục báo cáo tuần.";
    }

    /** Khoản bảo hiểm bị trừ trong kỳ lương đã chi gần nhất của chính người hỏi. */
    private static function insurance(PDO $db, int $userId): string
    {
        $stmt = $db->prepare(
            "SELECT pp.month_year, pi.social_insurance
             FROM payroll_items pi JOIN payroll_periods pp ON pp.id = pi.period_id
             WHERE pi.user_id = :u AND pp.status = 'PAID'
             ORDER BY pp.month_year DESC LIMIT 1"
        );
        $stmt->execute(['u' => $userId]);
        $r = $stmt->fetch();
        if (!$r) {
            return 'Hiện chưa có kỳ lương đã chi trả nên chưa có khoản bảo hiểm nào để xem. Số tạm tính theo hợp đồng nằm ở mục Tổng quan.';
        }
        return sprintf(
            'Kỳ lương %s, khoản bảo hiểm (BHXH, BHYT, BHTN) bị trừ vào lương của bạn là %s đồng.',
            self::monthLabel($r['month_year']),
            number_format((float) $r['social_insurance'], 0, ',', '.')
        );
    }

    private static function monthLabel(string $ym): string
    {
        return substr($ym, 5, 2) . '/' . substr($ym, 0, 4);
    }
}
