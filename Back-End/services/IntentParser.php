<?php

require_once __DIR__ . '/GeminiClient.php';
require_once __DIR__ . '/PersonalAnswers.php';

/**
 * Hiểu ý định câu hỏi của Poly AI.
 * Gemini chỉ nhận CÂU HỎI (và câu hỏi trước đó để hiểu câu nối tiếp), không nhận dữ liệu cá nhân.
 * Trả về ý định và tháng được hỏi; nếu Gemini lỗi thì dùng bộ phân loại theo từ khoá.
 */
final class IntentParser
{
    public const INTENTS = ['attendance', 'leave', 'payslip', 'income', 'team', 'ot', 'remote', 'hr', 'policy', 'smalltalk'];

    /** @return array{intent: string, month: ?string, source: string} */
    public static function parse(string $question, ?string $previousQuestion = null): array
    {
        try {
            $context = $previousQuestion !== null ? "Câu hỏi trước của người dùng: {$previousQuestion}\n" : '';
            $data = GeminiClient::json(self::SYSTEM_PROMPT, $context . "Câu hỏi hiện tại: {$question}", self::SCHEMA);
            $intent = (string) ($data['intent'] ?? '');
            if (in_array($intent, self::INTENTS, true)) {
                $month = isset($data['month']) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $data['month'])
                    ? (string) $data['month']
                    : null;
                return ['intent' => $intent, 'month' => $month, 'source' => 'ai'];
            }
        } catch (RuntimeException $e) {
            // Rơi xuống bộ phân loại theo từ khoá.
        }
        return self::fallback($question, $previousQuestion);
    }

    /** Bộ phân loại theo từ khoá, dùng khi không gọi được Gemini. */
    public static function fallback(string $question, ?string $previousQuestion = null): array
    {
        $intent = PersonalAnswers::classify($question);
        if ($intent === null && $previousQuestion !== null && self::isFollowUp($question)) {
            $intent = PersonalAnswers::classify($previousQuestion);
        }
        return [
            'intent' => $intent ?? 'policy',
            'month' => null,
            'source' => 'keyword',
        ];
    }

    /** Câu nối tiếp ngắn, ví dụ "còn tháng 10 thì sao?". */
    public static function isFollowUp(string $question): bool
    {
        return (bool) preg_match('/(thì sao|còn .{0,12}(tháng|năm)|vậy|thế còn|tháng trước|tháng sau|năm ngoái)/u', mb_strtolower($question));
    }

    private const SYSTEM_PROMPT = <<<TXT
Bạn phân loại câu hỏi của nhân viên trong hệ thống nhân sự PeopleOS. Chỉ trả về JSON theo lược đồ.
intent (chọn đúng một giá trị):
- attendance: ngày công, đi làm, đi muộn của CHÍNH người hỏi
- leave: số ngày phép còn lại hoặc đã dùng của CHÍNH người hỏi
- payslip: phiếu lương gần nhất đã chi trả của CHÍNH người hỏi
- income: số tiền người hỏi làm được hoặc nhận được (thu nhập) trong tháng
- team: danh sách đồng nghiệp cùng phòng
- ot: giờ làm thêm đã duyệt của CHÍNH người hỏi
- remote: ngày làm từ xa hoặc công tác của CHÍNH người hỏi
- hr: số liệu tổng hợp của công ty (số nhân viên, số đơn đang chờ duyệt), chỉ dành cho HR
- policy: quy định, chính sách, cách làm trên hệ thống (không hỏi về dữ liệu của ai)
- smalltalk: chào hỏi, cảm ơn, xã giao
month: năm-tháng dạng YYYY-MM nếu câu hỏi nêu một tháng cụ thể (ví dụ "tháng 11" của năm hiện tại); null nếu không nêu.
Câu nối tiếp như "còn tháng 10 thì sao" thì lấy intent của câu hỏi trước.
TXT;

    private const SCHEMA = [
        'type' => 'OBJECT',
        'properties' => [
            'intent' => ['type' => 'STRING', 'enum' => self::INTENTS],
            'month' => ['type' => 'STRING', 'nullable' => true],
        ],
        'required' => ['intent'],
    ];
}
