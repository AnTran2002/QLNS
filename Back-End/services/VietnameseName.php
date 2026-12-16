<?php

/**
 * Khôi phục dấu cho họ tên tiếng Việt đọc bằng OCR.
 *
 * OCR hay đọc đúng chữ cái nhưng sai dấu (TRẤN → TRẦN, ÁN → AN). Lớp này so từng âm tiết với
 * từ điển âm tiết thường gặp trong họ tên: nếu âm tiết OCR có trong từ điển thì giữ nguyên,
 * nếu không thì chọn dạng có dấu phổ biến nhất có cùng chữ cái gốc.
 *
 * Khi có dải MRZ mặt sau (họ tên in hoa không dấu, có chữ số kiểm), MRZ được dùng làm khung chữ chuẩn:
 * chữ cái lấy theo MRZ, dấu lấy theo OCR hoặc từ điển.
 */
class VietnameseName
{
    /**
     * Âm tiết họ tên, xếp theo mức phổ biến. Với các âm tiết cùng chữ gốc (TRẦN/TRÂN, VĂN/VÂN),
     * dạng đứng trước được ưu tiên khi OCR đọc ra một dạng không có trong từ điển.
     */
    private const SYLLABLES = [
        // Họ
        'NGUYỄN', 'TRẦN', 'LÊ', 'PHẠM', 'HOÀNG', 'HUỲNH', 'PHAN', 'VŨ', 'VÕ', 'ĐẶNG', 'BÙI', 'ĐỖ', 'HỒ', 'NGÔ',
        'DƯƠNG', 'LÝ', 'ĐINH', 'ĐÀO', 'ĐOÀN', 'LÂM', 'TRỊNH', 'TRƯƠNG', 'LƯƠNG', 'LƯU', 'CAO', 'TÔ', 'TẠ',
        'QUÁCH', 'TĂNG', 'KIỀU', 'LA', 'CHU', 'KHƯƠNG', 'TỪ', 'TÔN', 'NÔNG', 'ÂU', 'DIỆP', 'VƯƠNG', 'THÂN',
        'MẠC', 'LỤC', 'HẦU', 'ÔNG', 'GIÁP', 'KHỔNG', 'KHÚC', 'LỖ', 'MÃ', 'MAI', 'NINH', 'PHÙNG', 'TIÊU', 'VI',
        'YÊN', 'CÙ', 'ĐẬU', 'LỀU', 'NGHIÊM', 'TRIỆU', 'UÔNG', 'VIÊN', 'HÀN', 'CHÂU', 'LẠI', 'KIM', 'PHÍ', 'QUAN',
        // Tên đệm và tên
        'VĂN', 'THỊ', 'HỮU', 'ĐỨC', 'MINH', 'THANH', 'NGỌC', 'QUANG', 'QUỐC', 'XUÂN', 'HẢI', 'HỒNG', 'BẢO',
        'GIA', 'ANH', 'TUẤN', 'HÙNG', 'DŨNG', 'HUY', 'HUYỀN', 'HƯƠNG', 'LAN', 'LINH', 'LOAN', 'LONG', 'NAM',
        'NGA', 'NGÂN', 'NHUNG', 'OANH', 'PHONG', 'PHÚC', 'PHƯƠNG', 'QUÂN', 'QUÝ', 'QUYÊN', 'SƠN', 'TÂM', 'TÀI',
        'THẢO', 'THẮNG', 'THỦY', 'THÙY', 'THÚY', 'TIẾN', 'TÚ', 'TÙNG', 'TRANG', 'TRUNG', 'TRÂM', 'TRÍ', 'TRÚC',
        'VÂN', 'VIỆT', 'VINH', 'VY', 'YẾN', 'AN', 'ÂN', 'BÌNH', 'CHI', 'CƯỜNG', 'DIỆU', 'DUNG', 'DUY',
        'ĐẠT', 'ĐIỆP', 'ĐÔNG', 'GIANG', 'HÀ', 'HẠ', 'HẠNH', 'HÂN', 'HẰNG', 'HẬU', 'HIỀN', 'HIẾU', 'HIỆP',
        'HOÀI', 'HOAN', 'HOA', 'HÒA', 'HỌC', 'HƯNG', 'HƯỜNG', 'KHÁNH', 'KHOA', 'KHÔI', 'KHUÊ', 'KIÊN', 'KIỆT',
        'LỆ', 'LIÊN', 'LIỄU', 'LỘC', 'LỢI', 'LUÂN', 'LY', 'MẠNH', 'MỸ', 'MY', 'NGHĨA', 'NGUYÊN', 'NHÀN', 'NHÂN',
        'NHẬT', 'NHI', 'NHƯ', 'PHI', 'PHÁT', 'PHƯỚC', 'PHÚ', 'PHƯỢNG', 'QUYẾT', 'SANG', 'SÁNG', 'TẤN', 'THẠCH',
        'THẮM', 'THIỆN', 'THỊNH', 'THOA', 'THÔNG', 'THƯ', 'THƯƠNG', 'TIÊN', 'TÍN', 'TOÀN', 'TRỌNG', 'TƯỜNG',
        'UYÊN', 'XUYẾN', 'HIỂN', 'ĐẠI', 'CÔNG', 'CHÍNH', 'DIỄM', 'ĐĂNG', 'HIẾN', 'HOÀN', 'HUỆ', 'KHANG', 'KHẢI',
        'KHUYÊN', 'MẪN', 'PHƯỚC', 'QUẾ', 'SINH', 'SỸ', 'SĨ', 'THÁI', 'THI', 'THIÊN', 'THƠ', 'THUẬN', 'TIỀN',
        'TÌNH', 'TRIỀU', 'TRINH', 'TUYẾT', 'TƯ', 'THÀNH', 'TRÂN', 'BẮC', 'CẢNH', 'CHIẾN', 'CHUNG', 'ĐẠO', 'ĐỊNH',
        'ĐỒNG', 'DUYÊN', 'GẤM', 'HẢO', 'HẬU', 'HÒE', 'HOÈ', 'KHẢ', 'KHIÊM', 'KHUYẾN', 'LẠC', 'LĨNH', 'LỰC', 'LUYẾN',
        'MƠ', 'MỪNG', 'NĂNG', 'NGHI', 'NGUYỆT', 'NHẠN', 'NHUẬN', 'NỮ', 'PHÚC', 'QUỲNH', 'SÂM', 'SEN', 'TẠO',
        'THẨM', 'THẾ', 'THIỆP', 'THỌ', 'THOẠI', 'THƯỜNG', 'TOẢN', 'TRÁNG', 'TRIẾT', 'TRỰC', 'TUỆ', 'TUYỀN', 'TƯỚC',
        'UY', 'VIỄN', 'VIỆN', 'VỊNH', 'VŨ', 'VƯỢNG', 'Ý', 'YẾN', 'BÁ', 'CHÂN', 'DANH', 'DẦN', 'DIỄN', 'ĐIỀN', 'ĐOAN',
        'HIỆU', 'HOẠT', 'KHIẾT', 'LẬP', 'LUẬT', 'NGÀ', 'NGHIỆP', 'NHÃ', 'PHẤN', 'SỬ', 'TÂN', 'THẢNH', 'THIẾT', 'TRÌNH',
    ];

