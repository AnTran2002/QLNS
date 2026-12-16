<?php

require_once __DIR__ . '/CvTextExtractor.php';
require_once __DIR__ . '/CvScreener.php';
require_once __DIR__ . '/CvIntake.php';
require_once __DIR__ . '/PiiRedactor.php';
require_once __DIR__ . '/ContractSchema.php';
require_once __DIR__ . '/../models/BaseModel.php';
require_once __DIR__ . '/../models/CandidateModel.php';

/**
 * Xử lý email ứng tuyển đã đọc từ hộp thư:
 *  1. Bỏ qua nếu Message-ID đã xử lý (chống trùng).
 *  2. Lấy CV đính kèm đầu tiên (PDF/DOCX). Không có → NO_CV. CV được che thông tin nhạy cảm và lưu dạng DOCX đã che.
 *  3. Khớp tiêu đề với vị trí đang tuyển. Không khớp → UNMATCHED, giữ CV đã che để HR gán sau (xem assign()).
 *  4. Khớp → AI chấm trên bản đã che và tạo ứng viên nguồn EMAIL.
 * Email gốc và nội dung thư không được lưu.
 */
final class EmailIntake extends BaseModel
{
    public static function process(array $msg, ?callable $screener = null): string
    {
        $self = new self();
        $messageId = (string) $msg['message_id'];
        if ($self->logged($messageId)) {
            return 'DUPLICATE';
        }
        $jobs = (new CandidateModel())->activeJobPostings();
        $job = self::matchJob($jobs, (string) $msg['subject']);
        $jobId = $job ? (int) $job['id'] : null;

        $attachment = $msg['attachments'][0] ?? null;
        if (!$attachment) {
            $self->log($msg, 'NO_CV', $jobId, null, 'Email không có CV PDF/DOCX đính kèm', null, null);
            return 'NO_CV';
        }
        $tmp = tempnam(sys_get_temp_dir(), 'cv');
        file_put_contents($tmp, $attachment['content']);
        try {
            $intake = CvIntake::prepare($tmp, $attachment['ext']);
        } catch (RuntimeException $e) {
            $self->log($msg, 'ERROR', $jobId, null, mb_substr($e->getMessage(), 0, 500), null, null);
            return 'ERROR';
        } finally {
            @unlink($tmp);
        }
        $cvName = mb_substr(preg_replace('/[^\p{L}\p{N}._ -]+/u', '_', (string) $attachment['name']), 0, 200);

        if (!$job) {
            $self->log($msg, 'UNMATCHED', null, null, 'Tiêu đề không khớp vị trí đang tuyển nào. CV đã che, chờ HR gán vị trí.', $intake['stored_path'], $cvName);
            return 'UNMATCHED';
        }
        $candidateId = self::createCandidate($msg, $job, $intake, $cvName, $screener);
        $self->log($msg, 'MATCHED', $jobId, $candidateId, null, null, null);
        return 'MATCHED';
    }

    /**
     * HR gán vị trí cho email chưa khớp: tạo ứng viên từ CV đã che đang chờ.
     * @return int id ứng viên mới
     * @throws RuntimeException
     */
    public static function assign(int $inboundId, int $jobId): int
    {
        $self = new self();
        $stmt = $self->db->prepare('SELECT * FROM inbound_emails WHERE id = ? FOR UPDATE');
        $stmt->execute([$inboundId]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new RuntimeException('Không tìm thấy email');
        }
        if ($row['status'] !== 'UNMATCHED' || !$row['cv_path']) {
            throw new RuntimeException('Email này không ở trạng thái chờ gán vị trí');
        }
        $job = (new CandidateModel())->jobPosting($jobId);
        if (!$job) {
            throw new RuntimeException('Vị trí không tồn tại hoặc đã đóng');
        }
        $intake = [
            'stored_path' => $row['cv_path'],
            'redacted' => CvTextExtractor::extract(CvStorage::dir() . basename($row['cv_path']), 'docx'),
            'phone' => null,
            'email' => $row['from_email'] ?: null,
        ];
        $msg = [
            'message_id' => $row['message_id'],
            'from_email' => (string) $row['from_email'],
            'from_name' => '',
            'subject' => (string) $row['subject'],
            'received_at' => $row['received_at'],
        ];
        $candidateId = self::createCandidate($msg, $job, $intake, (string) $row['cv_filename'], null);
        $self->db->prepare("UPDATE inbound_emails SET status = 'MATCHED', job_posting_id = ?, candidate_id = ?, cv_path = NULL, cv_filename = NULL, error = NULL WHERE id = ?")
            ->execute([$jobId, $candidateId, $inboundId]);
        return $candidateId;
    }

