<?php
/**
 * Bù chấm công còn thiếu cho tài khoản mẫu NV001–NV010 (chỉ ngày đã qua, không đụng ngày hôm nay).
 *  · Ngày làm việc (T2–T6, không lễ) chưa có bản ghi → tạo theo đơn đã duyệt:
 *      - có đơn nghỉ phép đã duyệt: bỏ qua (LEAVE đã ghi khi duyệt);
 *      - có đơn công tác đã duyệt: BUSINESS_TRIP, 8 giờ;
 *      - có đơn làm từ xa đã duyệt: REMOTE, giờ vào/ra ngẫu nhiên, giờ làm theo quy tắc chấm công;
 *      - còn lại: PRESENT/LATE theo giờ vào ngẫu nhiên 08:00–08:50, giờ ra 17:30–18:25.
 *  · Bản ghi đã qua có giờ vào nhưng thiếu giờ ra → điền giờ ra theo cùng khoảng giờ.
 * Giờ làm: trong ca 08:30–17:30, trừ 1 giờ nghỉ trưa, tối đa 8 giờ.
 *   php Back-End/database/backfill_sample_attendance.php --dry   (chỉ liệt kê)
 *   php Back-End/database/backfill_sample_attendance.php         (ghi thật, trong một transaction)
 */
require_once __DIR__ . '/../configs/env.php';

date_default_timezone_set('Asia/Ho_Chi_Minh');
$dry = in_array('--dry', $argv ?? [], true);
$today = date('Y-m-d');

$db = new PDO(
    'mysql:host=' . DB_HOST . (defined('DB_PORT') && DB_PORT ? ';port=' . DB_PORT : '') . ';dbname=' . DB_NAME . ';charset=utf8mb4',
    DB_USERNAME,
    DB_PASSWORD,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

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

$users = $db->query("SELECT id, employee_code FROM users WHERE employee_code BETWEEN 'NV001' AND 'NV010' ORDER BY employee_code")->fetchAll(PDO::FETCH_ASSOC);
$holidays = $db->query('SELECT holiday_date FROM public_holidays')->fetchAll(PDO::FETCH_COLUMN);
$holidays = array_map(fn ($d) => substr((string) $d, 0, 10), $holidays);

// Các ngày đã qua, từ 01/12/2026 đến hôm qua (hoặc cả hôm nay nếu đã sau 18:30), chỉ T2–T6 không phải ngày lễ.
$lastDay = date('H:i') >= '18:30' ? $today : date('Y-m-d', strtotime('-1 day'));
$days = [];
for ($t = strtotime('2026-12-01'); date('Y-m-d', $t) <= $lastDay; $t += 86400) {
    $d = date('Y-m-d', $t);
    if ((int) date('N', $t) <= 5 && !in_array($d, $holidays, true)) {
        $days[] = $d;
    }
}

$exists = $db->prepare('SELECT id, check_in, check_out, status FROM attendance_records WHERE user_id = :u AND work_date = :d LIMIT 1');
$leave = $db->prepare("SELECT 1 FROM leave_requests WHERE user_id = :u AND status = 'APPROVED' AND :d BETWEEN start_date AND end_date LIMIT 1");
$trip = $db->prepare("SELECT type FROM work_location_requests WHERE user_id = :u AND status = 'APPROVED' AND :d BETWEEN start_date AND end_date LIMIT 1");
$insert = $db->prepare(
    "INSERT INTO attendance_records (user_id, work_date, shift, shift_start, shift_end, check_in, check_out, status, work_hours, ot_hours, note, created_at)
     VALUES (:u, :d, 'Ca hành chính', '08:30:00', '17:30:00', :in, :out, :s, :h, 0, 'Chấm công mẫu (bù)', :created)"
);
$fillOut = $db->prepare('UPDATE attendance_records SET check_out = :out, work_hours = :h WHERE id = :id');

$plan = ['insert' => [], 'checkout' => [], 'skipped' => []];
foreach ($users as $u) {
    $uid = (int) $u['id'];
    foreach ($days as $d) {
        $exists->execute(['u' => $uid, 'd' => $d]);
        $row = $exists->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            if ($row['check_in'] !== null && $row['check_out'] === null && in_array($row['status'], ['PRESENT', 'LATE', 'REMOTE'], true)) {
                $plan['checkout'][] = ['id' => (int) $row['id'], 'code' => $u['employee_code'], 'd' => $d, 'in' => substr($row['check_in'], 0, 8)];
            }
            continue;
        }
        $leave->execute(['u' => $uid, 'd' => $d]);
        if ($leave->fetchColumn()) {
            $plan['skipped'][] = "{$u['employee_code']} $d: có đơn nghỉ phép đã duyệt";
            continue;
        }
        $trip->execute(['u' => $uid, 'd' => $d]);
        $type = $trip->fetchColumn();
        if ($type === 'BUSINESS_TRIP') {
            $plan['insert'][] = ['uid' => $uid, 'code' => $u['employee_code'], 'd' => $d, 'in' => null, 'out' => null, 's' => 'BUSINESS_TRIP', 'h' => 8.0];
            continue;
        }
        $in = $type === 'REMOTE' ? randomTime('08:00:00', '08:45:00') : randomTime('08:00:00', '08:50:00');
        $out = randomTime('17:30:00', '18:25:00');
        $status = $type === 'REMOTE' ? 'REMOTE' : ($in > '08:30:00' ? 'LATE' : 'PRESENT');
        $plan['insert'][] = ['uid' => $uid, 'code' => $u['employee_code'], 'd' => $d, 'in' => $in, 'out' => $out, 's' => $status, 'h' => workHours($in, $out)];
    }
}

echo "Bản ghi sẽ tạo: " . count($plan['insert']) . "\n";
foreach ($plan['insert'] as $p) {
    echo "  + {$p['code']} {$p['d']} {$p['s']} " . ($p['in'] ?? '—') . ' → ' . ($p['out'] ?? '—') . " ({$p['h']} giờ)\n";
}
echo "Dòng sẽ điền giờ ra: " . count($plan['checkout']) . "\n";
foreach ($plan['checkout'] as $p) {
    echo "  ~ {$p['code']} {$p['d']} vào {$p['in']}\n";
}
foreach ($plan['skipped'] as $s) {
    echo "  - bỏ qua: $s\n";
}
if ($dry) {
    echo "(chế độ --dry, chưa ghi gì)\n";
    exit(0);
}

$db->beginTransaction();
try {
    foreach ($plan['insert'] as $p) {
        $created = $p['d'] . ' ' . ($p['out'] ?? '18:00:00');
        $insert->execute(['u' => $p['uid'], 'd' => $p['d'], 'in' => $p['in'], 'out' => $p['out'], 's' => $p['s'], 'h' => $p['h'], 'created' => $created]);
    }
    foreach ($plan['checkout'] as $p) {
        $out = randomTime('17:30:00', '18:25:00');
        $fillOut->execute(['out' => $out, 'h' => workHours($p['in'], $out), 'id' => $p['id']]);
    }
    $db->commit();
} catch (Throwable $e) {
    $db->rollBack();
    throw $e;
}
echo "Đã tạo " . count($plan['insert']) . " bản ghi và điền " . count($plan['checkout']) . " giờ ra.\n";
