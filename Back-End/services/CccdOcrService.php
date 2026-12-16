<?php

/**
 * Đọc thông tin từ ảnh CCCD bằng Tesseract (OCR chạy cục bộ, không gửi ảnh ra ngoài).
 * Trả về các trường gợi ý để HR đối chiếu với giấy tờ gốc trước khi lưu — không tự ghi vào hồ sơ.
 *
 * Cấu hình (không bắt buộc, có giá trị mặc định):
 *   TESSERACT_BIN     đường dẫn tesseract.exe      (mặc định: C:\Program Files\Tesseract-OCR\tesseract.exe)
 *   TESSDATA_DIR      thư mục chứa vie.traineddata (mặc định: C:\laragon\tessdata)
 */
require_once __DIR__ . '/VietnameseName.php';

class CccdOcrException extends RuntimeException
{
}

class CccdOcrService
{
    private const MAX_BYTES = 8 * 1024 * 1024;
    /** Thư mục dữ liệu ngôn ngữ do người dùng ghi được (Program Files thường cần quyền admin). */
    private const DEFAULT_TESSDATA = 'C:\\laragon\\tessdata';
    /** Dưới ngưỡng này (0–100) thì trường được đánh dấu cần HR kiểm tra. */
    public const REVIEW_CONFIDENCE = 70.0;
    private const ALLOWED_TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG];

    /** Tên cơ quan cấp theo loại thẻ (ghi vào ô "Nơi cấp CCCD"). */
    public const PLACE_TTXH = 'Cục Cảnh sát quản lý hành chính về trật tự xã hội';
    public const PLACE_DKQL = 'Cục Cảnh sát ĐKQL cư trú và DLQG về dân cư';
    public const PLACE_BCA = 'Bộ Công an';

    /**
     * Chạy OCR trên ảnh mặt trước CCCD, trả về:
     *   fields: id_number, full_name, date_of_birth, gender, address (có thể null)
     *   confidence: độ tin cậy 0–100 của từng trường (null nếu không tìm thấy)
     *   needs_review: true nếu có trường thiếu hoặc độ tin cậy thấp
     */
    public static function extract(string $imagePath): array
    {
        return self::extractBoth($imagePath, null);
    }

    /**
     * Đọc mặt trước và/hoặc mặt sau rồi gộp kết quả (ít nhất một mặt).
     * Có mặt sau thì thêm trường issued_date, issued_place và khoá `mrz` (dải mã máy đọc).
     */
    public static function extractBoth(?string $frontPath, ?string $backPath): array
    {
        if ($frontPath === null && $backPath === null) {
            throw new CccdOcrException('Chưa chọn ảnh CCCD');
        }
        $front = null;
        $back = null;
        if ($frontPath !== null) {
            self::assertImage($frontPath);
            $front = self::parse(self::ocrLines($frontPath));
        }
        if ($backPath !== null) {
            self::assertImage($backPath);
            [$lines, $mrzLines] = self::bestOrientation(
                $backPath,
                fn (array $l) => count(array_filter(self::parseBack($l)['fields'])),
                fn (string $img) => self::runTesseract(self::bin(), $img, self::tessdata(), self::mrzLang(), ['-c', 'tessedit_char_whitelist=ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789<'])
            );
            $back = self::parseBack($lines);
            $back['mrz'] = self::parseMrz($mrzLines ?? []);
        }
        return self::combine($front, $back);
    }

    /**
     * Tách các dòng văn bản OCR mặt trước kèm độ tin cậy trung bình từng dòng.
     * @return array<int, array{text: string, conf: float}>
     */
    public static function ocrLines(string $imagePath): array
    {
        return self::bestOrientation($imagePath, fn (array $l) => count(array_filter(self::parse($l)['fields'])))[0];
    }

    /**
     * Thử 3 hướng xoay (ảnh chụp thẻ thường bị xoay 90°), giữ hướng tốt nhất: nhiều trường đọc được nhất,
     * sau đó đến tổng độ tin cậy × độ dài chữ. $onBest chạy thêm trên ảnh của hướng tốt nhất trước khi xoá ảnh tạm.
     * @return array{0: array<int, array{text: string, conf: float}>, 1: mixed}
     */
    private static function bestOrientation(string $imagePath, callable $fieldsFound, ?callable $onBest = null): array
    {
        $bin = self::bin();
        $tessdata = self::tessdata();
        $best = null;
        $bestPath = null;
        $bestScore = -1.0;
        $tmpFiles = [];
        try {
            foreach (self::orientedImages($imagePath) as $tmp) {
                $tmpFiles[] = $tmp;
                $lines = self::runTesseract($bin, $tmp, $tessdata);
                $score = $fieldsFound($lines) * 1e9;
                foreach ($lines as $line) {
                    $score += $line['conf'] * mb_strlen($line['text'], 'UTF-8');
                }
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $best = $lines;
                    $bestPath = $tmp;
                }
            }
            if ($best === null || $best === []) {
                throw new CccdOcrException('Tesseract không nhận diện được chữ trong ảnh');
            }
            return [$best, $onBest ? $onBest($bestPath) : null];
        } finally {
            foreach ($tmpFiles as $tmp) {
                if ($tmp !== $imagePath) {
                    @unlink($tmp);
                }
            }
        }
    }

    private static function bin(): string
    {
        $bin = getenv('TESSERACT_BIN') ?: 'C:\\Program Files\\Tesseract-OCR\\tesseract.exe';
        if (!is_file($bin)) {
            throw new CccdOcrException('Chưa cài Tesseract OCR trên máy chủ');
        }
        return $bin;
    }

    private static function tessdata(): string
    {
        $tessdata = getenv('TESSDATA_DIR') ?: self::DEFAULT_TESSDATA;
        if (!is_file($tessdata . DIRECTORY_SEPARATOR . 'vie.traineddata')) {
            error_log('[CccdOcr] Thiếu vie.traineddata trong ' . $tessdata);
            throw new CccdOcrException('Thiếu dữ liệu tiếng Việt cho Tesseract (vie.traineddata) trên máy chủ');
        }
        return $tessdata;
    }

    /** MRZ là chữ Latin in hoa: dùng dữ liệu tiếng Anh nếu có, không thì dùng tiếng Việt. */
    private static function mrzLang(): string
    {
        return is_file(self::tessdata() . DIRECTORY_SEPARATOR . 'eng.traineddata') ? 'eng' : 'vie';
    }

    /**
     * @param string[] $extra tham số thêm cho tesseract
     * @return array<int, array{text: string, conf: float}>
     */
    private static function runTesseract(string $bin, string $imagePath, string $tessdata, string $lang = 'vie', array $extra = []): array
    {
        $cmd = array_merge([$bin, $imagePath, 'stdout', '--tessdata-dir', $tessdata, '-l', $lang, '--psm', '6', '-c', 'tessedit_create_tsv=1'], $extra);
        $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) {
            throw new CccdOcrException('Không chạy được Tesseract');
        }
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        if ($code !== 0) {
            // Lỗi thật của Tesseract (ví dụ thiếu ngôn ngữ) chỉ ghi vào log, không hiện cho người dùng.
            error_log('[CccdOcr] tesseract exit ' . $code . ': ' . trim((string) $stderr));
            throw new CccdOcrException('Tesseract không đọc được ảnh');
        }
        return $stdout === false ? [] : self::linesFromTsv($stdout);
    }

    /**
     * Tạo ảnh tạm đã tiền xử lý (xám, phóng to nếu nhỏ) ở 3 hướng 0°, 90°, 270°.
     * Nếu máy chưa bật GD thì trả về ảnh gốc (chỉ hướng 0°).
     * @return string[] đường dẫn ảnh
     */
    private static function orientedImages(string $imagePath): array
    {
        if (!extension_loaded('gd')) {
            return [$imagePath];
        }
        $info = @getimagesize($imagePath);
        $im = match ($info[2] ?? null) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($imagePath),
            IMAGETYPE_PNG => @imagecreatefrompng($imagePath),
            default => false,
        };
        if ($im === false) {
            return [$imagePath];
        }
        $w = imagesx($im);
        $h = imagesy($im);
        $scale = max(1.0, min(3.0, 2400 / max($w, $h)));
        $nw = (int) round($w * $scale);
        $nh = (int) round($h * $scale);
        $gray = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($gray, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
        // Chỉ chuyển xám: thử nghiệm với ảnh chụp điện thoại cho thấy tăng tương phản làm mất dòng số CCCD.
        imagefilter($gray, IMG_FILTER_GRAYSCALE);

        $paths = [];
        foreach ([0, 90, 270] as $angle) {
            $img = $angle === 0 ? $gray : imagerotate($gray, $angle, 0);
            $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cccd_' . bin2hex(random_bytes(8)) . '.png';
            imagepng($img, $path);
            $paths[] = $path;
        }
        return $paths;
    }

    /**
     * Sửa các ký tự OCR hay nhầm thành chữ số (O/o/Q/@ → 0, l/I/| → 1) trong cụm giống số.
     * Chỉ áp dụng cho chuỗi gồm ít nhất 6 ký tự kiểu số, nên không làm hỏng chữ thường.
     */
    public static function fixDigits(string $s): string
    {
        return preg_replace_callback('/[0-9OoQ@|lI\/]{6,}/', static fn ($m) => strtr($m[0], [
            'O' => '0', 'o' => '0', 'Q' => '0', '@' => '0', '|' => '1', 'l' => '1', 'I' => '1',
        ]), $s) ?? $s;
    }

    /** @return array<int, array{text: string, conf: float}> */
    public static function linesFromTsv(string $tsv): array
    {
        $groups = [];
        foreach (preg_split('/\r?\n/', $tsv) as $row) {
            $cols = explode("\t", $row);
            // Cột: level, page, block, par, line, word, left, top, width, height, conf, text
            if (count($cols) < 12 || $cols[0] !== '5') {
                continue;
            }
            $word = trim($cols[11]);
            $conf = (float) $cols[10];
            if ($word === '' || $conf < 0) {
                continue;
            }
            $key = $cols[2] . '-' . $cols[3] . '-' . $cols[4];
            $groups[$key]['words'][] = $word;
            $groups[$key]['conf'][] = $conf;
        }
        $lines = [];
        foreach ($groups as $g) {
            $lines[] = ['text' => implode(' ', $g['words']), 'conf' => array_sum($g['conf']) / count($g['conf'])];
        }
        return $lines;
    }

    /**
     * Tách trường từ các dòng OCR. Hàm thuần: không gọi Tesseract, dễ kiểm thử.
     * @param array<int, array{text: string, conf: float}> $lines
     */
    public static function parse(array $lines): array
    {
        $fields = ['id_number' => null, 'full_name' => null, 'date_of_birth' => null, 'gender' => null, 'address' => null];
        $confidence = array_fill_keys(array_keys($fields), null);

        // Số CCCD: 12 chữ số liên tiếp.
        foreach ($lines as $line) {
            if (preg_match('/(?<!\d)(\d{12})(?!\d)/', self::fixDigits($line['text']), $m)) {
                $fields['id_number'] = $m[1];
                $confidence['id_number'] = round($line['conf'], 1);
                break;
            }
        }

        // Ngày sinh: dòng có nhãn "Ngày sinh" / "Date of birth" (ngày nằm trên cùng dòng hoặc dòng kế tiếp).
        foreach ($lines as $i => $line) {
            if (!preg_match('/ngày sinh|date of birth/iu', $line['text'])) {
                continue;
            }
            $candidate = $line;
            if (!preg_match('/\d{2}\/\d{2}\/\d{4}/', self::fixDigits($line['text'])) && isset($lines[$i + 1])) {
                $candidate = $lines[$i + 1];
            }
            if (preg_match('/(\d{2})\s*\/\s*(\d{2})\s*\/\s*(\d{4})/', self::fixDigits($candidate['text']), $m)) {
                $fields['date_of_birth'] = "$m[1]/$m[2]/$m[3]";
                $confidence['date_of_birth'] = round($candidate['conf'], 1);
            }
            break;
        }

        // Giới tính: "Nam" hoặc "Nữ" đi sau nhãn "Giới tính" / "Sex".
        foreach ($lines as $line) {
            if (preg_match('/giới tính|sex/iu', $line['text']) && preg_match('/\b(Nam|Nữ|Nu)\b/u', $line['text'], $m)) {
                $fields['gender'] = $m[1] === 'Nu' ? 'Nữ' : $m[1];
                $confidence['gender'] = round($line['conf'], 1);
                break;
            }
        }

        // Họ và tên: dòng ngay sau nhãn "Họ và tên" / "Full name", hoặc phần sau dấu hai chấm trên cùng dòng.
        foreach ($lines as $i => $line) {
            if (!preg_match('/họ và tên|full name/iu', $line['text'])) {
                continue;
            }
            // Ứng viên: phần sau nhãn trên cùng dòng, rồi tối đa 3 dòng kế tiếp (ảnh chụp hay chen dòng rác từ hoa văn nền).
            $after = trim(preg_replace('/^.*?(họ và tên|full name)[^:]*:?\s*/iu', '', $line['text']));
            $candidates = $after !== '' ? [['text' => $after, 'conf' => $line['conf']]] : [];
            for ($j = $i + 1; $j < count($lines) && $j <= $i + 3; $j++) {
                if (preg_match('/ngày sinh|date of birth/iu', $lines[$j]['text'])) {
                    break;
                }
                $candidates[] = $lines[$j];
            }
            // Họ tên trên CCCD in hoa: chọn cụm >= 2 từ in hoa (mỗi từ >= 2 chữ) dài nhất.
            $bestName = '';
            $bestConf = null;
            foreach ($candidates as $c) {
                if (preg_match_all('/\p{Lu}{2,}(?:\s+\p{Lu}{2,})+/u', $c['text'], $mm)) {
                    foreach ($mm[0] as $match) {
                        if (mb_strlen($match, 'UTF-8') > mb_strlen($bestName, 'UTF-8')) {
                            $bestName = $match;
                            $bestConf = $c['conf'];
                        }
                    }
                }
            }
            // Không có cụm in hoa rõ ràng: lấy chữ cái của ứng viên đầu tiên như trước.
            if ($bestName === '' && $candidates) {
                $bestName = trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\s]/u', '', $candidates[0]['text'])));
                $bestConf = $candidates[0]['conf'];
            }
            if ($bestName !== '') {
                $fields['full_name'] = mb_strtoupper($bestName, 'UTF-8');
                $confidence['full_name'] = round($bestConf, 1);
            }
            break;
        }

        // Nơi thường trú: nội dung sau nhãn, cộng dòng kế tiếp (địa chỉ thường dài hơn 1 dòng).
        foreach ($lines as $i => $line) {
            if (!preg_match('/nơi thường trú|place of residence/iu', $line['text'])) {
                continue;
            }
            $parts = [];
            $confs = [];
            $after = trim(preg_replace('/^.*?(nơi thường trú|place of residence)[^:]*:?\s*/iu', '', $line['text']));
            if ($after !== '') {
                $parts[] = $after;
                $confs[] = $line['conf'];
            }
            for ($j = $i + 1; $j < count($lines) && $j <= $i + 2; $j++) {
                if (preg_match('/có giá trị|valid until|quốc tịch|nationality/iu', $lines[$j]['text'])) {
                    break;
                }
                $parts[] = $lines[$j]['text'];
                $confs[] = $lines[$j]['conf'];
            }
            if ($parts) {
                [$address, $dropped] = self::cleanAddress(implode(' ', $parts));
                if ($address !== '') {
                    $fields['address'] = $address;
                    $confidence['address'] = round(array_sum($confs) / count($confs), 1);
                    // Đã phải bỏ chữ rác: địa chỉ có thể thiếu chữ, buộc HR kiểm tra.
                    if ($dropped > 0) {
                        $confidence['address'] = min($confidence['address'], self::REVIEW_CONFIDENCE - 5);
                    }
                }
            }
            break;
        }

        $needsReview = false;
        foreach ($fields as $key => $value) {
            if ($value === null || ($confidence[$key] ?? 0) < self::REVIEW_CONFIDENCE) {
                $needsReview = true;
            }
        }

        return ['fields' => $fields, 'confidence' => $confidence, 'needs_review' => $needsReview];
    }

    /**
     * Bỏ chữ rác OCR khỏi địa chỉ. Giữ: âm tiết tiếng Việt hợp lệ, cụm có chữ số (số nhà 12A, 18/3),
     * chữ viết tắt in hoa ngắn (TP, Q, TX). Dấu câu đứng riêng bị bỏ, không tính là rác.
     * @return array{0: string, 1: int} địa chỉ đã lọc, số từ rác đã bỏ
     */
    public static function cleanAddress(string $text): array
    {
        $kept = [];
        $dropped = 0;
        foreach (preg_split('/\s+/u', trim($text)) as $token) {
            $core = preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', $token) ?? '';
            if ($core === '') {
                continue;
            }
            $ok = preg_match('/\p{N}/u', $core)
                || preg_match('/^\p{Lu}{1,4}$/u', $core) && !preg_match('/[^A-ZĐ]/u', $core)
                || VietnameseName::isSyllable($core);
            if ($ok) {
                // Giữ dấu phẩy/chấm ngay sau từ (ngăn cách phường, quận…), bỏ ký tự rác khác ở đầu/cuối.
                $kept[] = $core . (preg_match('/^[^\p{L}\p{N}]*' . preg_quote($core, '/') . '([,.])/u', $token, $m) ? $m[1] : '');
            } else {
                $dropped++;
            }
        }
        return [rtrim(implode(' ', $kept), ' ,.'), $dropped];
    }

    /**
     * Tách ngày cấp và nơi cấp từ các dòng OCR mặt sau. Hàm thuần, dễ kiểm thử.
     * @param array<int, array{text: string, conf: float}> $lines
     */
    public static function parseBack(array $lines): array
    {
        $fields = ['issued_date' => null, 'issued_place' => null];
        $confidence = ['issued_date' => null, 'issued_place' => null];
        $isExpiry = fn (string $t) => (bool) preg_match('/hết hạn|het han|expir/iu', $t);
        $dateIn = function (string $t): ?string {
            return preg_match('/(\d{2})\s*\/\s*(\d{2})\s*\/\s*(\d{4})/', self::fixDigits($t), $m) ? "$m[1]/$m[2]/$m[3]" : null;
        };

        // Ngày cấp: dòng có nhãn "Ngày, tháng, năm (cấp)" / "Date, month, year" / "Date of issue", bỏ qua ngày hết hạn.
        foreach ($lines as $i => $line) {
            if (!preg_match('/ngày,?\s*tháng,?\s*năm|date,?\s*month,?\s*year|date of issue/iu', $line['text']) || $isExpiry($line['text'])) {
                continue;
            }
            foreach ([$line, $lines[$i + 1] ?? null] as $cand) {
                if ($cand && !($cand !== $line && $isExpiry($cand['text'])) && ($d = $dateIn($cand['text']))) {
                    $fields['issued_date'] = $d;
                    $confidence['issued_date'] = round($cand['conf'], 1);
                    break 2;
                }
            }
        }
        // Không thấy nhãn: lấy ngày đầu tiên không phải ngày hết hạn, độ tin cậy giảm.
        if ($fields['issued_date'] === null) {
            foreach ($lines as $line) {
                if (!$isExpiry($line['text']) && ($d = $dateIn($line['text']))) {
                    $fields['issued_date'] = $d;
                    $confidence['issued_date'] = round($line['conf'] * 0.8, 1);
                    break;
                }
            }
        }

        $place = self::issuedPlaceKey(implode(' ', array_column($lines, 'text')));
        if ($place !== null) {
            $fields['issued_place'] = $place;
            // Giá trị là tên cơ quan chuẩn suy từ từ khoá, không phải chữ OCR nguyên văn.
            $confidence['issued_place'] = 80.0;
        }
        return ['fields' => $fields, 'confidence' => $confidence];
    }

    /**
     * Nhận diện cơ quan cấp từ văn bản (OCR mặt sau hoặc giá trị HR nhập), không phân biệt dấu, nhận cả chữ viết tắt.
     * Trả về tên chuẩn (PLACE_*) hoặc null.
     */
    public static function issuedPlaceKey(string $text): ?string
    {
        $t = self::normText($text);
        if ($t === '') {
            return null;
        }
        // Thẻ căn cước mẫu 2024 có các nhãn này ở mặt sau; cơ quan cấp là Bộ Công an.
        if (str_contains($t, 'noidangkykhaisinh') || str_contains($t, 'noicutru')) {
            return self::PLACE_BCA;
        }
        foreach (['dkql', 'dangkyquanly', 'dlqg', 'dulieuquocgia'] as $k) {
            if (str_contains($t, $k)) {
                return self::PLACE_DKQL;
            }
        }
        foreach (['ttxh', 'trattuxahoi', 'trattu', 'hanhchinh', 'qlhc'] as $k) {
            if (str_contains($t, $k)) {
                return self::PLACE_TTXH;
            }
        }
        if (str_contains($t, 'bocongan') || $t === 'bca') {
            return self::PLACE_BCA;
        }
        return null;
    }

    /**
     * Đọc dải MRZ (3 dòng × 30 ký tự, chuẩn ICAO TD1) ở mặt sau CCCD gắn chip.
     * Trả về id_number, date_of_birth, gender, expiry_date, name (không dấu) và `valid` theo chữ số kiểm.
     * @param array<int, array{text: string, conf: float}> $lines
     */
    public static function parseMrz(array $lines): ?array
    {
        $rows = [];
        foreach ($lines as $line) {
            $r = strtoupper(preg_replace('/\s+/', '', str_replace(['«', '‹', '〈'], '<', $line['text'])) ?? '');
            if (strlen($r) >= 15) {
                $rows[] = $r;
            }
        }
        $digits = fn (string $s) => strtr($s, ['O' => '0', 'Q' => '0', 'D' => '0', 'I' => '1', 'L' => '1', 'Z' => '2', 'S' => '5', 'B' => '8']);
        $d = '[0-9OQDILZSB]';
        $out = ['id_number' => null, 'date_of_birth' => null, 'gender' => null, 'expiry_date' => null, 'name' => null,
            'valid' => ['id_number' => false, 'date_of_birth' => false, 'gender' => false]];
        $l1 = $l2 = null;

        foreach ($rows as $r) {
            if ($l1 === null && preg_match("/I.VNM($d{9})($d)($d{12})/", $r, $m)) {
                $l1 = $r;
                $doc = $digits($m[1]);
                $id = $digits($m[3]);
                $out['id_number'] = $id;
                $out['valid']['id_number'] = self::mrzCheck($doc) === (int) $digits($m[2]) && substr($id, 3) === $doc;
            } elseif ($l2 === null && preg_match("/($d{6})($d)([MF<])($d{6})($d)VNM/", $r, $m)) {
                $l2 = $r;
                $dob = $digits($m[1]);
                $exp = $digits($m[4]);
                $dobOk = self::mrzCheck($dob) === (int) $digits($m[2]);
                $expOk = self::mrzCheck($exp) === (int) $digits($m[5]);
                $yy = (int) substr($dob, 0, 2);
                $century = $yy > (int) date('y') ? '19' : '20';
                $out['date_of_birth'] = substr($dob, 4, 2) . '/' . substr($dob, 2, 2) . '/' . $century . substr($dob, 0, 2);
                $out['expiry_date'] = substr($exp, 4, 2) . '/' . substr($exp, 2, 2) . '/20' . substr($exp, 0, 2);
                $out['gender'] = ['M' => 'Nam', 'F' => 'Nữ'][$m[3]] ?? null;
                $out['valid']['date_of_birth'] = $dobOk;
                $out['valid']['gender'] = $out['gender'] !== null && $dobOk && $expOk;
            } elseif ($out['name'] === null && preg_match('/^[A-Z<]{15,}$/', $r)) {
                // OCR hay đọc '<' thành 'K'. Trong tiếng Việt chữ K chỉ đứng trước I, E, Y hoặc H,
                // nên K đứng trước ký tự khác (hoặc cuối dòng) là '<' bị đọc nhầm.
                $fixed = preg_replace('/K(?![IEYH])/', '<', $r) ?? $r;
                if (preg_match('/^([A-Z]+(?:<[A-Z]+)*)<<([A-Z]+(?:<[A-Z]+)*)<*$/', $fixed, $m)) {
                    $out['name'] = str_replace('<', ' ', $m[1] . '<' . $m[2]);
                }
            }
        }
        return ($out['id_number'] || $out['date_of_birth'] || $out['name']) ? $out : null;
    }

    /** Chữ số kiểm MRZ: trọng số 7-3-1, chữ số giữ nguyên, A–Z = 10–35, '<' = 0. */
    public static function mrzCheck(string $s): int
    {
        $weights = [7, 3, 1];
        $sum = 0;
        foreach (str_split($s) as $i => $c) {
            $v = ctype_digit($c) ? (int) $c : (ctype_upper($c) ? ord($c) - 55 : 0);
            $sum += $v * $weights[$i % 3];
        }
        return $sum % 10;
    }

    /**
     * Gộp kết quả mặt trước (parse) và mặt sau (parseBack + mrz).
     * - MRZ có chữ số kiểm hợp lệ bổ sung/xác nhận số CCCD, ngày sinh, giới tính.
     * - Họ tên được khôi phục dấu theo từ điển; nếu có MRZ thì chữ cái lấy theo MRZ.
     */
    public static function combine(?array $front, ?array $back): array
    {
        $keys = ['id_number', 'full_name', 'date_of_birth', 'gender', 'address'];
        $fields = array_fill_keys($keys, null);
        $confidence = array_fill_keys($keys, null);
        foreach ($keys as $k) {
            $fields[$k] = $front['fields'][$k] ?? null;
            $confidence[$k] = $front['confidence'][$k] ?? null;
        }

        $mrz = $back['mrz'] ?? null;
        foreach (['id_number', 'date_of_birth', 'gender'] as $k) {
            $m = $mrz[$k] ?? null;
            if ($m === null) {
                continue;
            }
            $valid = $mrz['valid'][$k] ?? false;
            $same = $fields[$k] !== null && ($k === 'date_of_birth' ? self::normDate($fields[$k]) === self::normDate($m) : $fields[$k] === $m);
            if ($fields[$k] === null) {
                $fields[$k] = $m;
                $confidence[$k] = $valid ? 95.0 : 50.0;
            } elseif ($same) {
                if ($valid) {
                    $confidence[$k] = max($confidence[$k] ?? 0, 95.0);
                }
            } elseif ($valid) {
                // Hai mặt lệch nhau: MRZ có chữ số kiểm đáng tin hơn OCR, nhưng vẫn để HR kiểm tra.
                $fields[$k] = $m;
                $confidence[$k] = 60.0;
            }
        }

        $ocrName = (string) ($fields['full_name'] ?? '');
        $mrzName = $mrz['name'] ?? null;
        if ($ocrName !== '' || $mrzName !== null) {
            $restored = VietnameseName::restore($ocrName, $mrzName);
            if ($restored['name'] !== '') {
                $fields['full_name'] = $restored['name'];
                if ($restored['verified']) {
                    $confidence['full_name'] = max($confidence['full_name'] ?? 0, 85.0);
                } elseif ($confidence['full_name'] === null) {
                    $confidence['full_name'] = 50.0;
                }
            }
        }

        if ($back !== null) {
            $fields['issued_date'] = $back['fields']['issued_date'] ?? null;
            $confidence['issued_date'] = $back['confidence']['issued_date'] ?? null;
            $fields['issued_place'] = $back['fields']['issued_place'] ?? null;
            $confidence['issued_place'] = $back['confidence']['issued_place'] ?? null;
            // Không đọc được cơ quan cấp: thẻ có MRZ là thẻ gắn chip; cấp từ 01/07/2024 là thẻ căn cước của Bộ Công an.
            if ($fields['issued_place'] === null && $mrz !== null && $fields['issued_date'] !== null) {
                $fields['issued_place'] = self::normDate($fields['issued_date']) >= '20240701' ? self::PLACE_BCA : self::PLACE_TTXH;
                $confidence['issued_place'] = 60.0;
            }
        }

        $needsReview = false;
        foreach ($fields as $key => $value) {
            if ($value === null || ($confidence[$key] ?? 0) < self::REVIEW_CONFIDENCE) {
                $needsReview = true;
            }
        }
        $out = ['fields' => $fields, 'confidence' => $confidence, 'needs_review' => $needsReview];
        if ($back !== null) {
            $out['mrz'] = $mrz;
        }
        return $out;
    }

    /**
     * Đối chiếu trường OCR với dữ liệu đã đọc từ hợp đồng (khoá `raw` của hồ sơ).
     * So sánh không phân biệt dấu và chữ hoa/thường, vì OCR đọc dấu tiếng Việt chưa đủ tin cậy;
     * HR vẫn thấy giá trị gốc hai bên để tự kiểm tra dấu.
     *
     * @return array{items: array, matched: int, compared: int, all_match: bool}
     */
    public static function compare(array $ocrFields, array $raw): array
    {
        $map = [
            'full_name' => ['Họ và tên', 'full_name'],
            'id_number' => ['Số CCCD', 'national_id'],
            'date_of_birth' => ['Ngày sinh', 'date_of_birth'],
            'gender' => ['Giới tính', 'gender'],
            'address' => ['Địa chỉ thường trú', 'address'],
        ];
        // Chỉ so ngày/nơi cấp khi đã đọc mặt sau (có khoá trong kết quả OCR).
        if (array_key_exists('issued_date', $ocrFields)) {
            $map['issued_date'] = ['Ngày cấp CCCD', 'national_id_issued_date'];
        }
        if (array_key_exists('issued_place', $ocrFields)) {
            $map['issued_place'] = ['Nơi cấp CCCD', 'national_id_issued_place'];
        }
        $items = [];
        $matched = 0;
        $compared = 0;
        foreach ($map as $ocrKey => [$label, $rawKey]) {
            $ocr = $ocrFields[$ocrKey] ?? null;
            $contract = $raw[$rawKey] ?? null;
            if ($ocr === null || $ocr === '') {
                $status = 'not_read';
            } elseif ($contract === null || $contract === '') {
                $status = 'not_in_contract';
            } else {
                $compared++;
                $same = match ($ocrKey) {
                    'date_of_birth', 'issued_date' => self::normDate((string) $ocr) === self::normDate((string) $contract),
                    'address' => self::similarity((string) $ocr, (string) $contract) >= 80,
                    // Nơi cấp hay được viết tắt (Cục CS QLHC về TTXH): so theo cơ quan nhận diện được.
                    'issued_place' => (self::issuedPlaceKey((string) $contract) ?? self::normText((string) $contract))
                        === (self::issuedPlaceKey((string) $ocr) ?? self::normText((string) $ocr)),
                    default => self::normText((string) $ocr) === self::normText((string) $contract),
                };
                $status = $same ? 'match' : 'mismatch';
                if ($same) {
                    $matched++;
                }
            }
            $items[] = ['field' => $ocrKey, 'label' => $label, 'ocr' => $ocr, 'contract' => $contract, 'status' => $status];
        }
        return ['items' => $items, 'matched' => $matched, 'compared' => $compared, 'all_match' => $compared > 0 && $matched === $compared];
    }

    /** Chữ thường, bỏ dấu, chỉ giữ chữ và số. */
    public static function normText(string $s): string
    {
        $plain = Normalizer::normalize(mb_strtolower($s, 'UTF-8'), Normalizer::FORM_D);
        $plain = preg_replace('/\p{Mn}+/u', '', $plain) ?? '';
        $plain = str_replace('đ', 'd', $plain);
        return preg_replace('/[^a-z0-9]/', '', $plain) ?? '';
    }

    /** Ngày về dạng YYYYMMDD, nhận dd/mm/yyyy hoặc yyyy-mm-dd. */
    public static function normDate(string $s): string
    {
        if (preg_match('/(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m) || preg_match('/(\d{1,2})\/(\d{1,2})\/(\d{4})/', $s, $m)) {
            if (strlen($m[1]) === 4) {
                return sprintf('%04d%02d%02d', $m[1], $m[2], $m[3]);
            }
            return sprintf('%04d%02d%02d', $m[3], $m[2], $m[1]);
        }
        return '';
    }

    /** Tỉ lệ giống nhau 0–100 sau khi chuẩn hoá (bỏ dấu, dấu câu). */
    private static function similarity(string $a, string $b): float
    {
        $x = self::normText($a);
        $y = self::normText($b);
        if ($x === '' || $y === '') {
            return 0.0;
        }
        similar_text($x, $y, $percent);
        return $percent;
    }

    private static function assertImage(string $path): void
    {
        if (!is_file($path) || filesize($path) > self::MAX_BYTES) {
            throw new CccdOcrException('Ảnh không tồn tại hoặc vượt quá 8 MB');
        }
        $info = @getimagesize($path);
        if ($info === false || !in_array($info[2], self::ALLOWED_TYPES, true)) {
            throw new CccdOcrException('Chỉ chấp nhận ảnh JPG hoặc PNG');
        }
    }
}