    /** @param array $intake kết quả của CvIntake::prepare */
    private static function createCandidate(array $msg, array $job, array $intake, string $cvName, ?callable $screener): int
    {
        $jd = (new CandidateModel())->jobPosting((int) $job['id']);
        $jd['must_have'] = json_decode((string) $jd['must_have'], true) ?: [];
        $jd['nice_to_have'] = json_decode((string) ($jd['nice_to_have'] ?? '[]'), true) ?: [];

        $screening = ['screening_score' => null, 'screening_verdict' => null, 'screening_result' => null, 'screened_at' => null];
        try {
            // AI chỉ nhận bản đã che.
            $result = $screener ? $screener($jd, $intake['redacted']) : CvScreener::screen($jd, $intake['redacted']);
            $screening = [
                'screening_score' => $result['score'],
                'screening_verdict' => $result['verdict'],
                'screening_result' => json_encode($result, JSON_UNESCAPED_UNICODE),
                'screened_at' => date('Y-m-d H:i:s'),
            ];
        } catch (RuntimeException $e) {
            // Vẫn tạo ứng viên để HR chấm tay.
        }

        $email = $msg['from_email'] !== '' ? $msg['from_email'] : ($intake['email'] ?? null);
        $name = trim((string) ($msg['from_name'] ?? '')) ?: 'Ứng viên (chưa rõ tên)';
        return (new CandidateModel())->create($screening + [
            'full_name' => mb_substr($name, 0, 120),
            'email' => $email ? mb_substr($email, 0, 150) : null,
            'phone' => $intake['phone'] ?? null,
            'position' => $job['title'],
            'department' => $job['department'] ?? null,
            'branch' => null,
            'job_posting_id' => (int) $job['id'],
            'cv_filename' => $cvName,
            'cv_path' => $intake['stored_path'],
            'created_by' => null,
            'source' => 'EMAIL',
            'email_message_id' => $msg['message_id'],
        ]);
    }

    /** Khớp tiêu đề với tên vị trí (bỏ dấu, không phân biệt hoa thường). Chọn tên dài nhất khớp được. */
    public static function matchJob(array $jobs, string $subject): ?array
    {
        $s = self::norm($subject);
        $best = null;
        $bestLen = 0;
        foreach ($jobs as $job) {
            $t = self::norm((string) $job['title']);
            if ($t !== '' && str_contains($s, $t) && strlen($t) > $bestLen) {
                $best = $job;
                $bestLen = strlen($t);
            }
        }
        return $best;
    }

    private static function norm(string $s): string
    {
        return trim(preg_replace('/\s+/', ' ', strtolower(ContractSchema::stripDiacritics($s))));
    }

    private function logged(string $messageId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM inbound_emails WHERE message_id = ?');
        $stmt->execute([$messageId]);
        return (bool) $stmt->fetchColumn();
    }

    private function log(array $msg, string $status, ?int $jobId, ?int $candidateId, ?string $error, ?string $cvPath, ?string $cvName): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO inbound_emails (message_id, from_email, subject, received_at, status, job_posting_id, candidate_id, error, cv_path, cv_filename)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE status = VALUES(status)'
        );
        $stmt->execute([
            mb_substr((string) $msg['message_id'], 0, 255),
            mb_substr((string) $msg['from_email'], 0, 150),
            mb_substr((string) $msg['subject'], 0, 300),
            $msg['received_at'] ?? date('Y-m-d H:i:s'),
            $status,
            $jobId,
            $candidateId,
            $error,
            $cvPath,
            $cvName,
        ]);
    }
}
