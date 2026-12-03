<?php

require_once __DIR__ . '/GeminiClient.php';
require_once __DIR__ . '/PolicyKnowledge.php';
require_once __DIR__ . '/PolicyFacts.php';

/**
 * Chỉ mục tìm kiếm theo nghĩa cho tài liệu chính sách: embedding của từng mục, lưu bộ nhớ đệm trong storage/.
 * Nếu embedding lỗi, trả về null để nơi gọi dùng cách tìm theo từ khoá.
 */
final class PolicyIndex
{
    /**
     * Độ tương đồng tối thiểu (cosine) để một mục được coi là liên quan. Thang điểm khác nhau theo model:
     * Gemini cho câu liên quan khoảng 0,7–0,9; Perplexity (OpenRouter) khoảng 0,6–0,7 với câu liên quan và dưới 0,4 với câu không liên quan.
     */
    public static function minSimilarity(): float
    {
        return GeminiClient::provider() === 'openrouter' ? 0.45 : 0.62;
    }

    /**
     * Các mục liên quan nhất theo nghĩa, hoặc null nếu không dùng được embedding.
     * @param array<int, array{title: string, body: string}> $sections
     * @return array<int, array{title: string, body: string}>|null
     */
    public static function search(array $sections, string $question, int $max = PolicyKnowledge::MAX_SECTIONS, int $maxChars = PolicyKnowledge::MAX_CHARS): ?array
    {
        try {
            $index = self::index($sections, false);
            $query = GeminiClient::embedQuery($question);
        } catch (RuntimeException $e) {
            return null;
        }

        $scored = [];
        foreach ($index as $i => $vector) {
            $scored[] = ['score' => self::cosine($query, $vector), 'i' => $i];
        }
        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score']);

        $order = [];
        foreach ($scored as $item) {
            if ($item['score'] < self::minSimilarity()) {
                break;
            }
            $order[] = $item['i'];
        }
        return PolicyKnowledge::fill($sections, $order, $max, $maxChars);
    }

    /** Tài liệu chung cho trợ lý: SRS, README và quy tắc công khai sinh từ code (không có dữ liệu cá nhân). */
    public static function corpus(): array
    {
        $root = dirname(__DIR__, 2);
        return array_merge(
            PolicyKnowledge::load([$root . '/SRS.md', $root . '/README.md']),
            PolicyFacts::sections()
        );
    }

    /**
     * Chỉ mục có khớp với tài liệu hiện tại không. Không gọi API: chỉ so khoá nội dung.
     * Dùng cho script kiểm tra trước khi triển khai và cho kiểm thử.
     * @return array{has_cache: bool, fresh: bool}
     */
    public static function status(array $sections): array
    {
        $file = self::storageFile();
        if (!is_file($file)) {
            return ['has_cache' => false, 'fresh' => false];
        }
        $cached = json_decode((string) file_get_contents($file), true);
        $fresh = is_array($cached)
            && ($cached['key'] ?? null) === self::keyFor($sections)
            && count($cached['vectors'] ?? []) === count($sections);
        return ['has_cache' => true, 'fresh' => $fresh];
    }

    /** Khoá theo tên mô hình và nội dung từng mục: đổi tài liệu thì khoá đổi. */
    private static function keyFor(array $sections): string
    {
        $texts = array_map(fn (array $s) => $s['title'] . "\n" . $s['body'], $sections);
        return hash('sha256', GeminiClient::embedModel() . "\n" . implode("\n\x1e", $texts));
    }

    /**
     * Vector cho từng mục, tính một lần rồi lưu vào storage/policy_index.json.
     * Khoá theo nội dung mục và tên mô hình, nên đổi tài liệu thì tự tính lại.
     * @return float[][]
     * @throws RuntimeException khi không gọi được embedding
     */

    /** Xây sẵn bộ nhớ đệm (dùng bởi script CLI, có thời gian thử lại dài hơn khi bị giới hạn tốc độ). */
    public static function build(array $sections, int $attempts = 8): void
    {
        self::index($sections, true, $attempts);
    }

    /** Đọc chỉ mục từ bộ nhớ đệm. Chỉ tự xây lại khi $allowBuild (script CLI); lúc hỏi đáp thì không, để tránh chậm và vượt hạn mức. */
    private static function index(array $sections, bool $allowBuild = true, int $attempts = 3): array
    {
        $texts = array_map(fn (array $s) => $s['title'] . "\n" . $s['body'], $sections);
        $key = self::keyFor($sections);
        $file = self::storageFile();

        if (is_file($file)) {
            $cached = json_decode((string) file_get_contents($file), true);
            if (is_array($cached) && ($cached['key'] ?? null) === $key && count($cached['vectors'] ?? []) === count($texts)) {
                return $cached['vectors'];
            }
        }

        if (!$allowBuild) {
            throw new RuntimeException("Chỉ mục tìm kiếm chưa được cập nhật. Chạy: php Back-End/database/build_policy_index.php");
        }
        // Khi xây bằng CLI: lô nhỏ và nghỉ lâu hơn để không vượt hạn mức theo phút của embedding.
        $vectors = $allowBuild
            ? GeminiClient::embed($texts, $attempts, 4, 8_000_000)
            : GeminiClient::embed($texts, $attempts);
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0775, true);
        }
        file_put_contents($file, json_encode(['key' => $key, 'vectors' => $vectors]), LOCK_EX);
        return $vectors;
    }

    private static function storageFile(): string
    {
        return dirname(__DIR__) . '/storage/policy_index.json';
    }

    private static function cosine(array $a, array $b): float
    {
        $dot = 0.0;
        $na = 0.0;
        $nb = 0.0;
        $n = min(count($a), count($b));
        for ($i = 0; $i < $n; $i++) {
            $dot += $a[$i] * $b[$i];
            $na += $a[$i] * $a[$i];
            $nb += $b[$i] * $b[$i];
        }
        return ($na > 0 && $nb > 0) ? $dot / (sqrt($na) * sqrt($nb)) : 0.0;
    }
}
