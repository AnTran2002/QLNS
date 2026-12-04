<?php

require_once __DIR__ . '/../services/ContractSalaryAdjustmentPolicy.php';
require_once __DIR__ . '/../services/ContractAllowance.php';
require_once __DIR__ . '/../services/ContractAddendumPolicy.php';
require_once __DIR__ . '/../services/ContractRenewalPolicy.php';
require_once __DIR__ . '/../services/TerminationMinutesPolicy.php';
require_once __DIR__ . '/../services/ContractIntake.php';

class ContractController
{
    private ContractModel $contractModel;

    public function __construct()
    {
        $this->contractModel = new ContractModel();
    }

    /** GET ?action=contracts/expiring&days=30 — hợp đồng xác định thời hạn đã hoặc sắp hết hạn. */
    public function expiring()
    {
        if (!require_method('GET') || !require_permission('HR')) {
            return;
        }
        $days = filter_var($_GET['days'] ?? 30, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 365]]);
        if ($days === false) {
            return json_response(400, null, 'days phải là số nguyên từ 1 đến 365');
        }
        $today = new DateTimeImmutable('today');
        $rows = (new ContractAddendumModel())->expiringContracts(
            $today->format('Y-m-d'),
            $today->modify("+{$days} days")->format('Y-m-d')
        );
        json_response(200, $rows, 'Lấy danh sách hợp đồng sắp hết hạn thành công');
    }

    /**
     * POST ?action=contracts/renew {contract_id, contract_number, new_end_date?, reason}
     * Gia hạn hợp đồng xác định thời hạn (Điều 20 BLLĐ 2019): lần thứ ba trở đi thành không xác định thời hạn.
     */
    public function renew()
    {
        if (!require_method('POST') || !require_permission('HR')) {
            return;
        }
        $input = read_json_body() ?? [];
        $contractId = filter_var($input['contract_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($contractId === false) {
            return json_response(400, null, 'contract_id phải là số nguyên dương');
        }
        $number = trim((string) ($input['contract_number'] ?? ''));
        if ($number === '' || mb_strlen($number) > 50) {
            return json_response(422, null, 'Cần số hợp đồng mới (tối đa 50 ký tự)');
        }
        $reason = trim((string) ($input['reason'] ?? ''));
        $len = mb_strlen($reason, 'UTF-8');
        if ($len < 10 || $len > 500) {
            return json_response(422, null, 'Lý do gia hạn cần từ 10 đến 500 ký tự');
        }

        $model = new ContractAddendumModel();
        $old = $model->contractRow((int) $contractId);
        if (!$old) {
            return json_response(404, null, 'Không tìm thấy hợp đồng');
        }
        if ($old['status'] !== 'ACTIVE') {
            return json_response(409, null, 'Chỉ gia hạn hợp đồng đang hiệu lực');
        }
        if ($old['contract_type'] !== 'FIXED_TERM' || empty($old['end_date'])) {
            return json_response(409, null, 'Chỉ gia hạn hợp đồng xác định thời hạn');
        }

        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        $start = ContractRenewalPolicy::newStart((string) $old['end_date'], $today);
        // Đã ký 2 hợp đồng xác định thời hạn (kể cả hợp đồng này) thì lần gia hạn này thành không xác định thời hạn.
        $type = ContractRenewalPolicy::renewalType($model->countFixedTerm((int) $old['user_id']));
        $end = null;
        if ($type === 'FIXED_TERM') {
            $end = (string) ($input['new_end_date'] ?? '');
            if ($error = ContractRenewalPolicy::validateFixedEnd($start, $end)) {
                return json_response(422, null, $error);
            }
        }

        if ($model->contractNumberExists($number)) {
            return json_response(409, null, 'Số hợp đồng đã tồn tại');
        }

        try {
            $model->beginTransaction();
            $newId = $model->renew((int) $contractId, $type, $start, $end, $number, $today, $reason, (int) $_SESSION['user_id']);
            $model->commit();
        } catch (PDOException $e) {
            $model->rollBack();
            error_log($e->getMessage());
            return json_response(500, null, 'Không thể gia hạn hợp đồng do lỗi cơ sở dữ liệu');
        }

        $typeLabel = $type === 'INDEFINITE' ? 'không xác định thời hạn' : "xác định thời hạn đến {$end}";
        (new NotificationModel())->createForUser(
            (int) $old['user_id'],
            'CONTRACT_RENEWED',
            'Hợp đồng lao động đã được gia hạn',
            "Hợp đồng được gia hạn {$typeLabel}, bắt đầu từ {$start}.",
            '/nhan-vien/ho-so'
        );
        json_response(201, ['new_contract_id' => $newId, 'contract_type' => $type, 'start_date' => $start, 'end_date' => $end],
            $type === 'INDEFINITE'
                ? 'Đã ký 2 hợp đồng xác định thời hạn liên tiếp nên hợp đồng gia hạn chuyển sang không xác định thời hạn'
                : 'Đã gia hạn hợp đồng xác định thời hạn');
    }

    /** POST ?action=contracts/terminate {contract_id, termination_date, reason} — chấm dứt hợp đồng (HR). */
    public function terminate()
    {
        if (!require_method('POST') || !require_permission('HR')) {
            return;
        }
        // Gửi dạng multipart (có file biên bản) hoặc JSON (không kèm biên bản: sẽ bị từ chối).
        $input = !empty($_POST) ? $_POST : (read_json_body() ?? []);
        $contractId = filter_var($input['contract_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($contractId === false) {
            return json_response(400, null, 'contract_id phải là số nguyên dương');
        }
        $date = (string) ($input['termination_date'] ?? '');
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            return json_response(422, null, 'Ngày chấm dứt phải có dạng YYYY-MM-DD');
        }
        $reason = trim((string) ($input['reason'] ?? ''));
        $len = mb_strlen($reason, 'UTF-8');
        if ($len < 10 || $len > 500) {
            return json_response(422, null, 'Lý do chấm dứt cần từ 10 đến 500 ký tự');
        }

        // Biên bản chấm dứt đã ký của cả hai bên là bắt buộc.
        $companySigned = in_array((string) ($input['signed_by_company'] ?? ''), ['1', 'true'], true);
        $employeeSigned = in_array((string) ($input['signed_by_employee'] ?? ''), ['1', 'true'], true);
        $minutesFile = $_FILES['minutes'] ?? null;
        if ($error = TerminationMinutesPolicy::validate($minutesFile, $companySigned, $employeeSigned)) {
            return json_response(422, null, $error);
        }

        $model = new ContractAddendumModel();
        $state = $model->contractState((int) $contractId);
        if (!$state) {
            return json_response(404, null, 'Không tìm thấy hợp đồng');
        }
        if ($state['status'] === 'TERMINATED') {
            return json_response(409, null, 'Hợp đồng đã được chấm dứt trước đó');
        }
        try {
            [$minutesName, $minutesPath] = ContractIntake::storeScan($minutesFile);
        } catch (ContractIntakeException $e) {
            return json_response($e->getCode() ?: 422, null, $e->getMessage());
        }

        try {
            $model->beginTransaction();
            $model->terminate((int) $contractId, (int) $state['user_id'], $date, $reason, (int) $_SESSION['user_id'], [
                'filename' => $minutesName,
                'path' => $minutesPath,
                'company_signed' => $companySigned,
                'employee_signed' => $employeeSigned,
            ]);
            $model->commit();
        } catch (PDOException $e) {
            $model->rollBack();
            error_log($e->getMessage());
            return json_response(500, null, 'Không thể chấm dứt hợp đồng do lỗi cơ sở dữ liệu');
        }
        (new NotificationModel())->createForUser(
            (int) $state['user_id'],
            'CONTRACT_TERMINATED',
            'Hợp đồng lao động đã được chấm dứt',
            "Hợp đồng chấm dứt hiệu lực từ ngày {$date}. Liên hệ Nhân sự nếu cần thêm thông tin.",
            '/nhan-vien/ho-so'
        );
        json_response(200, ['contract_id' => (int) $contractId, 'termination_date' => $date], 'Đã chấm dứt hợp đồng');
    }

    /**
     * GET  ?action=contracts/addenda&contract_id=…  — lịch sử phụ lục.
     * POST ?action=contracts/addenda {contract_id, field, value, effective_date, reason} — thay đổi ngoài lương.
     */
    public function addenda()
    {
        if (!require_method('GET', 'POST') || !require_permission('HR')) {
            return;
        }
        $model = new ContractAddendumModel();

        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $contractId = filter_var($_GET['contract_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($contractId === false) {
                return json_response(400, null, 'Thiếu hoặc sai tham số contract_id');
            }
            return json_response(200, $model->listAddenda((int) $contractId), 'Lấy lịch sử phụ lục thành công');
        }

        $input = read_json_body() ?? [];
        $contractId = filter_var($input['contract_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($contractId === false) {
            return json_response(400, null, 'contract_id phải là số nguyên dương');
        }
        [$error, $values] = ContractAddendumPolicy::validate($input, (new DateTimeImmutable('today'))->format('Y-m-d'));
        if ($error !== null) {
            return json_response(422, null, $error);
        }

        $state = $model->contractState((int) $contractId);
        if (!$state) {
            return json_response(404, null, 'Không tìm thấy hợp đồng');
        }
        if ($state['status'] !== 'ACTIVE') {
            return json_response(409, null, 'Chỉ lập phụ lục cho hợp đồng đang hiệu lực');
        }
        if ($values['field'] === 'branch_id' && !$model->branchExists((int) $values['value'])) {
            return json_response(422, null, 'Chi nhánh không tồn tại');
        }

        try {
            $model->beginTransaction();
            if ($values['field'] === 'department') {
                (new BranchModel())->ensureDepartment((string) $values['value']);
            }
            $id = $model->applyAddendum($state, $values['field'], $values['value'], $values['effective_date'], $values['reason'], (int) $_SESSION['user_id']);
            $model->commit();
        } catch (PDOException $e) {
            $model->rollBack();
            error_log($e->getMessage());
            return json_response(500, null, 'Không thể lưu phụ lục do lỗi cơ sở dữ liệu');
        }
        json_response(201, ['id' => $id], 'Đã ghi nhận phụ lục hợp đồng');
    }

    /**
     * GET /api/contracts hoặc ?action=contracts
     * Lấy danh sách toàn bộ hợp đồng kèm thông tin nhân sự
     */
    public function index()
    {
        if (!require_method('GET') || !require_permission('HR')) {
            return;
        }

        try {
            $contracts = $this->contractModel->getAllWithUser();
            // Chi tiết phụ cấp từng khoản (JSON trong DB) → mảng số để Front-End hiển thị và sửa.
            foreach ($contracts as &$row) {
                $row['allowance_items'] = ContractAllowance::itemsFrom($row['allowance_items'] ?? null, (float) $row['allowance']);
            }
            unset($row);
            json_response(200, $contracts, 'Lấy danh sách hợp đồng thành công');
        } catch (Throwable $e) {
            error_log($e->getMessage());
            json_response(500, null, 'Lỗi lấy danh sách hợp đồng. Vui lòng thử lại sau.');
        }
    }

    /**
     * GET /api/contracts/{id} hoặc ?action=contracts/show&id={id}
     * Lấy chi tiết thông tin hợp đồng của 1 nhân viên
     */
    public function show($id = null)
    {
        if (!require_method('GET') || !require_permission('HR')) {
            return;
        }

        $id = $id ?? ($_GET['id'] ?? null);
        if (!$id || !is_numeric($id)) {
            return json_response(400, null, 'Thiếu hoặc sai tham số id hợp đồng');
        }

        try {
            $contract = $this->contractModel->findByIdWithUser((int) $id);
            if (!$contract) {
                return json_response(404, null, 'Không tìm thấy hợp đồng');
            }

            json_response(200, $contract, 'Lấy chi tiết hợp đồng thành công');
        } catch (Throwable $e) {
            error_log($e->getMessage());
            json_response(500, null, 'Lỗi lấy chi tiết hợp đồng. Vui lòng thử lại sau.');
        }
    }

    /** Không cho sửa trực tiếp thông tin lương của hợp đồng đã lưu. */
    public function update($id = null)
    {
        if (!require_method('PUT', 'POST', 'PATCH') || !require_permission('HR')) {
            return;
        }

        json_response(409, null, 'Không thể sửa trực tiếp hợp đồng; hãy tạo điều chỉnh lương kèm lý do');
    }

    /**
     * GET ?action=contracts/adjustments&contract_id=1
     * POST ?action=contracts/adjustments&contract_id=1
     */
    public function adjustments()
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (!in_array($method, ['GET', 'POST'], true)) {
            header('Allow: GET, POST');
            return json_response(405, null, 'Phương thức không được hỗ trợ');
        }
        if (!require_permission('HR')) {
            return;
        }

        $contractId = filter_var($_GET['contract_id'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($contractId === false) {
            return json_response(400, null, 'Thiếu hoặc sai tham số contract_id');
        }

        $model = new ContractSalaryAdjustmentModel();
        if ($method === 'GET') {
            if (!$this->contractModel->findByIdWithUser((int) $contractId)) {
                return json_response(404, null, 'Không tìm thấy hợp đồng');
            }
            return json_response(200, $model->getHistory((int) $contractId), 'Lấy lịch sử điều chỉnh lương thành công');
        }

        $input = read_json_body();
        if ($input === null) {
            return json_response(400, null, 'Dữ liệu JSON không hợp lệ');
        }

        [$error, $values] = ContractSalaryAdjustmentPolicy::validate($input);
        if ($error !== null) {
            return json_response(422, null, $error);
        }

        try {
            $today = new DateTimeImmutable('today');
            $adjustment = $model->create(
                (int) $contractId,
                $values,
                (int) $_SESSION['user_id'],
                $today->format('Y-m'),
                ContractSalaryAdjustmentPolicy::effectiveMonth($today)
            );
            if ($adjustment === null) {
                return json_response(404, null, 'Không tìm thấy hợp đồng');
            }
            $contract = $this->contractModel->findByIdWithUser((int) $contractId);
            if ($contract && !empty($contract['user_id'])) {
                (new NotificationModel())->createForUser(
                    (int) $contract['user_id'],
                    'SALARY_ADJUSTMENT',
                    'Thông tin lương đã được điều chỉnh',
                    "Hợp đồng lương sẽ áp dụng điều chỉnh mới từ tháng {$adjustment['effective_month']}.",
                    '/nhan-vien/ho-so'
                );
            }

            return json_response(201, $adjustment, 'Đã ghi nhận điều chỉnh lương');
        } catch (DomainException $e) {
            return json_response(422, null, $e->getMessage());
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return json_response(409, null, 'Hợp đồng đã có điều chỉnh lương cho tháng hiệu lực kế tiếp');
            }
            throw $e;
        }
    }
}
