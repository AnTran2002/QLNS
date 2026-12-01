<?php

/** Nhật ký chỉnh sửa hồ sơ nhân viên (migration 013). */
class UserProfileChangeModel extends BaseModel
{
    protected $table = 'user_profile_changes';

    /** Các trường hồ sơ được ghi nhật ký. Mã NV, họ tên, email không được sửa nên không có ở đây. */
    public const TRACKED_FIELDS = ['department', 'position', 'status', 'joined_at'];

    /** @param array<int, array{field: string, old_value: string, new_value: string}> $changes */
    public function recordChanges(int $userId, int $changedBy, array $changes, string $reason): void
    {
        $stmt = $this->db->prepare(
            "INSERT INTO {$this->table} (user_id, changed_by, field, old_value, new_value, reason)
             VALUES (:user_id, :changed_by, :field, :old_value, :new_value, :reason)"
        );
        foreach ($changes as $change) {
            $stmt->execute([
                'user_id'    => $userId,
                'changed_by' => $changedBy,
                'field'      => $change['field'],
                'old_value'  => $change['old_value'] === '' ? null : $change['old_value'],
                'new_value'  => $change['new_value'] === '' ? null : $change['new_value'],
                'reason'     => $reason,
            ]);
        }
    }

    /** Lịch sử của một nhân viên, mới nhất trước, kèm người thực hiện. */
    public function forUser(int $userId): array
    {
        $stmt = $this->db->prepare(
            "SELECT c.id, c.field, c.old_value, c.new_value, c.reason, c.changed_at, c.changed_by,
                    u.full_name AS changed_by_name, u.employee_code AS changed_by_code
             FROM {$this->table} c
             LEFT JOIN users u ON u.id = c.changed_by
             WHERE c.user_id = :user_id
             ORDER BY c.changed_at DESC, c.id DESC"
        );
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