    /** @var array<string, string[]>|null chữ gốc (không dấu) → các dạng có dấu theo thứ tự ưu tiên */
    private static ?array $byBase = null;

    /**
     * @param string      $ocrName   họ tên OCR đọc từ mặt trước (có thể sai dấu, dính chữ)
     * @param string|null $mrzName   họ tên không dấu từ MRZ mặt sau, ví dụ "TRAN VAN AN"
     * @return array{name: string, verified: bool} verified = khớp MRZ và mọi âm tiết có trong từ điển
     */
    public static function restore(string $ocrName, ?string $mrzName = null): array
    {
        // NFC để mỗi chữ có dấu là đúng 1 ký tự (cắt chuỗi theo độ dài chữ gốc).
        $ocrName = (string) Normalizer::normalize(mb_strtoupper($ocrName, 'UTF-8'), Normalizer::FORM_C);
        $ocrName = trim(preg_replace('/\s+/u', ' ', $ocrName) ?? '');
        $mrzWords = $mrzName !== null ? array_values(array_filter(explode(' ', strtoupper(trim($mrzName))))) : [];

        if ($mrzWords) {
            return self::restoreWithMrz($ocrName, $mrzWords);
        }
        if ($ocrName === '') {
            return ['name' => '', 'verified' => false];
        }
        $out = [];
        foreach (explode(' ', $ocrName) as $word) {
            foreach (self::splitWord($word) as $syllable) {
                $out[] = self::fixSyllable($syllable);
            }
        }
        return ['name' => implode(' ', $out), 'verified' => false];
    }

    /**
     * Từ có thể là một âm tiết tiếng Việt không (theo cấu trúc phụ âm đầu + vần + âm cuối, bỏ qua dấu).
     * Dùng để lọc chữ rác OCR (ví dụ "oFexuy", "Oátg"). Chữ hoa–thường lẫn lộn bên trong từ bị coi là rác.
     */
    public static function isSyllable(string $word): bool
    {
        if (preg_match('/\p{Ll}\p{Lu}/u', $word)) {
            return false;
        }
        return (bool) preg_match(
            '/^(NGH|NG|GH|GI|PH|TH|TR|CH|NH|KH|QU|[BCDGHKLMNPRSTVX])?[AEIOUY]{1,3}(NG|NH|CH|[CMNPT])?$/',
            self::base($word)
        );
    }

