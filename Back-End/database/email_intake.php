<?php
/**
 * Đọc hộp thư ứng tuyển (Gmail) và xử lý email chưa xem. Chạy định kỳ bằng Task Scheduler (ví dụ 15 phút/lần).
 *   php Back-End/database/email_intake.php --dry   (chỉ đọc và đếm, không tạo ứng viên, không đánh dấu đã xem)
 *   php Back-End/database/email_intake.php         (xử lý thật)
 * Email đã xử lý (kể cả không khớp vị trí hoặc không có CV) được đánh dấu đã xem để không đọc lại.
 */
require_once __DIR__ . '/../configs/env.php';
require_once __DIR__ . '/../services/MailInbox.php';
require_once __DIR__ . '/../services/EmailIntake.php';

date_default_timezone_set('Asia/Ho_Chi_Minh');
$dry = in_array('--dry', $argv ?? [], true);

try {
    $messages = MailInbox::fetchUnseen(50);
} catch (RuntimeException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

$counts = [];
foreach ($messages as $msg) {
    if ($dry) {
        $counts['chưa xử lý (dry)'] = ($counts['chưa xử lý (dry)'] ?? 0) + 1;
        continue;
    }
    $status = EmailIntake::process($msg);
    $counts[$status] = ($counts[$status] ?? 0) + 1;
    try {
        MailInbox::markSeen((int) $msg['uid']);
    } catch (RuntimeException $e) {
        // Không đánh dấu được thì lần sau email được xử lý lại, nhưng Message-ID chặn tạo trùng.
        fwrite(STDERR, 'Chưa đánh dấu đã xem: ' . $e->getMessage() . "\n");
    }
}
echo ($dry ? 'Dry run: ' : 'Đã xử lý: ') . count($messages) . ' email chưa xem. ' . json_encode($counts, JSON_UNESCAPED_UNICODE) . "\n";
