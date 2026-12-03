<?php

require_once __DIR__ . '/PayrollEngine.php';
require_once __DIR__ . '/PublicHolidays.php';
require_once __DIR__ . '/ContractAllowance.php';
require_once __DIR__ . '/SickLeavePolicy.php';
require_once __DIR__ . '/LeavePolicy.php';
require_once __DIR__ . '/AttendanceDayPolicy.php';
require_once __DIR__ . '/AttendancePunchPolicy.php';
require_once __DIR__ . '/../models/OvertimeRequestModel.php';
require_once __DIR__ . '/../models/OvertimeCorrectionModel.php';
require_once __DIR__ . '/../models/BaseModel.php';

/**
 * Gom mọi dữ liệu "tiến trình" của nhân viên trong tháng để tính lương tự động:
 * chấm công theo ngày (đi làm / muộn / remote / vắng), OT tách theo ngày thường – nghỉ tuần – lễ,
 * phép năm đã duyệt, ngày lễ hưởng lương, hệ số lương thử việc, vùng lương tối thiểu của chi nhánh.
 *
 * Mọi nơi tính lương (nhập OT, chạy lương, khóa sổ, ước tính tạm tính) đều dùng lớp này để kết quả khớp nhau.
 */
class PayrollInputs extends BaseModel
{
    private string $month;
    private string $throughDate;
    private array $holidays = [];
    private array $attendance = [];
    private array $leave = [];
    private array $profiles = [];
    /** Chênh lệch từ kỳ đã chi trả trước đó được cộng vào kỳ này: [user_id => tổng gross]. */
    private array $adjustments = [];
    /** Thưởng/tạm ứng/khấu trừ trong tháng: [user_id => [kind => tổng tiền]] (migration 018). */
    private array $extras = [];
    /** Số ngày ốm đã hưởng trong năm trước tháng tính: [user_id => ngày làm việc] (để áp trần ốm đau). */
    private array $priorSick = [];
    /** Các ngày đã có bản ghi chấm công: [user_id => [Y-m-d => true]]. */
    private array $recordDates = [];
    /** Ngày vắng không phép suy ra từ việc không có chấm công: [user_id => [Y-m-d, ...]]. */
    private array $unexcusedAbsent = [];

    public function __construct(string $month, ?string $throughDate = null)
    {
        parent::__construct();
        $this->month = $month;
        $start = new DateTimeImmutable($month . '-01');
        $end = $start->modify('last day of this month');
        $today = new DateTimeImmutable($throughDate ?? date('Y-m-d'));
        $this->throughDate = ($today < $end ? $today : $end)->format('Y-m-d');
        $this->load($start->format('Y-m-d'), $end->format('Y-m-d'));
    }

    public function throughDate(): string
    {
        return $this->throughDate;
    }

    public function holidays(): array
    {
        return $this->holidays;
    }

    /** Ngày đi làm thực tế (PRESENT/LATE/REMOTE) đến hôm nay — giữ đúng quy tắc cũ. */
    public function actualDays(int $userId): float
    {
        return (float) ($this->attendance[$userId]['worked'] ?? 0);
    }

    /**
     * Ngày công thường dùng để tính lương: đi làm trừ các ngày lễ đã đi làm (những ngày đó được trả 300% riêng).
     * Đúng với giá trị actual_days lưu trong phiếu lương (xem calculate()).
     */
    public function payrollActualDays(int $userId): float
    {
        $att = $this->attendance[$userId] ?? [];
        $workedHolidayDays = count(array_filter(array_keys($att['worked_holiday_dates'] ?? []), fn ($d) => self::isWeekday((string) $d)));
        return $this->actualDays($userId) - $workedHolidayDays;
    }

