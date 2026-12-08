<?php
/**
 * Thêm chú thích (COMMENT) cho các cột trong column_comments.php.
 * Giữ nguyên kiểu dữ liệu, giá trị mặc định, NULL và AUTO_INCREMENT: lấy định nghĩa cột từ SHOW CREATE TABLE.
 *   php Back-End/database/apply_column_comments.php --dry            in câu lệnh, không ghi
 *   php Back-End/database/apply_column_comments.php                    ghi vào database cấu hình (DB_NAME)
 *   php Back-End/database/apply_column_comments.php --db=qlns_test     ghi vào database khác (ví dụ để thử)
 */
require_once __DIR__ . '/../configs/env.php';

$dry = in_array('--dry', $argv ?? [], true);
$dbName = DB_NAME;
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--db=')) {
        $dbName = substr($arg, 5);
    }
}

$dict = require __DIR__ . '/column_comments.php';

$pdo = new PDO(
    'mysql:host=' . DB_HOST . (defined('DB_PORT') && DB_PORT ? ';port=' . DB_PORT : '') . ';dbname=' . $dbName . ';charset=utf8mb4',
    DB_USERNAME,
    DB_PASSWORD,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$statements = [];
foreach ($dict as $table => $columns) {
    $create = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM)[1];
    foreach (explode("\n", $create) as $line) {
        if (!preg_match('/^\s+`([^`]+)` /', $line, $m) || !array_key_exists($m[1], $columns)) {
            continue;
        }
        if (str_contains($line, ' COMMENT ')) {
            continue; // đã có chú thích thì không ghi đè
        }
        $definition = rtrim(trim($line), ',');
        $comment = str_replace(['\\', "'"], ['\\\\', "''"], $columns[$m[1]]);
        $statements[] = "ALTER TABLE `{$table}` MODIFY COLUMN {$definition} COMMENT '{$comment}';";
    }
}

if ($dry) {
    echo implode(PHP_EOL, $statements) . PHP_EOL;
    echo 'Sẽ ghi ' . count($statements) . ' chú thích vào database ' . $dbName . '.' . PHP_EOL;
    exit(0);
}

foreach ($statements as $sql) {
    $pdo->exec($sql);
}
echo 'Đã ghi ' . count($statements) . ' chú thích vào database ' . $dbName . '.' . PHP_EOL;
