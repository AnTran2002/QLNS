<?php

require_once __DIR__ . '/../services/LeavePolicy.php';
require_once __DIR__ . '/../services/WorkLocationPolicy.php';
require_once __DIR__ . '/../models/WorkLocationRequestModel.php';
require_once __DIR__ . '/../models/UserModel.php';

/** Phiếu làm việc từ xa (tối đa 4 ngày/tháng) và công tác. HR duyệt. */
class WorkLocationController
{
    /** GET: phiếu của chính mình. POST: tạo phiếu (chờ HR duyệt). */
    public function employee()
    {
        if (!require_method('GET', 'POST') || !require_auth()) {
            return;
        }
        $userId = (int) $_SESSION['user_id'];
        $model = new WorkLocationRequestModel();
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            return json_response(200, $model->listForUser($userId), 'Lấy danh sách phiếu thành công');
        }
        $input = read_json_body() ?? [];
        $type = (string) ($input['type'] ?? '');
        $start = (string) ($input['start_date'] ?? '');
        $end = (string) ($input['end_date'] ?? '');
        $purpose = trim((string) ($input['purpose'] ?? ''));
        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        [$error, $values] = WorkLocationPolicy::validate($type, $start, $end, $purpose, $today);
        if ($error !== null) {
            return json_response(422, null, $error);
        }
        if ($type === 'REMOTE') {
            $month = substr($start, 0, 7);
            $left = WorkLocationPolicy::remoteDaysLeft($model->remoteDaysUsed($userId, $month));
            if ($values['days'] > $left) {
                return json_response(422, null, "Chỉ còn {$left} ngày làm từ xa trong tháng {$month} (tối đa " . WorkLocationPolicy::REMOTE_MONTHLY_DAYS . ' ngày/tháng)');
            }
        }
        if ($model->overlaps($userId, $start, $end)) {
            return json_response(409, null, 'Trùng với phiếu đang chờ duyệt hoặc đã duyệt');
        }
        $id = $model->create($userId, $type, $start, $end, $values['days'], $purpose, $userId);
        json_response(201, ['id' => $id, 'days' => $values['days']], 'Đã gửi phiếu. HR duyệt xong mới được ghi nhận ngày công.');
    }

    /** POST: huỷ phiếu đang chờ của chính mình. */
    public function cancel()
    {
        if (!require_method('POST') || !require_auth()) {
            return;
        }
        $input = read_json_body() ?? [];
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            return json_response(400, null, 'id phải là số nguyên dương');
        }
        if (!(new WorkLocationRequestModel())->cancel((int) $id, (int) $_SESSION['user_id'])) {
            return json_response(409, null, 'Không huỷ được: phiếu không tồn tại, không phải của bạn hoặc đã xử lý');
        }
        json_response(200, null, 'Đã huỷ phiếu');
    }

    /** GET (HR): danh sách phiếu, lọc status và month=YYYY-MM. */
    public function index()
    {
        if (!require_method('GET') || !require_permission('HR')) {
            return;
        }
        $status = $_GET['status'] ?? null;
        if ($status !== null && !in_array($status, ['PENDING', 'APPROVED', 'REJECTED', 'CANCELLED'], true)) {
            return json_response(400, null, 'status không hợp lệ');
        }
        $month = $_GET['month'] ?? null;
        if ($month !== null && !preg_match('/^\d{4}-\d{2}$/', $month)) {
            return json_response(400, null, 'month phải có dạng YYYY-MM');
        }
        json_response(200, (new WorkLocationRequestModel())->listAll($status, $month), 'Lấy danh sách phiếu thành công');
    }

    /** POST (HR): duyệt hoặc từ chối. Người tạo phiếu không tự duyệt. Duyệt sẽ ghi ngày công vào chấm công. */
    public function review()
    {
        if (!require_method('POST') || !require_permission('HR')) {
            return;
        }
        $input = read_json_body() ?? [];
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            return json_response(400, null, 'id phải là số nguyên dương');
        }
        $decision = (string) ($input['decision'] ?? '');
        if (!in_array($decision, ['APPROVED', 'REJECTED'], true)) {
            return json_response(422, null, 'decision phải là APPROVED hoặc REJECTED');
        }
        $note = trim((string) ($input['note'] ?? ''));
        if ($decision === 'REJECTED' && mb_strlen($note) < 3) {
            return json_response(422, null, 'Từ chối phiếu cần ghi lý do (tối thiểu 3 ký tự)');
        }
        $model = new WorkLocationRequestModel();
        $req = $model->find((int) $id);
        if (!$req) {
            return json_response(404, null, 'Không tìm thấy phiếu');
        }
        $reviewer = (int) $_SESSION['user_id'];
        if ((int) $req['user_id'] === $reviewer) {
            return json_response(403, ['code' => 'SELF_REVIEW'], 'Phiếu của bạn, cần HR khác duyệt');
        }
        if ((int) ($req['created_by'] ?? 0) === $reviewer) {
            return json_response(403, ['code' => 'CREATOR_REVIEW'], 'Bạn là người tạo phiếu này, cần người khác duyệt');
        }
        try {
            $model->beginTransaction();
            if (!$model->review((int) $id, $decision, $reviewer, $note !== '' ? mb_substr($note, 0, 500) : null)) {
                $model->rollBack();
                return json_response(409, null, 'Phiếu đã được xử lý trước đó');
            }
            if ($decision === 'APPROVED') {
                $dates = LeavePolicy::workdays($req['start_date'], $req['end_date']);
                $label = $req['type'] === 'REMOTE' ? 'Làm việc từ xa' : 'Công tác';
                $model->markAttendance((int) $req['user_id'], $dates, $req['type'], "{$label} (phiếu #{$id}, đã duyệt)");
            }
            $model->commit();
        } catch (RuntimeException $e) {
            $model->rollBack();
            return json_response(409, null, $e->getMessage());
        } catch (PDOException $e) {
            $model->rollBack();
            error_log($e->getMessage());
            return json_response(500, null, 'Không thể duyệt phiếu do lỗi cơ sở dữ liệu');
        }
        $label = $req['type'] === 'REMOTE' ? 'làm từ xa' : 'công tác';
        (new NotificationModel())->createForUser(
            (int) $req['user_id'],
            'WORK_LOCATION_REVIEWED',
            $decision === 'APPROVED' ? "Phiếu {$label} đã được duyệt" : "Phiếu {$label} bị từ chối",
            $decision === 'APPROVED'
                ? "Phiếu {$label} từ {$req['start_date']} đến {$req['end_date']} đã được duyệt."
                : "Phiếu {$label} từ {$req['start_date']} đến {$req['end_date']} bị từ chối. Lý do: " . mb_substr($note, 0, 300),
            '/nhan-vien/cham-cong'
        );
        json_response(200, $model->find((int) $id), $decision === 'APPROVED' ? 'Đã duyệt và ghi ngày công' : 'Đã từ chối phiếu');
    }
}
