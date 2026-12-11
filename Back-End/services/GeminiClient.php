<?php

$localConfig = __DIR__ . '/../configs/ai.local.php';
if (is_file($localConfig)) {
    require_once $localConfig;
}

require_once __DIR__ . '/OpenRouterClient.php';

/**
 * Cổng gọi mô hình cho trợ lý Poly AI: hội thoại nhiều lượt, đầu ra JSON theo lược đồ, và embedding.
 * Nhà cung cấp chọn bằng LLM_PROVIDER trong configs/env.php: 'gemini' (mặc định) hoặc 'openrouter'.
 * Gemini: khoá GEMINI_API_KEY, gửi qua header x-goog-api-key (không đưa vào URL).
 * Lỗi chi tiết chỉ ghi vào log, người dùng chỉ nhận thông báo chung.
 */
final class GeminiClient
{
    private const BASE = 'https://generativelanguage.googleapis.com/v1beta/models/';
    public const EMBED_MODEL = 'gemini-embedding-001';

    /** Nhà cung cấp đang dùng: 'gemini' hoặc 'openrouter'. */
    public static function provider(): string
    {
        return defined('LLM_PROVIDER') && LLM_PROVIDER === 'openrouter' ? 'openrouter' : 'gemini';
    }

    /** Tên model embedding đang dùng (đổi tên thì chỉ mục tự được tính lại). */
    public static function embedModel(): string
    {
        return self::provider() === 'openrouter' ? OpenRouterClient::embedModel() : self::EMBED_MODEL;
    }

    public static function configured(): bool
    {
        if (self::provider() === 'openrouter') {
            return OpenRouterClient::configured();
        }
        return defined('GEMINI_API_KEY') && GEMINI_API_KEY !== '';
    }

    private static function model(): string
    {
        return defined('GEMINI_MODEL') ? (string) GEMINI_MODEL : 'gemini-3.5-flash-lite';
    }

    /**
     * Hội thoại nhiều lượt. $history: [['role' => 'user'|'assistant', 'content' => string], ...] (cũ → mới).
     * Lượt cuối là $userMessage.
     * @throws RuntimeException khi không gọi được hoặc phản hồi rỗng
     */
    public static function chat(string $systemPrompt, array $history, string $userMessage): string
    {
        if (self::provider() === 'openrouter') {
            return OpenRouterClient::chat($systemPrompt, $history, $userMessage);
        }
        $data = self::post(self::model() . ':generateContent', [
            'systemInstruction' => ['parts' => [['text' => $systemPrompt]]],
            'contents' => self::contents($history, $userMessage),
            'generationConfig' => [
                'temperature' => 0.4,
                'maxOutputTokens' => 1024,
                'thinkingConfig' => ['thinkingLevel' => 'minimal'],
            ],
        ]);
        $text = self::text($data);
        if ($text === '') {
            error_log('[Gemini] phản hồi rỗng');
            throw new RuntimeException('Trợ lý không tạo được câu trả lời. Hãy diễn đạt lại câu hỏi.');
        }
        return $text;
    }

    /**
     * Đầu ra JSON đúng lược đồ $schema (OpenAPI-style). Trả về mảng đã giải mã.
     * @throws RuntimeException
     */
    public static function json(string $systemPrompt, string $userMessage, array $schema, array $history = []): array
    {
        if (self::provider() === 'openrouter') {
            return OpenRouterClient::json($systemPrompt, $userMessage, $schema, $history);
        }
        $contents = self::contents($history, $userMessage);
        $data = self::post(self::model() . ':generateContent', [
            'systemInstruction' => ['parts' => [['text' => $systemPrompt]]],
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => 0.2,
                'maxOutputTokens' => 1500,
                'responseMimeType' => 'application/json',
                'responseSchema' => $schema,
                'thinkingConfig' => ['thinkingLevel' => 'minimal'],
            ],
        ]);
        $decoded = json_decode(self::text($data), true);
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
        if (self::provider() === 'openrouter') {
            return OpenRouterClient::embed($texts, $attempts, $batchSize, $pauseMicros);
        }
        $vectors = [];
        // Lô nhỏ, nghỉ giữa các lô và thử lại khi vượt hạn mức theo phút (HTTP 429).
        foreach (array_chunk($texts, $batchSize) as $chunk) {
            $requests = array_map(fn (string $t) => [
                'model' => 'models/' . self::EMBED_MODEL,
                'content' => ['parts' => [['text' => $t]]],
                'taskType' => 'RETRIEVAL_DOCUMENT',
            ], $chunk);
            $data = self::withRetry(fn () => self::post(self::EMBED_MODEL . ':batchEmbedContents', ['requests' => $requests]), $attempts);
            foreach ($data['embeddings'] ?? [] as $e) {
                $vectors[] = array_map('floatval', $e['values'] ?? []);
            }
            usleep($pauseMicros);
        }
        if (count($vectors) !== count($texts)) {
            throw new RuntimeException('Số vector embedding không khớp.');
        }
        return $vectors;
    }

    /** Vector cho một câu hỏi (dùng để so khớp với tài liệu). */
    public static function embedQuery(string $text): array
    {
        if (self::provider() === 'openrouter') {
            return OpenRouterClient::embedQuery($text);
        }
        $data = self::withRetry(fn () => self::post(self::EMBED_MODEL . ':embedContent', [
            'model' => 'models/' . self::EMBED_MODEL,
            'content' => ['parts' => [['text' => $text]]],
            'taskType' => 'RETRIEVAL_QUERY',
        ]), 4);
        return array_map('floatval', $data['embedding']['values'] ?? []);
    }

    /** Thử lại có giãn cách (1s, 2s, 4s) khi gọi lỗi tạm thời; lỗi khác thì ném ngay. */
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
        // Lỗi tạm thời (429 vượt tốc độ, 503 quá tải): thử lại tối đa 3 lần, giãn cách 1s rồi 2s.
        for ($attempt = 1; ; $attempt++) {
            $ch = curl_init(self::BASE . $path);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 45,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . GEMINI_API_KEY],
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
                error_log('[Gemini] ' . $path . ' HTTP ' . $status . ' ' . $error . ' ' . substr((string) $raw, 0, 300));
                throw new RuntimeException('Trợ lý tạm thời không trả lời được. Thử lại sau.');
            }
            usleep($attempt * 1_000_000);
        }
    }

    /** Nội dung hội thoại: các lượt trước (cũ → mới) rồi tin nhắn hiện tại. */
    private static function contents(array $history, string $userMessage): array
    {
        $contents = [];
        foreach ($history as $turn) {
            $contents[] = [
                'role' => $turn['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => (string) $turn['content']]],
            ];
        }
        $contents[] = ['role' => 'user', 'parts' => [['text' => $userMessage]]];
        return $contents;
    }

    private static function text(array $data): string
    {
        $text = '';
        foreach ($data['candidates'][0]['content']['parts'] ?? [] as $part) {
            $text .= (string) ($part['text'] ?? '');
        }
        return trim($text);
    }
}
