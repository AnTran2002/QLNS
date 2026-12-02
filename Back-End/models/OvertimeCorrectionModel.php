<?php

require_once __DIR__ . '/BaseModel.php';
require_once __DIR__ . '/../services/OvertimePolicy.php';
require_once __DIR__ . '/../services/PublicHolidays.php';

/**
 * Đối chiếu và điều chỉnh giờ OT theo giờ ra thực tế (migration 020).
 */
class OvertimeCorrectionModel extends BaseModel
{
    /** Các ngày đi làm có giờ ra trong tháng (kèm giờ OT đang lưu). */
    public function workedRows(string $monthYear): array
    {
        $stmt = $this->db->prepare(
            "SELECT a.id, a.user_id, u.employee_code, u.full_name, a.work_date, a.shift_end, a.check_in, a.check_out, a.ot_hours
             FROM attendance_records a
             JOIN users u ON u.id = a.user_id
             WHERE a.work_date BETWEEN :start AND :end
               AND a.check_out IS NOT NULL
               AND a.status IN ('PRESENT', 'LATE', 'REMOTE', 'BUSINESS_TRIP')
             ORDER BY u.employee_code, a.work_date"
        );
        $stmt->execute(['start' => $monthYear . '-01', 'end' => (new DateTimeImmutable($monthYear . '-01'))->format('Y-m-t')]);
        return $stmt->fetchAll();
    }

    /** Ngày lễ trong tháng (để loại khỏi đối chiếu theo ca). */
    public function holidayDates(string $monthYear): array
    {
        $year = (int) substr($monthYear, 0, 4);
        PublicHolidays::ensureYear($this->db, $year);
        $stmt = $this->db->prepare(
            "SELECT holiday_date FROM public_holidays WHERE holiday_date BETWEEN :start AND :end"
        );
        $stmt->execute(['start' => $monthYear . '-01', 'end' => (new DateTimeImmutable($monthYear . '-01'))->format('Y-m-t')]);
        return array_fill_keys($stmt->fetchAll(PDO::FETCH_COLUMN), true);
    }

    /**
     * Giờ OT đã duyệt theo từng ngày, dùng cho bảng lương (cùng công thức với classify()).
     * Ngày không có giờ ra thực tế thì không có OT. Không đọc ot_hours đã lưu.
     * @return array<int, array<string, array{hours: float, weekend: bool, holiday: bool}>>
     */
    public function approvedHoursByDay(string $monthYear): array
    {
        $approved = (new OvertimeRequestModel())->approvedByDay($monthYear);
        $holidays = $this->holidayDates($monthYear);
        $rowsByKey = [];
        foreach ($this->workedRows($monthYear) as $row) {
            $rowsByKey[(int) $row['user_id']][(string) $row['work_date']] = $row;
        }
        $t = static fn (string $s): int => (int) substr($s, 0, 2) * 60 + (int) substr($s, 3, 2);
        $result = [];
        foreach ($approved as $uid => $days) {
            foreach ($days as $date => $windows) {
                $row = $rowsByKey[$uid][$date] ?? null;
                if ($row === null) {
                    continue;
                }
                $isHoliday = isset($holidays[$date]);
                $weekdayPlain = OvertimePolicy::isWeekday($date) && !$isHoliday;
                $actualStart = $weekdayPlain ? $t((string) $row['shift_end']) : $t((string) $row['check_in']);
                $actualEnd = $t((string) $row['check_out']);
                $minutes = 0;
                foreach ($windows as $w) {
                    $minutes += max(0, min($t((string) $w['end_time']), $actualEnd) - max($t((string) $w['start_time']), $actualStart));
                }
                $hours = OvertimePolicy::hoursFromMinutes($minutes);
                if ($hours > 0) {
                    $result[(int) $uid][$date] = [
                        'hours' => $hours,
                        'weekend' => !OvertimePolicy::isWeekday($date) && !$isHoliday,
                        'holiday' => $isHoliday,
                    ];
                }
            }
        }
        return $result;
    }

