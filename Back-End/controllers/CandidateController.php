<?php

require_once __DIR__ . '/../models/CandidateModel.php';
require_once __DIR__ . '/../services/CandidateStatus.php';
require_once __DIR__ . '/../services/CvStorage.php';
require_once __DIR__ . '/../services/CvScreener.php';
require_once __DIR__ . '/../services/CvIntake.php';
require_once __DIR__ . '/../services/MailInbox.php';
require_once __DIR__ . '/../services/EmailIntake.php';
require_once __DIR__ . '/../services/CandidateMailer.php';

/**
 * Ứng viên (HR): theo dõi từ lúc phỏng vấn đến khi có tài khoản nhân viên.
 * Bước đi tới trạng thái hợp đồng (tạo nháp, ký, duyệt) do ContractDocumentController cập nhật tự động.
 */
class CandidateController
{
    /** GET candidates */
    public function index()
    {
        if (!require_method('GET') || !require_permission('HR')) {
            return;
        }
        $rows = array_map(fn ($r) => $this->format($r), (new CandidateModel())->all());
        json_response(200, $rows, 'Lấy danh sách ứng viên thành công');
    }

    /** POST candidates (JSON: full_name, email?, phone?, position?, department?, branch?) */
    public function create()
    {
        if (!require_method('POST') || !require_permission('HR')) {
            return;
        }
        $in = read_json_body() ?? [];
        [$data, $error] = $this->validInput($in);
        if ($error) {
            return json_response(422, null, $error);
        }
        $model = new CandidateModel();
        $id = $model->create($data + ['created_by' => (int) $_SESSION['user_id']]);
        json_response(201, $this->format($model->find($id)), 'Đã thêm ứng viên');
    }

    /** POST candidates/update (JSON: id, full_name, email?, phone?, position?, department?, branch?) — chỉ khi chưa có hợp đồng nháp. */
    public function update()
    {
        if (!require_method('POST') || !require_permission('HR')) {
            return;
        }
        $in = read_json_body() ?? [];
        $model = new CandidateModel();
        $candidate = $model->find((int) ($in['id'] ?? 0));
        if (!$candidate) {
            return json_response(404, null, 'Không tìm thấy ứng viên');
        }
        if ($candidate['contract_document_id']) {
            return json_response(409, null, 'Ứng viên đã có hợp đồng nháp — không sửa thông tin nữa');
        }
        [$data, $error] = $this->validInput($in);
        if ($error) {
            return json_response(422, null, $error);
        }
        $model->update((int) $candidate['id'], $data);
        json_response(200, $this->format($model->find((int) $candidate['id'])), 'Đã cập nhật ứng viên');
    }

    /** GET inbound-emails: email ứng tuyển đang chờ HR xử lý (chưa khớp vị trí, không có CV, lỗi CV). */
    public function inboundList()
    {
        if (!require_method('GET') || !require_permission('HR')) {
            return;
        }
        $rows = (new CandidateModel())->pendingInbound();
        json_response(200, array_map(fn ($r) => [
            'id' => (int) $r['id'],
            'from_email' => $r['from_email'],
            'subject' => $r['subject'],
            'received_at' => $r['received_at'],
            'status' => $r['status'],
            'error' => $r['error'],
            'has_cv' => $r['cv_path'] !== null,
            'cv_filename' => $r['cv_filename'],
        ], $rows), 'Lấy danh sách email chờ xử lý thành công');
    }

    /** POST inbound-emails/assign (JSON: id, job_posting_id) — HR gán vị trí cho email chưa khớp. */
    public function inboundAssign()
    {
        if (!require_method('POST') || !require_permission('HR')) {
            return;
        }
        $in = read_json_body() ?? [];
        try {
            $candidateId = EmailIntake::assign((int) ($in['id'] ?? 0), (int) ($in['job_posting_id'] ?? 0));
        } catch (RuntimeException $e) {
            return json_response(422, null, $e->getMessage());
        }
        json_response(201, $this->format((new CandidateModel())->find($candidateId)), 'Đã gán vị trí và tạo ứng viên từ email');
    }

    /** GET job-postings: JD đang tuyển. */
    public function jobPostings()
    {
        if (!require_method('GET') || !require_permission('HR')) {
            return;
        }
        $rows = (new CandidateModel())->activeJobPostings();
        json_response(200, array_map(fn ($r) => [
            'id' => (int) $r['id'],
            'title' => $r['title'],
            'department' => $r['department'],
            'description' => $r['description'],
            'must_have' => json_decode((string) $r['must_have'], true) ?: [],
            'nice_to_have' => json_decode((string) ($r['nice_to_have'] ?? '[]'), true) ?: [],
        ], $rows), 'Lấy danh sách vị trí đang tuyển thành công');
    }

