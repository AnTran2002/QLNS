<?php

require_once __DIR__ . '/../services/OvertimePolicy.php';
require_once __DIR__ . '/../services/PayrollChangePolicy.php';
require_once __DIR__ . '/../services/PayrollConfig.php';
require_once __DIR__ . '/../models/OvertimeRequestModel.php';
require_once __DIR__ . '/../models/OvertimeCorrectionModel.php';

/**
 * Phiếu làm thêm giờ.
 * Nhân viên tạo phiếu; HR xác nhận đúng là làm thêm thì duyệt. Chỉ phiếu đã duyệt mới được tính OT.
 */
class OvertimeRequestController
{
    /** GET: phiếu của chính mình. POST: tạo phiếu mới (PENDING). */
    public function employee()
    {
        if (!require_method('GET', 'POST') || !require_auth()) {
            return;
        }
        $userId = (int) $_SESSION['user_id'];
        $model = new OvertimeRequestModel();

        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            return json_response(200, $model->listForUser($userId), 'Lấy danh sách phiếu làm thêm thành công');
        }

        $input = read_json_body();
        if ($input === null) {
            return json_response(400, null, 'Dữ liệu JSON không hợp lệ');
        }
        $date = (string) ($input['work_date'] ?? '');
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            return json_response(422, null, 'Ngày làm thêm phải có dạng YYYY-MM-DD');
        }
        if ($date > (new DateTimeImmutable('today'))->format('Y-m-d')) {
            return json_response(422, null, 'Không tạo phiếu làm thêm cho ngày trong tương lai');
        }
        $start = (string) ($input['start_time'] ?? '');
        $end = (string) ($input['end_time'] ?? '');
        if ($error = OvertimePolicy::validateWindow($start, $end)) {
            return json_response(422, null, $error);
        }
        [$reasonError, $reason] = PayrollChangePolicy::validateReason($input['reason'] ?? null);
        if ($reasonError !== null) {
            return json_response(422, null, $reasonError);
        }
        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        if (!OvertimePolicy::withinRequestDeadline($date, $today)) {
            return json_response(422, null, 'Đã quá hạn ' . OvertimePolicy::REQUEST_DEADLINE_DAYS . ' ngày để tạo phiếu cho ngày này. Hãy nhờ Nhân sự mở phiếu ngoại lệ.');
        }
        if ($blocked = $this->blockReason($model, $userId, $date, $start, $end)) {
            return json_response($blocked[0], null, $blocked[1]);
        }

        $id = $model->create($userId, $date, $start, $end, $reason, $userId);
        json_response(201, ['id' => $id], 'Đã gửi phiếu làm thêm. Phiếu chỉ được tính OT sau khi Nhân sự duyệt.');
    }

    /**
     * Điều kiện chung để tạo phiếu: chưa có phiếu hiệu lực cùng ngày, kỳ tháng đó chưa khoá,
     * và tổng OT trong tháng (kể cả phiếu chờ duyệt) không vượt 40 giờ.
     * @return array{0:int,1:string}|null [mã HTTP, thông báo] nếu không được tạo
     */
    private function blockReason(OvertimeRequestModel $model, int $userId, string $date, string $start, string $end): ?array
    {
        // Chỉ làm thêm giờ cho ngày đã làm việc tại văn phòng. Làm từ xa, công tác, nghỉ hoặc vắng thì không được tạo phiếu OT.
        if (!in_array($model->attendanceStatusOnDay($userId, $date), ['PRESENT', 'LATE'], true)) {
            return [422, 'Chỉ tạo phiếu làm thêm cho ngày đã làm việc tại văn phòng. Ngày làm từ xa, công tác, nghỉ phép hoặc không có chấm công tại văn phòng không được tạo phiếu OT.'];
        }
        // Phiếu chỉ tạo sau khi khung giờ đã làm xong (tính đến giây), không tạo trước hoặc khi đang làm.
        $now = date('Y-m-d H:i:s');
        if (!OvertimePolicy::windowHasEnded("{$date} {$end}", $now)) {
            return [422, "Chỉ tạo phiếu sau khi đã làm xong khung giờ {$start}–{$end}. Hãy làm xong giờ làm thêm rồi tạo phiếu."];
        }
        // Giờ ra thực tế phải khớp khung phiếu (sai số tối đa 10 phút).
        $checkOut = $model->checkOutOnDay($userId, $date);
        if ($checkOut === null) {
            return [422, 'Chưa có giờ ra trong ngày. Hãy chấm ra rồi tạo phiếu làm thêm.'];
        }
        if (!OvertimePolicy::checkoutMatchesWindow($checkOut, $end)) {
            return [422, 'Giờ ra (' . substr($checkOut, 0, 5) . ') sớm hơn giờ kết thúc phiếu (' . $end . ') quá ' . OvertimePolicy::CHECKOUT_TOLERANCE_MINUTES . ' phút. Hãy tạo phiếu với khung giờ khớp giờ ra.'];
        }
        if ($model->hasActiveRequestOnDay($userId, $date)) {
            return [409, 'Đã có phiếu làm thêm đang chờ duyệt hoặc đã duyệt cho ngày này'];
        }
        $month = substr($date, 0, 7);
        $status = $model->periodStatusForMonth($month);
        if ($status !== null && $status !== 'DRAFT') {
            return [409, "Kỳ lương tháng {$month} đã khoá, không tạo phiếu làm thêm cho tháng này"];
        }
        $newMinutes = OvertimePolicy::toMinutes($end) - OvertimePolicy::toMinutes($start);
        $total = $model->activeMinutesInMonth($userId, $month) + $newMinutes;
        if ($total > OvertimePolicy::MONTHLY_LIMIT_MINUTES) {
            return [422, 'Vượt giới hạn 40 giờ làm thêm trong tháng (tính cả phiếu đang chờ duyệt)'];
        }
        return null;
    }

    /**
     * POST (HR): tạo phiếu ngoại lệ cho nhân viên khi đã quá hạn. Phiếu ở trạng thái chờ duyệt,
     * và người khác với người tạo phải duyệt.
     */
    public function late()
    {
        if (!require_method('POST') || !require_permission('HR')) {
            return;
        }
        $input = read_json_body() ?? [];
        $userId = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($userId === false) {
            return json_response(400, null, 'user_id phải là số nguyên dương');
        }
        $date = (string) ($input['work_date'] ?? '');
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            return json_response(422, null, 'Ngày làm thêm phải có dạng YYYY-MM-DD');
        }
        if ($date > (new DateTimeImmutable('today'))->format('Y-m-d')) {
            return json_response(422, null, 'Không tạo phiếu cho ngày trong tương lai');
        }
        $start = (string) ($input['start_time'] ?? '');
        $end = (string) ($input['end_time'] ?? '');
        if ($error = OvertimePolicy::validateWindow($start, $end)) {
            return json_response(422, null, $error);
        }
        [$reasonError, $reason] = PayrollChangePolicy::validateReason($input['reason'] ?? null);
        if ($reasonError !== null) {
            return json_response(422, null, $reasonError);
        }
        $lateReason = trim((string) ($input['late_reason'] ?? ''));
        if (mb_strlen($lateReason) < 10 || mb_strlen($lateReason) > 500) {
            return json_response(422, null, 'Lý do quá hạn cần từ 10 đến 500 ký tự');
        }
        if (!(new UserModel())->findById((int) $userId)) {
            return json_response(404, null, 'Không tìm thấy nhân viên');
        }
        $model = new OvertimeRequestModel();
        if ($blocked = $this->blockReason($model, (int) $userId, $date, $start, $end)) {
            return json_response($blocked[0], null, $blocked[1]);
        }
        $id = $model->create((int) $userId, $date, $start, $end, $reason, (int) $_SESSION['user_id'], true, mb_substr($lateReason, 0, 500));
        json_response(201, ['id' => $id], 'Đã tạo phiếu ngoại lệ. Một Nhân sự khác cần duyệt phiếu này.');
    }

    /** POST: nhân viên huỷ phiếu của chính mình khi còn chờ duyệt. */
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
        if (!(new OvertimeRequestModel())->cancel((int) $id, (int) $_SESSION['user_id'])) {
            return json_response(409, null, 'Không huỷ được: phiếu không tồn tại, không phải của bạn, hoặc đã được xử lý');
        }
        json_response(200, null, 'Đã huỷ phiếu làm thêm');
    }

    /** GET (HR): danh sách phiếu, lọc theo status và month=YYYY-MM. */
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
        json_response(200, (new OvertimeRequestModel())->listAll($status, $month), 'Lấy danh sách phiếu làm thêm thành công');
    }

    /**
     * GET (HR hoặc kế toán): tổng giờ OT đã duyệt của từng nhân viên trong tháng (month=YYYY-MM).
     * Tính theo phiếu đã duyệt và giờ ra thực tế, không theo số đang lưu.
     */
    public function totals()
    {
        if (!require_method('GET') || !require_auth()) {
            return;
        }
        $userModel = new UserModel();
        $uid = (int) $_SESSION['user_id'];
        if (!$userModel->hasAccessRole($uid, 'HR') && !$userModel->hasAccessRole($uid, 'ACCOUNTANT')) {
            return json_response(403, null, 'Không có quyền truy cập');
        }
        $month = $_GET['month'] ?? null;
        if ($month === null || !preg_match('/^\d{4}-\d{2}$/', $month)) {
            return json_response(400, null, 'Thiếu hoặc sai tham số month (YYYY-MM)');
        }
        $classified = (new OvertimeCorrectionModel())->classify($month);
        $totals = array_filter($classified['totals'], fn ($h) => $h > 0);
        $rows = [];
        foreach ($totals as $userId => $hours) {
            $u = $userModel->findById((int) $userId);
            $rows[] = [
                'user_id' => (int) $userId,
                'employee_code' => $u['employee_code'] ?? null,
                'full_name' => $u['full_name'] ?? null,
                'approved_ot_hours' => round($hours, 2),
                'monthly_limit' => PayrollConfig::MAX_OT_HOURS_PER_MONTH,
                'over_limit' => $hours > PayrollConfig::MAX_OT_HOURS_PER_MONTH + 0.0001,
            ];
        }
        usort($rows, fn ($a, $b) => strcmp((string) $a['employee_code'], (string) $b['employee_code']));
        json_response(200, $rows, 'Tổng giờ làm thêm đã duyệt trong tháng');
    }

    /** POST (HR): duyệt (APPROVED) hoặc từ chối (REJECTED) một phiếu. Không được tự duyệt phiếu của mình. */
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

        $model = new OvertimeRequestModel();
        $request = $model->find((int) $id);
        if (!$request) {
            return json_response(404, null, 'Không tìm thấy phiếu làm thêm');
        }
        $reviewer = (int) $_SESSION['user_id'];
        if ((int) $request['user_id'] === $reviewer) {
            return json_response(403, null, 'Không được tự duyệt phiếu làm thêm của chính mình');
        }
        // Phiếu do HR tạo (ngoại lệ) thì HR khác phải duyệt.
        if ($request['created_by'] !== null && (int) $request['created_by'] === $reviewer) {
            return json_response(403, null, 'Người tạo phiếu ngoại lệ không được tự duyệt phiếu đó');
        }
        // Kỳ lương đã khoá thì không duyệt thêm giờ vào kỳ đó nữa.
        if ($decision === 'APPROVED') {
            $month = substr((string) $request['work_date'], 0, 7);
            $status = $model->periodStatusForMonth($month);
            if ($status !== null && $status !== 'DRAFT') {
                return json_response(409, null, "Kỳ lương tháng {$month} đã khoá, không duyệt thêm phiếu cho kỳ này");
            }
        }
        if (!$model->review((int) $id, $decision, (int) $_SESSION['user_id'], $note !== '' ? mb_substr($note, 0, 500) : null)) {
            return json_response(409, null, 'Phiếu đã được xử lý trước đó');
        }
        // Báo cho nhân viên biết kết quả phiếu, không để họ phải tự mở trang để kiểm tra.
        $window = substr((string) $request['start_time'], 0, 5) . '–' . substr((string) $request['end_time'], 0, 5);
        $detail = "Phiếu làm thêm ngày {$request['work_date']} ({$window})";
        (new NotificationModel())->createForUser(
            (int) $request['user_id'],
            'OT_REVIEWED',
            $decision === 'APPROVED' ? 'Phiếu làm thêm đã được duyệt' : 'Phiếu làm thêm bị từ chối',
            $decision === 'APPROVED'
                ? "{$detail} đã được duyệt. Giờ này sẽ được tính làm thêm khi chấm lương."
                : "{$detail} bị từ chối. Lý do: " . mb_substr($note, 0, 300),
            '/nhan-vien/lam-them'
        );
        json_response(200, $model->find((int) $id), $decision === 'APPROVED' ? 'Đã duyệt phiếu làm thêm' : 'Đã từ chối phiếu làm thêm');
    }
}