    /**
     * Tính lương cho 1 nhân viên.
     * @param array $row cần base_salary, allowance, dependents_count, insurance_salary, user_id
     */
    public function calculate(array $row, int $standardDays, float $otHours, float $projectDays = 0): array
    {
        $holidayLimit = $projectDays > 0 ? $this->month . '-31' : $this->throughDate;
        $userId = (int) $row['user_id'];
        $att = $this->attendance[$userId] ?? [];
        $leave = $this->leave[$userId] ?? [];
        $profile = $this->profiles[$userId] ?? [];
        $extras = $this->extras[$userId] ?? [];

        $otWeekend = (float) ($att['ot_weekend'] ?? 0);
        $otHoliday = (float) ($att['ot_holiday'] ?? 0);
        $workedHolidays = $att['worked_holiday_dates'] ?? [];
        $holidayDays = 0;
        foreach ($this->holidays as $date => $name) {
            if ($date <= $holidayLimit && self::isWeekday($date) && !isset($workedHolidays[$date])) {
                $holidayDays++;
            }
        }

        // Đi làm vào ngày lễ (thứ 2–6): ngày đó được tính là ngày công thực tế (trả 100%), và phần làm việc
        // được trả thêm 300% theo Điều 98 BLLĐ 2019. Đây KHÔNG phải làm thêm giờ, nên không cộng vào giờ OT.
        // Giờ OT chỉ đến từ phiếu làm thêm đã được HR duyệt (migration 021).
        $workedHolidayDays = count(array_filter(array_keys($workedHolidays), fn ($d) => self::isWeekday((string) $d)));

        return PayrollEngine::calculateDetailed([
            'base_salary' => (float) $row['base_salary'],
            'allowance' => (float) $row['allowance'],
            'insurance_salary' => (float) $row['insurance_salary'],
            'dependents' => (int) $row['dependents_count'],
            'standard_days' => $standardDays,
            // Ngày lễ đã đi làm không tính là ngày công thường: được trả tổng 300% lương giờ (không cộng thêm 100%).
            'actual_days' => $this->actualDays($userId) - $workedHolidayDays + $projectDays,
            'paid_leave_days' => (float) (($leave['ANNUAL'] ?? 0) + ($leave['OTHER'] ?? 0)),
            'holiday_days' => $holidayDays,
            // Khoản điều chỉnh dương cộng vào gross; khoản âm là thu hồi, trừ vào thực nhận và bị giới hạn 30%.
            'prior_adjustment' => max(0.0, (float) ($this->adjustments[$userId] ?? 0)),
            'recovery' => max(0.0, -(float) ($this->adjustments[$userId] ?? 0)),
            'ot_hours' => $otHours,
            'late_hours' => (float) ($att['late_hours'] ?? 0),
            'late_days' => array_values($att['late_days'] ?? []),
            'holiday_work_hours' => $workedHolidayDays * PayrollConfig::STANDARD_HOURS_PER_DAY,
            'ot_weekend_hours' => $otWeekend,
            'ot_holiday_hours' => $otHoliday,
            'tax_year' => (int) substr($this->month, 0, 4),
            'region' => $profile['region'] ?? 'I',
            'salary_rate' => $this->salaryRate($profile),
            'late_count' => (int) ($att['late'] ?? 0),
            'remote_days' => (float) ($att['remote'] ?? 0),
            'absent_days' => (float) ($att['absent'] ?? 0),
            'unpaid_leave_days' => (float) ($leave['UNPAID'] ?? 0),
            // Ngày ốm được trợ cấp BHXH không vượt trần theo số năm đóng và số ngày đã hưởng trong năm.
            'sick_leave_days' => SickLeavePolicy::allowedThisMonth(
                SickLeavePolicy::maxDays(isset($profile['bhxh_years']) ? (int) $profile['bhxh_years'] : null),
                (float) ($this->priorSick[$userId] ?? 0),
                (float) ($leave['SICK'] ?? 0)
            ),
            'bonus' => (float) ($extras['BONUS'] ?? 0),
            'advance' => (float) ($extras['ADVANCE'] ?? 0),
            'deduction' => (float) ($extras['DEDUCTION'] ?? 0),
            'allowance_exempt' => $this->allowanceExempt($profile, (float) $row['allowance']),
        ]);
    }

