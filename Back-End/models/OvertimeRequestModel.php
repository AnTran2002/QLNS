<?php

require_once __DIR__ . '/BaseModel.php';
require_once __DIR__ . '/../services/OvertimePolicy.php';

/** Phiếu làm thêm giờ (migration 021). Chỉ phiếu APPROVED mới là căn cứ tính OT. */
class OvertimeRequestModel extends BaseModel
{
    private const SELECT = "SELECT r.id, r.user_id, u.employee_code, u.full_name, r.work_date, r.start_time, r.end_time,
                                   r.reason, r.status, r.reviewed_by, rv.full_name AS reviewer_name, r.reviewed_at,
                                   r.review_note, r.created_at, r.created_by, r.late_exception, r.late_reason
                            FROM overtime_requests r
                            JOIN users u ON u.id = r.user_id
                            LEFT JOIN users rv ON rv.id = r.reviewed_by";

    public function create(int $userId, string $date, string $start, string $end, string $reason, int $createdBy, bool $late = false, ?string $lateReason = null): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO overtime_requests (user_id, work_date, start_time, end_time, reason, status, created_by, late_exception, late_reason)
             VALUES (:user_id, :work_date, :start, :end, :reason, 'PENDING', :created_by, :late, :late_reason)"
        );
        $stmt->execute([
            'user_id' => $userId, 'work_date' => $date, 'start' => $start, 'end' => $end, 'reason' => $reason,
            'created_by' => $createdBy, 'late' => $late ? 1 : 0, 'late_reason' => $lateReason,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /** Trạng thái kỳ lương của tháng (null nếu chưa có kỳ). */
    public function periodStatusForMonth(string $monthYear): ?string
    {
        $stmt = $this->db->prepare('SELECT status FROM payroll_periods WHERE month_year = :m LIMIT 1');
        $stmt->execute(['m' => $monthYear]);
        $status = $stmt->fetchColumn();
        return $status === false ? null : (string) $status;
    }

    /** Tổng phút OT đang chờ duyệt hoặc đã duyệt của nhân viên trong tháng (để kiểm tra giới hạn 40 giờ). */
    public function activeMinutesInMonth(int $userId, string $monthYear): int
    {
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(TIMESTAMPDIFF(MINUTE, CONCAT(work_date, ' ', start_time), CONCAT(work_date, ' ', end_time))), 0)
             FROM overtime_requests
             WHERE user_id = :user AND status IN ('PENDING','APPROVED')
               AND work_date BETWEEN :start AND :end"
        );
        $stmt->execute([
            'user' => $userId,
            'start' => $monthYear . '-01',
            'end' => (new DateTimeImmutable($monthYear . '-01'))->format('Y-m-t'),
        ]);
        return (int) $stmt->fetchColumn();
    }

    /** Giờ ra thực tế của nhân viên trong ngày ("HH:MM:SS"), hoặc null nếu chưa chấm ra. */
    public function checkOutOnDay(int $userId, string $date): ?string
    {
        $stmt = $this->db->prepare('SELECT check_out FROM attendance_records WHERE user_id = :user AND work_date = :d LIMIT 1');
        $stmt->execute(['user' => $userId, 'd' => $date]);
        $out = $stmt->fetchColumn();
        return $out === false || $out === null ? null : (string) $out;
    }

    /** Trạng thái chấm công của nhân viên trong ngày (PRESENT, LATE, REMOTE, BUSINESS_TRIP, LEAVE, ABSENT), hoặc null nếu chưa có. */
    public function attendanceStatusOnDay(int $userId, string $date): ?string
    {
        $stmt = $this->db->prepare('SELECT status FROM attendance_records WHERE user_id = :user AND work_date = :d LIMIT 1');
        $stmt->execute(['user' => $userId, 'd' => $date]);
        $status = $stmt->fetchColumn();
        return $status === false ? null : (string) $status;
    }

    /** Đã có phiếu đang chờ hoặc đã duyệt cho ngày này (mỗi nhân viên một phiếu hiệu lực mỗi ngày). */
    public function hasActiveRequestOnDay(int $userId, string $date): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM overtime_requests WHERE user_id = :user AND work_date = :d AND status IN ('PENDING','APPROVED') LIMIT 1"
        );
        $stmt->execute(['user' => $userId, 'd' => $date]);
        return (bool) $stmt->fetch();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE r.id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function listForUser(int $userId): array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE r.user_id = :user ORDER BY r.work_date DESC, r.id DESC');
        $stmt->execute(['user' => $userId]);
        return $stmt->fetchAll();
    }

    /** Phiếu cho HR, lọc theo trạng thái và tháng (YYYY-MM) nếu có. */
    public function listAll(?string $status, ?string $monthYear): array
    {
        $where = [];
        $params = [];
        if ($status !== null) {
            $where[] = 'r.status = :status';
            $params['status'] = $status;
        }
        if ($monthYear !== null) {
            $where[] = 'r.work_date BETWEEN :start AND :end';
            $params['start'] = $monthYear . '-01';
            $params['end'] = (new DateTimeImmutable($monthYear . '-01'))->format('Y-m-t');
        }
        $sql = self::SELECT . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY r.created_at DESC, r.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Duyệt hoặc từ chối một phiếu đang chờ (chỉ cập nhật khi còn PENDING). */
    public function review(int $id, string $decision, int $reviewer, ?string $note): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE overtime_requests
             SET status = :status, reviewed_by = :reviewer, reviewed_at = NOW(), review_note = :note
             WHERE id = :id AND status = 'PENDING'"
        );
        $stmt->execute(['status' => $decision, 'reviewer' => $reviewer, 'note' => $note, 'id' => $id]);
        return $stmt->rowCount() === 1;
    }

    public function cancel(int $id, int $userId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE overtime_requests SET status = 'CANCELLED' WHERE id = :id AND user_id = :user AND status = 'PENDING'"
        );
        $stmt->execute(['id' => $id, 'user' => $userId]);
        return $stmt->rowCount() === 1;
    }

    /** Các phiếu đã duyệt trong tháng, gom theo [user_id][ngày] để đối chiếu OT. */
    public function approvedByDay(string $monthYear): array
    {
        $stmt = $this->db->prepare(
            "SELECT user_id, work_date, start_time, end_time FROM overtime_requests
             WHERE status = 'APPROVED' AND work_date BETWEEN :start AND :end"
        );
        $stmt->execute([
            'start' => $monthYear . '-01',
            'end' => (new DateTimeImmutable($monthYear . '-01'))->format('Y-m-t'),
        ]);
        $map = [];
        foreach ($stmt->fetchAll() as $r) {
            $map[(int) $r['user_id']][$r['work_date']][] = $r;
        }
        return $map;
    }
}
