<?php

/**
 * Gọi OpenRouter (API tương thích OpenAI) cho Poly AI: hội thoại, đầu ra JSON và embedding.
 * Được GeminiClient gọi khi LLM_PROVIDER = 'openrouter'. Khoá đọc từ OPENROUTER_API_KEY trong configs/env.php,
 * gửi qua header Authorization (không đưa vào URL). Lỗi chi tiết chỉ ghi vào log.
 */
final class OpenRouterClient
{
    private const BASE = 'https://openrouter.ai/api/v1/';

    public static function configured(): bool
    {
        return defined('OPENROUTER_API_KEY') && OPENROUTER_API_KEY !== '';
    }

    public static function chatModel(): string
    {
        return defined('OPENROUTER_MODEL') ? (string) OPENROUTER_MODEL : 'anthropic/claude-haiku-5.5';
    }

    public static function embedModel(): string
    {
        return defined('OPENROUTER_EMBED_MODEL') ? (string) OPENROUTER_EMBED_MODEL : 'perplexity/pplx-embed-v2-context-0.6b';
    }

    /** Hội thoại nhiều lượt; $history cũ → mới, lượt cuối là $userMessage. */
    public static function chat(string $systemPrompt, array $history, string $userMessage): string
    {
        $data = self::post('chat/completions', [
            'model' => self::chatModel(),
            'messages' => self::messages($systemPrompt, $history, $userMessage),
            'temperature' => 0.4,
            'max_tokens' => 1024,
        ]);
        $text = self::text($data);
        if ($text === '') {
            error_log('[OpenRouter] phản hồi rỗng');
            throw new RuntimeException('Trợ lý không tạo được câu trả lời. Hãy diễn đạt lại câu hỏi.');
        }
        return $text;
    }

    /**
     * Đầu ra JSON theo lược đồ $schema. Lược đồ được đưa vào lời nhắc hệ thống vì OpenRouter
     * không đảm bảo mọi model hỗ trợ lược đồ chặt; kết quả vẫn được kiểm tra ở nơi gọi.
     * @throws RuntimeException
     */
    public static function json(string $systemPrompt, string $userMessage, array $schema, array $history = []): array
    {
        $system = $systemPrompt . "\n\nChỉ trả về MỘT đối tượng JSON hợp lệ, không có chữ nào khác, đúng lược đồ sau:\n"
            . json_encode($schema, JSON_UNESCAPED_UNICODE);
        $data = self::post('chat/completions', [
            'model' => self::chatModel(),
            'messages' => self::messages($system, $history, $userMessage),
            'temperature' => 0.2,
            'max_tokens' => 1500,
            'response_format' => ['type' => 'json_object'],
        ]);
        $decoded = json_decode(self::unfence(self::text($data)), true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Không đọc được kết quả phân loại.');
        }
        return $decoded;
    }

    /**
     * Vector embedding cho danh sách văn bản (theo thứ tự).
     * @param string[] $texts
     * @return float[][]
     */
    public static function embed(array $texts, int $attempts = 3, int $batchSize = 20, int $pauseMicros = 1_500_000): array
    {
        $vectors = [];
        foreach (array_chunk($texts, $batchSize) as $chunk) {
            $data = self::withRetry(fn () => self::post('embeddings', self::embedPayload($chunk, 'document')), $attempts);
            $rows = $data['data'] ?? [];
            usort($rows, fn ($a, $b) => ($a['index'] ?? 0) <=> ($b['index'] ?? 0));
            foreach ($rows as $row) {
                $vectors[] = array_map('floatval', $row['embedding'] ?? []);
            }
            usleep($pauseMicros);
        }
        if (count($vectors) !== count($texts)) {
            throw new RuntimeException('Số vector embedding không khớp.');
        }
        return $vectors;
    }

    /** Vector cho một câu hỏi. */
    public static function embedQuery(string $text): array
    {
        $data = self::withRetry(fn () => self::post('embeddings', self::embedPayload([$text], 'query')), 4);
        return array_map('floatval', $data['data'][0]['embedding'] ?? []);
    }

    /**
     * Nội dung gửi embedding. Embedding của Perplexity bắt buộc input_type ("document" khi lập chỉ mục,
     * "query" khi hỏi); các model khác không nhận trường này nên chỉ thêm cho Perplexity.
     */
    private static function embedPayload(array $input, string $type): array
    {
        $payload = ['model' => self::embedModel(), 'input' => $input];
        if (str_starts_with(self::embedModel(), 'perplexity/')) {
            $payload['input_type'] = $type;
        }
        return $payload;
    }

    /** @return array<int, array{role: string, content: string}> */
    private static function messages(string $system, array $history, string $userMessage): array
    {
        $messages = [['role' => 'system', 'content' => $system]];
        foreach ($history as $turn) {
            $messages[] = ['role' => $turn['role'] === 'assistant' ? 'assistant' : 'user', 'content' => (string) $turn['content']];
        }
        $messages[] = ['role' => 'user', 'content' => $userMessage];
        return $messages;
    }

    private static function text(array $data): string
    {
        return trim((string) ($data['choices'][0]['message']['content'] ?? ''));
    }

    /** Bỏ hàng rào ```json ... ``` nếu model bọc kết quả. */
    private static function unfence(string $text): string
    {
        return preg_replace('/^```(?:json)?\s*|\s*```$/u', '', trim($text)) ?? $text;
    }

    private static function withRetry(callable $call, int $attempts = 3): array
    {
        for ($i = 1; ; $i++) {
            try {
                return $call();
            } catch (RuntimeException $e) {
                if ($i >= $attempts) {
                    throw $e;
                }
                usleep((int) (1_000_000 * 2 ** ($i - 1)));
            }
        }
    }

    /** @throws RuntimeException */
    private static function post(string $path, array $payload): array
    {
        if (!self::configured()) {
            throw new RuntimeException('Trợ lý chưa được cấu hình khoá API.');
        }
        for ($attempt = 1; ; $attempt++) {
            $ch = curl_init(self::BASE . $path);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 60,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . OPENROUTER_API_KEY],
            ]);
            $raw = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            if ($raw !== false && $status === 200) {
                return json_decode((string) $raw, true) ?: [];
            }
            $transient = $raw === false || in_array($status, [429, 503], true);
            if (!$transient || $attempt >= 3) {
                error_log('[OpenRouter] ' . $path . ' HTTP ' . $status . ' ' . $error . ' ' . substr((string) $raw, 0, 300));
                throw new RuntimeException('Trợ lý tạm thời không trả lời được. Thử lại sau.');
            }
            usleep($attempt * 1_000_000);
        }
    }
}