    /** Phần phụ cấp được miễn thuế theo mức trần từng khoản (PayrollConfig::TAX_EXEMPT_ALLOWANCE_CAPS, mặc định 0). */
    private function allowanceExempt(array $profile, float $allowanceTotal): float
    {
        $items = ContractAllowance::itemsFrom($profile['allowance_items'] ?? null, $allowanceTotal);
        $exempt = 0.0;
        foreach (PayrollConfig::TAX_EXEMPT_ALLOWANCE_CAPS as $type => $cap) {
            $exempt += min((float) ($items[$type] ?? 0), (float) $cap);
        }
        return $exempt;
    }

    /** Tổng giờ làm thêm đã chấm đến hôm nay. */
    public function otHours(int $userId): float
    {
        return (float) ($this->attendance[$userId]['ot_total'] ?? 0);
    }

    /** Công chuẩn = số ngày thứ 2–6 trong tháng trừ ngày lễ rơi vào thứ 2–6. */
    public function standardDays(): int
    {
        // Một nguồn duy nhất cho công chuẩn: PublicHolidays (thứ 2–6 trừ ngày nghỉ lễ).
        return PublicHolidays::workdaysInMonth($this->db, $this->month);
    }

    /** Số ngày làm việc còn lại sau mốc tính (dùng để dự kiến lương cả tháng). */
    public function remainingWorkdays(): int
    {
        $from = (new DateTimeImmutable($this->throughDate))->modify('+1 day')->format('Y-m-d');
        $end = (new DateTimeImmutable($this->month . '-01'))->modify('last day of this month')->format('Y-m-d');
        return $from > $end ? 0 : $this->countWorkdays($from, $end);
    }

    private function countWorkdays(string $from, string $to): int
    {
        $n = 0;
        for ($d = new DateTimeImmutable($from); $d->format('Y-m-d') <= $to; $d = $d->modify('+1 day')) {
            $iso = $d->format('Y-m-d');
            if (self::isWeekday($iso) && !isset($this->holidays[$iso])) {
                $n++;
            }
        }
        return $n;
    }

    /** Hệ số lương thử việc chỉ áp dụng khi tháng tính lương còn nằm trong thời gian thử việc. */
    private function salaryRate(array $profile): float
    {
        $rate = (float) ($profile['probation_salary_rate'] ?? 1);
        $days = (int) ($profile['probation_days'] ?? 0);
        $start = $profile['start_date'] ?? null;
        if ($rate >= 1 || $days <= 0 || !$start) {
            return 1.0;
        }
        $probationEnd = (new DateTimeImmutable($start))->modify('+' . $days . ' days')->format('Y-m-d');
        return $this->month . '-01' < $probationEnd ? max(PayrollConfig::MIN_PROBATION_SALARY_RATE, $rate) : 1.0;
    }

