<?php

require_once __DIR__ . '/CvStorage.php';
require_once __DIR__ . '/../models/BaseModel.php';

/**
 * Chính sách lưu trữ dữ liệu ứng tuyển:
 *  - Nhật ký email (inbound_emails): xóa sau 30 ngày.
 *  - Ứng viên bị từ chối (REJECTED): sau 6 tháng kể từ closed_at thì xóa CV, xóa thông tin cá nhân và điểm AI.
 *    Dòng ứng viên được giữ (không tên, không liên hệ) để thống kê tuyển dụng.
 *  - Ứng viên đã nhận việc hoặc đang trong quy trình: không xóa ở đây.
 */
final class RetentionPolicy extends BaseModel
{
    public const LOG_DAYS = 30;
    public const REJECTED_MONTHS = 6;

    /** @return array{log_deleted: int, cv_purged: int, backfilled: int} */
    public static function run(bool $dry = false): array
    {
        $self = new self();
        $db = $self->db;
        $result = ['log_deleted' => 0, 'cv_purged' => 0, 'backfilled' => 0];

        $logCutoff = date('Y-m-d H:i:s', strtotime('-' . self::LOG_DAYS . ' days'));
        $n = $db->prepare('SELECT COUNT(*) FROM inbound_emails WHERE processed_at < ?');
        $n->execute([$logCutoff]);
        $result['log_deleted'] = (int) $n->fetchColumn();
        if (!$dry && $result['log_deleted'] > 0) {
            // CV đang chờ HR gán vị trí cũng hết hạn cùng nhật ký.
            $files = $db->prepare('SELECT cv_path FROM inbound_emails WHERE processed_at < ? AND cv_path IS NOT NULL');
            $files->execute([$logCutoff]);
            foreach ($files->fetchAll(PDO::FETCH_COLUMN) as $path) {
                @unlink(CvStorage::dir() . basename((string) $path));
            }
            $d = $db->prepare('DELETE FROM inbound_emails WHERE processed_at < ?');
            $d->execute([$logCutoff]);
        }

        // Hồ sơ từ chối trước khi có cột closed_at: lấy thời điểm cập nhật cuối làm mốc.
        $missing = $db->query("SELECT COUNT(*) FROM candidates WHERE status = 'REJECTED' AND closed_at IS NULL")->fetchColumn();
        $result['backfilled'] = (int) $missing;
        if (!$dry && $missing > 0) {
            $db->exec("UPDATE candidates SET closed_at = updated_at WHERE status = 'REJECTED' AND closed_at IS NULL");
        }

        $cutoff = date('Y-m-d H:i:s', strtotime('-' . self::REJECTED_MONTHS . ' months'));
        $stmt = $db->prepare(
            "SELECT id, cv_path FROM candidates
             WHERE status = 'REJECTED' AND closed_at IS NOT NULL AND closed_at < ? AND cv_purged_at IS NULL"
        );
        $stmt->execute([$cutoff]);
        $rows = $stmt->fetchAll();
        $result['cv_purged'] = count($rows);
        if ($dry) {
            return $result;
        }
        foreach ($rows as $row) {
            if ($row['cv_path']) {
                @unlink(CvStorage::dir() . basename((string) $row['cv_path']));
            }
            $u = $db->prepare(
                "UPDATE candidates SET full_name = 'Đã xóa theo chính sách lưu trữ', email = NULL, phone = NULL,
                     cv_filename = NULL, cv_path = NULL, screening_score = NULL, screening_verdict = NULL,
                     screening_result = NULL, screened_at = NULL, cv_purged_at = NOW()
                 WHERE id = ?"
            );
            $u->execute([(int) $row['id']]);
        }
        return $result;
    }
}
