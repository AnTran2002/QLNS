<?php
/**
 * Điền giờ ra hôm nay cho tài khoản mẫu NV001–NV010 (chạy lúc 18:30 các ngày làm việc).
 *  · Chỉ điền dòng có giờ vào hôm nay mà chưa có giờ ra (PRESENT, LATE, REMOTE).
 *  · Giờ ra ngẫu nhiên 17:30–18:25, luôn trước thời điểm chạy để không ghi giờ tương lai.
 *  · Giờ làm theo cùng quy tắc chấm công thật: trong ca 08:30–17:30, trừ 1 giờ nghỉ trưa, tối đa 8 giờ.
 * Không đụng đến tài khoản thật hoặc ngày khác.
 *   php Back-End/database/fill_today_checkouts.php --dry   (chỉ đếm)
 *   php Back-End/database/fill_today_checkouts.php         (ghi thật)
 */
require_once __DIR__ . '/../configs/env.php';

date_default_timezone_set('Asia/Ho_Chi_Minh');
$dry = in_array('--dry', $argv ?? [], true);
$today = date('Y-m-d');
$now = date('Y-m-d H:i:s');

$db = new PDO(
    'mysql:host=' . DB_HOST . (defined('DB_PORT') && DB_PORT ? ';port=' . DB_PORT : '') . ';dbname=' . DB_NAME . ';charset=utf8mb4',
    DB_USERNAME,
    DB_PASSWORD,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

/** Giờ làm: khoảng từ vào đến ra, giới hạn trong ca 08:30–17:30, trừ 1 giờ nghỉ trưa, tối đa 8 giờ. */
function workHours(string $in, string $out): float
{
    $start = max(strtotime("1970-01-01 $in"), strtotime('1970-01-01 08:30:00'));
    $end = min(strtotime("1970-01-01 $out"), strtotime('1970-01-01 17:30:00'));
    return round(min(8.0, max(0.0, ($end - $start) / 3600 - 1)), 2);
}

function randomTime(string $from, string $to): string
{
    return date('H:i:s', random_int(strtotime("1970-01-01 $from"), strtotime("1970-01-01 $to")));
}

$rows = $db->prepare(
    "SELECT a.id, a.check_in
     FROM attendance_records a JOIN users u ON u.id = a.user_id
     WHERE u.employee_code BETWEEN 'NV001' AND 'NV010'
       AND a.work_date = :d
       AND a.status IN ('PRESENT', 'LATE', 'REMOTE')
       AND a.check_in IS NOT NULL AND a.check_out IS NULL"
);
$rows->execute(['d' => $today]);
$list = $rows->fetchAll(PDO::FETCH_ASSOC);

$update = $db->prepare('UPDATE attendance_records SET check_out = :out, work_hours = :h WHERE id = :id');
$changed = 0;
foreach ($list as $r) {
    $out = randomTime('17:30:00', '18:25:00');
    if ($today . ' ' . $out > $now) {
        // Không ghi giờ ra sau thời điểm hiện tại.
        continue;
    }
    if (!$dry) {
        $update->execute(['out' => $out, 'h' => workHours(substr($r['check_in'], 0, 8), $out), 'id' => $r['id']]);
        $changed += $update->rowCount();
    } else {
        $changed++;
    }
}

echo ($dry ? 'Sẽ điền ' : 'Đã điền ') . $changed . " giờ ra hôm nay ({$today}) cho NV001–NV010.\n";
