<?php

require_once __DIR__ . '/../services/AttendancePunchPolicy.php';
require_once __DIR__ . '/../services/OtpPolicy.php';
require_once __DIR__ . '/../services/OtpSender.php';
require_once __DIR__ . '/../models/FaceAttendanceModel.php';
require_once __DIR__ . '/../models/OtpAttendanceModel.php';
require_once __DIR__ . '/../models/UserModel.php';

/**
 * Chấm công làm từ xa/công tác đã được HR duyệt, không cần mạng văn phòng.
 *  - Chấm VÀO: bằng mã OTP gửi tới email. Mã có thể gửi trước ngày làm việc vài ngày;
 *    mã còn hiệu lực đến 09:30 của đúng ngày làm việc đó.
 *  - Chấm RA: không cần OTP, sau khi đã chấm vào trong ngày.
 * Ngày vẫn được tính công theo phiếu đã duyệt; chấm công chỉ ghi giờ vào/ra và nhật ký.
 */
class OtpAttendanceController
{
    private const OFF_DAY_STATUSES = ['REMOTE', 'BUSINESS_TRIP'];

    /** POST: gửi mã OTP chấm vào. Body: {work_date?: YYYY-MM-DD (mặc định hôm nay)}. */
    public function request()
    {
        if (!require_method('POST') || !require_auth()) {
            return;
        }
        $userId = (int) $_SESSION['user_id'];
        $input = read_json_body() ?? [];
        if (isset($input['type']) && $input['type'] !== 'IN') {
            return json_response(422, null, 'Mã OTP chỉ dùng để chấm vào. Chấm ra không cần OTP.');
        }
        $date = (string) ($input['work_date'] ?? date('Y-m-d'));
        if (!self::isDate($date)) {
            return json_response(422, null, 'work_date phải có dạng YYYY-MM-DD');
        }
        $today = date('Y-m-d');
        if ($date < $today) {
            return json_response(409, ['code' => 'PAST_DATE'], 'Không gửi mã cho ngày đã qua');
        }

        $faceModel = new FaceAttendanceModel();
        $record = $faceModel->todayRecord($userId, $date);
        if (!in_array($record['status'] ?? null, self::OFF_DAY_STATUSES, true)) {
            return json_response(409, ['code' => 'NOT_OFF_DAY'], 'Ngày này không phải ngày làm từ xa hoặc công tác đã duyệt');
        }
        if (!empty($record['check_in'])) {
            return json_response(409, null, 'Ngày này đã chấm vào rồi');
        }
        if ($date === $today && !AttendancePunchPolicy::checkInOpen(AttendancePunchPolicy::clock())) {
            $faceModel->markAbsent($userId, $date, 'Quá 09:30 chưa chấm vào, không tính công');
            return json_response(403, ['code' => 'CHECKIN_WINDOW_CLOSED'], 'Đã quá 09:30, hôm nay không được tính công');
        }

        $otp = new OtpAttendanceModel();
        $now = time();
        $last = $otp->latest($userId, $date, 'IN');
        if ($last && !OtpPolicy::canResend(strtotime($last['sent_at']), $now)) {
            return json_response(429, ['code' => 'RESEND_TOO_SOON'], 'Vừa gửi mã rồi. Vui lòng đợi ' . OtpPolicy::RESEND_SECONDS . ' giây rồi thử lại.');
        }

        $user = (new UserModel())->findById($userId);
        $email = trim((string) ($user['email'] ?? ''));
        if ($email === '') {
            return json_response(409, ['code' => 'NO_EMAIL'], 'Tài khoản chưa có email để nhận mã OTP. Liên hệ HR.');
        }

        $code = OtpPolicy::generateCode();
        $validUntil = $date . ' ' . AttendancePunchPolicy::CHECKIN_DEADLINE . ':00';
        $purpose = 'Chấm vào làm từ xa/công tác ngày ' . date('d/m/Y', strtotime($date));
        try {
            $sent = OtpSender::send($email, $code, $purpose, date('d/m/Y', strtotime($date)) . ' lúc ' . AttendancePunchPolicy::CHECKIN_DEADLINE);
        } catch (RuntimeException $e) {
            return json_response(503, ['code' => 'OTP_DELIVERY_FAILED'], $e->getMessage());
        }
        // Chỉ lưu mã sau khi gửi thành công, để không tồn tại mã nào mà nhân viên không nhận được.
        $otp->create($userId, $date, 'IN', OtpPolicy::hashCode($code), $validUntil, date('Y-m-d H:i:s', $now));

        $data = [
            'work_date' => $date,
            'sent_to' => OtpPolicy::maskEmail($email),
            'channel' => $sent['channel'],
            'valid_until' => $validUntil,
        ];
        if ($sent['demo_code'] !== null) {
            $data['demo_code'] = $sent['demo_code'];
        }
        json_response(200, $data, 'Đã gửi mã OTP');
    }

