<?php

/**
 * Vòng đời hợp đồng: trạng thái, chấm dứt, cảnh báo hết hạn và phụ lục thay đổi ngoài lương
 * (migration 019: contracts.status, contract_addenda).
 */
class ContractAddendumModel extends BaseModel
{
    /** Trạng thái hiện tại của hợp đồng kèm các trường có thể thay đổi bằng phụ lục. */
    public function contractState(int $contractId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT c.id, c.user_id, c.status, c.job_title, c.branch_id, c.working_hours_per_day,
                    c.working_days_per_week, c.annual_leave_days, u.department
             FROM contracts c
             JOIN users u ON u.id = c.user_id
             WHERE c.id = :id LIMIT 1"
        );
        $stmt->execute(['id' => $contractId]);
        return $stmt->fetch() ?: null;
    }

    public function branchExists(int $branchId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM branches WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $branchId]);
        return (bool) $stmt->fetch();
    }

    public function listAddenda(int $contractId): array
    {
        $stmt = $this->db->prepare(
            "SELECT a.id, a.field, a.old_value, a.new_value, a.effective_date, a.reason, a.created_at,
                    u.full_name AS created_by_name
             FROM contract_addenda a
             LEFT JOIN users u ON u.id = a.created_by
             WHERE a.contract_id = :contract_id
             ORDER BY a.created_at DESC, a.id DESC"
        );
        $stmt->execute(['contract_id' => $contractId]);
        return $stmt->fetchAll();
    }

    /**
     * Hợp đồng xác định thời hạn đang hiệu lực mà đã/sắp hết hạn trước $limitDate.
     * state: EXPIRED (đã hết hạn) hoặc EXPIRING (còn trong thời hạn cảnh báo).
     */
    public function expiringContracts(string $today, string $limitDate): array
    {
        $stmt = $this->db->prepare(
            "SELECT c.id AS contract_id, c.contract_number, c.end_date, u.id AS user_id, u.full_name, u.employee_code,
                    DATEDIFF(c.end_date, :today) AS days_left
             FROM contracts c
             JOIN users u ON u.id = c.user_id
             WHERE c.status = 'ACTIVE' AND c.contract_type = 'FIXED_TERM'
               AND c.end_date IS NOT NULL AND c.end_date <= :limit
             ORDER BY c.end_date"
        );
        $stmt->execute(['today' => $today, 'limit' => $limitDate]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['state'] = (int) $row['days_left'] < 0 ? 'EXPIRED' : 'EXPIRING';
        }
        return $rows;
    }

    /** Ghi phụ lục và cập nhật giá trị mới (trong transaction do controller mở). */
    public function applyAddendum(array $state, string $field, $value, string $effectiveDate, string $reason, int $actor): int
    {
        if ($field === 'department') {
            $this->db->prepare('UPDATE users SET department = :value WHERE id = :id')
                ->execute(['value' => $value, 'id' => $state['user_id']]);
            $old = $state['department'];
        } else {
            $this->db->prepare("UPDATE contracts SET {$field} = :value WHERE id = :id")
                ->execute(['value' => $value, 'id' => $state['id']]);
            $old = $state[$field];
        }

        $stmt = $this->db->prepare(
            "INSERT INTO contract_addenda (contract_id, field, old_value, new_value, effective_date, reason, created_by)
             VALUES (:contract_id, :field, :old_value, :new_value, :effective_date, :reason, :created_by)"
        );
        $stmt->execute([
            'contract_id' => $state['id'],
            'field' => $field,
            'old_value' => $old === null ? null : (string) $old,
            'new_value' => (string) $value,
            'effective_date' => $effectiveDate,
            'reason' => $reason,
            'created_by' => $actor,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /** Hợp đồng đầy đủ để gia hạn (sao chép điều khoản lương, công việc, phụ cấp). */
    public function contractRow(int $contractId): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM contracts WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $contractId]);
        return $stmt->fetch() ?: null;
    }

    public function contractNumberExists(string $number): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM contracts WHERE contract_number = :number LIMIT 1');
        $stmt->execute(['number' => $number]);
        return (bool) $stmt->fetch();
    }

    /** Số hợp đồng xác định thời hạn đã ký của nhân viên (kể cả hợp đồng hiện tại). */
    public function countFixedTerm(int $userId): int
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM contracts WHERE user_id = :user AND contract_type = 'FIXED_TERM'");
        $stmt->execute(['user' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Tạo hợp đồng mới từ hợp đồng cũ và đánh dấu hợp đồng cũ là ENDED; ghi phụ lục nêu lý do gia hạn.
     * Chạy trong transaction do controller mở.
     */
    public function renew(int $oldId, string $type, string $start, ?string $end, string $number, string $signed, string $reason, int $actor): int
    {
        $this->db->prepare(
            "INSERT INTO contracts (user_id, contract_number, contract_type, start_date, end_date, probation_days, probation_salary_rate,
                job_title, branch_id, working_hours_per_day, working_days_per_week, annual_leave_days, base_salary, insurance_salary,
                dependents_count, allowance, allowance_items, payment_method, pay_day, commitments, signed_date, document_id, status)
             SELECT user_id, :number, :type, :start, :end, 0, 1.000,
                job_title, branch_id, working_hours_per_day, working_days_per_week, annual_leave_days, base_salary, insurance_salary,
                dependents_count, allowance, allowance_items, payment_method, pay_day, commitments, :signed, NULL, 'ACTIVE'
             FROM contracts WHERE id = :id"
        )->execute(['number' => $number, 'type' => $type, 'start' => $start, 'end' => $end, 'signed' => $signed, 'id' => $oldId]);
        $newId = (int) $this->db->lastInsertId();

        $this->db->prepare("UPDATE contracts SET status = 'ENDED' WHERE id = :id")->execute(['id' => $oldId]);

        $old = $this->contractRow($oldId);
        $this->db->prepare(
            "INSERT INTO contract_addenda (contract_id, field, old_value, new_value, effective_date, reason, created_by)
             VALUES (:contract_id, 'renewal', :old, :new, :effective, :reason, :actor)"
        )->execute([
            'contract_id' => $newId,
            'old' => (string) ($old['end_date'] ?? 'không xác định thời hạn'),
            'new' => $type === 'INDEFINITE' ? 'không xác định thời hạn' : (string) $end,
            'effective' => $start,
            'reason' => $reason,
            'actor' => $actor,
        ]);
        return $newId;
    }

    /** Chấm dứt hợp đồng và chuyển hồ sơ nhân viên sang "Đã thôi việc" (trong transaction do controller mở). */
    /** Chấm dứt hợp đồng kèm biên bản đã ký: tên file, đường dẫn và xác nhận chữ ký của hai bên (migration 029). */
    public function terminate(int $contractId, int $userId, string $date, string $reason, int $actor, array $minutes): void
    {
        $this->db->prepare(
            "UPDATE contracts
             SET status = 'TERMINATED', termination_date = :date, termination_reason = :reason, terminated_by = :actor,
                 termination_minutes_filename = :mname, termination_minutes_path = :mpath,
                 termination_signed_by_company = :scomp, termination_signed_by_employee = :semp
             WHERE id = :id"
        )->execute([
            'date' => $date,
            'reason' => $reason,
            'actor' => $actor,
            'mname' => $minutes['filename'],
            'mpath' => $minutes['path'],
            'scomp' => $minutes['company_signed'] ? 1 : 0,
            'semp' => $minutes['employee_signed'] ? 1 : 0,
            'id' => $contractId,
        ]);

        $this->db->prepare("UPDATE users SET status = 'Đã thôi việc' WHERE id = :id")
            ->execute(['id' => $userId]);
    }
}
