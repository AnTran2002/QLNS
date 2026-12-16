<?php

require_once __DIR__ . '/../models/ProbationModel.php';
require_once __DIR__ . '/../models/ContractDocumentModel.php';

/**
 * Xét kết quả thử việc (HR). Chỉ xét sau khi hết thời gian thử việc ghi trong hợp đồng.
 */
class ProbationController
{
    /** GET employees/probation — danh sách nhân viên đang thử việc và trạng thái xét. */
    public function index()
    {
        if (!require_method('GET') || !require_permission('HR')) {
            return;
        }
        $docs = new ContractDocumentModel();
        $rows = array_map(fn ($r) => $this->format($r, $docs), (new ProbationModel())->employees());
        json_response(200, $rows, 'Lấy danh sách nhân viên thử việc thành công');
    }

    /** POST employees/probation/review (JSON: user_id, decision PASS|FAIL, note?) */
    public function review()
    {
        if (!require_method('POST') || !require_permission('HR')) {
            return;
        }
        $in = read_json_body() ?? [];
        $userId = (int) ($in['user_id'] ?? 0);
        $decision = (string) ($in['decision'] ?? '');
        if (!in_array($decision, ['PASS', 'FAIL'], true)) {
            return json_response(422, null, 'Kết quả xét phải là ĐẠT hoặc KHÔNG ĐẠT');
        }
        $model = new ProbationModel();
        $rows = $model->employees($userId);
        $row = $rows[0] ?? null;
        if (!$row) {
            return json_response(409, null, 'Nhân viên không còn ở trạng thái thử việc');
        }
        if (!$row['contract_id']) {
            return json_response(422, null, 'Nhân viên chưa có hợp đồng thử việc đang hiệu lực');
        }
        if ((int) $row['probation_days'] === 0) {
            return json_response(422, null, 'Hợp đồng ghi thời gian thử việc 0 ngày nhưng nhân viên đang ở trạng thái thử việc. Kiểm tra lại hợp đồng trước khi xét.');
        }
        if (!$row['ended']) {
            return json_response(409, null, 'Chưa hết thời gian thử việc, chưa thể xét (đến ' . date('d/m/Y', strtotime($row['probation_end'])) . ')');
        }
        if ($row['last_decision'] === 'PASS') {
            return json_response(409, null, 'Nhân viên này đã được xét ĐẠT');
        }
        $note = mb_substr(trim((string) ($in['note'] ?? '')), 0, 1000) ?: null;
        $model->review($userId, (int) $row['contract_id'], $decision, $note, (int) $_SESSION['user_id']);
        $updated = $model->employees($userId);
        $msg = $decision === 'PASS'
            ? 'Đã ghi nhận ĐẠT. Có thể tạo hợp đồng chính thức.'
            : 'Đã ghi nhận KHÔNG ĐẠT. Việc chấm dứt thử việc làm theo quy trình riêng.';
        json_response(200, $this->format($updated[0] ?? $row, new ContractDocumentModel()), $msg);
    }

    private function format(array $r, ContractDocumentModel $docs): array
    {
        $ended = (bool) $r['ended'];
        return [
            'id' => (int) $r['id'],
            'employee_code' => $r['employee_code'],
            'full_name' => $r['full_name'],
            'email' => $r['email'],
            'department' => $r['department'],
            'position' => $r['position'],
            'contract_id' => $r['contract_id'] !== null ? (int) $r['contract_id'] : null,
            'start_date' => $r['start_date'],
            'probation_days' => $r['probation_days'] !== null ? (int) $r['probation_days'] : null,
            'probation_end' => $r['probation_end'],
            'ended' => $ended,
            'last_decision' => $r['last_decision'],
            'last_reviewed_at' => $r['last_reviewed_at'],
            'last_note' => $r['last_note'],
            'can_review' => $r['contract_id'] !== null && $ended && $r['last_decision'] !== 'PASS',
            'can_create_official' => $r['last_decision'] === 'PASS' && !$docs->hasPendingForUser((int) $r['id']),
            'prefill' => $r['contract_id'] !== null ? ProbationModel::prefill($r) : null,
        ];
    }
}
