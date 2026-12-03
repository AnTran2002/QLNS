<?php

/**
 * Nguồn kiến thức cho trợ lý hỏi đáp chính sách: tách SRS.md và README.md thành các mục theo tiêu đề,
 * rồi chọn các mục liên quan nhất tới câu hỏi bằng cách đếm từ trùng. Không dùng dữ liệu cá nhân.
 */
final class PolicyKnowledge
{
    /** Số mục tối đa đưa vào ngữ cảnh. */
    public const MAX_SECTIONS = 4;
    /** Số từ khác nhau tối thiểu phải trùng để một mục được coi là liên quan (tránh gọi mô hình cho câu hỏi ngoài lề). */
    public const MIN_TERMS = 2;
    /** Giới hạn ký tự của toàn bộ ngữ cảnh gửi cho mô hình. */
    public const MAX_CHARS = 6000;

    /** @return array<int, array{title: string, body: string}> */
    public static function load(array $files): array
    {
        $sections = [];
        foreach ($files as $path) {
            if (!is_file($path)) {
                continue;
            }
            $sections = array_merge($sections, self::split((string) file_get_contents($path), basename($path)));
        }
        return $sections;
    }

    /** Tách văn bản Markdown thành mục theo tiêu đề (#, ##, ###...). */
    public static function split(string $markdown, string $source): array
    {
        $sections = [];
        $title = $source;
        $body = [];
        foreach (preg_split('/\R/u', $markdown) as $line) {
            if (preg_match('/^#{1,6}\s+(.*)$/u', $line, $m)) {
                if (trim(implode("\n", $body)) !== '') {
                    $sections[] = ['title' => $title, 'body' => trim(implode("\n", $body))];
                }
                $title = $source . ' › ' . trim($m[1]);
                $body = [];
            } else {
                $body[] = $line;
            }
        }
        if (trim(implode("\n", $body)) !== '') {
            $sections[] = ['title' => $title, 'body' => trim(implode("\n", $body))];
        }
        return $sections;
    }

    /**
     * Chọn các mục liên quan nhất. Tiêu đề trùng từ được tính gấp đôi.
     * @return array<int, array{title: string, body: string}>
     */
    public static function rank(array $sections, string $question, int $max = self::MAX_SECTIONS, int $maxChars = self::MAX_CHARS): array
    {
        $terms = array_unique(self::tokens($question));
        if ($terms === []) {
            return [];
        }
        $scored = [];
        foreach ($sections as $i => $s) {
            $titleTokens = array_flip(self::tokens($s['title']));
            $bodyTokens = array_flip(self::tokens($s['body']));
            $score = 0;
            $matchedTerms = 0;
            foreach ($terms as $t) {
                if (isset($titleTokens[$t])) {
                    $score += 2;
                    $matchedTerms++;
                } elseif (isset($bodyTokens[$t])) {
                    $score += 1;
                    $matchedTerms++;
                }
            }
            // Cần ít nhất MIN_TERMS từ khác nhau trùng, để một từ chung không kéo mục vô can vào.
            if ($matchedTerms >= self::MIN_TERMS) {
                // Mục rất dài dễ trùng nhiều từ chung: giảm điểm theo độ dài để mục ngắn đúng trọng tâm không bị lấn át.
                $length = mb_strlen($s['body']);
                $scored[] = ['score' => $score * 1000 / (1000 + $length), 'i' => $i];
            }
        }
        usort($scored, fn ($a, $b) => $b['score'] <=> $a['score'] ?: $a['i'] <=> $b['i']);

        return self::fill($sections, array_column($scored, 'i'), $max, $maxChars);
    }

    /**
     * Lấy các mục theo thứ tự ưu tiên, trong ngân sách ký tự. Mục không vừa thì BỎ QUA để mục nhỏ hơn sau đó
     * được lấy; chỉ cắt bớt khi mục đứng đầu đã quá dài. Tránh một mục dài bị khớp nhầm làm cụt mục đúng.
     * @param int[] $order chỉ số mục theo thứ tự ưu tiên
     */
    public static function fill(array $sections, array $order, int $max, int $maxChars): array
    {
        $picked = [];
        $chars = 0;
        foreach ($order as $i) {
            if (count($picked) >= $max) {
                break;
            }
            $s = $sections[$i];
            $len = mb_strlen($s['body']);
            if ($chars + $len > $maxChars) {
                if ($picked !== []) {
                    continue;
                }
                $s['body'] = mb_substr($s['body'], 0, $maxChars);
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
     * Cách gọi khác thường gặp trong câu hỏi, và cụm chuẩn trong tài liệu. Thêm cụm chuẩn, giữ nguyên từ gốc,
     * nên câu hỏi dùng "tăng ca" vẫn khớp mục viết "làm thêm giờ".
     */
    private const SYNONYMS = [
        'tăng ca' => 'tăng ca làm thêm giờ',
        'bhxh' => 'bhxh bảo hiểm xã hội',
        'bhyt' => 'bhyt bảo hiểm y tế',
        'bhtn' => 'bhtn bảo hiểm thất nghiệp',
        'làm ở nhà' => 'làm ở nhà làm từ xa',
        'làm online' => 'làm online làm từ xa',
        'giảm trừ gia cảnh' => 'giảm trừ gia cảnh thuế thu nhập cá nhân',
        'giảm trừ' => 'giảm trừ thuế thu nhập cá nhân',
    ];

    /** Từ khoá: chữ và số (có dấu tiếng Việt), chữ thường, bỏ từ quá ngắn, có mở rộng từ đồng nghĩa. */
    public static function tokens(string $text): array
    {
        $lower = mb_strtolower($text);
        $lower = strtr($lower, self::SYNONYMS);
        $lower = preg_replace('/\bot\b/u', 'ot làm thêm giờ', $lower) ?? $lower;
        preg_match_all('/[\p{L}\p{N}]+/u', $lower, $m);
        return array_values(array_filter($m[0], fn ($w) => mb_strlen($w) >= 2));
    }
}