    private function load(string $start, string $end): void
    {
        if ($this->tableExists('public_holidays')) {
            // Bảo đảm có ngày nghỉ lễ của các năm trong khoảng tính (Điều 112 BLLĐ 2019).
            foreach (array_unique([(int) substr($start, 0, 4), (int) substr($end, 0, 4)]) as $year) {
                PublicHolidays::ensureYear($this->db, $year);
            }
            $stmt = $this->db->prepare('SELECT holiday_date, name FROM public_holidays WHERE holiday_date BETWEEN :s AND :e');
            $stmt->execute(['s' => $start, 'e' => $end]);
            foreach ($stmt->fetchAll() as $h) {
                $this->holidays[$h['holiday_date']] = $h['name'];
            }
        }

        $stmt = $this->db->prepare(
            "SELECT user_id, work_date, status, check_in, check_out, COALESCE(ot_hours, 0) AS ot_hours
             FROM attendance_records
             WHERE work_date BETWEEN :s AND :t"
        );
        $stmt->execute(['s' => $start, 't' => $this->throughDate]);
        foreach ($stmt->fetchAll() as $r) {
            $uid = (int) $r['user_id'];
            $a = &$this->attendance[$uid];
            $a ??= ['worked' => 0, 'late' => 0, 'remote' => 0, 'absent' => 0, 'ot_weekend' => 0.0, 'ot_holiday' => 0.0, 'ot_total' => 0.0, 'worked_holiday_dates' => [], 'leave_dates' => []];
            $date = $r['work_date'];
            $isHoliday = isset($this->holidays[$date]);
            // PRESENT/LATE không có giờ chấm nào là nghỉ không phép (AttendanceDayPolicy).
            $status = AttendanceDayPolicy::effectiveStatus($r['status'], $r['check_in'], $r['check_out']);
            $this->recordDates[$uid][$date] = true;
            // Chỉ tính ngày công khi đã hoàn thành chấm vào và chấm ra (công tác tính đủ 8 giờ theo quy định).
            if (AttendanceDayPolicy::countsAsWorked($r['status'], $r['check_in'], $r['check_out'])) {
                $a['worked']++;
                // Đi muộn (LATE) đã hoàn thành ngày công: trừ giờ lương theo số phút muộn.
                if ($r['status'] === 'LATE') {
                    $hours = AttendanceDayPolicy::lateDeductionHours((string) $r['check_in']);
                    $a['late_hours'] = ($a['late_hours'] ?? 0) + $hours;
                    $a['late_days'][] = [
                        'date' => $r['work_date'],
                        'check_in' => substr((string) $r['check_in'], 0, 5),
                        'minutes' => (int) ceil((strtotime('1970-01-01 ' . $r['check_in']) - strtotime('1970-01-01 08:30:00')) / 60),
                        'hours' => $hours,
                    ];
                }
                if ($isHoliday) {
                    $a['worked_holiday_dates'][$date] = true;
                }
            }
            if ($status === 'LATE') {
                $a['late']++;
            }
            if ($status === 'REMOTE') {
                $a['remote']++;
            }
            if ($status === 'LEAVE' && self::isWeekday($date) && !$isHoliday) {
                $a['leave_dates'][$date] = true;
            }
            if ($status === 'ABSENT') {
                $a['absent']++;
            }
            // Không cộng ot_hours đã lưu: OT chỉ tính theo phiếu đã duyệt (applyApprovedOt).
            unset($a);
        }

        $this->applyApprovedOt();

        $leaveRequestDates = [];
        if ($this->tableExists('leave_requests')) {
            $stmt = $this->db->prepare(
                "SELECT user_id, type, start_date, end_date
                 FROM leave_requests
                 WHERE status = 'APPROVED' AND start_date <= :e AND end_date >= :s"
            );
            $stmt->execute(['s' => $start, 'e' => $end]);
            foreach ($stmt->fetchAll() as $l) {
                $from = max($l['start_date'], $start);
                $to = min($l['end_date'], $this->throughDate);
                $uid = (int) $l['user_id'];
                $days = 0;
                for ($d = new DateTimeImmutable($from); $d->format('Y-m-d') <= $to; $d = $d->modify('+1 day')) {
                    $iso = $d->format('Y-m-d');
                    if (self::isWeekday($iso) && !isset($this->holidays[$iso])) {
                        $days++;
                        $leaveRequestDates[$uid][$iso] = true;
                    }
                }
                $this->leave[$uid][$l['type']] = ($this->leave[$uid][$l['type']] ?? 0) + $days;
            }
        }

        // Bổ sung các ngày LEAVE từ bảng chấm công chưa có đơn nghỉ phép tương ứng (dữ liệu seed/chấm công trực tiếp).
        foreach ($this->attendance as $uid => $att) {
            foreach ($att['leave_dates'] ?? [] as $iso => $_) {
                if (!isset($leaveRequestDates[$uid][$iso])) {
                    $this->leave[$uid]['ANNUAL'] = ($this->leave[$uid]['ANNUAL'] ?? 0) + 1;
                }
            }
        }

        if ($this->tableExists('payroll_adjustments')) {
            $stmt = $this->db->prepare(
                'SELECT a.user_id, SUM(a.gross_amount) AS total
                 FROM payroll_adjustments a
                 JOIN payroll_periods p ON p.id = a.target_period_id
                 WHERE p.month_year = :m
                 GROUP BY a.user_id'
            );
            $stmt->execute(['m' => $this->month]);
            foreach ($stmt->fetchAll() as $r) {
                $this->adjustments[(int) $r['user_id']] = (float) $r['total'];
            }
        }

        if ($this->tableExists('payroll_extras')) {
            $stmt = $this->db->prepare(
                'SELECT e.user_id, e.kind, SUM(e.amount) AS total
                 FROM payroll_extras e
                 JOIN payroll_periods p ON p.id = e.period_id
                 WHERE p.month_year = :m
                 GROUP BY e.user_id, e.kind'
            );
            $stmt->execute(['m' => $this->month]);
            foreach ($stmt->fetchAll() as $r) {
                $this->extras[(int) $r['user_id']][$r['kind']] = (float) $r['total'];
            }
        }

        // Ngày ốm đã được duyệt trước tháng này trong cùng năm, để áp trần 30/40/60 ngày (SickLeavePolicy).
        $yearStart = substr($this->month, 0, 4) . '-01-01';
        $monthStart = $this->month . '-01';
        if ($this->tableExists('leave_requests')) {
            $stmt = $this->db->prepare(
                "SELECT user_id, start_date, end_date FROM leave_requests
                 WHERE type = 'SICK' AND status = 'APPROVED' AND end_date >= :ys AND start_date < :ms"
            );
            $stmt->execute(['ys' => $yearStart, 'ms' => $monthStart]);
            $dayBefore = (new DateTimeImmutable($monthStart))->modify('-1 day')->format('Y-m-d');
            foreach ($stmt->fetchAll() as $l) {
                $from = max($l['start_date'], $yearStart);
                $to = min($l['end_date'], $dayBefore);
                $uid = (int) $l['user_id'];
                $this->priorSick[$uid] = ($this->priorSick[$uid] ?? 0) + count(LeavePolicy::workdays($from, $to));
            }
        }

        $hasBranches = $this->tableExists('branches');
        $stmt = $this->db->query(
            $hasBranches
                ? "SELECT u.id, u.bhxh_years, b.region, c.start_date, c.termination_date, c.probation_days, c.probation_salary_rate, c.allowance_items
                   FROM users u
                   LEFT JOIN branches b ON b.id = u.branch_id
                   LEFT JOIN contracts c ON c.id = (SELECT c2.id FROM contracts c2 WHERE c2.user_id = u.id ORDER BY c2.created_at DESC, c2.id DESC LIMIT 1)"
                : "SELECT id FROM users"
        );
        foreach ($stmt->fetchAll() as $p) {
            $this->profiles[(int) $p['id']] = $p;
        }

        $this->markMissingWorkdays($start, $end, $leaveRequestDates);
    }

