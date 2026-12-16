<?php

require_once __DIR__ . '/BaseModel.php';

/**
 * Nhân viên thử việc và kết quả xét sau thử việc.
 * Luồng: hết thời gian thử việc → HR xét (ĐẠT / KHÔNG ĐẠT) → nếu ĐẠT, tạo hợp đồng chính thức
 * (contract_documents.user_id = nhân viên) → ký → duyệt → chuyển trạng thái "Nhân viên chính thức".
 */
class ProbationModel extends BaseModel
{
    protected $table = 'probation_reviews';

    /**
     * Nhân viên đang thử việc (hoặc một nhân viên cụ thể) kèm hợp đồng hiện hành và kết quả xét gần nhất.
     * @return array<int, array>
     */
    public function employees(?int $userId = null): array
    {
        $sql = "SELECT u.id, u.employee_code, u.full_name, u.email, u.phone, u.department, u.position, u.branch_id,
                       u.date_of_birth, u.gender, u.national_id, u.national_id_issued_date, u.national_id_issued_place,
                       u.address, u.tax_code, u.bank_name, u.bank_account_number, u.bank_account_name,
                       b.code AS branch_code,
                       c.id AS contract_id, c.contract_type, c.start_date, c.probation_days,
                       c.working_hours_per_day, c.working_days_per_week, c.annual_leave_days,
                       c.base_salary, c.insurance_salary, c.dependents_count, c.allowance_items,
                       DATE_ADD(c.start_date, INTERVAL c.probation_days DAY) AS probation_end,
                       (c.probation_days > 0 AND DATE_ADD(c.start_date, INTERVAL c.probation_days DAY) <= CURDATE()) AS ended,
                       (SELECT r.decision FROM probation_reviews r WHERE r.user_id = u.id ORDER BY r.id DESC LIMIT 1) AS last_decision,
                       (SELECT r.reviewed_at FROM probation_reviews r WHERE r.user_id = u.id ORDER BY r.id DESC LIMIT 1) AS last_reviewed_at,
                       (SELECT r.note FROM probation_reviews r WHERE r.user_id = u.id ORDER BY r.id DESC LIMIT 1) AS last_note
                FROM users u
                LEFT JOIN contracts c ON c.user_id = u.id AND c.status = 'ACTIVE'
                LEFT JOIN branches b ON b.id = u.branch_id
                WHERE u.status = 'Thử việc'" . ($userId !== null ? ' AND u.id = :uid' : '') . '
                ORDER BY u.full_name';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($userId !== null ? ['uid' => $userId] : []);
        return $stmt->fetchAll();
    }

    public function review(int $userId, ?int $contractId, string $decision, ?string $note, int $reviewedBy): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO probation_reviews (user_id, contract_id, decision, note, reviewed_by) VALUES (:u, :c, :d, :n, :by)'
        );
        $stmt->execute(['u' => $userId, 'c' => $contractId, 'd' => $decision, 'n' => $note, 'by' => $reviewedBy]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Gợi ý điền sẵn hợp đồng chính thức từ dữ liệu nhân viên hiện có (khóa theo ContractSchema).
     * Bỏ trống: số hợp đồng, mã NV, trình độ, mô tả công việc, lương thử việc (HR nhập).
     */
    public static function prefill(array $r): array
    {
        $allowance = json_decode((string) $r['allowance_items'], true) ?: [];
        $start = $r['probation_end'] ? date('Y-m-d', strtotime($r['probation_end'] . ' +1 day')) : null;
        return [
            'full_name' => $r['full_name'],
            'date_of_birth' => $r['date_of_birth'],
            'gender' => $r['gender'],
            'national_id' => $r['national_id'],
            'national_id_issued_date' => $r['national_id_issued_date'],
            'national_id_issued_place' => $r['national_id_issued_place'],
            'address' => $r['address'],
            'phone' => $r['phone'],
            'email' => $r['email'],
            'tax_code' => $r['tax_code'],
            'dependents_count' => $r['dependents_count'],
            'bank_name' => $r['bank_name'],
            'bank_account_number' => $r['bank_account_number'],
            'bank_account_name' => $r['bank_account_name'],
            'contract_type' => $r['contract_type'],
            'start_date' => $start,
            'branch' => $r['branch_code'],
            'department' => $r['department'],
            'position' => $r['position'],
            'probation_days' => 0,
            'working_hours_per_day' => $r['working_hours_per_day'],
            'working_days_per_week' => $r['working_days_per_week'],
            'annual_leave_days' => $r['annual_leave_days'],
            'base_salary' => $r['base_salary'],
            'insurance_salary' => $r['insurance_salary'],
            'allowance_meal' => $allowance['meal'] ?? null,
            'allowance_transport' => $allowance['transport'] ?? null,
            'allowance_phone' => $allowance['phone'] ?? null,
            'allowance_other' => $allowance['other'] ?? null,
        ];
    }
}
