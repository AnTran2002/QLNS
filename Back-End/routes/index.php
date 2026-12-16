<?php

/**
 * Bảng định tuyến API.
 * Hỗ trợ 2 kiểu gọi:
 * 1. Dạng RESTful URL:
 *    - GET  /api/contracts        hoặc /contracts
 *    - GET  /api/contracts/{id}   hoặc /contracts/{id}
 *    - PUT  /api/contracts/{id}   hoặc /contracts/{id}
 * 2. Dạng query parameter:
 *    - GET  /?action=contracts
 *    - GET  /?action=contracts/show&id={id}
 *    - PUT  /?action=contracts/update&id={id}
 */

$action = $_GET['action'] ?? null;

if (!$action) {
    // Phân tích từ REQUEST_URI (bỏ qua query string)
    $uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';

    // Loại bỏ đường dẫn thư mục chứa script nếu chạy trong subdirectory (XAMPP / Laragon)
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($scriptDir !== '/' && $scriptDir !== '' && strpos($uriPath, $scriptDir) === 0) {
        $uriPath = substr($uriPath, strlen($scriptDir));
    }

    $path = trim($uriPath, '/');

    // Bỏ qua index.php nếu có trên URL
    if (strpos($path, 'index.php/') === 0) {
        $path = substr($path, 10);
    } elseif ($path === 'index.php') {
        $path = '';
    }

    // Bỏ qua tiền tố api/ nếu có (VD: /api/contracts -> contracts)
    if (strpos($path, 'api/') === 0) {
        $path = substr($path, 4);
    } elseif ($path === 'api') {
        $path = '';
    }

    // Nhận diện RESTful route cho contracts (UC-01)
    if (preg_match('#^contracts/(\d+)$#', $path, $matches)) {
        $_GET['id'] = $matches[1];
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $action = in_array($method, ['PUT', 'POST', 'PATCH'], true) ? 'contracts/update' : 'contracts/show';
    } elseif ($path === 'contracts') {
        $action = 'contracts';
    } elseif (preg_match('#^employees/(\d+)$#', $path, $matches)) {
        $_GET['id'] = $matches[1];
        $action = 'employees/show';
    } elseif ($path === '' || $path === '/') {
        $action = '/';
    } else {
        $action = $path;
    }
}

// Chốt chặn mật khẩu tạm: tài khoản được cấp mật khẩu tạm chỉ dùng được các API xác thực cho đến khi đổi mật khẩu.
// Phiên của nhân viên đã thôi việc: không dùng được bất kỳ API nào, kể cả me (chỉ còn đăng xuất).
if (isset($_SESSION['user_id']) && !in_array($action, ['/', 'meta', 'login', 'logout'], true)) {
    $terminated = (new UserModel())->findById((int) $_SESSION['user_id']);
    if ($terminated && ($terminated['status'] ?? '') === 'Đã thôi việc') {
        json_response(403, ['code' => 'TERMINATED'], 'Tài khoản đã thôi việc');
        return;
    }
}

if (isset($_SESSION['user_id']) && !in_array($action, ['/', 'meta', 'login', 'me', 'logout', 'auth/change-password'], true)) {
    $gate = (new UserModel())->findById((int) $_SESSION['user_id']);
    if ($gate && !empty($gate['must_change_password'])) {
        json_response(403, ['code' => 'PASSWORD_CHANGE_REQUIRED'], 'Bạn cần đổi mật khẩu tạm trước khi tiếp tục');
        return;
    }
}

