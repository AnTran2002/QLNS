<?php

/**
 * Thưởng, tạm ứng, khấu trừ khác của từng kỳ (bảng payroll_extras, migration 018)
 * và khoản sửa sai cho kỳ đã chi trả (bảng payroll_adjustments, migration 016).
 */
class PayrollExtraModel extends BaseModel
{
    public function listByPeriod(int $periodId): array
    {
        $stmt = $this->db->prepare(
            "SELECT e.id, e.period_id, e.user_id, e.kind, e.amount, e.reason, e.created_at,
                    u.employee_code, u.full_name
             FROM payroll_extras e
             JOIN users u ON u.id = e.user_id
             WHERE e.period_id = :period_id
             ORDER BY u.employee_code, e.id"
        );
        $stmt->execute(['period_id' => $periodId]);
        return $stmt->fetchAll();
    }

    public function create(int $periodId, int $userId, string $kind, float $amount, string $reason, int $createdBy): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO payroll_extras (period_id, user_id, kind, amount, reason, created_by)
             VALUES (:period_id, :user_id, :kind, :amount, :reason, :created_by)"
        );
        $stmt->execute([
            'period_id' => $periodId,
            'user_id' => $userId,
            'kind' => $kind,
            'amount' => $amount,
            'reason' => $reason,
            'created_by' => $createdBy,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /** Dòng thưởng/tạm ứng kèm trạng thái kỳ, để kiểm tra trước khi xoá. */
    public function findWithPeriodStatus(int $id): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT e.id, e.period_id, p.status AS period_status
             FROM payroll_extras e
             JOIN payroll_periods p ON p.id = e.period_id
             WHERE e.id = :id LIMIT 1"
        );
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public function delete(int $id): void
    {
        $stmt = $this->db->prepare('DELETE FROM payroll_extras WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    public function createPriorAdjustment(int $sourcePeriodId, int $targetPeriodId, int $userId, float $grossAmount, string $reason, int $createdBy): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO payroll_adjustments (user_id, source_period_id, target_period_id, gross_amount, reason, created_by)
             VALUES (:user_id, :source_period_id, :target_period_id, :gross_amount, :reason, :created_by)"
        );
        $stmt->execute([
            'user_id' => $userId,
            'source_period_id' => $sourcePeriodId,
            'target_period_id' => $targetPeriodId,
            'gross_amount' => $grossAmount,
            'reason' => $reason,
            'created_by' => $createdBy,
        ]);
        return (int) $this->db->lastInsertId();
    }
}
