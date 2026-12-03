<?php

/**
 * Chấm công theo ngày (bảng attendance_records — migration 004).
 */
class AttendanceRecordModel extends BaseModel
{
    protected $table = 'attendance_records';

    /** true khi bảng đã tồn tại (đã chạy migration 004). */
    public function tableExists(): bool
    {
        $stmt = $this->db->query("SHOW TABLES LIKE 'attendance_records'");
        return (bool) $stmt->fetch();
    }

    /** Các ngày chấm công của 1 nhân viên trong tháng `YYYY-MM`. */
    public function findByUserAndMonth(int $userId, string $month): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, work_date, shift, shift_start, shift_end, check_in, check_out,
                    status, work_hours, ot_hours, note
             FROM {$this->table}
             WHERE user_id = :user_id AND DATE_FORMAT(work_date, '%Y-%m') = :month
             ORDER BY work_date ASC"
        );
        $stmt->execute(['user_id' => $userId, 'month' => $month]);
        return $stmt->fetchAll();
    }

    /** Ghi lại tổng OT tháng bằng cách phân bổ vào các ngày đi làm đã chấm công. */
    public function replaceMonthlyOtHours(int $userId, string $month, float $otHours): void
    {
        $start = new DateTimeImmutable($month . '-01');
        $end = $start->modify('+1 month');

        $stmt = $this->db->prepare(
            "SELECT id
             FROM {$this->table}
             WHERE user_id = :user_id
               AND work_date >= :start_date
               AND work_date < :end_date
               AND (status = 'BUSINESS_TRIP' OR (status IN ('PRESENT', 'LATE', 'REMOTE') AND check_in IS NOT NULL AND check_out IS NOT NULL))
             ORDER BY work_date ASC"
        );
        $stmt->execute([
            'user_id' => $userId,
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'),
        ]);
        $eligibleIds = array_map(fn ($row) => (int) $row['id'], $stmt->fetchAll());
        if ($otHours > 0 && $eligibleIds === []) {
            throw new AttendanceException(422, 'Không có ngày chấm công để ghi giờ OT');
        }

        $clear = $this->db->prepare(
            "UPDATE {$this->table}
             SET ot_hours = 0
             WHERE user_id = :user_id
               AND work_date >= :start_date
               AND work_date < :end_date"
        );
        $clear->execute([
            'user_id' => $userId,
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'),
        ]);

        $update = $this->db->prepare("UPDATE {$this->table} SET ot_hours = :ot_hours WHERE id = :id");
        $remaining = round($otHours, 2);
        foreach ($eligibleIds as $id) {
            if ($remaining <= 0) {
                break;
            }
            $hours = min(0.5, $remaining);
            $update->execute(['ot_hours' => $hours, 'id' => $id]);
            $remaining = round($remaining - $hours, 2);
        }
    }

    /** Số ngày đã đi làm đến hôm nay theo user trong tháng, bỏ qua nghỉ phép và vắng mặt. */
    public function workedDaysByUserForMonth(string $month): array
    {
        $start = new DateTimeImmutable($month . '-01');
        $end = $start->modify('+1 month');
        $stmt = $this->db->prepare(
            "SELECT user_id, COUNT(DISTINCT work_date) AS actual_days
             FROM {$this->table}
             WHERE work_date >= :start_date AND work_date < :end_date
               AND work_date <= :through_date
               AND (status = 'BUSINESS_TRIP' OR (status IN ('PRESENT', 'LATE', 'REMOTE') AND check_in IS NOT NULL AND check_out IS NOT NULL))
             GROUP BY user_id"
        );
        $stmt->execute([
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'),
            'through_date' => date('Y-m-d'),
        ]);
        $counts = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $counts[(int) $row['user_id']] = (float) $row['actual_days'];
        }
        return $counts;
    }

    /** Danh sách tháng có dữ liệu (mới nhất trước) — cho bộ chọn tháng. */
    public function monthsByUser(int $userId): array
    {
        $stmt = $this->db->prepare(
            "SELECT DATE_FORMAT(work_date, '%Y-%m') AS month
             FROM {$this->table}
             WHERE user_id = :user_id
             GROUP BY month
             ORDER BY month DESC"
        );
        $stmt->execute(['user_id' => $userId]);
        return array_column($stmt->fetchAll(), 'month');
    }
}
