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
    /** Độ tương đồng tối thiểu (cosine) để một mục được coi là liên quan. */
    public const MIN_SIMILARITY = 0.62;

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

        $picked = [];
        $chars = 0;
        foreach (array_slice($scored, 0, $max) as $item) {
            if ($item['score'] < self::MIN_SIMILARITY) {
                break;
            }
            $s = $sections[$item['i']];
            $len = mb_strlen($s['body']);
            if ($chars + $len > $maxChars) {
                $s['body'] = mb_substr($s['body'], 0, max(0, $maxChars - $chars));
                $len = mb_strlen($s['body']);
            }
            if ($len === 0) {
                break;
            }
            $picked[] = $s;
            $chars += $len;
        }
        return $picked;
    }

    /**
     * Vector cho từng mục, tính một lần rồi lưu vào storage/policy_index.json.
     * Khoá theo nội dung mục và tên mô hình, nên đổi tài liệu thì tự tính lại.
     * @return float[][]
     * @throws RuntimeException khi không gọi được embedding
     */
    /** Tài liệu chung cho trợ lý: SRS, README và quy tắc công khai sinh từ code (không có dữ liệu cá nhân). */
    public static function corpus(): array
    {
        $root = dirname(__DIR__, 2);
        return array_merge(
            PolicyKnowledge::load([$root . '/SRS.md', $root . '/README.md']),
            PolicyFacts::sections()
        );
    }

    /** Xây sẵn bộ nhớ đệm (dùng bởi script CLI, có thời gian thử lại dài hơn khi bị giới hạn tốc độ). */
    public static function build(array $sections, int $attempts = 8): void
    {
        self::index($sections, true, $attempts);
    }

    /** Đọc chỉ mục từ bộ nhớ đệm. Chỉ tự xây lại khi $allowBuild (script CLI); lúc hỏi đáp thì không, để tránh chậm và vượt hạn mức. */
    private static function index(array $sections, bool $allowBuild = true, int $attempts = 3): array
    {
        $texts = array_map(fn (array $s) => $s['title'] . "\n" . $s['body'], $sections);
        $key = hash('sha256', GeminiClient::EMBED_MODEL . "\n" . implode("\n\x1e", $texts));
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
        $vectors = GeminiClient::embed($texts, $attempts);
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
