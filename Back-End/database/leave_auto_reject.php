<?php
/**
 * Tự từ chối đơn nghỉ phép quá hạn: đơn còn PENDING mà ngày kết thúc đã qua.
 *   php Back-End/database/leave_auto_reject.php --dry   (chỉ liệt kê, không ghi)
 *   php Back-End/database/leave_auto_reject.php         (ghi thật: đổi REJECTED, ghi lý do, gửi thông báo cho nhân viên)
 * Chạy hằng ngày, sáng sớm. Chỉ tác động đơn còn PENDING, nên chạy lại nhiều lần vẫn an toàn.
 */
require_once __DIR__ . '/../configs/env.php';
require_once __DIR__ . '/../services/LeavePolicy.php';

date_default_timezone_set('Asia/Ho_Chi_Minh');
$dry = in_array('--dry', $argv ?? [], true);
$today = date('Y-m-d');

$pdo = new PDO(
    'mysql:host=' . DB_HOST . (defined('DB_PORT') && DB_PORT ? ';port=' . DB_PORT : '') . ';dbname=' . DB_NAME . ';charset=utf8mb4',
    DB_USERNAME,
    DB_PASSWORD,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$overdue = $pdo->prepare(
    "SELECT l.id, l.user_id, l.type, l.start_date, l.end_date, u.employee_code
     FROM leave_requests l JOIN users u ON u.id = l.user_id
     WHERE l.status = 'PENDING' AND l.end_date < :today
     ORDER BY l.end_date, l.id"
);
$overdue->execute(['today' => $today]);
$rows = $overdue->fetchAll(PDO::FETCH_ASSOC);

if ($dry) {
    foreach ($rows as $r) {
        echo "{$r['employee_code']} · đơn #{$r['id']} · {$r['start_date']} → {$r['end_date']}\n";
    }
    echo "Sẽ tự từ chối " . count($rows) . " đơn quá hạn (hôm nay {$today}).\n";
    exit(0);
}

$reject = $pdo->prepare(
    "UPDATE leave_requests SET status = 'REJECTED', review_note = :note, reviewed_at = NOW()
     WHERE id = :id AND status = 'PENDING'"
);
$notify = $pdo->prepare(
    "INSERT INTO notifications (user_id, type, title, message, link) VALUES (:u, 'LEAVE_REVIEW', :title, :m, '/nhan-vien/nghi-phep')"
);

$count = 0;
foreach ($rows as $r) {
    $pdo->beginTransaction();
    try {
        $reject->execute(['note' => LeavePolicy::autoRejectNote($r['end_date']), 'id' => $r['id']]);
        if ($reject->rowCount() === 1) {
            $notify->execute([
                'u' => $r['user_id'],
                'title' => 'Đơn nghỉ phép đã bị từ chối tự động',
                'm' => "Đơn nghỉ từ {$r['start_date']} đến {$r['end_date']} chưa được duyệt trước khi hết hạn nên đã bị từ chối tự động. Nếu vẫn cần nghỉ, hãy tạo đơn mới.",
            ]);
            $count++;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

echo "Đã tự từ chối {$count} đơn nghỉ phép quá hạn (hôm nay {$today}).\n";
