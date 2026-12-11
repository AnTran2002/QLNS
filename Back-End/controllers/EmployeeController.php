<?php

require_once __DIR__ . '/../services/ContractSalaryAdjustmentPolicy.php';
require_once __DIR__ . '/../services/PayrollInputs.php';
require_once __DIR__ . '/../models/UserProfileChangeModel.php';

class EmployeeController
{
    private const STATUSES = ['Nhân viên chính thức', 'Thử việc', 'Đã thôi việc'];
    /** Không được sửa qua hồ sơ: mã nhân viên, họ tên, email. */
    private const LOCKED_FIELDS = ['employee_code', 'full_name', 'email'];

    /* =====================================================================
     *  API CHO NHÂN VIÊN
     * ===================================================================== */

    /**
     * GET ?action=employee/dashboard — Dữ liệu cổng thông tin của nhân viên đang đăng nhập.
     */
    public function dashboard()
    {
        if (!require_auth()) {
            return;
        }

        $userId = $_SESSION['user_id'];

        $userModel     = new UserModel();
        $contractModel = new ContractModel();
        $payrollModel  = new PayrollModel();

        $user = $userModel->findById($userId);
        if (!$user) {
            return json_response(404, null, 'Không tìm thấy người dùng');
        }

        $contract = $contractModel->findByUserId($userId);
        $payroll  = $payrollModel->getItemsByUserId($userId);
        $period   = $payrollModel->getCurrentPeriod();
        $team     = $userModel->findByDepartment($user['department']);

        // Tổng hợp công từ bảng lương
        $totalActualDays = 0;
        $totalOtHours    = 0;
        foreach ($payroll as $item) {
            $totalActualDays += (float) $item['actual_days'];
            $totalOtHours    += (float) $item['ot_hours'];
        }

        // Lịch làm việc theo hợp đồng (số ngày/tuần, số giờ/ngày) — không mã cứng.
        $daysPerWeek  = (int) ($contract['working_days_per_week'] ?? 5) ?: 5;
        $hoursPerDay  = (float) ($contract['working_hours_per_day'] ?? 8) ?: 8;
        $endMinutes   = 8 * 60 + 30 + (int) round($hoursPerDay * 60) + 60; // 08:30 + giờ làm + 1 giờ nghỉ trưa
        $shift        = sprintf('08:30 - %02d:%02d', intdiv($endMinutes, 60), $endMinutes % 60);
        $workSchedule = [];
        foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as $i => $day) {
            $workSchedule[$day] = $i < $daysPerWeek ? $shift : 'Nghỉ tuần';
        }