match ($action) {
    // Kiểm tra backend + database
    '/'                  => (new HomeController)->index(),

    // Danh mục dùng chung (công khai)
    'meta'               => (new MetaController)->index(),

    // Xác thực
    'login'              => (new AuthController)->login(),
    'me'                 => (new AuthController)->me(),
    'logout'             => (new AuthController)->logout(),
    'auth/change-password' => (new AuthController)->changePassword(),

    // Hợp đồng (UC-01: Lấy danh sách, xem chi tiết, điều chỉnh lương)
    'contracts'          => (new ContractController)->index(),
    'contracts/show'     => (new ContractController)->show($_GET['id'] ?? null),
    'contracts/update'   => (new ContractController)->update($_GET['id'] ?? null),
    'contracts/adjustments' => (new ContractController)->adjustments(),
    'contracts/expiring'    => (new ContractController)->expiring(),
    'contracts/terminate'   => (new ContractController)->terminate(),
    'contracts/renew'       => (new ContractController)->renew(),
    'contracts/addenda'     => (new ContractController)->addenda(),

    // Hồ sơ hợp đồng: mẫu .docx, tải lên + đọc + kiểm tra pháp lý, duyệt → tạo tài khoản
    'contracts/template'            => (new ContractDocumentController)->template(),
    'contracts/documents'           => (new ContractDocumentController)->index(),
    'contracts/documents/show'      => (new ContractDocumentController)->show(),
    'contracts/documents/upload'    => (new ContractDocumentController)->upload(),
    'contracts/documents/scan'      => (new ContractDocumentController)->attachScan(),
    'contracts/documents/file'      => (new ContractDocumentController)->file(),
    'contracts/documents/approve'   => (new ContractDocumentController)->approve(),
    'contracts/documents/reject'    => (new ContractDocumentController)->reject(),
    'contracts/documents/cccd-check' => (new ContractDocumentController)->cccdCheck(),
    'contracts/documents/draft'      => (new ContractDocumentController)->draft(),
    'contracts/documents/draft-update' => (new ContractDocumentController)->draftUpdate(),
    'candidates'                    => (new CandidateController)->index(),
    'candidates/create'             => (new CandidateController)->create(),
    'candidates/update'             => (new CandidateController)->update(),
    'candidates/status'             => (new CandidateController)->setStatus(),
    'candidates/invite'             => (new CandidateController)->invite(),
    'candidates/cv'                 => (new CandidateController)->cv(),
    'job-postings'                  => (new CandidateController)->jobPostings(),
    'inbound-emails'                => (new CandidateController)->inboundList(),
    'inbound-emails/assign'         => (new CandidateController)->inboundAssign(),

    // Nhân viên (EMPLOYEE)
    'employee/dashboard' => (new EmployeeController)->dashboard(),
    'employee/attendance' => (new EmployeeController)->attendance(),
    'employee/payroll-estimate' => (new EmployeeController)->payrollEstimate(),
    'employee/notifications' => ($_SERVER['REQUEST_METHOD'] === 'POST'
        ? (new NotificationController)->read()
        : (new NotificationController)->mine()),
    'tutorial/complete'  => (new EmployeeController)->completeTutorial(),
    'tutorial/reset'     => (new EmployeeController)->resetTutorial(),

    // Nghỉ phép (migration 005)
    'employee/leave'        => ($_SERVER['REQUEST_METHOD'] === 'POST' ? (new LeaveController)->store() : (new LeaveController)->mine()),
    'employee/leave/cancel' => (new LeaveController)->cancel(),
    'leave/requests'        => (new LeaveController)->index(),
    'leave/review'          => (new LeaveController)->review(),

    // Hồ sơ cá nhân của chính mình (mọi tài khoản)
    'profile/avatar'     => (new ProfileController)->updateAvatar(),

    // Quản lý nhân viên + hợp đồng (HR)
    'employees'          => (new EmployeeController)->index(),
    'employees/show'     => (new EmployeeController)->show(),
    'employees/update'   => (new EmployeeController)->update(),
    'employees/history'  => (new EmployeeController)->history(),
    'employees/probation'        => (new ProbationController)->index(),
    'employees/probation/review' => (new ProbationController)->review(),
    'employees/delete'   => (new EmployeeController)->destroy(),

    // Bảng lương (ACCOUNTANT)
    'payroll/periods'    => (new PayrollController)->periods(),
    'payroll/roster'     => (new PayrollController)->roster(),
    'payroll/items'      => (new PayrollController)->items(),
    'payroll/attendance' => (new PayrollController)->attendance(),
    'payroll/changes'    => (new PayrollController)->changes(),
    'payroll/import'     => (new PayrollController)->importAttendance(),
    'payroll/calculate'  => (new PayrollController)->calculateAndSave(),
    'payroll/run'        => (new PayrollController)->run(),
    'payroll/lock'       => (new PayrollController)->lockPeriod(),
    'payroll/pay'        => (new PayrollController)->payPeriod(),
    'payroll/bank-account' => (new PayrollController)->saveBankAccount(),
    'payroll/export' => (new PayrollController)->exportExcel(),
    'payroll/export-bank-transfers' => (new PayrollController)->exportBankTransfers(),
    'payroll/extras'            => (new PayrollController)->extras(),
    'payroll/extras/delete'     => (new PayrollController)->deleteExtra(),
    'payroll/prior-adjustments' => (new PayrollController)->priorAdjustment(),
    'payroll/overtime-check'    => (new PayrollController)->overtimeCheck(),
    'employee/overtime-requests'        => (new OvertimeRequestController)->employee(),
    'employee/overtime-requests/cancel' => (new OvertimeRequestController)->cancel(),
    'overtime/requests'                 => (new OvertimeRequestController)->index(),
    'overtime/review'                   => (new OvertimeRequestController)->review(),
    'overtime/totals'                   => (new OvertimeRequestController)->totals(),
    'overtime/late'                     => (new OvertimeRequestController)->late(),
    'employee/work-location'            => (new WorkLocationController)->employee(),
    'employee/work-location/cancel'     => (new WorkLocationController)->cancel(),
    'work-location/requests'            => (new WorkLocationController)->index(),
    'work-location/review'              => (new WorkLocationController)->review(),
    'employee/work-reports'             => (new WeeklyReportController)->employee(),
    'work-reports/missing'              => (new WeeklyReportController)->missing(),
    'attendance/face/status'            => (new FaceAttendanceController)->status(),
    'attendance/face/enroll'            => (new FaceAttendanceController)->enroll(),
    'attendance/punch'                  => (new FaceAttendanceController)->punch(),
    'attendance/face/reset'             => (new FaceAttendanceController)->reset(),
    'attendance/otp/request'            => (new OtpAttendanceController)->request(),
    'attendance/otp/verify'             => (new OtpAttendanceController)->verify(),
    'attendance/remote/checkout'        => (new OtpAttendanceController)->checkout(),
    'chat/ask'                          => (new ChatController)->ask(),
    'chat/new'                          => (new ChatController)->new(),
    'chat/conversations'                => (new ChatController)->conversations(),
    'chat/messages'                     => (new ChatController)->messages(),
    'chat/delete'                       => (new ChatController)->delete(),
    'chat/feedback'                     => (new ChatController)->feedback(),
    'chat/feedback-report'              => (new ChatController)->feedbackReport(),
    'office/networks'                   => (new FaceAttendanceController)->offices(),
    'payroll/payslip' => (new PayrollController)->payslip(),
    'payroll/payslip/download' => (new PayrollController)->downloadPayslip(),

    default              => json_response(404, null, 'Không tìm thấy API: ' . $action),
};