    /** POST: xác nhận mã và chấm vào cho hôm nay. Body: {code: "123456"}. */
    public function verify()
    {
        if (!require_method('POST') || !require_auth()) {
            return;
        }
        $userId = (int) $_SESSION['user_id'];
        $input = read_json_body() ?? [];
        $code = trim((string) ($input['code'] ?? ''));
        if (!preg_match('/^\d{' . OtpPolicy::CODE_LENGTH . '}$/', $code)) {
            return json_response(422, null, 'Mã OTP gồm ' . OtpPolicy::CODE_LENGTH . ' chữ số');
        }
        $date = date('Y-m-d');
        $faceModel = new FaceAttendanceModel();
        $record = $faceModel->todayRecord($userId, $date);
        if (!in_array($record['status'] ?? null, self::OFF_DAY_STATUSES, true)) {
            return json_response(409, ['code' => 'NOT_OFF_DAY'], 'Hôm nay không phải ngày làm từ xa hoặc công tác đã duyệt');
        }
        if (!empty($record['check_in'])) {
            return json_response(409, null, 'Hôm nay đã chấm vào rồi');
        }
        if (!AttendancePunchPolicy::checkInOpen(AttendancePunchPolicy::clock())) {
            $faceModel->markAbsent($userId, $date, 'Quá 09:30 chưa chấm vào, không tính công');
            return json_response(403, ['code' => 'CHECKIN_WINDOW_CLOSED'], 'Đã quá 09:30, hôm nay không được tính công');
        }

        $otp = new OtpAttendanceModel();
        $row = $otp->latest($userId, $date, 'IN');
        if ($row === null) {
            return json_response(409, ['code' => 'NO_OTP'], 'Chưa có mã OTP cho hôm nay. Hãy yêu cầu mã mới.');
        }
        $result = OtpPolicy::check(
            $code,
            (string) $row['code_hash'],
            (int) $row['attempts'],
            strtotime($row['expires_at']),
            $row['consumed_at'] !== null,
            strtotime($date . ' ' . AttendancePunchPolicy::clock())
        );
        switch ($result) {
            case 'USED':
                return json_response(409, ['code' => 'OTP_USED'], 'Mã OTP này đã dùng. Hãy yêu cầu mã mới.');
            case 'LOCKED':
                return json_response(429, ['code' => 'OTP_LOCKED'], 'Nhập sai quá nhiều lần. Hãy yêu cầu mã mới.');
            case 'EXPIRED':
                return json_response(410, ['code' => 'OTP_EXPIRED'], 'Mã OTP đã hết hạn (quá 09:30 ngày làm việc).');
            case 'WRONG':
                $otp->incrementAttempts((int) $row['id']);
                $left = max(0, OtpPolicy::MAX_ATTEMPTS - ((int) $row['attempts'] + 1));
                return json_response(422, ['code' => 'OTP_WRONG', 'attempts_left' => $left], "Mã OTP không đúng. Còn {$left} lần thử.");
        }

        // OK: đánh dấu đã dùng rồi mới ghi chấm công.
        $now = time();
        $time = date('H:i:s', $now);
        $otp->consume((int) $row['id'], date('Y-m-d H:i:s', $now));
        if (!$otp->recordCheckIn($userId, $date, $time)) {
            return json_response(409, null, 'Không ghi được chấm công, có thể ngày đã thay đổi. Tải lại trang rồi thử lại.');
        }
        $otp->logPunch($userId, $date, 'IN', date('Y-m-d H:i:s', $now), (string) ($_SERVER['REMOTE_ADDR'] ?? ''), 'OTP');
        json_response(200, ['punch' => 'IN', 'time' => $time], 'Đã chấm vào');
    }

    /** POST: chấm ra cho ngày làm từ xa/công tác đã chấm vào. Không cần OTP. */
    public function checkout()
    {
        if (!require_method('POST') || !require_auth()) {
            return;
        }
        $userId = (int) $_SESSION['user_id'];
        $date = date('Y-m-d');
        $record = (new FaceAttendanceModel())->todayRecord($userId, $date);
        if (!in_array($record['status'] ?? null, self::OFF_DAY_STATUSES, true)) {
            return json_response(409, ['code' => 'NOT_OFF_DAY'], 'Hôm nay không phải ngày làm từ xa hoặc công tác đã duyệt');
        }
        if (empty($record['check_in'])) {
            return json_response(409, null, 'Chưa chấm vào hôm nay');
        }
        if (!empty($record['check_out'])) {
            return json_response(409, null, 'Hôm nay đã chấm ra rồi');
        }
        $otp = new OtpAttendanceModel();
        $now = time();
        $time = date('H:i:s', $now);
        if (!$otp->recordCheckOut($userId, $date, $time)) {
            return json_response(409, null, 'Không ghi được chấm ra. Tải lại trang rồi thử lại.');
        }
        $otp->logPunch($userId, $date, 'OUT', date('Y-m-d H:i:s', $now), (string) ($_SERVER['REMOTE_ADDR'] ?? ''), 'REMOTE');
        json_response(200, ['punch' => 'OUT', 'time' => $time], 'Đã chấm ra');
    }

    private static function isDate(string $value): bool
    {
        $d = DateTime::createFromFormat('Y-m-d', $value);
        return $d !== false && $d->format('Y-m-d') === $value;
    }
}
