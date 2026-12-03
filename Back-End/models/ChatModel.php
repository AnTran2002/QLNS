<?php

require_once __DIR__ . '/BaseModel.php';

/** Lịch sử hội thoại Poly AI (migration 028). Mọi truy vấn đều giới hạn theo user_id. */
class ChatModel extends BaseModel
{
    public function pdo(): PDO
    {
        return $this->db;
    }

    public function createConversation(int $userId, string $title): int
    {
        $this->db->prepare('INSERT INTO chat_conversations (user_id, title) VALUES (:u, :t)')
            ->execute(['u' => $userId, 't' => mb_substr($title, 0, 120)]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Thêm tin nhắn, trả về id. Cột sources (JSON) giữ thông tin phụ của câu trả lời:
     * route (đường xử lý), intent, feedback (up/down) và action (thẻ nháp đơn nghỉ).
     */
    public function addMessage(int $conversationId, string $role, string $content, ?array $sources = null): int
    {
        $this->db->prepare('INSERT INTO chat_messages (conversation_id, role, content, sources) VALUES (:c, :r, :m, :s)')
            ->execute([
                'c' => $conversationId,
                'r' => $role,
                'm' => $content,
                's' => $sources === null ? null : json_encode($sources, JSON_UNESCAPED_UNICODE),
            ]);
        $id = (int) $this->db->lastInsertId();
        $this->db->prepare('UPDATE chat_conversations SET updated_at = CURRENT_TIMESTAMP WHERE id = :c')->execute(['c' => $conversationId]);
        return $id;
    }

    /**
     * Ghi phản hồi 👍 (up) / 👎 (down) cho một câu trả lời của chính người dùng. null = bỏ phản hồi.
     * Trả về số dòng được cập nhật (0 nếu không phải tin nhắn trợ lý của người này).
     */
    public function setFeedback(int $userId, int $messageId, ?string $rating): int
    {
        $expr = $rating === null
            ? "JSON_REMOVE(COALESCE(m.sources, JSON_OBJECT()), '\$.feedback')"
            : "JSON_SET(COALESCE(m.sources, JSON_OBJECT()), '\$.feedback', :r)";
        $stmt = $this->db->prepare(
            "UPDATE chat_messages m JOIN chat_conversations c ON c.id = m.conversation_id
             SET m.sources = {$expr}
             WHERE m.id = :id AND c.user_id = :u AND m.role = 'assistant'"
        );
        $params = ['id' => $messageId, 'u' => $userId];
        if ($rating !== null) {
            $params['r'] = $rating;
        }
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    /**
     * Thống kê phản hồi theo đường xử lý (không có tên, không có nội dung câu hỏi).
     * @return array<int, array{route: string, up: int, down: int}>
     */
    public function feedbackByRoute(): array
    {
        $stmt = $this->db->query(
            "SELECT COALESCE(JSON_UNQUOTE(JSON_EXTRACT(sources, '\$.route')), 'khác') AS route,
                    SUM(JSON_UNQUOTE(JSON_EXTRACT(sources, '\$.feedback')) = 'up') AS up,
                    SUM(JSON_UNQUOTE(JSON_EXTRACT(sources, '\$.feedback')) = 'down') AS down
             FROM chat_messages
             WHERE role = 'assistant' AND JSON_EXTRACT(sources, '\$.feedback') IS NOT NULL
             GROUP BY route ORDER BY down DESC, route"
        );
        return array_map(fn (array $r) => ['route' => $r['route'], 'up' => (int) $r['up'], 'down' => (int) $r['down']], $stmt->fetchAll());
    }

    /**
     * Các câu trả lời 👎 gần đây kèm câu hỏi ngay trước đó. Chỉ lấy đường AI/chính sách:
     * câu hỏi về dữ liệu cá nhân (mẫu nội bộ) không đưa ra, để HR không đọc được lương hay chấm công của ai.
     * @return array<int, array{intent: ?string, question: ?string}>
     */
    public function recentDownvotedPolicyQuestions(int $limit = 30): array
    {
        $stmt = $this->db->prepare(
            "SELECT JSON_UNQUOTE(JSON_EXTRACT(m.sources, '\$.intent')) AS intent,
                    (SELECT p.content FROM chat_messages p
                      WHERE p.conversation_id = m.conversation_id AND p.role = 'user' AND p.id < m.id
                      ORDER BY p.id DESC LIMIT 1) AS question
             FROM chat_messages m
             WHERE m.role = 'assistant'
               AND JSON_UNQUOTE(JSON_EXTRACT(m.sources, '\$.feedback')) = 'down'
               AND JSON_UNQUOTE(JSON_EXTRACT(m.sources, '\$.route')) IN ('policy', 'ai')
             ORDER BY m.id DESC LIMIT " . (int) $limit
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** Đoạn chat của người dùng (mới nhất trước). */
    public function listConversations(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, title, updated_at FROM chat_conversations WHERE user_id = :u ORDER BY updated_at DESC, id DESC LIMIT 100'
        );
        $stmt->execute(['u' => $userId]);
        return $stmt->fetchAll();
    }

    /** Có thuộc về người dùng này không. */
    public function ownsConversation(int $userId, int $conversationId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM chat_conversations WHERE id = :c AND user_id = :u');
        $stmt->execute(['c' => $conversationId, 'u' => $userId]);
        return (bool) $stmt->fetchColumn();
    }

    public function messages(int $conversationId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, role, content, sources, created_at FROM chat_messages WHERE conversation_id = :c ORDER BY id'
        );
        $stmt->execute(['c' => $conversationId]);
        return array_map(function (array $r) {
            $r['id'] = (int) $r['id'];
            $r['sources'] = $r['sources'] === null ? null : json_decode((string) $r['sources'], true);
            return $r;
        }, $stmt->fetchAll());
    }

    /** Vài lượt hội thoại gần nhất của một đoạn chat, cũ → mới, để mô hình hiểu câu nối tiếp. */
    public function recentMessages(int $conversationId, int $limit = 8): array
    {
        $stmt = $this->db->prepare(
            'SELECT role, content FROM chat_messages WHERE conversation_id = :c ORDER BY id DESC LIMIT ' . (int) $limit
        );
        $stmt->execute(['c' => $conversationId]);
        return array_reverse($stmt->fetchAll());
    }

    /** Xoá đoạn chat của chính người dùng (tin nhắn xoá theo qua khoá ngoại). Trả về số dòng đã xoá. */
    public function deleteConversation(int $userId, int $conversationId): int
    {
        $stmt = $this->db->prepare("DELETE FROM chat_conversations WHERE id = :c AND user_id = :u");
        $stmt->execute(["c" => $conversationId, "u" => $userId]);
        return $stmt->rowCount();
    }
}
