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
    public const INTENTS = ['attendance', 'leave', 'payslip', 'income', 'team', 'ot', 'remote', 'hr', 'hr_contacts', 'policy', 'smalltalk'];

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

    /**
     * Một lời gọi cho câu hỏi chính sách: vừa phân loại ý định, vừa trả lời theo tài liệu (nhanh hơn hai lời gọi riêng).
     * Trả về ['intent' => ..., 'month' => ?string, 'answer' => string]. Ném RuntimeException nếu Gemini lỗi.
     * @param array<int, array{role: string, content: string}> $history
     */
    public static function respond(string $question, array $history, string $context): array
    {
        $user = ($context !== '' ? "Tài liệu:\n{$context}\n" : '') . "Câu hỏi: {$question}";
        $data = GeminiClient::json(self::ANSWER_PROMPT, $user, self::ANSWER_SCHEMA, $history);
        $intent = (string) ($data['intent'] ?? '');
        if (!in_array($intent, self::INTENTS, true)) {
            throw new RuntimeException('Không đọc được ý định câu hỏi.');
        }
        return [
            'intent' => $intent,
            'month' => isset($data['month']) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $data['month']) ? (string) $data['month'] : null,
            'answer' => trim((string) ($data['answer'] ?? '')),
        ];
    }

    private const ANSWER_PROMPT = <<<TXT
Bạn là Poly AI, trợ lý của PeopleOS (hệ thống nhân sự và tiền lương tại Việt Nam).
Trả về JSON với ba trường intent, month và answer.
- intent: policy nếu câu hỏi về quy định hoặc cách làm trên hệ thống; smalltalk nếu là xã giao; còn lại chọn đúng loại dữ liệu cá nhân hoặc tổng hợp như hướng dẫn dưới đây.
- answer: nếu intent là policy hoặc smalltalk, viết câu trả lời thân thiện, ngắn gọn, bằng tiếng Việt, dựa vào phần Tài liệu. Nếu tài liệu chưa đủ, nói rõ và gợi ý liên hệ HR. Nếu câu hỏi ngoài chính sách và quy trình của hệ thống QLNS, trả lời: "Tôi chỉ hỗ trợ về chính sách và quy trình của hệ thống QLNS." Không tự đặt tên người và không đoán thông tin. Nếu intent là loại dữ liệu cá nhân hoặc tổng hợp, để answer là chuỗi rỗng.
- month: YYYY-MM nếu câu hỏi nêu tháng cụ thể, nếu không thì null.
Ý nghĩa intent cho dữ liệu: attendance (ngày công của chính người hỏi), leave (phép còn lại), payslip (phiếu lương đã chi), income (thu nhập tháng), team (đồng nghiệp cùng phòng), ot (làm thêm giờ đã duyệt của chính họ), remote (làm từ xa/công tác của chính họ), hr (số liệu tổng hợp, chỉ HR), hr_contacts (ai là HR để liên hệ).
Câu nối tiếp như "còn tháng 10 thì sao" thì lấy intent của lượt trước.
TXT;

    private const ANSWER_SCHEMA = [
        'type' => 'OBJECT',
        'properties' => [
            'intent' => ['type' => 'STRING', 'enum' => self::INTENTS],
            'month' => ['type' => 'STRING', 'nullable' => true],
            'answer' => ['type' => 'STRING'],
        ],
        'required' => ['intent', 'answer'],
    ];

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
- hr: số liệu tổng hợp của công ty: số nhân viên, và các mục đang chờ duyệt (hồ sơ hợp đồng nhân viên mới, đơn nghỉ phép, phiếu làm thêm giờ, phiếu từ xa/công tác). Chỉ dành cho HR
- hr_contacts: ai là người phụ trách nhân sự (HR) để liên hệ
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