    /**
     * POST candidates/cv (multipart: job_posting_id, full_name, email?, phone?, cv).
     * Lưu CV, đọc chữ, AI chấm theo JD rồi tạo ứng viên. Nếu AI lỗi, ứng viên vẫn được tạo để chấm tay.
     */
    public function cv()
    {
        if (!require_method('POST') || !require_permission('HR')) {
            return;
        }
        $model = new CandidateModel();
        $jd = $model->jobPosting((int) ($_POST['job_posting_id'] ?? 0));
        if (!$jd) {
            return json_response(422, null, 'Vui lòng chọn vị trí tuyển dụng đang mở');
        }
        [$data, $error] = $this->validInput($_POST);
        if ($error) {
            return json_response(422, null, $error);
        }
        $file = $_FILES['cv'];
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, MailInbox::ALLOWED_EXT, true)) {
            return json_response(422, null, 'CV phải là PDF hoặc DOCX');
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return json_response(422, null, 'Tải lên CV không thành công');
        }
        if ($file['size'] > CvTextExtractor::MAX_BYTES) {
            return json_response(422, null, 'CV vượt quá 5MB');
        }
        // File gốc không được lưu: chỉ bản đã che thông tin nhạy cảm được lưu và gửi cho AI.
        try {
            $intake = CvIntake::prepare($file['tmp_name'], $ext);
        } catch (RuntimeException $e) {
            return json_response(422, null, $e->getMessage());
        }
        $cvName = mb_substr(preg_replace('/[^\p{L}\p{N}._ -]+/u', '_', basename((string) $file['name'])), 0, 200);
        $cvPath = $intake['stored_path'];
        $text = $intake['redacted'];

        $screening = ['screening_score' => null, 'screening_verdict' => null, 'screening_result' => null, 'screened_at' => null];
        $warning = null;
        try {
            $result = CvScreener::screen($jd, $text);
            $screening = [
                'screening_score' => $result['score'],
                'screening_verdict' => $result['verdict'],
                'screening_result' => json_encode($result, JSON_UNESCAPED_UNICODE),
                'screened_at' => date('Y-m-d H:i:s'),
            ];
        } catch (RuntimeException $e) {
            $warning = 'Chưa chấm được bằng AI: ' . $e->getMessage() . '. Hãy đọc CV và chấm thủ công.';
        }

        $data['phone'] = $data['phone'] ?? ($intake['phone'] ?? null);
        $data['email'] = $data['email'] ?? ($intake['email'] ?? null);
        $id = $model->create($data + $screening + [
            'job_posting_id' => (int) $jd['id'],
            'cv_filename' => $cvName,
            'cv_path' => $cvPath,
            'created_by' => (int) $_SESSION['user_id'],
        ]);
        json_response(201, $this->format($model->find($id)), $warning ?? 'Đã nhận CV và chấm bằng AI — HR xem kết quả rồi quyết định');
    }

    /** POST candidates/status (JSON: id, status, note?) — chỉ các bước nhân sự được chuyển tay. */
    public function setStatus()
    {
        if (!require_method('POST') || !require_permission('HR')) {
            return;
        }
        $in = read_json_body() ?? [];
        $model = new CandidateModel();
        $candidate = $model->find((int) ($in['id'] ?? 0));
        if (!$candidate) {
            return json_response(404, null, 'Không tìm thấy ứng viên');
        }
        $to = (string) ($in['status'] ?? '');
        if (!CandidateStatus::canSetManually($candidate['status'], $to)) {
            return json_response(409, null, 'Không thể chuyển từ "' . (CandidateStatus::LABELS[$candidate['status']] ?? $candidate['status']) . '" sang "' . (CandidateStatus::LABELS[$to] ?? $to) . '"');
        }
        if (in_array($to, ['PASSED', 'REJECTED'], true) && $candidate['invited_at'] === null) {
            return json_response(409, null, 'Cần gửi thư mời phỏng vấn trước khi đánh giá kết quả');
        }
        // Đạt/không tiếp nhận: gửi thư cho ứng viên trước. Nếu gửi lỗi thì giữ nguyên trạng thái.
        if (in_array($to, ['PASSED', 'REJECTED'], true)) {
            if (empty($candidate['email'])) {
                return json_response(422, null, 'Ứng viên chưa có email, không thể gửi thư thông báo');
            }
            try {
                if ($to === 'PASSED') {
                    $nextStep = mb_substr(trim((string) ($in['next_step'] ?? '')), 0, 1000);
                    CandidateMailer::sendPassNotice($candidate, $nextStep !== '' ? $nextStep : null);
                } else {
                    CandidateMailer::sendRejectNotice($candidate);
                }
            } catch (RuntimeException $e) {
                return json_response(502, null, $e->getMessage());
            }
        }
        // Thư trúng tuyển: gửi trước khi chuyển trạng thái, giống thư đạt/không tiếp nhận.
        if ($to === 'OFFER_SENT') {
            if (empty($candidate['email'])) {
                return json_response(422, null, 'Ứng viên chưa có email, không thể gửi thư trúng tuyển');
            }
            $signing = mb_substr(trim((string) ($in['signing'] ?? '')), 0, 400);
            if ($signing === '') {
                return json_response(422, null, 'Vui lòng nhập thời gian và địa điểm ký hợp đồng thử việc');
            }
            $offerNote = mb_substr(trim((string) ($in['offer_note'] ?? '')), 0, 1000);
            try {
                CandidateMailer::sendOfferNotice($candidate, $signing, $offerNote !== '' ? $offerNote : null);
            } catch (RuntimeException $e) {
                return json_response(502, null, $e->getMessage());
            }
        }
        $note = mb_substr(trim((string) ($in['note'] ?? '')), 0, 500) ?: null;
        $model->setStatus((int) $candidate['id'], $to, $note);
        json_response(200, $this->format($model->find((int) $candidate['id'])), 'Đã cập nhật trạng thái ứng viên');
    }

    /** POST candidates/invite (JSON: id, interview_time, location). Gửi thư mời phỏng vấn tới email ứng viên. */
    public function invite()
    {
        if (!require_method('POST') || !require_permission('HR')) {
            return;
        }
        $in = read_json_body() ?? [];
        $model = new CandidateModel();
        $candidate = $model->find((int) ($in['id'] ?? 0));
        if (!$candidate) {
            return json_response(404, null, 'Không tìm thấy ứng viên');
        }
        if ($candidate['status'] !== 'INTERVIEWING') {
            return json_response(409, null, 'Chỉ gửi thư mời cho ứng viên đang phỏng vấn');
        }
        if ($candidate['invited_at'] !== null) {
            return json_response(409, null, 'Đã gửi thư mời phỏng vấn cho ứng viên này');
        }
        if (empty($candidate['email'])) {
            return json_response(422, null, 'Ứng viên chưa có email, không thể gửi thư mời');
        }
        $time = mb_substr(trim((string) ($in['interview_time'] ?? '')), 0, 200);
        $location = mb_substr(trim((string) ($in['location'] ?? '')), 0, 200);
        if ($time === '' || $location === '') {
            return json_response(422, null, 'Vui lòng nhập thời gian và địa điểm phỏng vấn');
        }
        try {
            CandidateMailer::sendInterviewInvite($candidate, $time, $location);
        } catch (RuntimeException $e) {
            return json_response(502, null, $e->getMessage());
        }
        $model->markInvited((int) $candidate['id'], 'Thời gian: ' . $time . ' · Địa điểm: ' . $location);
        json_response(200, $this->format($model->find((int) $candidate['id'])), 'Đã gửi thư mời phỏng vấn');
    }

    /** @return array{0: array, 1: ?string} */
    private function validInput(array $in): array
    {
        $name = trim((string) ($in['full_name'] ?? ''));
        if (mb_strlen($name) < 2) {
            return [[], 'Vui lòng nhập họ và tên ứng viên'];
        }
        $email = trim((string) ($in['email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [[], 'Email ứng viên không hợp lệ'];
        }
        $str = fn ($k, $max) => mb_substr(trim((string) ($in[$k] ?? '')), 0, $max) ?: null;
        return [[
            'full_name' => mb_substr($name, 0, 120),
            'email' => $email !== '' ? mb_substr($email, 0, 150) : null,
            'phone' => $str('phone', 20),
            'position' => $str('position', 150),
            'department' => $str('department', 100),
            'branch' => $str('branch', 50),
        ], null];
    }

    private function format(array $c): array
    {
        return [
            'id' => (int) $c['id'],
            'full_name' => $c['full_name'],
            'email' => $c['email'],
            'phone' => $c['phone'],
            'position' => $c['position'],
            'department' => $c['department'],
            'branch' => $c['branch'],
            'status' => $c['status'],
            'status_note' => $c['status_note'],
            'invited_at' => $c['invited_at'],
            'invite_note' => $c['invite_note'],
            'source' => $c['source'],
            'job_posting_id' => $c['job_posting_id'] !== null ? (int) $c['job_posting_id'] : null,
            'job_title' => $c['job_title'] ?? null,
            'has_cv' => $c['cv_path'] !== null,
            'cv_filename' => $c['cv_filename'],
            'screening' => $c['screening_score'] !== null ? [
                'score' => (int) $c['screening_score'],
                'verdict' => $c['screening_verdict'],
                'screened_at' => $c['screened_at'],
                'detail' => json_decode((string) $c['screening_result'], true),
            ] : null,
            'contract_document_id' => $c['contract_document_id'] !== null ? (int) $c['contract_document_id'] : null,
            'document_status' => $c['document_status'],
            'hired_employee_code' => $c['hired_employee_code'],
            'created_at' => $c['created_at'],
            'updated_at' => $c['updated_at'],
        ];
    }
}
