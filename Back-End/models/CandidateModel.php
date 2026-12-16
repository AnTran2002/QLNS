<?php

class CandidateModel extends BaseModel
{
    protected $table = 'candidates';

    private const SELECT = "SELECT c.*, d.status AS document_status, d.source AS document_source, d.contract_number AS document_contract_number,
                                   u.employee_code AS hired_employee_code, jp.title AS job_title
                            FROM candidates c
                            LEFT JOIN contract_documents d ON d.id = c.contract_document_id
                            LEFT JOIN users u ON u.id = d.user_id
                            LEFT JOIN job_postings jp ON jp.id = c.job_posting_id";

    public function all(): array
    {
        return $this->db->query(self::SELECT . ' ORDER BY c.updated_at DESC, c.id DESC')->fetchAll();
    }

    public function find(int $id, bool $forUpdate = false): ?array
    {
        $stmt = $this->db->prepare(self::SELECT . ' WHERE c.id = ?' . ($forUpdate ? ' FOR UPDATE' : ''));
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /** @return array{id:int,title:string,department:?string,description:?string,must_have:string,nice_to_have:?string}|null */
    public function jobPosting(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM job_postings WHERE id = ? AND is_active = 1');
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    /** Email chờ HR xử lý trong 30 ngày: chưa khớp vị trí, không có CV, hoặc lỗi đọc CV. */
    public function pendingInbound(): array
    {
        return $this->db->query("SELECT * FROM inbound_emails WHERE status IN ('UNMATCHED','NO_CV','ERROR') ORDER BY processed_at DESC, id DESC LIMIT 200")->fetchAll();
    }

    public function activeJobPostings(): array
    {
        return $this->db->query('SELECT * FROM job_postings WHERE is_active = 1 ORDER BY id')->fetchAll();
    }

    public function create(array $d): int
    {
        $d += [
            'phone' => null, 'position' => null, 'department' => null, 'branch' => null, 'email' => null,
            'job_posting_id' => null, 'cv_filename' => null, 'cv_path' => null, 'source' => 'MANUAL', 'email_message_id' => null,
            'screening_score' => null, 'screening_verdict' => null, 'screening_result' => null, 'screened_at' => null,
        ];
        $stmt = $this->db->prepare(
            'INSERT INTO candidates (full_name, email, phone, position, department, branch, job_posting_id,
                 cv_filename, cv_path, screening_score, screening_verdict, screening_result, screened_at, created_by, source, email_message_id)
             VALUES (:full_name, :email, :phone, :position, :department, :branch, :job_posting_id,
                 :cv_filename, :cv_path, :screening_score, :screening_verdict, :screening_result, :screened_at, :created_by, :source, :email_message_id)'
        );
        $stmt->execute(array_intersect_key($d, array_flip([
            'full_name', 'email', 'phone', 'position', 'department', 'branch', 'job_posting_id',
            'cv_filename', 'cv_path', 'screening_score', 'screening_verdict', 'screening_result', 'screened_at', 'created_by', 'source', 'email_message_id',
        ])));
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $d): void
    {
        $stmt = $this->db->prepare(
            'UPDATE candidates SET full_name = :full_name, email = :email, phone = :phone, position = :position,
                 department = :department, branch = :branch WHERE id = :id'
        );
        $stmt->execute($d + ['id' => $id]);
    }

    public function setStatus(int $id, string $status, ?string $note, ?int $documentId = null): void
    {
        $stmt = $this->db->prepare(
            "UPDATE candidates SET status = :status, status_note = :note, contract_document_id = COALESCE(:doc, contract_document_id), closed_at = IF(:status2 = 'REJECTED', NOW(), closed_at) WHERE id = :id"
        );
        $stmt->execute(['status' => $status, 'status2' => $status, 'note' => $note, 'doc' => $documentId, 'id' => $id]);
    }

    /** Ghi nhận đã gửi thư mời phỏng vấn. Chỉ ghi lần đầu (không đè khi gửi trùng). */
    public function markInvited(int $id, string $note): bool
    {
        $stmt = $this->db->prepare('UPDATE candidates SET invited_at = NOW(), invite_note = :note WHERE id = :id AND invited_at IS NULL');
        $stmt->execute(['note' => $note, 'id' => $id]);
        return $stmt->rowCount() === 1;
    }

    /** Chuyển trạng thái tự động khi hợp đồng nháp/scan/duyệt thay đổi. Chỉ đi tiếp từ các bước được phép. */
    public function advanceFromDocument(int $documentId, string $from, string $to): void
    {
        $stmt = $this->db->prepare('UPDATE candidates SET status = :to WHERE contract_document_id = :doc AND status = :from');
        $stmt->execute(['to' => $to, 'doc' => $documentId, 'from' => $from]);
    }
}
