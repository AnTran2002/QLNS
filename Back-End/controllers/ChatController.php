<?php

require_once __DIR__ . '/../services/PolicyKnowledge.php';
require_once __DIR__ . '/../services/PolicyIndex.php';
require_once __DIR__ . '/../services/PolicyFacts.php';
require_once __DIR__ . '/../services/GeminiClient.php';
require_once __DIR__ . '/../services/PersonalAnswers.php';
require_once __DIR__ . '/../services/IntentParser.php';
require_once __DIR__ . '/../services/SmallTalk.php';
require_once __DIR__ . '/../services/ChatActions.php';
require_once __DIR__ . '/../models/ChatModel.php';
require_once __DIR__ . '/../models/UserModel.php';

/**
 * Poly AI — trợ lý của PeopleOS. Thứ tự xử lý một câu hỏi (nhanh nhất trước):
 *  1. Câu xã giao: mẫu, không gọi AI.
 *  2. Xin nghỉ phép: AI chỉ tách loại nghỉ và ngày; máy chủ kiểm tra và trả thẻ nháp để người dùng tự xác nhận.
 *  3. Câu hỏi về dữ liệu của chính người hỏi, số liệu tổng hợp (HR), liên hệ HR: nhận diện bằng từ khoá,
 *     trả lời bằng mẫu nội bộ, không gọi AI và không gửi dữ liệu ra ngoài.
 *  4. Còn lại: tìm tài liệu theo nghĩa, rồi MỘT lời gọi AI vừa phân loại vừa trả lời.
 *     Nếu AI cho biết đây là dữ liệu cá nhân thì dùng mẫu nội bộ.
 * Mỗi câu trả lời ghi lại đường xử lý (route) và ý định để HR xem phản hồi 👍/👎 theo nhóm.
 * Lịch sử đoạn chat được lưu theo người dùng.
 */
class ChatController
{
    private const PERSONAL_INTENTS = ['attendance', 'leave', 'payslip', 'income', 'team', 'ot', 'remote', 'hr', 'hr_contacts', 'late', 'today', 'report', 'insurance'];

    /** POST: tạo đoạn chat mới, có câu chào. */
    public function new()
    {
        if (!require_method('POST') || !require_auth()) {
            return;
        }
        $userId = (int) $_SESSION['user_id'];
        $id = $this->startConversation($userId);
        json_response(200, ['conversation_id' => $id, 'messages' => (new ChatModel())->messages($id)], 'Đã tạo đoạn chat mới');
    }

    /** GET: danh sách đoạn chat của người dùng. */
    public function conversations()
    {
        if (!require_method('GET') || !require_auth()) {
            return;
        }
        json_response(200, (new ChatModel())->listConversations((int) $_SESSION['user_id']), 'Lịch sử trò chuyện');
    }

