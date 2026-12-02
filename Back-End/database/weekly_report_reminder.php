<?php
/**
 * Nhắc nộp báo cáo công việc tuần. Chạy mỗi ngày bằng Task Scheduler; script chỉ gửi vào THỨ SÁU:
 *   php Back-End/database/weekly_report_reminder.php
 * Tuỳ chọn để kiểm thử:  php ... weekly_report_reminder.php 2026-12-04 force   (ngày cụ thể, bỏ qua kiểm tra thứ Sáu)
 *
 * Gửi thông báo cho nhân viên có ngày làm từ xa đã duyệt trong tuần hiện tại mà chưa nộp báo cáo.
 * Mỗi nhân viên, mỗi tuần, mỗi ngày chỉ nhận một lần.
 */
require_once __DIR__ . '/../configs/env.php';
require_once __DIR__ . '/../services/WeeklyReportPolicy.php';
require_once __DIR__ . '/../services/LeavePolicy.php';

$today = $argv[1] ?? date('Y-m-d');
$force = ($argv[2] ?? '') === 'force';
if (!$force && (int) (new DateTimeImmutable($today))->format('N') !== 5) {
    echo "Hôm nay ({$today}) không phải thứ Sáu: không gửi nhắc.\n";
    exit(0);
}

$pdo = new PDO(
    'mysql:host=' . DB_HOST . (defined('DB_PORT') && DB_PORT ? ';port=' . DB_PORT : '') . ';dbname=' . DB_NAME . ';charset=utf8mb4',
    DB_USERNAME,
    DB_PASSWORD,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$week = WeeklyReportPolicy::weekStart($today);
$weekEnd = (new DateTimeImmutable($week))->modify('+6 days')->format('Y-m-d');
$weekLabel = (new DateTimeImmutable($week))->format('d/m/Y');

$stmt = $pdo->prepare(
    "SELECT DISTINCT u.id AS user_id
     FROM work_location_requests r JOIN users u ON u.id = r.user_id
     WHERE r.type = 'REMOTE' AND r.status = 'APPROVED' AND r.start_date <= :end AND r.end_date >= :start
       AND u.status <> 'Đã thôi việc'
       AND NOT EXISTS (SELECT 1 FROM weekly_work_reports w WHERE w.user_id = u.id AND w.week_start = :week)"
);
$stmt->execute(['start' => $week, 'end' => $weekEnd, 'week' => $week]);
$users = $stmt->fetchAll(PDO::FETCH_COLUMN);

$already = $pdo->prepare(
    "SELECT 1 FROM notifications WHERE user_id = :u AND type = 'WEEKLY_REPORT_DUE' AND DATE(created_at) = CURDATE() AND message LIKE :m LIMIT 1"
);
$insert = $pdo->prepare(
    "INSERT INTO notifications (user_id, type, title, message, link) VALUES (:u, 'WEEKLY_REPORT_DUE', :t, :m, '/nhan-vien/tu-xa')"
);

$sent = 0;
foreach ($users as $uid) {
    $already->execute(['u' => $uid, 'm' => "%tuần từ {$weekLabel}%"]);
    if ($already->fetchColumn()) {
        continue;
    }
    $insert->execute([
        'u' => $uid,
        't' => 'Nhắc nộp báo cáo công việc tuần',
        'm' => "Tuần từ {$weekLabel} bạn có ngày làm từ xa đã được duyệt. Hãy nộp báo cáo công việc tuần trước khi kết thúc hôm nay.",
    ]);
    $sent++;
}

echo "Tuần từ {$weekLabel}: {$sent} thông báo nhắc nộp báo cáo đã gửi.\n";