        json_response(200, [
            'user_info' => [
                'id'            => (int) $user['id'],
                'full_name'     => $user['full_name'],
                'email'         => $user['email'],
                'employee_code' => $user['employee_code'],
                'roles'         => $userModel->getAccessRoles((int) $userId),
                'department'    => $user['department'],
                'position'      => $user['position'],
                'status'        => $user['status'],
                'joined_at'     => $user['joined_at'],
                'avatar'        => $user['avatar'] ?? null,
            ],
            'contract' => $contract ? [
                'id'               => (int) $contract['id'],
                'base_salary'      => (float) $contract['base_salary'],
                'insurance_salary' => (float) $contract['insurance_salary'],
                'allowance'        => (float) $contract['allowance'],
                'dependents_count' => (int) $contract['dependents_count'],
                'created_at'       => $contract['created_at'],
                'contract_number'  => $contract['contract_number'] ?? null,
                'contract_type'    => $contract['contract_type'] ?? null,
                'start_date'       => $contract['start_date'] ?? null,
                'end_date'         => $contract['end_date'] ?? null,
                'probation_days'   => (int) ($contract['probation_days'] ?? 0),
                'probation_salary_rate' => (float) ($contract['probation_salary_rate'] ?? 1),
                'job_title'        => $contract['job_title'] ?? null,
                'working_hours_per_day' => $contract['working_hours_per_day'] !== null ? (float) $contract['working_hours_per_day'] : null,
                'working_days_per_week' => $contract['working_days_per_week'] !== null ? (int) $contract['working_days_per_week'] : null,
                'annual_leave_days' => $contract['annual_leave_days'] !== null ? (int) $contract['annual_leave_days'] : null,
                'payment_method'   => $contract['payment_method'] ?? null,
                'pay_day'          => $contract['pay_day'] !== null ? (int) $contract['pay_day'] : null,
                'commitments'      => $contract['commitments'] ?? null,
                'signed_date'      => $contract['signed_date'] ?? null,
            ] : null,
            'payroll_history' => array_map([$this, 'formatPayrollItem'], $payroll),
            'attendance_summary' => [
                'total_actual_days' => $totalActualDays,
                'total_ot_hours'    => $totalOtHours,
            ],
            'current_period' => $period ?: null,
            'work_schedule'  => $workSchedule,
            'team_members'   => array_map(fn ($m) => [
                'id'            => (int) $m['id'],
                'employee_code' => $m['employee_code'],
                'full_name'     => $m['full_name'],
                'email'         => $m['email'],
                'position'      => $m['position'],
                'status'        => $m['status'],
                'joined_at'     => $m['joined_at'],
                'avatar'        => $m['avatar'] ?? null,
            ], $team),
        ], 'Lấy dữ liệu dashboard thành công');
    }

    /**
     * GET ?action=employee/attendance&month=YYYY-MM — Chấm công theo ngày của nhân viên đang đăng nhập.
     * Không truyền month → tháng mới nhất có dữ liệu (hoặc tháng hiện tại).
     */
    public function attendance()
    {
        if (!require_auth()) {
            return;
        }

        $userId = (int) $_SESSION['user_id'];
        $model  = new AttendanceRecordModel();

        if (!$model->tableExists()) {
            return json_response(200, [
                'available' => false,
                'month'     => date('Y-m'),
                'months'    => [],
                'records'   => [],
            ], 'Chưa có bảng chấm công theo ngày — hãy chạy migration 004_avatar_daily_attendance.sql');
        }

        // Tháng hiện tại luôn có trong danh sách và là tháng mặc định, kể cả khi chưa có bản ghi chấm công.
        $currentMonth = date('Y-m');
        $months = array_values(array_unique(array_merge([$currentMonth], $model->monthsByUser($userId))));
        rsort($months);
        $month  = $_GET['month'] ?? null;
        if (!is_string($month) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $month = $currentMonth;
        }

        $stored = $model->findByUserAndMonth($userId, $month);
        $records = array_map(fn ($r) => [
            'id'          => (int) $r['id'],
            'work_date'   => $r['work_date'],
            'shift'       => $r['shift'],
            'shift_start' => substr($r['shift_start'], 0, 5),
            'shift_end'   => substr($r['shift_end'], 0, 5),
            'check_in'    => $r['check_in'] !== null ? substr($r['check_in'], 0, 5) : null,
            'check_out'   => $r['check_out'] !== null ? substr($r['check_out'], 0, 5) : null,
            // PRESENT/LATE không có giờ chấm là nghỉ không phép (cùng quy tắc với bảng lương).
            'status'      => AttendanceDayPolicy::effectiveStatus($r['status'], $r['check_in'], $r['check_out']),
            'work_hours'  => (float) $r['work_hours'],
            'ot_hours'    => (float) $r['ot_hours'],
            'note'        => $r['note'],
            'virtual'     => false,
        ], $stored);

        // Ngày làm việc không có bản ghi, không có phiếu nghỉ/từ xa/công tác đã duyệt: hiển thị là vắng không phép.
        // Chỉ hiển thị, không ghi vào CSDL. Cùng nguồn với bảng lương nên hai nơi luôn khớp.
        foreach ((new PayrollInputs($month))->unexcusedAbsentDates($userId) as $date) {
            $records[] = [
                'id'          => null,
                'work_date'   => $date,
                'shift'       => 'Ca hành chính',
                'shift_start' => '08:30',
                'shift_end'   => '17:30',
                'check_in'    => null,
                'check_out'   => null,
                'status'      => 'ABSENT',
                'work_hours'  => 0.0,
                'ot_hours'    => 0.0,
                'note'        => 'Vắng không phép: không có chấm công trong ngày',
                'virtual'     => true,
            ];
        }
        usort($records, fn ($a, $b) => strcmp($a['work_date'], $b['work_date']));

        json_response(200, [
            'available' => true,
            'month'     => $month,
            'months'    => $months,
            'records'   => $records,
        ], 'Lấy chấm công theo ngày thành công');
    }

    /* =====================================================================
     *  API CHO HR — quản lý nhân viên + hồ sơ
     * ===================================================================== */

    /**
     * GET ?action=employees — Danh sách nhân viên kèm hợp đồng mới nhất.
     */
    public function index()
    {
        if (!require_method('GET') || !require_permission('HR')) {
            return;
        }

        $rows = (new UserModel())->getAllWithContract();
        json_response(200, array_map([$this, 'formatEmployee'], $rows), 'Lấy danh sách nhân viên thành công');
    }

    /**
     * GET ?action=employees/show&id=1 — Chi tiết 1 nhân viên.
     */
    public function show()
    {
        if (!require_method('GET') || !require_permission('HR')) {
            return;
        }

        $id = $this->idFromQuery();
        if ($id === null) {
            return json_response(400, null, 'Thiếu hoặc sai tham số id');
        }

        $row = (new UserModel())->findWithContract($id);
        if (!$row) {
            return json_response(404, null, 'Không tìm thấy nhân viên');
        }

        json_response(200, $this->formatEmployee($row), 'Lấy thông tin nhân viên thành công');
    }

    /**
     * GET ?action=employee/payroll-estimate — Lương tạm tính theo tiến trình tháng hiện tại
     * (chấm công, OT, phép, lễ đến hôm nay) + dự kiến cả tháng nếu đi làm đủ các ngày còn lại.
     */
    public function payrollEstimate()
    {
        if (!require_method('GET') || !require_auth()) {
            return;
        }
        $userId = (int) $_SESSION['user_id'];
        $month  = $_GET['month'] ?? date('Y-m');
        if (!is_string($month) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) || $month > date('Y-m')) {
            $month = date('Y-m');
        }

        $payrollModel = new PayrollModel();
        $row = $payrollModel->getPayrollInputsByUserIds([$userId], $month)[$userId] ?? null;
        if (!$row || $row['contract_id'] === null) {
            return json_response(404, null, 'Chưa có hợp đồng để tính lương');
        }

        $period = null;
        foreach ($payrollModel->getAllPeriods() as $p) {
            if ($p['month_year'] === $month) {
                $period = $p;
                break;
            }
        }

        $inputs = new PayrollInputs($month);
        // Công chuẩn luôn lấy từ lịch (cùng nguồn với bảng lương), không dùng số lưu của kỳ.
        $standardDays = $inputs->standardDays();
        $periodItem = $period && $period['status'] === 'DRAFT'
            ? $payrollModel->getByPeriodAndUser((int) $period['id'], $userId)
            : null;
        $otHours = $periodItem
            ? (float) $periodItem['ot_hours']
            : $inputs->otHours($userId);
        $toDate       = $inputs->calculate($row, $standardDays, $otHours);
        $remaining    = $inputs->remainingWorkdays();
        $projection   = $inputs->calculate($row, $standardDays, $otHours, $remaining);

        json_response(200, [
            'month'              => $month,
            'through_date'       => $inputs->throughDate(),
            'standard_days'      => $standardDays,
            'standard_days_source' => 'calendar',
            'worked_days'        => $inputs->actualDays($userId),
            'remaining_workdays' => $remaining,
            'ot_hours'           => $otHours,
            'holidays'           => $inputs->holidays(),
            'period'             => $period ? ['id' => (int) $period['id'], 'status' => $period['status']] : null,
            'to_date'            => $toDate,
            'projection'         => [
                'assumed_extra_days' => $remaining,
                'gross_salary'       => $projection['gross_salary'],
                'social_insurance'   => $projection['social_insurance'],
                'personal_tax'       => $projection['personal_tax'],
                'net_salary'         => $projection['net_salary'],
                'breakdown'          => $projection['breakdown'],
            ],
        ], 'Tính lương tạm tính thành công');
    }

    /** POST ?action=tutorial/complete — đánh dấu đã xem hướng dẫn lần đầu. */
    public function completeTutorial()
    {
        if (!require_method('POST') || !require_auth()) {
            return;
        }
        (new UserModel())->completeTutorial((int) $_SESSION['user_id']);
        json_response(200, ['tutorial_completed_at' => date('Y-m-d H:i:s')], 'Đã hoàn thành hướng dẫn');
    }

    /** POST ?action=tutorial/reset — xem lại hướng dẫn. */
    public function resetTutorial()
    {
        if (!require_method('POST') || !require_auth()) {
            return;
        }
        (new UserModel())->resetTutorial((int) $_SESSION['user_id']);
        json_response(200, ['tutorial_completed_at' => null], 'Đã bật lại hướng dẫn');
    }

    /**
     * PUT ?action=employees/update&id=1 — Cập nhật hồ sơ; không thay đổi thông tin lương.
     */
    public function update()
    {
        if (!require_method('PUT', 'POST') || !require_permission('HR')) {
            return;
        }

        $id = $this->idFromQuery();
        if ($id === null) {
            return json_response(400, null, 'Thiếu hoặc sai tham số id');
        }

        $userModel = new UserModel();
        $current = $userModel->findById($id);
        if (!$current) {
            return json_response(404, null, 'Không tìm thấy nhân viên');
        }

        $input = read_json_body();
        if ($input !== null && ContractSalaryAdjustmentPolicy::containsCompensationFields($input)) {
            return json_response(422, null, 'Thông tin lương chỉ được thay đổi qua điều chỉnh lương kèm lý do');
        }

        [$data, $error] = $this->validate($input);
        if ($error) {
            return json_response(422, null, $error);
        }

        // Lý do thay đổi là bắt buộc với mọi lần sửa hồ sơ (lưu kèm nhật ký).
        $reason = trim((string) ($input['reason'] ?? ''));
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            return json_response(422, null, 'Vui lòng nhập lý do thay đổi hồ sơ (10–500 ký tự)');
        }

        foreach (self::LOCKED_FIELDS as $field) {
            if ($data[$field] !== (string) $current[$field]) {
                return json_response(422, null, 'Mã nhân viên, họ tên và email không được sửa');
            }
        }

        // Phòng ban chỉ được chọn trong danh mục có sẵn (bảng departments), không tạo mới từ hồ sơ nhân viên.
        if ($data['department'] !== (string) $current['department']
            && !in_array($data['department'], (new BranchModel())->departments(), true)) {
            return json_response(422, null, 'Phòng ban không có trong danh mục. Chọn một phòng ban hiện có.');
        }

        if ($userModel->existsCodeOrEmail($data['employee_code'], $data['email'], $id)) {
            return json_response(409, null, 'Email hoặc mã nhân viên đã tồn tại');
        }

        // Ghi nhật ký từng trường thực sự thay đổi (cùng transaction với việc cập nhật).
        $changes = [];
        foreach (UserProfileChangeModel::TRACKED_FIELDS as $field) {
            $old = (string) ($current[$field] ?? '');
            $new = (string) ($data[$field] ?? '');
            if ($old !== $new) {
                $changes[] = ['field' => $field, 'old_value' => $old, 'new_value' => $new];
            }
        }

        try {
            $userModel->beginTransaction();
            $userModel->update($id, $data);
            if ($changes) {
                (new UserProfileChangeModel())->recordChanges($id, (int) $_SESSION['user_id'], $changes, $reason);
            }
            $userModel->commit();
        } catch (Throwable $e) {
            $userModel->rollBack();
            throw $e;
        }

        json_response(200, $this->formatEmployee($userModel->findWithContract($id)), 'Đã cập nhật nhân viên');
    }

    /**
     * GET ?action=employees/history&id=1 — Lịch sử chỉnh sửa hồ sơ của một nhân viên (HR).
     */
    public function history()
    {
        if (!require_method('GET') || !require_permission('HR')) {
            return;
        }

        $id = $this->idFromQuery();
        if ($id === null) {
            return json_response(400, null, 'Thiếu hoặc sai tham số id');
        }

        $rows = (new UserProfileChangeModel())->forUser($id);
        $items = array_map(fn ($r) => [
            'id'              => (int) $r['id'],
            'field'           => $r['field'],
            'old_value'       => $r['old_value'],
            'new_value'       => $r['new_value'],
            'reason'          => $r['reason'],
            'changed_at'      => $r['changed_at'],
            'changed_by'      => $r['changed_by'] !== null ? (int) $r['changed_by'] : null,
            'changed_by_name' => $r['changed_by_name'],
            'changed_by_code' => $r['changed_by_code'],
        ], $rows);
        json_response(200, $items, 'Lấy lịch sử chỉnh sửa thành công');
    }

    /**
     * DELETE ?action=employees/delete&id=1 — Xóa nhân viên (hợp đồng, bảng lương xóa theo).
     */
    public function destroy()
    {
        if (!require_method('DELETE', 'POST') || !require_permission('HR')) {
            return;
        }

        $id = $this->idFromQuery();
        if ($id === null) {
            return json_response(400, null, 'Thiếu hoặc sai tham số id');
        }
        if ($id === (int) $_SESSION['user_id']) {
            return json_response(409, null, 'Không thể xóa tài khoản đang đăng nhập');
        }
        if ((new PayrollModel())->userHasPublishedPayroll($id)) {
            return json_response(409, null, 'Không thể xóa nhân viên đã có kỳ lương khóa sổ hoặc đã thanh toán');
        }

        if (!(new UserModel())->delete($id)) {
            return json_response(404, null, 'Không tìm thấy nhân viên');
        }

        json_response(200, ['id' => $id], 'Đã xóa nhân viên');
    }

    /* =====================================================================
     *  Hàm hỗ trợ
     * ===================================================================== */

    private function idFromQuery(): ?int
    {
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }

    /**
     * Kiểm tra dữ liệu gửi lên. Trả về [dữ liệu đã chuẩn hóa, thông báo lỗi | null].
     */
    private function validate(?array $input): array
    {
        if ($input === null) {
            return [null, 'Dữ liệu JSON không hợp lệ'];
        }

        $text = fn ($key) => trim((string) ($input[$key] ?? ''));
        $data = [
            'employee_code' => $text('employee_code'),
            'full_name'     => $text('full_name'),
            'email'         => $text('email'),
            'department'    => $text('department'),
            'position'      => $text('position'),
            'status'        => $text('status') ?: 'Nhân viên chính thức',
            'joined_at'     => $text('joined_at') ?: date('Y-m-d'),
        ];

        foreach (['employee_code' => 20, 'full_name' => 100, 'email' => 100, 'department' => 100, 'position' => 100] as $key => $max) {
            if ($data[$key] === '') {
                return [null, "Trường {$key} không được để trống"];
            }
            if (mb_strlen($data[$key]) > $max) {
                return [null, "Trường {$key} tối đa {$max} ký tự"];
            }
        }
        if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            return [null, 'Email không hợp lệ'];
        }
        if (!in_array($data['status'], self::STATUSES, true)) {
            return [null, 'Trạng thái phải là: ' . implode(', ', self::STATUSES)];
        }
        $date = DateTime::createFromFormat('Y-m-d', $data['joined_at']);
        if (!$date || $date->format('Y-m-d') !== $data['joined_at']) {
            return [null, 'joined_at phải có dạng YYYY-MM-DD'];
        }

        if (isset($input['password']) && $input['password'] !== '') {
            if (mb_strlen((string) $input['password']) < 6) {
                return [null, 'Mật khẩu tối thiểu 6 ký tự'];
            }
            $data['password'] = (string) $input['password'];
        }

        return [$data, null];
    }

    /** Ép kiểu số để Front-End nhận number thay vì string. */
    private function formatEmployee(array $row): array
    {
        $roles = json_decode($row['access_roles'] ?? '[]', true);
        if (!is_array($roles)) {
            $roles = [];
        }

        return [
            'id'               => (int) $row['id'],
            'employee_code'    => $row['employee_code'],
            'full_name'        => $row['full_name'],
            'email'            => $row['email'],
            'roles'            => array_values(array_merge(['EMPLOYEE'], $roles)),
            'department'       => $row['department'],
            'position'         => $row['position'],
            'status'           => $row['status'],
            'joined_at'        => $row['joined_at'],
            'avatar'           => $row['avatar'] ?? null,
            'contract_id'      => $row['contract_id'] !== null ? (int) $row['contract_id'] : null,
            'contract_number'  => $row['contract_number'] ?? null,
            'contract_type'    => $row['contract_type'] ?? null,
            'start_date'       => $row['start_date'] ?? null,
            'end_date'         => $row['end_date'] ?? null,
            'base_salary'      => (float) ($row['base_salary'] ?? 0),
            'insurance_salary' => (float) ($row['insurance_salary'] ?? 0),
            'allowance'        => (float) ($row['allowance'] ?? 0),
            'dependents_count' => (int) ($row['dependents_count'] ?? 0),
        ];
    }

    private function formatPayrollItem(array $item): array
    {
        return [
            'id'               => (int) $item['id'],
            'period_id'        => (int) $item['period_id'],
            'month_year'       => $item['month_year'],
            'standard_days'    => (int) $item['standard_days'],
            'period_status'    => $item['period_status'],
            'actual_days'      => (float) $item['actual_days'],
            'ot_hours'         => (float) $item['ot_hours'],
            'gross_salary'     => (float) $item['gross_salary'],
            'social_insurance' => (float) $item['social_insurance'],
            'tax_deduction'    => (float) $item['tax_deduction'],
            'personal_tax'     => (float) $item['personal_tax'],
            'net_salary'       => (float) $item['net_salary'],
            'breakdown'        => $item['breakdown'] ?? null,
        ];
    }
}
