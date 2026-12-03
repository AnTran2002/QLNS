<?php
// Điền giờ vào/ra cho chấm công mẫu của NV001–NV010 (chỉ tài khoản mẫu).
//  · Làm từ xa (REMOTE): giờ vào ngẫu nhiên 08:00–08:45, giờ ra ngẫu nhiên 17:15–18:30; giờ làm = khoảng thời gian trừ 1 giờ nghỉ trưa, tối đa 8.
//  · Văn phòng (PRESENT/LATE) còn thiếu: giờ vào 08:30 (LATE 08:45), giờ ra 17:30, 8 giờ làm.
//  · Công tác (BUSINESS_TRIP): không có giờ vào/ra, mặc định 8 giờ làm (đã ghi sẵn khi duyệt).
// Chỉ thay dòng đang trống giờ vào, hoặc dòng do script này điền trước đó (08:30–17:30 làm từ xa). Không đụng đến giờ chấm thật.
// Cách chạy: php Back-End/database/fill_sample_checkins.php          (ghi thật)
//            php Back-End/database/fill_sample_checkins.php --dry    (chỉ đếm, không ghi)
require_once __DIR__ . '/../configs/env.php';
require_once __DIR__ . '/../models/BaseModel.php';

$dry = in_array('--dry', $argv ?? [], true);
$db = new PDO(
    'mysql:host=' . DB_HOST . (defined('DB_PORT') && DB_PORT ? ';port=' . DB_PORT : '') . ';dbname=' . DB_NAME . ';charset=utf8mb4',
    DB_USERNAME,
    DB_PASSWORD,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

date_default_timezone_set('Asia/Ho_Chi_Minh');
$now = date('Y-m-d H:i:s');
$today = date('Y-m-d');

$rows = $db->query(
    "SELECT a.id, a.status, a.check_in, a.work_date FROM attendance_records a JOIN users u ON u.id = a.user_id
     WHERE u.employee_code BETWEEN 'NV001' AND 'NV010'
       AND (
            (a.check_in IS NULL AND a.status IN ('PRESENT', 'LATE', 'REMOTE'))
         OR (a.status = 'REMOTE' AND a.check_in = '08:30:00' AND a.check_out = '17:30:00')
       )"
)->fetchAll(PDO::FETCH_ASSOC);

/** Giờ làm: khoảng thời gian từ vào đến ra, trừ 1 giờ nghỉ trưa, tối đa 8 giờ (cùng quy tắc với chấm công thật). */
function workHours(string $in, string $out): float
{
    $seconds = strtotime($out) - strtotime($in);
    return round(min(8.0, max(0.0, $seconds / 3600 - 1)), 2);
}

/** Giờ ngẫu nhiên trong khoảng [từ, đến] theo phút, đủ giây. */
function randomTime(string $from, string $to): string
{
    $start = (int) strtotime("1970-01-01 $from");
    $end = (int) strtotime("1970-01-01 $to");
    return date('H:i:s', random_int($start, $end));
}

$update = $db->prepare('UPDATE attendance_records SET check_in = :in, check_out = :out, work_hours = :h WHERE id = :id');
$changed = 0;
foreach ($rows as $r) {
    if ($r['status'] === 'REMOTE') {
        $in = randomTime('08:00:00', '08:45:00');
        $out = randomTime('17:15:00', '18:30:00');
    } else {
        $in = $r['status'] === 'LATE' ? '08:45:00' : '08:30:00';
        $out = '17:30:00';
    }
    // Giờ phải khớp thời gian thực: không điền giờ của ngày tương lai, và không điền giờ ra sau thời điểm hiện tại.
    if ($r['work_date'] > $today) {
        continue;
    }
    $outAt = $r['work_date'] . ' ' . $out;
    $outFuture = $r['work_date'] === $today && $outAt > $now;
    $inDb = $in;
    $outDb = $outFuture ? null : $out;
    $hours = $outFuture ? 0.0 : workHours($in, $out);
    if ($dry) {
        $changed++;
        continue;
    }
    $update->execute(['in' => $inDb, 'out' => $outDb, 'h' => $hours, 'id' => $r['id']]);
    $changed += $update->rowCount();
}

echo ($dry ? 'Sẽ điền ' : 'Đã điền ') . $changed . ' dòng chấm công mẫu thiếu giờ vào (NV001–NV010).' . PHP_EOL;