    /** OT tính lương = giờ OT của phiếu làm thêm đã duyệt. Không dùng ot_hours đã lưu (có thể là dữ liệu cũ, không có phiếu). */
    private function applyApprovedOt(): void
    {
        foreach ((new OvertimeCorrectionModel())->approvedHoursByDay($this->month) as $uid => $days) {
            foreach ($days as $ot) {
                $a = &$this->attendance[$uid];
                $a ??= ['worked' => 0, 'late' => 0, 'remote' => 0, 'absent' => 0, 'ot_weekend' => 0.0, 'ot_holiday' => 0.0, 'ot_total' => 0.0, 'worked_holiday_dates' => [], 'leave_dates' => []];
                $a['ot_total'] += $ot['hours'];
                if ($ot['holiday']) {
                    $a['ot_holiday'] += $ot['hours'];
                } elseif ($ot['weekend']) {
                    $a['ot_weekend'] += $ot['hours'];
                }
                unset($a);
            }
        }
    }

    /**
     * Ngày làm việc không có bản ghi chấm công, không có nghỉ phép/từ xa/công tác đã duyệt → nghỉ không phép.
     * Chỉ tính từ ngày vào làm đến ngày nghỉ việc (nếu có), và chỉ đến hôm qua (hôm nay chưa hết ngày).
     */
    private function markMissingWorkdays(string $start, string $end, array $leaveDates): void
    {
        $today = date('Y-m-d');
        // Các ngày đã qua. Hôm nay chỉ tính vắng khi đã quá hạn chấm vào (09:30) mà chưa có giờ vào.
        $cut = min($this->throughDate, (new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d'));
        if ($this->throughDate >= $today && !AttendancePunchPolicy::checkInOpen(AttendancePunchPolicy::clock())) {
            $cut = $today;
        }

        $covered = $leaveDates;
        if ($this->tableExists('work_location_requests')) {
            $stmt = $this->db->prepare(
                "SELECT user_id, start_date, end_date FROM work_location_requests
                 WHERE status = 'APPROVED' AND start_date <= :e AND end_date >= :s"
            );
            $stmt->execute(['s' => $start, 'e' => $end]);
            foreach ($stmt->fetchAll() as $w) {
                $to = min($w['end_date'], $end);
                for ($d = new DateTimeImmutable(max($w['start_date'], $start)); $d->format('Y-m-d') <= $to; $d = $d->modify('+1 day')) {
                    $covered[(int) $w['user_id']][$d->format('Y-m-d')] = true;
                }
            }
        }

        foreach ($this->profiles as $uid => $p) {
            $hire = $p['start_date'] ?? null;
            if (!$hire) {
                continue; // Không có ngày vào làm thì không suy ra vắng.
            }
            $to = $cut;
            if (!empty($p['termination_date'])) {
                $to = min($to, $p['termination_date']);
            }
            $from = max($start, substr((string) $hire, 0, 10));
            for ($d = new DateTimeImmutable($from); $d->format('Y-m-d') <= $to; $d = $d->modify('+1 day')) {
                $iso = $d->format('Y-m-d');
                if (!self::isWeekday($iso) || isset($this->holidays[$iso])) {
                    continue;
                }
                $hasRecord = isset($this->recordDates[$uid][$iso]);
                $isCovered = isset($covered[$uid][$iso]);
                if (!AttendanceDayPolicy::isUnexcusedMissingDay($hasRecord, $isCovered)) {
                    continue;
                }
                $a = &$this->attendance[$uid];
                $a ??= ['worked' => 0, 'late' => 0, 'remote' => 0, 'absent' => 0, 'ot_weekend' => 0.0, 'ot_holiday' => 0.0, 'ot_total' => 0.0, 'worked_holiday_dates' => [], 'leave_dates' => []];
                $a['absent']++;
                $this->unexcusedAbsent[$uid][] = $iso;
                unset($a);
            }
        }
    }

    /** Các ngày vắng không phép suy ra cho nhân viên trong tháng (để hiển thị lịch chấm công). */
    public function unexcusedAbsentDates(int $userId): array
    {
        return $this->unexcusedAbsent[$userId] ?? [];
    }

    private function tableExists(string $table): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
        $stmt->execute([$table]);
        return (bool) $stmt->fetch();
    }

    private static function isWeekday(string $date): bool
    {
        return (int) (new DateTimeImmutable($date))->format('N') <= 5;
    }
}