    /** Chữ gốc: bỏ dấu, Đ → D, in hoa. Giữ nguyên số ký tự (mỗi chữ có dấu thành đúng 1 chữ). */
    public static function base(string $s): string
    {
        $d = Normalizer::normalize(mb_strtoupper($s, 'UTF-8'), Normalizer::FORM_D);
        $d = preg_replace('/\p{Mn}+/u', '', $d) ?? '';
        return str_replace('Đ', 'D', $d);
    }

    /** @param string[] $mrzWords */
    private static function restoreWithMrz(string $ocrName, array $mrzWords): array
    {
        // Tách tên OCR thành các âm tiết theo đúng độ dài từ MRZ khi chữ gốc ghép lại khớp hoàn toàn.
        $ocrJoined = str_replace(' ', '', $ocrName);
        $ocrSyllables = [];
        if (self::base($ocrJoined) === implode('', $mrzWords)) {
            $pos = 0;
            foreach ($mrzWords as $w) {
                $ocrSyllables[] = mb_substr($ocrJoined, $pos, strlen($w), 'UTF-8');
                $pos += strlen($w);
            }
        } else {
            // OCR lệch chữ: tìm từng âm tiết OCR có cùng chữ gốc với từ MRZ tương ứng.
            $pool = [];
            foreach (explode(' ', $ocrName) as $word) {
                foreach (self::splitWord($word) as $s) {
                    $pool[] = $s;
                }
            }
            foreach ($mrzWords as $w) {
                $found = null;
                foreach ($pool as $k => $s) {
                    if (self::base($s) === $w) {
                        $found = $s;
                        unset($pool[$k]);
                        break;
                    }
                }
                $ocrSyllables[] = $found ?? $w;
            }
        }

        $out = [];
        $allKnown = true;
        foreach ($mrzWords as $i => $w) {
            $s = $ocrSyllables[$i];
            $fixed = self::fixSyllable($s);
            if (self::base($fixed) !== $w) {
                $fixed = self::fixSyllable($w);
            }
            if (!isset(self::index()[$w])) {
                $allKnown = false;
            }
            $out[] = $fixed;
        }
        return ['name' => implode(' ', $out), 'verified' => $allKnown];
    }

    /** Giữ âm tiết nếu có trong từ điển; nếu không, lấy dạng phổ biến nhất cùng chữ gốc; không có thì giữ nguyên. */
    private static function fixSyllable(string $s): string
    {
        $candidates = self::index()[self::base($s)] ?? [];
        if (in_array($s, $candidates, true) || !$candidates) {
            return $s;
        }
        return $candidates[0];
    }

    /**
     * Tách cụm chữ dính liền (TRÀNVĂNAN) thành các âm tiết có trong từ điển, ưu tiên ít âm tiết nhất.
     * Không tách được thì trả về nguyên cụm.
     * @return string[]
     */
    private static function splitWord(string $word): array
    {
        $base = self::base($word);
        $index = self::index();
        if ($base === '' || isset($index[$base])) {
            return [$word];
        }
        $n = strlen($base);
        // best[i] = số âm tiết ít nhất để tách base[0..i), prev[i] = điểm cắt trước đó.
        $best = array_fill(0, $n + 1, PHP_INT_MAX);
        $prev = array_fill(0, $n + 1, -1);
        $best[0] = 0;
        for ($i = 1; $i <= $n; $i++) {
            for ($j = max(0, $i - 7); $j < $i; $j++) {
                if ($best[$j] !== PHP_INT_MAX && isset($index[substr($base, $j, $i - $j)]) && $best[$j] + 1 < $best[$i]) {
                    $best[$i] = $best[$j] + 1;
                    $prev[$i] = $j;
                }
            }
        }
        if ($best[$n] === PHP_INT_MAX) {
            return [$word];
        }
        $cuts = [];
        for ($i = $n; $i > 0; $i = $prev[$i]) {
            $cuts[] = [$prev[$i], $i - $prev[$i]];
        }
        $parts = [];
        foreach (array_reverse($cuts) as [$start, $len]) {
            $parts[] = mb_substr($word, $start, $len, 'UTF-8');
        }
        return $parts;
    }

    /** @return array<string, string[]> */
    private static function index(): array
    {
        if (self::$byBase === null) {
            self::$byBase = [];
            foreach (self::SYLLABLES as $s) {
                $b = self::base($s);
                if (!in_array($s, self::$byBase[$b] ?? [], true)) {
                    self::$byBase[$b][] = $s;
                }
            }
        }
        return self::$byBase;
    }
}
