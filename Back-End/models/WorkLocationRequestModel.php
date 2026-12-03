<?php

require_once __DIR__ . '/../services/WorkLocationPolicy.php';

/** Phiếu làm việc từ xa / công tác (migration 024). */
class WorkLocationRequestModel extends BaseModel
{
    private const SELECT = "SELECT r.id, r.user_id, u.employee_code, u.full_name, r.type, r.start_date, r.end_date, r.days,
                                   r.purpose, r.status, r.created_by, r.reviewed_by, rv.full_name AS reviewer_name,
                                   r.reviewed_at, r.review_note, r.created_at
                            FROM work_location_requests r
                            JOIN users u ON u.id = r.user_id
                            LEFT JOIN users rv ON rv.id = r.reviewed_by";

    public function create(int $userId, string $type, string $start, string $end, int $days, string $purpose, int $createdBy): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO work_location_requests (user_id, type, start_date, end_date, days, purpose, status, created_by)
             VALUES (:user, :type, :start, :end, :days, :purpose, 'PENDING', :created_by)"
        );
        $stmt->execute(['user' => $userId, 'type' => $type, 'start' => $start, 'end' => $end, 'days' => $days, 'purpose' => $purpose, 'created_by' => $createdBy]);
        return (int) $this->db->lastInsertId();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE r.id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function listForUser(int $userId): array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE r.user_id = :user ORDER BY r.start_date DESC, r.id DESC');
        $stmt->execute(['user' => $userId]);
        return $stmt->fetchAll();
    }

    public function listAll(?string $status, ?string $month): array
    {
        $where = [];
        $params = [];
        if ($status !== null) {
            $where[] = 'r.status = :status';
            $params['status'] = $status;
        }
        if ($month !== null) {
            $where[] = 'r.start_date BETWEEN :start AND :end';
            $params['start'] = $month . '-01';
            $params['end'] = (new DateTimeImmutable($month . '-01'))->format('Y-m-t');
        }
        $stmt = $this->db->prepare(self::SELECT . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY r.created_at DESC, r.id DESC');
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Số ngày làm từ xa đã đăng ký trong tháng (đang chờ hoặc đã duyệt). */
    public function remoteDaysUsed(int $userId, string $month): int
    {
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(days), 0) FROM work_location_requests
             WHERE user_id = :user AND type = 'REMOTE' AND status IN ('PENDING','APPROVED')
               AND start_date BETWEEN :start AND :end"
        );
        $stmt->execute([
            'user' => $userId,
            'start' => $month . '-01',
            'end' => (new DateTimeImmutable($month . '-01'))->format('Y-m-t'),
        ]);
        return (int) $stmt->fetchColumn();
    }

    /** Có phiếu đang chờ hoặc đã duyệt trùng ngày nào không. */
    public function overlaps(int $userId, string $start, string $end): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM work_location_requests
             WHERE user_id = :user AND status IN ('PENDING','APPROVED') AND start_date <= :end AND end_date >= :start LIMIT 1"
        );
        $stmt->execute(['user' => $userId, 'start' => $start, 'end' => $end]);
        return (bool) $stmt->fetch();
    }

    public function review(int $id, string $decision, int $reviewer, ?string $note): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE work_location_requests SET status = :status, reviewed_by = :reviewer, reviewed_at = NOW(), review_note = :note
             WHERE id = :id AND status = 'PENDING'"
        );
        $stmt->execute(['status' => $decision, 'reviewer' => $reviewer, 'note' => $note, 'id' => $id]);
        return $stmt->rowCount() === 1;
    }

    public function cancel(int $id, int $userId): bool
    {
        $stmt = $this->db->prepare("UPDATE work_location_requests SET status = 'CANCELLED' WHERE id = :id AND user_id = :user AND status = 'PENDING'");
        $stmt->execute(['id' => $id, 'user' => $userId]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Ghi các ngày đã duyệt vào chấm công. Ngày đã có giờ vào/ra thật thì KHÔNG ghi đè: báo lỗi để HR xử lý.
     * Chạy trong transaction do controller mở.
     * @throws RuntimeException nếu có ngày trùng chấm công thật
     */
    public function markAttendance(int $userId, array $dates, string $type, string $note): void
    {
        $status = $type === 'REMOTE' ? 'REMOTE' : 'BUSINESS_TRIP';
        // Giờ làm khớp thực tế: làm từ xa chưa có giờ ra thì 0 giờ, tính giờ khi chấm ra (OTP).
        // Công tác mặc định 8 giờ theo quy tắc. Ngày công (đếm theo trạng thái) không đổi.
        $hours = $type === 'REMOTE' ? 0 : 8;
        $check = $this->db->prepare('SELECT status, check_in FROM attendance_records WHERE user_id = :u AND work_date = :d FOR UPDATE');
        $upsert = $this->db->prepare(
            "INSERT INTO attendance_records (user_id, work_date, check_in, check_out, status, work_hours, ot_hours, note)
             VALUES (:u, :d, NULL, NULL, :status, :hours, 0, :note)
             ON DUPLICATE KEY UPDATE check_in = NULL, check_out = NULL, status = VALUES(status), work_hours = VALUES(work_hours), ot_hours = 0, note = VALUES(note)"
        );
        foreach ($dates as $d) {
            $check->execute(['u' => $userId, 'd' => $d]);
            $row = $check->fetch();
            if ($row && $row['check_in'] !== null) {
                throw new RuntimeException("Ngày {$d} đã có giờ vào/ra thật, không ghi đè được");
            }
            $upsert->execute(['u' => $userId, 'd' => $d, 'status' => $status, 'hours' => $hours, 'note' => $note]);
        }
    }
}
