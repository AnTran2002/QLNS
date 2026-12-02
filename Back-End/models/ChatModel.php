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

    public function addMessage(int $conversationId, string $role, string $content, ?array $sources = null): void
    {
        $this->db->prepare('INSERT INTO chat_messages (conversation_id, role, content, sources) VALUES (:c, :r, :m, :s)')
            ->execute([
                'c' => $conversationId,
                'r' => $role,
                'm' => $content,
                's' => $sources === null ? null : json_encode($sources, JSON_UNESCAPED_UNICODE),
            ]);
        $this->db->prepare('UPDATE chat_conversations SET updated_at = CURRENT_TIMESTAMP WHERE id = :c')->execute(['c' => $conversationId]);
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
