<?php
/**
 * Xóa dữ liệu ứng tuyển hết hạn theo chính sách (nhật ký email 30 ngày; CV ứng viên bị từ chối 6 tháng).
 *   php Back-End/database/retention_purge.php --dry   (chỉ đếm)
 *   php Back-End/database/retention_purge.php         (xóa thật)
 */
require_once __DIR__ . '/../configs/env.php';
require_once __DIR__ . '/../services/RetentionPolicy.php';

date_default_timezone_set('Asia/Ho_Chi_Minh');
$dry = in_array('--dry', $argv ?? [], true);
$r = RetentionPolicy::run($dry);
echo ($dry ? 'Sẽ xóa' : 'Đã xóa') . ": nhật ký email {$r['log_deleted']}, CV ứng viên từ chối {$r['cv_purged']}"
    . ($r['backfilled'] ? ", bổ sung mốc từ chối {$r['backfilled']}" : '') . ".\n";
