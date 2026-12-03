<?php
// Xây sẵn chỉ mục tìm kiếm theo nghĩa cho Poly AI (chạy khi tài liệu chính sách thay đổi).
// Cách chạy:
//   php Back-End/database/build_policy_index.php           xây lại chỉ mục (cần GEMINI_API_KEY)
//   php Back-End/database/build_policy_index.php --check   chỉ kiểm tra, không gọi API;
//                                                          thoát với mã 1 nếu chỉ mục cũ hơn tài liệu
// Tự thử lại khi bị giới hạn tốc độ của Gemini; có thể mất vài phút lần đầu.
require_once __DIR__ . '/../configs/env.php';
require_once __DIR__ . '/../services/PolicyIndex.php';

$corpus = PolicyIndex::corpus();

if (in_array('--check', $argv ?? [], true)) {
    $status = PolicyIndex::status($corpus);
    if ($status['fresh']) {
        echo 'Chỉ mục khớp với tài liệu hiện tại (' . count($corpus) . ' mục).' . PHP_EOL;
        exit(0);
    }
    echo ($status['has_cache'] ? 'Chỉ mục CŨ so với SRS/README/quy tắc công khai.' : 'Chưa có chỉ mục.')
        . ' Chạy: php Back-End/database/build_policy_index.php' . PHP_EOL;
    exit(1);
}

echo 'Số mục tài liệu: ' . count($corpus) . PHP_EOL;
$start = microtime(true);
PolicyIndex::build($corpus);
echo 'Đã lưu chỉ mục vào Back-End/storage/policy_index.json (' . round(microtime(true) - $start, 1) . ' giây)' . PHP_EOL;
