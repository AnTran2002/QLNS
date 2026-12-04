<?php
/**
 * Nhắc chấm công tự động: gửi vào mục Thông báo của nhân viên.
 *   php Back-End/database/attendance_reminder.php --mode=in    (chạy 08:15: nhắc sắp đến giờ chấm vào 08:30)
 *   php Back-End/database/attendance_reminder.php --mode=out   (chạy 17:15: nhắc sắp đến giờ chấm ra 17:30)
 * Chỉ nhắc vào ngày làm việc (T2–T6, không phải ngày lễ). Mỗi nhân viên và mỗi loại nhắc chỉ nhận một lần mỗi ngày.
 *  · in:  chưa có giờ vào hôm nay, không nghỉ phép và không đi công tác.
 *  · out: đã có giờ vào, chưa có giờ ra, không đi công tác.
 */
require_once __DIR__ . '/../configs/env.php';

date_default_timezone_set('Asia/Ho_Chi_Minh');

$mode = 'in';
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--mode=')) {
        $mode = substr($arg, 7);
    }
}
if (!in_array($mode, ['in', 'out'], true)) {
    fwrite(STDERR, "--mode phải là in hoặc out\n");
    exit(1);
}

$pdo = new PDO(
    'mysql:host=' . DB_HOST . (defined('DB_PORT') && DB_PORT ? ';port=' . DB_PORT : '') . ';dbname=' . DB_NAME . ';charset=utf8mb4',
    DB_USERNAME,
    DB_PASSWORD,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$today = date('Y-m-d');
$weekday = (int) date('N', strtotime($today)); // 1 = T2 … 7 = CN
if ($weekday > 5) {
    echo "Hôm nay là cuối tuần, không nhắc.\n";
    exit(0);
}
$holiday = $pdo->prepare('SELECT 1 FROM public_holidays WHERE holiday_date = :d LIMIT 1');
$holiday->execute(['d' => $today]);
if ($holiday->fetchColumn()) {
    echo "Hôm nay là ngày nghỉ lễ, không nhắc.\n";
    exit(0);
}

if ($mode === 'in') {
    // Chưa có giờ vào, không nghỉ phép đã duyệt, không công tác.
    $sql = "SELECT u.id AS user_id
            FROM users u
            LEFT JOIN attendance_records a ON a.user_id = u.id AND a.work_date = :d
            WHERE u.status <> 'Đã thôi việc'
              AND (a.id IS NULL OR (a.check_in IS NULL AND a.status NOT IN ('LEAVE', 'BUSINESS_TRIP')))
              AND NOT EXISTS (
                  SELECT 1 FROM leave_requests lr
                  WHERE lr.user_id = u.id AND lr.status = 'APPROVED' AND :d2 BETWEEN lr.start_date AND lr.end_date
              )";
    $type = 'CHECKIN_REMINDER';
    $title = 'Sắp đến giờ chấm vào';
    $text = 'Hôm nay ca làm bắt đầu lúc 08:30. Hãy chấm vào trước 09:30 để được tính công (ngày ' . date('d/m/Y', strtotime($today)) . ').';
} else {
    // Đã có giờ vào, chưa có giờ ra, không công tác.
    $sql = "SELECT u.id AS user_id
            FROM users u
            JOIN attendance_records a ON a.user_id = u.id AND a.work_date = :d
            WHERE u.status <> 'Đã thôi việc'
              AND a.check_in IS NOT NULL AND a.check_out IS NULL
              AND a.status <> 'BUSINESS_TRIP'";
    $type = 'CHECKOUT_REMINDER';
    $title = 'Sắp đến giờ chấm ra';
    $text = 'Ca làm kết thúc lúc 17:30. Hãy chấm ra khi kết thúc ca để ghi nhận đủ giờ làm (ngày ' . date('d/m/Y', strtotime($today)) . ').';
}

$stmt = $pdo->prepare($sql);
$params = ['d' => $today];
if ($mode === 'in') {
    $params['d2'] = $today;
}
$stmt->execute($params);
$users = $stmt->fetchAll(PDO::FETCH_COLUMN);

$already = $pdo->prepare("SELECT 1 FROM notifications WHERE user_id = :u AND type = :t AND DATE(created_at) = CURDATE() LIMIT 1");
$insert = $pdo->prepare("INSERT INTO notifications (user_id, type, title, message, link) VALUES (:u, :t, :title, :m, '/nhan-vien/cham-cong-khuon-mat')");

$sent = 0;
foreach ($users as $uid) {
    $already->execute(['u' => $uid, 't' => $type]);
    if ($already->fetchColumn()) {
        continue;
    }
    $insert->execute(['u' => $uid, 't' => $type, 'title' => $title, 'm' => $text]);
    $sent++;
}

echo "Nhắc " . ($mode === 'in' ? 'chấm vào' : 'chấm ra') . " ngày {$today}: {$sent} thông báo đã gửi.\n";
