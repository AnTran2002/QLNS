<?php
// Xây sẵn chỉ mục tìm kiếm theo nghĩa cho Poly AI (chạy khi tài liệu chính sách thay đổi).
// Cách chạy: php Back-End/database/build_policy_index.php
// Tự thử lại khi bị giới hạn tốc độ của Gemini; có thể mất vài phút lần đầu.
require_once __DIR__ . '/../configs/env.php';
require_once __DIR__ . '/../services/PolicyIndex.php';

$corpus = PolicyIndex::corpus();
echo 'Số mục tài liệu: ' . count($corpus) . PHP_EOL;
$start = microtime(true);
PolicyIndex::build($corpus);
echo 'Đã lưu chỉ mục vào Back-End/storage/policy_index.json (' . round(microtime(true) - $start, 1) . ' giây)' . PHP_EOL;