    /** GET: tin nhắn của một đoạn chat (chỉ của chính người dùng). */
    public function messages()
    {
        if (!require_method('GET') || !require_auth()) {
            return;
        }
        $userId = (int) $_SESSION['user_id'];
        $id = filter_var($_GET['conversation_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $model = new ChatModel();
        if ($id === false || !$model->ownsConversation($userId, (int) $id)) {
            return json_response(404, null, 'Không tìm thấy đoạn chat');
        }
        json_response(200, $model->messages((int) $id), 'Tin nhắn của đoạn chat');
    }

    /** POST: xoá một đoạn chat của chính người dùng. Body: {conversation_id}. */
    public function delete()
    {
        if (!require_method('POST') || !require_auth()) {
            return;
        }
        $input = read_json_body() ?? [];
        $id = filter_var($input['conversation_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || $id === null) {
            return json_response(422, null, 'Thiếu conversation_id');
        }
        if ((new ChatModel())->deleteConversation((int) $_SESSION['user_id'], (int) $id) === 0) {
            return json_response(404, null, 'Không tìm thấy đoạn chat');
        }
        json_response(200, ['conversation_id' => (int) $id], 'Đã xoá đoạn chat');
    }

    /** POST: hỏi Poly AI. Body: {question, conversation_id?}. */
    public function ask()
    {
        if (!require_method('POST') || !require_auth()) {
            return;
        }
        $userId = (int) $_SESSION['user_id'];
        $input = read_json_body() ?? [];
        $question = trim((string) ($input['question'] ?? ''));
        $len = mb_strlen($question);
        if ($len < 5 || $len > 500) {
            return json_response(422, null, 'Câu hỏi cần từ 5 đến 500 ký tự');
        }

        $model = new ChatModel();
        $conversationId = filter_var($input['conversation_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($conversationId === false || $conversationId === null) {
            $conversationId = $this->startConversation($userId, $question);
        } elseif (!$model->ownsConversation($userId, (int) $conversationId)) {
            return json_response(404, null, 'Không tìm thấy đoạn chat');
        }
        $conversationId = (int) $conversationId;

        // Lịch sử trước câu hỏi này, để hiểu câu nối tiếp.
        $history = $model->recentMessages($conversationId);
        $model->addMessage($conversationId, 'user', $question);

        $user = (new UserModel())->findById($userId);
        $name = trim((string) ($user['full_name'] ?? '')) ?: 'bạn';

        $action = null;
        if (($reply = SmallTalk::reply($question, $name)) !== null) {
            $answer = $reply;
            $route = 'smalltalk';
            $intent = null;
        } elseif (ChatActions::isLeaveRequest($question)) {
            [$answer, $action] = $this->leaveDraft($userId, $question);
            $route = 'action';
            $intent = 'leave_request';
        } elseif (($intent = PersonalAnswers::classify($question)) !== null) {
            // Nhận diện bằng từ khoá: không cần AI.
            $answer = $this->personalAnswer($userId, $intent, $question, null);
            $route = 'template';
        } else {
            $result = $this->policyOrPersonal($userId, $question, $history);
            $answer = $result['answer'];
            $route = $result['route'];
            $intent = $result['intent'];
        }

        $meta = ['route' => $route, 'intent' => $intent];
        if ($action !== null) {
            $meta['action'] = $action;
        }
        $messageId = $model->addMessage($conversationId, 'assistant', $answer, $meta);

        json_response(200, [
            'conversation_id' => $conversationId,
            'message_id' => $messageId,
            'answer' => $answer,
            'sources' => [],
            'personal' => $route === 'template' || ($route === 'ai' && $intent !== null),
            'action' => $action,
        ], 'Poly AI trả lời');
    }

    /** POST: phản hồi 👍/👎 cho một câu trả lời. Body: {message_id, rating: "up"|"down"|null}. */
    public function feedback()
    {
        if (!require_method('POST') || !require_auth()) {
            return;
        }
        $input = read_json_body() ?? [];
        $messageId = filter_var($input['message_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $rating = $input['rating'] ?? null;
        if ($messageId === false || $messageId === null) {
            return json_response(422, null, 'Thiếu message_id');
        }
        if ($rating !== null && !in_array($rating, ['up', 'down'], true)) {
            return json_response(422, null, 'Phản hồi chỉ nhận up, down hoặc null');
        }
        if ((new ChatModel())->setFeedback((int) $_SESSION['user_id'], (int) $messageId, $rating) === 0) {
            return json_response(404, null, 'Không tìm thấy câu trả lời');
        }
        json_response(200, ['message_id' => (int) $messageId, 'rating' => $rating], 'Đã ghi nhận phản hồi');
    }

    /**
     * GET: số liệu phản hồi cho HR, không có tên người hỏi.
     * Gồm số 👍/👎 theo đường xử lý, các câu 👎 của đường AI/chính sách, và tình trạng chỉ mục tài liệu.
     */
    public function feedbackReport()
    {
        if (!require_method('GET') || !require_auth()) {
            return;
        }
        $userId = (int) $_SESSION['user_id'];
        if (!(new UserModel())->hasAccessRole($userId, 'HR')) {
            return json_response(403, null, 'Chỉ HR xem được báo cáo phản hồi');
        }
        $model = new ChatModel();
        $status = PolicyIndex::status(PolicyIndex::corpus());
        json_response(200, [
            'by_route' => $model->feedbackByRoute(),
            'recent_down_policy' => $model->recentDownvotedPolicyQuestions(),
            'policy_index' => $status,
        ], 'Báo cáo phản hồi Poly AI');
    }

    /**
     * Soạn nháp đơn nghỉ. Lỗi Gemini không làm hỏng cuộc trò chuyện: trả lời hướng dẫn tạo đơn thủ công.
     * @return array{0: string, 1: ?array}
     */
    private function leaveDraft(int $userId, string $question): array
    {
        try {
            $draft = ChatActions::draftLeave($userId, $question);
            return [$draft['answer'], $draft['action']];
        } catch (RuntimeException $e) {
            return ['Tôi chưa soạn được đơn lúc này. Bạn tạo đơn trong mục Nghỉ phép của menu nhé.', null];
        }
    }

    /**
     * Câu hỏi không nhận diện được bằng từ khoá: tìm tài liệu theo nghĩa, rồi một lời gọi AI
     * vừa phân loại vừa trả lời.
     * @param array<int, array{role: string, content: string}> $history
     * @return array{answer: string, route: string, intent: ?string}
     */
    private function policyOrPersonal(int $userId, string $question, array $history): array
    {
        // Tài liệu gồm SRS/README và quy tắc công khai sinh từ code (không có dữ liệu cá nhân).
        $corpus = PolicyIndex::corpus();
        // Không có mục nào đủ gần về nghĩa (hoặc lỗi embedding): dùng tìm theo từ khoá.
        $sections = PolicyIndex::search($corpus, $question) ?: PolicyKnowledge::rank($corpus, $question);
        $context = '';
        foreach ($sections as $s) {
            $context .= "### {$s['title']}\n{$s['body']}\n\n";
        }

        $priorTurns = array_map(fn (array $t) => ['role' => $t['role'], 'content' => $t['content']], $history);
        try {
            $result = IntentParser::respond($question, $priorTurns, $context);
        } catch (RuntimeException $e) {
            return ['answer' => $e->getMessage(), 'route' => 'ai', 'intent' => null];
        }

        if (in_array($result['intent'], self::PERSONAL_INTENTS, true)) {
            return [
                'answer' => $this->personalAnswer($userId, $result['intent'], $question, $result['month']),
                'route' => 'ai',
                'intent' => $result['intent'],
            ];
        }
        if ($result['answer'] === '') {
            return [
                'answer' => 'Tôi chưa tìm thấy nội dung liên quan trong tài liệu chính sách. Bạn thử hỏi cụ thể hơn, ví dụ về chấm công, làm thêm giờ, nghỉ phép, làm từ xa hoặc lương nhé.',
                'route' => 'policy',
                'intent' => $result['intent'],
            ];
        }
        return ['answer' => self::stripCitations($result['answer']), 'route' => 'policy', 'intent' => $result['intent']];
    }

    /** Câu trả lời mẫu nội bộ cho dữ liệu của người hỏi (tháng nêu rõ được ưu tiên, sau đó là kết quả AI). */
    private function personalAnswer(int $userId, string $intent, string $question, ?string $aiMonth): string
    {
        $model = new ChatModel();
        $isHr = (new UserModel())->hasAccessRole($userId, 'HR');
        $month = $this->explicitMonth($question) ?? $aiMonth ?? date('Y-m');
        return PersonalAnswers::answer($model->pdo(), $userId, $intent, $month, $isHr, $question);
    }

    /** Tạo đoạn chat mới với câu chào theo tên người dùng. */
    private function startConversation(int $userId, string $firstQuestion = 'Đoạn chat mới'): int
    {
        $model = new ChatModel();
        $user = (new UserModel())->findById($userId);
        $name = trim((string) ($user['full_name'] ?? '')) ?: 'bạn';
        $id = $model->createConversation($userId, $firstQuestion);
        $model->addMessage($id, 'assistant', "Chào {$name}, tôi là Poly AI, trợ lý nhỏ của PeopleOS. Bạn cần tôi hỗ trợ điều gì ?");
        return $id;
    }

    /** Xoá các dòng trích dẫn kiểu "Nguồn: ..." khỏi câu trả lời. */
    private static function stripCitations(string $text): string
    {
        $lines = array_filter(
            preg_split('/\R/u', $text),
            fn (string $line) => !preg_match('/^\s*(\*\*)?\s*nguồn\s*(\*\*)?\s*:/iu', $line)
        );
        return trim(implode("\n", $lines));
    }

    /** Tháng nêu rõ trong câu hỏi ("tháng 11", "tháng 11/2026"), hoặc null nếu không nêu. */
    private function explicitMonth(string $question): ?string
    {
        if (preg_match('/tháng\s*(\d{1,2})(?:\s*(?:\/|năm)\s*(\d{4}))?/u', mb_strtolower($question), $m)) {
            $n = (int) $m[1];
            if ($n >= 1 && $n <= 12) {
                return sprintf('%s-%02d', $m[2] ?? date('Y'), $n);
            }
        }
        return null;
    }
}
