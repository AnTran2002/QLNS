<?php

class ContractDocumentModel extends BaseModel
{
    protected $table = 'contract_documents';

    private const SELECT = "SELECT d.*, up.full_name AS uploader_name, rv.full_name AS reviewer_name,
                                   u.employee_code AS hired_employee_code
                            FROM contract_documents d
                            LEFT JOIN users up ON up.id = d.uploaded_by
                            LEFT JOIN users rv ON rv.id = d.reviewed_by
                            LEFT JOIN users u ON u.id = d.user_id";

    /** Hồ sơ của nhân viên hiện hữu (chuyển chính thức) có user_id; hồ sơ tuyển mới để NULL. */
    public function create(array $d): int
    {
        $d += ['user_id' => null];
        $stmt = $this->db->prepare(
            "INSERT INTO contract_documents
                (contract_number, source, original_filename, stored_path, file_hash,
                 scan_filename, scan_path, extracted_data, validation, uploaded_by, user_id)
             VALUES (:contract_number, :source, :original_filename, :stored_path, :file_hash,
                 :scan_filename, :scan_path, :extracted_data, :validation, :uploaded_by, :user_id)"
        );
        $stmt->execute($d);
        return (int) $this->db->lastInsertId();
    }

    /** Đã có hồ sơ chờ duyệt cho nhân viên này (tránh tạo trùng hợp đồng chính thức). */
    public function hasPendingForUser(int $userId): bool
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM contract_documents WHERE user_id = ? AND status = 'PENDING_REVIEW'");
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function all(?string $status = null): array
    {
        $sql = self::SELECT . ($status ? ' WHERE d.status = :status' : '') . ' ORDER BY d.created_at DESC, d.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($status ? ['status' => $status] : []);
        return $stmt->fetchAll();
    }

    public function find(int $id, bool $forUpdate = false): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE d.id = ?' . ($forUpdate ? ' FOR UPDATE' : ''));
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function findActiveByHash(string $hash): ?array
    {
        $stmt = $this->db->prepare("SELECT id FROM contract_documents WHERE file_hash = ? AND status <> 'REJECTED' LIMIT 1");
        $stmt->execute([$hash]);
        return $stmt->fetch() ?: null;
    }

    /** Cập nhật nội dung hồ sơ nháp GENERATED (file .docx mới, dữ liệu mới). */
    public function updateDraft(int $id, array $d): void
    {
        $stmt = $this->db->prepare(
            "UPDATE contract_documents
             SET contract_number = :contract_number, original_filename = :original_filename, stored_path = :stored_path,
                 file_hash = :file_hash, extracted_data = :extracted_data, validation = :validation
             WHERE id = :id"
        );
        $stmt->execute($d + ['id' => $id]);
    }

    public function attachScan(int $id, string $filename, string $path): void
    {
        $this->db->prepare('UPDATE contract_documents SET scan_filename = ?, scan_path = ? WHERE id = ?')->execute([$filename, $path, $id]);
    }

    public function updateValidation(int $id, string $json): void
    {
        $this->db->prepare('UPDATE contract_documents SET validation = ? WHERE id = ?')->execute([$json, $id]);
    }

    public function review(int $id, string $status, int $reviewer, ?string $note, ?int $userId = null): void
    {
        $this->db->prepare(
            "UPDATE contract_documents SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ?, user_id = COALESCE(?, user_id)
             WHERE id = ?"
        )->execute([$status, $reviewer, $note, $userId, $id]);
    }
}