    /**
     * Đối chiếu OT đã lưu với PHIẾU LÀM THÊM ĐÃ DUYỆT (không suy ra từ giờ ra).
     * OT của một ngày = phần giao nhau giữa khung giờ đã duyệt và thời gian thực tế:
     *  - ngày làm việc trong tuần: từ giờ kết thúc ca đến giờ ra;
     *  - cuối tuần / ngày lễ: từ giờ vào đến giờ ra.
     * Dòng có OT đang lưu nhưng không có phiếu duyệt sẽ được đưa về 0.
     * @return array{mismatches: array, skipped: array, approved_without_attendance: array}
     */
    public function classify(string $monthYear): array
    {
        $approved = (new OvertimeRequestModel())->approvedByDay($monthYear);
        $holidays = $this->holidayDates($monthYear);
        $mismatches = [];
        $matchedKeys = [];
        $totals = [];
        $t = static fn (string $s): int => (int) substr($s, 0, 2) * 60 + (int) substr($s, 3, 2);
        foreach ($this->workedRows($monthYear) as $row) {
            $date = (string) $row['work_date'];
            $uid = (int) $row['user_id'];
            $windows = $approved[$uid][$date] ?? [];
            $weekdayPlain = OvertimePolicy::isWeekday($date) && !isset($holidays[$date]);
            $actualStart = $weekdayPlain ? $t((string) $row['shift_end']) : $t((string) $row['check_in']);
            $actualEnd = $t((string) $row['check_out']);
            $minutes = 0;
            foreach ($windows as $w) {
                $minutes += max(0, min($t((string) $w['end_time']), $actualEnd) - max($t((string) $w['start_time']), $actualStart));
                $matchedKeys[$uid . '|' . $date] = true;
            }
            $expected = OvertimePolicy::hoursFromMinutes($minutes);
            $totals[$uid] = ($totals[$uid] ?? 0) + $expected;
            if (abs($expected - (float) $row['ot_hours']) > 0.001) {
                $row['expected_ot_hours'] = $expected;
                $mismatches[] = $row;
            }
        }
        $unmatched = [];
        foreach ($approved as $uid => $days) {
            foreach ($days as $date => $_) {
                if (!isset($matchedKeys[$uid . '|' . $date])) {
                    $unmatched[] = ['user_id' => $uid, 'work_date' => $date];
                }
            }
        }
        return ['mismatches' => $mismatches, 'skipped' => [], 'approved_without_attendance' => $unmatched, 'totals' => $totals];
    }

    /** Tổng OT đã lưu theo nhân viên trong tháng, dùng để kiểm tra giới hạn 40 giờ/tháng. */
    public function monthlyOtTotals(string $monthYear, array $overrides = []): array
    {
        $totals = [];
        foreach ($this->workedRows($monthYear) as $row) {
            $id = (int) $row['id'];
            $hours = array_key_exists($id, $overrides) ? $overrides[$id] : (float) $row['ot_hours'];
            $totals[(int) $row['user_id']] = ($totals[(int) $row['user_id']] ?? 0) + $hours;
        }
        return $totals;
    }

    /**
     * Ghi các điều chỉnh và nhật ký trong một transaction. Mỗi dòng chỉ cập nhật nếu giá trị cũ vẫn đúng.
     * @param array $corrections [['row' => ..., 'new' => float], ...]
     */
    public function apply(array $corrections, int $periodId, string $reason, int $actor): int
    {
        $update = $this->db->prepare(
            'UPDATE attendance_records SET ot_hours = :new WHERE id = :id AND ot_hours = :old'
        );
        $log = $this->db->prepare(
            'INSERT INTO attendance_ot_corrections
                (period_id, attendance_id, user_id, work_date, old_ot_hours, new_ot_hours, reason, created_by)
             VALUES (:period_id, :attendance_id, :user_id, :work_date, :old_ot, :new_ot, :reason, :actor)'
        );
        $count = 0;
        foreach ($corrections as $c) {
            $row = $c['row'];
            $update->execute(['new' => $c['new'], 'id' => $row['id'], 'old' => $row['ot_hours']]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Dữ liệu chấm công đã thay đổi trong lúc điều chỉnh — hãy tải lại và đối chiếu lại');
            }
            $log->execute([
                'period_id' => $periodId,
                'attendance_id' => $row['id'],
                'user_id' => $row['user_id'],
                'work_date' => $row['work_date'],
                'old_ot' => $row['ot_hours'],
                'new_ot' => $c['new'],
                'reason' => $reason,
                'actor' => $actor,
            ]);
            $count++;
        }
        return $count;
    }
}
