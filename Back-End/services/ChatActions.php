<?php

require_once __DIR__ . '/GeminiClient.php';
require_once __DIR__ . '/LeavePolicy.php';
require_once __DIR__ . '/../models/LeaveRequestModel.php';
require_once __DIR__ . '/../models/UserModel.php';

/**
 * Poly AI soạn đơn nghỉ phép theo lời người dùng. KHÔNG tự gửi đơn:
 *  - Gemini chỉ nhận CÂU NÓI của người dùng và ngày hôm nay, để tách loại nghỉ, ngày bắt đầu, ngày kết thúc.
 *  - Mọi kiểm tra (quy tắc nghỉ, trùng ngày, quỹ phép) làm ở máy chủ, với dữ liệu của chính người đăng nhập.
 *  - Trả về một "thẻ nháp" để người dùng xem, nhập lý do, rồi bấm gửi. Gửi đi qua API đơn nghỉ hiện có.
 */
final class ChatActions
{
    private const LEAVE_LABELS = [
        'ANNUAL' => 'nghỉ phép năm',
        'SICK' => 'nghỉ ốm đau',
        'UNPAID' => 'nghỉ không hưởng lương',
    ];

    /** Câu nói có ý định tạo đơn nghỉ không (không phải câu hỏi về chính sách hay quỹ phép). */
    public static function isLeaveRequest(string $question): bool
    {
        return (bool) preg_match('/xin nghỉ|đăng ký nghỉ|tạo đơn nghỉ|làm đơn nghỉ|nộp đơn nghỉ|xin phép nghỉ|xin nghỉ phép|đăng ký nghỉ phép|tạo đơn nghỉ phép/u', mb_strtolower($question));
    }

    /**
     * Soạn nháp đơn nghỉ. Trả về ['answer' => string, 'action' => ?array].
     * action (khi đủ thông tin và hợp lệ): {type, label, leave_type, start_date, end_date, days, remaining}.
     * Ném RuntimeException nếu Gemini lỗi.
     * @return array{answer: string, action: ?array}
     */
    public static function draftLeave(int $userId, string $question, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $data = GeminiClient::json(self::EXTRACT_PROMPT, "Hôm nay: {$today}\nCâu nói: {$question}", self::SCHEMA);

        $type = (string) ($data['type'] ?? 'UNKNOWN');
        if ($type === 'OTHER') {
            return ['answer' => 'Nghỉ việc riêng hưởng lương cần chọn sự kiện theo Điều 115 Bộ luật Lao động. Bạn tạo đơn trong mục Nghỉ phép của menu để chọn sự kiện.', 'action' => null];
        }
        if (!isset(self::LEAVE_LABELS[$type])) {
            $type = 'ANNUAL';
        }
        $start = self::validDate($data['start_date'] ?? null);
        if ($start === null) {
            return ['answer' => 'Bạn muốn nghỉ từ ngày nào? Hãy nói rõ ngày, ví dụ "xin nghỉ phép từ 10/12 đến 11/12".', 'action' => null];
        }
        $end = self::validDate($data['end_date'] ?? null) ?? $start;

        [$error, $days] = LeavePolicy::validate([
            'type' => $type,
            'start_date' => $start,
            'end_date' => $end,
            'reason' => 'Lý do sẽ nhập ở bước xác nhận',
        ], $today);
        if ($error) {
            return ['answer' => "Chưa tạo được đơn: {$error}. Bạn điều chỉnh ngày rồi thử lại.", 'action' => null];
        }

        $model = new LeaveRequestModel();
        if ($model->hasOverlap($userId, $start, $end)) {
            return ['answer' => 'Khoảng ngày này trùng với một đơn đang chờ duyệt hoặc đã duyệt. Bạn xem lại mục Nghỉ phép.', 'action' => null];
        }

        $remaining = null;
        if ($type === 'ANNUAL') {
            $year = (int) substr($start, 0, 4);
            $user = (new UserModel())->findById($userId);
            $quota = LeavePolicy::annualQuota($user['joined_at'] ?? null, $year);
            $usage = $model->annualUsage($userId, $year);
            $remaining = max(0.0, (float) $quota - $usage['used'] - $usage['pending']);
            if (count($days) > $remaining) {
                return [
                    'answer' => sprintf('Đơn này cần %d ngày nhưng bạn chỉ còn %s ngày phép năm. Bạn có thể chọn nghỉ không hưởng lương hoặc giảm số ngày.', count($days), self::num($remaining)),
                    'action' => null,
                ];
            }
        }

        $label = self::LEAVE_LABELS[$type];
        $range = $start === $end
            ? date('d/m/Y', strtotime($start))
            : date('d/m/Y', strtotime($start)) . ' đến ' . date('d/m/Y', strtotime($end));
        $answer = "Tôi đã soạn đơn {$label} {$range} (" . count($days) . ' ngày làm việc). Bạn nhập lý do rồi bấm Gửi đơn. Đơn chỉ được gửi khi bạn xác nhận.';
        if ($remaining !== null) {
            $answer .= ' Sau đơn này, bạn còn ' . self::num($remaining - count($days)) . ' ngày phép năm.';
        }

        return [
            'answer' => $answer,
            'action' => [
                'type' => 'leave',
                'label' => $label,
                'leave_type' => $type,
                'start_date' => $start,
                'end_date' => $end,
                'days' => count($days),
                'remaining' => $remaining,
            ],
        ];
    }

    /** Lấy YYYY-MM-DD từ chuỗi AI trả về (đôi khi kèm giờ, ví dụ 2026-12-28T00:00:00Z); sai định dạng thì null. */
    private static function validDate(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^(\d{4}-\d{2}-\d{2})/', $value, $m)) {
            return null;
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $m[1]);
        return $d && $d->format('Y-m-d') === $m[1] ? $m[1] : null;
    }

    private static function num(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
    }

    private const EXTRACT_PROMPT = <<<TXT
Bạn trích xuất thông tin đơn nghỉ từ câu nói của nhân viên tiếng Việt. Chỉ dùng đúng câu nói và ngày hôm nay được cung cấp.
- type: ANNUAL nếu nghỉ phép năm hoặc không nói rõ loại; SICK nếu nghỉ ốm; UNPAID nếu nghỉ không lương; OTHER nếu nghỉ việc riêng có lương (kết hôn, tang lễ).
- start_date, end_date: YYYY-MM-DD. Đổi "thứ Hai tuần sau", "ngày mai" hay "10/12" thành ngày cụ thể theo ngày hôm nay. Nếu không đủ thông tin thì để null.
- reason: lý do nếu người nói có nêu, nếu không thì null. Không tự bịa lý do.
Không suy đoán thông tin ngoài câu nói.
TXT;

    private const SCHEMA = [
        'type' => 'OBJECT',
        'properties' => [
            'type' => ['type' => 'STRING', 'enum' => ['ANNUAL', 'SICK', 'UNPAID', 'OTHER', 'UNKNOWN']],
            'start_date' => ['type' => 'STRING', 'nullable' => true],
            'end_date' => ['type' => 'STRING', 'nullable' => true],
            'reason' => ['type' => 'STRING', 'nullable' => true],
        ],
        'required' => ['type'],
    ];
}
