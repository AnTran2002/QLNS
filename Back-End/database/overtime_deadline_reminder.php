<?php
/**
 * Nhắc hạn tạo phiếu làm thêm: chạy mỗi ngày (ví dụ bằng Windows Task Scheduler), ví dụ:
 *   php Back-End/database/overtime_deadline_reminder.php
 *
 * Với mỗi ngày đi làm đã ở lại sau giờ kết thúc ca, chưa có phiếu làm thêm, và hạn tạo phiếu là NGÀY MAI,
 * gửi một thông báo cho nhân viên. Mỗi nhân viên và mỗi ngày chỉ nhận một lần.
 */
require_once __DIR__ . '/../configs/env.php';
require_once __DIR__ . '/../services/OvertimePolicy.php';

$pdo = new PDO(
    'mysql:host=' . DB_HOST . (defined('DB_PORT') && DB_PORT ? ';port=' . DB_PORT : '') . ';dbname=' . DB_NAME . ';charset=utf8mb4',
    DB_USERNAME,
    DB_PASSWORD,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$tomorrow = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');
// Hạn của ngày làm D là D + 7. Hạn là ngày mai ⇒ D = mai − 7.
$workDate = (new DateTimeImmutable($tomorrow))->modify('-' . OvertimePolicy::REQUEST_DEADLINE_DAYS . ' days')->format('Y-m-d');

$stmt = $pdo->prepare(
    "SELECT a.user_id, a.work_date, a.shift_end, a.check_out
     FROM attendance_records a
     WHERE a.work_date = :d AND a.check_out IS NOT NULL
       AND a.status IN ('PRESENT', 'LATE', 'REMOTE', 'BUSINESS_TRIP')
       AND a.check_out > a.shift_end
       AND NOT EXISTS (
           SELECT 1 FROM overtime_requests r
           WHERE r.user_id = a.user_id AND r.work_date = a.work_date AND r.status IN ('PENDING', 'APPROVED')
       )"
);
$stmt->execute(['d' => $workDate]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$already = $pdo->prepare(
    "SELECT 1 FROM notifications WHERE user_id = :u AND type = 'OT_DEADLINE' AND DATE(created_at) = CURDATE() AND message LIKE :m LIMIT 1"
);
$insert = $pdo->prepare(
    "INSERT INTO notifications (user_id, type, title, message, link) VALUES (:u, 'OT_DEADLINE', :t, :m, '/nhan-vien/lam-them')"
);

$sent = 0;
foreach ($rows as $row) {
    $marker = "ngày {$row['work_date']}";
    $already->execute(['u' => $row['user_id'], 'm' => "%{$marker}%"]);
    if ($already->fetchColumn()) {
        continue;
    }
    $insert->execute([
        'u' => $row['user_id'],
        't' => 'Sắp hết hạn tạo phiếu làm thêm',
        'm' => "Bạn ở lại làm việc sau giờ ca {$marker} nhưng chưa có phiếu làm thêm. Hạn tạo phiếu là ngày mai ({$tomorrow}). Quá hạn, bạn sẽ cần Nhân sự mở phiếu ngoại lệ.",
    ]);
    $sent++;
}

echo "Hạn tạo phiếu ngày {$tomorrow} (ngày làm {$workDate}): {$sent} thông báo đã gửi.\n";
