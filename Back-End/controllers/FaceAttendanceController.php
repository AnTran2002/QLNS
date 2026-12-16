<?php

require_once __DIR__ . '/../services/AttendancePunchPolicy.php';
require_once __DIR__ . '/../models/FaceAttendanceModel.php';
require_once __DIR__ . '/../models/UserModel.php';

/**
 * Chấm công vào/ra tại văn phòng: IP văn phòng + đăng nhập + khuôn mặt.
 * IP lấy từ REMOTE_ADDR (không tin X-Forwarded-For). Bản mô phỏng dùng localhost.
 */
class FaceAttendanceController
{
    /** GET: danh sách mạng văn phòng (HR) — dùng để hiển thị và kiểm tra cấu hình. */
    public function offices()
    {
        if (!require_method('GET', 'POST')) {
            return;
        }
        $model = new FaceAttendanceModel();
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            if (!require_auth()) {
                return;
            }
            return json_response(200, $model->listOffices(), 'Danh sách mạng văn phòng');
        }
        if (!require_permission('HR')) {
            return;
        }
        $input = read_json_body() ?? [];
        $label = trim((string) ($input['label'] ?? ''));
        $cidr = trim((string) ($input['cidr'] ?? ''));
        if (mb_strlen($label) < 3) {
            return json_response(422, null, 'Tên mạng cần ít nhất 3 ký tự');
        }
        [$addr, $bits] = array_pad(explode('/', $cidr, 2), 2, null);
        $packed = $addr !== null ? @inet_pton($addr) : false;
        $maxBits = $packed !== false && strlen($packed) === 16 ? 128 : 32;
        $valid = $packed !== false && ($bits === null || (ctype_digit($bits) && (int) $bits <= $maxBits));
        if (!$valid) {
            return json_response(422, null, 'IP hoặc dải CIDR không hợp lệ');
        }
        $id = $model->addOffice($label, $cidr);
        json_response(201, ['id' => $id], 'Đã thêm mạng văn phòng');
    }

    /** POST: HR đặt lại hồ sơ khuôn mặt của một nhân viên (khi thay đổi lớn hoặc hồ sơ lỗi). Body: {user_id}. */
    public function reset()
    {
        if (!require_method('POST') || !require_permission('HR')) {
            return;
        }
        $input = read_json_body() ?? [];
        $userId = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($userId === false || $userId === null) {
            return json_response(422, null, 'Thiếu user_id');
        }
        if ((new FaceAttendanceModel())->deleteTemplate((int) $userId) === 0) {
            return json_response(404, null, 'Nhân viên này chưa đăng ký khuôn mặt');
        }
        json_response(200, ['user_id' => (int) $userId], 'Đã đặt lại hồ sơ khuôn mặt. Nhân viên đăng ký lại được.');
    }

    /** GET: trạng thái chấm công hôm nay, IP hiện tại có thuộc văn phòng không, đã đăng ký khuôn mặt chưa. */
    public function status()
    {
        if (!require_method('GET') || !require_auth()) {
            return;
        }
        $userId = (int) $_SESSION['user_id'];
        $model = new FaceAttendanceModel();
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $today = date('Y-m-d');
        $now = AttendancePunchPolicy::clock();
        json_response(200, [
            'client_ip' => $ip,
            'office_network' => AttendancePunchPolicy::ipInNetworks($ip, $model->officeCidrs()),
            'face_enrolled' => $model->enrolledDescriptor($userId) !== null,
            'today' => $model->todayRecord($userId, $today),
            'server_time' => $now,
            'checkin_deadline' => AttendancePunchPolicy::CHECKIN_DEADLINE,
            'checkin_open' => AttendancePunchPolicy::checkInOpen($now),
        ], 'Trạng thái chấm công hôm nay');
    }

    /** POST: đăng ký khuôn mặt cho chính mình, kèm đồng ý. Body: {descriptor: number[128], consent: true}. */
    public function enroll()
    {
        if (!require_method('POST') || !require_auth()) {
            return;
        }
        $input = read_json_body() ?? [];
        if (($input['consent'] ?? false) !== true) {
            return json_response(422, null, 'Cần đồng ý sử dụng khuôn mặt để chấm công');
        }
        $descriptor = $input['descriptor'] ?? null;
        if (!is_array($descriptor) || count($descriptor) !== AttendancePunchPolicy::DESCRIPTOR_SIZE) {
            return json_response(422, null, 'Đặc trưng khuôn mặt không hợp lệ');
        }
        foreach ($descriptor as $v) {
            if (!is_numeric($v)) {
                return json_response(422, null, 'Đặc trưng khuôn mặt không hợp lệ');
            }
        }
        $userId = (int) $_SESSION['user_id'];
        $model = new FaceAttendanceModel();
        // Đăng ký lại: phải nhập đúng mật khẩu (để người khác đang đăng nhập trên máy không đổi được hồ sơ),
        // và chỉ được thay hồ sơ bằng chính khuôn mặt đã đăng ký trước đó với ngưỡng chặt hơn.
        $existing = $model->enrolledDescriptor($userId);
        if ($existing !== null) {
            $hash = (new UserModel())->getPasswordHash($userId);
            if ($hash === null || !password_verify((string) ($input['current_password'] ?? ''), $hash)) {
                return json_response(401, ['code' => 'PASSWORD_REQUIRED'], 'Đăng ký lại khuôn mặt cần nhập đúng mật khẩu hiện tại.');
            }
            $distance = AttendancePunchPolicy::faceDistance(array_map('floatval', $descriptor), $existing);
            // Ghi khoảng cách cùng người (đăng ký lại) để hiệu chỉnh ngưỡng; không ghi đặc trưng hay ảnh.
            error_log(sprintf('[Face] đăng ký lại của user %d, khoảng cách với hồ sơ cũ %.4f', $userId, (float) $distance));
            if (!AttendancePunchPolicy::faceMatches($distance, AttendancePunchPolicy::RE_ENROLL_THRESHOLD)) {
                return json_response(403, ['code' => 'FACE_MISMATCH'], 'Khuôn mặt không khớp với hồ sơ đã đăng ký. Chỉ đăng ký lại được bằng chính khuôn mặt của bạn; nếu thay đổi lớn (ví dụ đổi kiểu tóc, đeo kính), liên hệ HR để đặt lại hồ sơ.');
            }
        }

        // Một người không được có hai tài khoản cùng khuôn mặt (chống chấm công thay cho nhau).
        if ($model->duplicateOwner(array_map('floatval', $descriptor), $userId) !== null) {
            return json_response(409, ['code' => 'FACE_DUPLICATE'], 'Khuôn mặt này đã đăng ký cho một tài khoản khác. Liên hệ HR nếu đây là nhầm lẫn.');
        }
        $model->enroll($userId, $descriptor);
        json_response(200, null, 'Đã đăng ký khuôn mặt để chấm công');
    }

    /**
     * POST: chấm vào (IN) hoặc ra (OUT). Body: {type: IN|OUT, descriptor: number[128]}.
     * Theo thứ tự: mạng văn phòng → đã đăng ký → khớp khuôn mặt → trạng thái ngày → ghi chấm công.
     */
    public function punch()
    {
        if (!require_method('POST') || !require_auth()) {
            return;
        }
        $userId = (int) $_SESSION['user_id'];
        $input = read_json_body() ?? [];
        $type = (string) ($input['type'] ?? '');
        if (!in_array($type, ['IN', 'OUT'], true)) {
            return json_response(422, null, 'type phải là IN hoặc OUT');
        }
        $model = new FaceAttendanceModel();
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (!AttendancePunchPolicy::ipInNetworks($ip, $model->officeCidrs())) {
            return json_response(403, ['code' => 'NOT_OFFICE_NETWORK'], 'Không ở mạng văn phòng. Chấm công từ xa/công tác sẽ có bước OTP riêng.');
        }
        $template = $model->enrolledDescriptor($userId);
        if ($template === null) {
            return json_response(409, ['code' => 'FACE_NOT_ENROLLED'], 'Chưa đăng ký khuôn mặt. Hãy đăng ký trước khi chấm công.');
        }
        $descriptor = $input['descriptor'] ?? null;
        $distance = is_array($descriptor) ? AttendancePunchPolicy::faceDistance($descriptor, $template) : null;
        if (!AttendancePunchPolicy::faceMatches($distance)) {
            return json_response(403, ['code' => 'FACE_MISMATCH'], 'Khuôn mặt không khớp với hồ sơ đã đăng ký');
        }

        $date = date('Y-m-d');
        $time = AttendancePunchPolicy::clock();
        // Không chấm công vào ngày nghỉ theo hợp đồng (cuối tuần, lễ).
        if (!AttendancePunchPolicy::isWorkingDay($date, $model->workingDaysPerWeek($userId), $model->isPublicHoliday($date))) {
            return json_response(409, ['code' => 'NOT_WORKING_DAY'], 'Hôm nay không phải ngày làm việc theo hợp đồng (cuối tuần hoặc ngày lễ)');
        }
        $record = $model->todayRecord($userId, $date);
        if (in_array($record['status'] ?? null, ['REMOTE', 'BUSINESS_TRIP', 'LEAVE'], true)) {
            return json_response(409, null, 'Hôm nay là ngày làm từ xa, công tác hoặc nghỉ phép đã duyệt, không chấm tại văn phòng');
        }
        if ($type === 'IN') {
            if (!empty($record['check_in'])) {
                return json_response(409, null, 'Hôm nay đã chấm vào rồi');
            }
            if (($record['status'] ?? null) === 'ABSENT') {
                return json_response(409, ['code' => 'CHECKIN_WINDOW_CLOSED'], 'Hôm nay đã quá 09:30 nên không được tính công');
            }
            if (!AttendancePunchPolicy::checkInOpen($time)) {
                $model->markAbsent($userId, $date, 'Quá 09:30 chưa chấm vào, không tính công');
                return json_response(403, ['code' => 'CHECKIN_WINDOW_CLOSED'], 'Đã quá 09:30, hôm nay không được tính công');
            }
            $status = AttendancePunchPolicy::statusForCheckIn($time);
            $model->recordCheckIn($userId, $date, $time, $status);
            $model->logPunch($userId, $date, 'IN', "{$date} {$time}", $ip, (float) $distance);
            return json_response(200, ['status' => $status, 'check_in' => $time], $status === 'LATE' ? 'Đã chấm vào (đi muộn)' : 'Đã chấm vào');
        }
        if (empty($record['check_in'])) {
            return json_response(409, null, 'Chưa chấm vào hôm nay');
        }
        if (!empty($record['check_out'])) {
            return json_response(409, null, 'Hôm nay đã chấm ra rồi');
        }
        $hours = AttendancePunchPolicy::workHours(substr((string) $record['check_in'], 0, 8), $time);
        $model->recordCheckOut($userId, $date, $time, $hours);
        $model->logPunch($userId, $date, 'OUT', "{$date} {$time}", $ip, (float) $distance);
        json_response(200, ['check_out' => $time, 'work_hours' => $hours], 'Đã chấm ra');
    }
}
