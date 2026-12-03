<?php
// Tự tạo chấm công hôm nay cho tài khoản mẫu NV001–NV010 (nếu chưa có bản ghi).
//  · Có đơn làm từ xa đã duyệt hôm nay: REMOTE, giờ vào ngẫu nhiên 08:00–08:45, chưa có giờ ra, 0 giờ làm.
//  · Có đơn công tác đã duyệt hôm nay: BUSINESS_TRIP, không có giờ vào/ra, 8 giờ làm mặc định.
//  · Có đơn nghỉ phép đã duyệt hôm nay: bỏ qua (đã có bản ghi LEAVE từ khi duyệt).
//  · Còn lại (đi làm văn phòng): giờ vào ngẫu nhiên 08:00–08:50 (sau 08:30 là LATE), chưa có giờ ra.
// Giờ ra không điền khi ngày còn đang diễn ra. Không đụng đến ngày khác hoặc tài khoản thật.
// Cách chạy: php Back-End/database/fill_today_checkins.php          (ghi thật)
//            php Back-End/database/fill_today_checkins.php --dry    (chỉ đếm)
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

/** Giờ ngẫu nhiên trong khoảng [từ, đến], HH:MM:SS. */
function randomTime(string $from, string $to): string
{
    $start = (int) strtotime("1970-01-01 $from");
    $end = (int) strtotime("1970-01-01 $to");
    return date('H:i:s', random_int($start, $end));
}

$users = $db->query("SELECT id, employee_code FROM users WHERE employee_code BETWEEN 'NV001' AND 'NV010' ORDER BY employee_code")
    ->fetchAll(PDO::FETCH_ASSOC);

$created = 0;
$skipped = [];
foreach ($users as $u) {
    $uid = (int) $u['id'];
    $code = $u['employee_code'];

    $exists = $db->prepare('SELECT 1 FROM attendance_records WHERE user_id = :u AND work_date = :d LIMIT 1');
    $exists->execute(['u' => $uid, 'd' => $today]);
    if ($exists->fetchColumn()) {
        $skipped[] = "$code: đã có chấm công hôm nay";
        continue;
    }

    $req = $db->prepare(
        "SELECT type FROM work_location_requests WHERE user_id = :u AND status = 'APPROVED' AND :d BETWEEN start_date AND end_date LIMIT 1"
    );
    $req->execute(['u' => $uid, 'd' => $today]);
    $type = $req->fetchColumn();

    $leave = $db->prepare("SELECT 1 FROM leave_requests WHERE user_id = :u AND status = 'APPROVED' AND :d BETWEEN start_date AND end_date LIMIT 1");
    $leave->execute(['u' => $uid, 'd' => $today]);
    if ($leave->fetchColumn()) {
        $skipped[] = "$code: có đơn nghỉ phép đã duyệt";
        continue;
    }

    if ($type === 'BUSINESS_TRIP') {
        $status = 'BUSINESS_TRIP';
        $in = null;
        $hours = 8.0;
    } elseif ($type === 'REMOTE') {
        $status = 'REMOTE';
        $in = randomTime('08:00:00', '08:45:00');
        $hours = 0.0;
    } else {
        $in = randomTime('08:00:00', '08:50:00');
        $status = $in > '08:30:00' ? 'LATE' : 'PRESENT';
        $hours = 0.0;
    }

    // Giờ vào phải không vượt thời điểm hiện tại.
    if ($in !== null && $today . ' ' . $in > $now) {
        $skipped[] = "$code: giờ vào dự kiến sau thời điểm hiện tại, bỏ qua";
        continue;
    }

    if (!$dry) {
        $ins = $db->prepare(
            "INSERT INTO attendance_records (user_id, work_date, check_in, check_out, status, work_hours, ot_hours, note)
             VALUES (:u, :d, :in, NULL, :s, :h, 0, :n)"
        );
        $ins->execute(['u' => $uid, 'd' => $today, 'in' => $in, 's' => $status, 'h' => $hours, 'n' => 'Chấm công mẫu hôm nay']);
    }
    $created++;
}

echo ($dry ? 'Sẽ tạo ' : 'Đã tạo ') . $created . ' bản ghi chấm công hôm nay cho NV001–NV010.' . PHP_EOL;
foreach ($skipped as $s) {
    echo '  - bỏ qua ' . $s . PHP_EOL;
}
