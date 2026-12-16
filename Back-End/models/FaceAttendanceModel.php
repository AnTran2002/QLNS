<?php

/** Chấm công khuôn mặt tại văn phòng (migration 026). */
require_once __DIR__ . '/../services/AttendancePunchPolicy.php';
require_once __DIR__ . '/../services/PublicHolidays.php';

class FaceAttendanceModel extends BaseModel
{
    /**
     * Tài khoản KHÁC đã đăng ký một khuôn mặt trùng (khoảng cách dưới ngưỡng), hoặc null.
     * Chỉ trả về user_id để máy chủ quyết định; không dùng để lộ thông tin ra phía client.
     */
    public function duplicateOwner(array $descriptor, int $excludeUserId): ?int
    {
        $stmt = $this->db->prepare('SELECT user_id, descriptor FROM face_templates WHERE user_id <> :u');
        $stmt->execute(['u' => $excludeUserId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $other = json_decode((string) $row['descriptor'], true);
            $distance = AttendancePunchPolicy::faceDistance($descriptor, $other);
            if (AttendancePunchPolicy::faceMatches($distance)) {
                // Ghi để kiểm tra nhận nhầm: khoảng cách thực tế tới hồ sơ của tài khoản đã trùng (không ghi ảnh hay đặc trưng).
                error_log(sprintf('[Face] đăng ký của user %d trùng user %d, khoảng cách %.4f', $excludeUserId, (int) $row['user_id'], (float) $distance));
                return (int) $row['user_id'];
            }
        }
        return null;
    }

    public function officeCidrs(): array
    {
        return array_column($this->db->query('SELECT cidr FROM office_networks WHERE is_active = 1')->fetchAll(PDO::FETCH_ASSOC), 'cidr');
    }

    public function listOffices(): array
    {
        return $this->db->query('SELECT id, label, cidr, is_active FROM office_networks ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function addOffice(string $label, string $cidr): int
    {
        $this->db->prepare('INSERT INTO office_networks (label, cidr) VALUES (:l, :c)')->execute(['l' => $label, 'c' => $cidr]);
        return (int) $this->db->lastInsertId();
    }

    public function enrolledDescriptor(int $userId): ?array
    {
        $stmt = $this->db->prepare('SELECT descriptor FROM face_templates WHERE user_id = :u');
        $stmt->execute(['u' => $userId]);
        $json = $stmt->fetchColumn();
        return $json === false ? null : json_decode((string) $json, true);
    }

    /** Xoá hồ sơ khuôn mặt của một nhân viên. Trả về số dòng đã xoá. */
    public function deleteTemplate(int $userId): int
    {
        $stmt = $this->db->prepare('DELETE FROM face_templates WHERE user_id = :u');
        $stmt->execute(['u' => $userId]);
        return $stmt->rowCount();
    }

    public function enroll(int $userId, array $descriptor): void
    {
        $this->db->prepare(
            'INSERT INTO face_templates (user_id, descriptor, consent_at) VALUES (:u, :d, NOW())
             ON DUPLICATE KEY UPDATE descriptor = VALUES(descriptor), consent_at = NOW(), enrolled_at = CURRENT_TIMESTAMP'
        )->execute(['u' => $userId, 'd' => json_encode(array_map('floatval', $descriptor))]);
    }

    /** Số ngày làm việc/tuần theo hợp đồng đang hiệu lực (mặc định 5 nếu chưa có hợp đồng). */
    public function workingDaysPerWeek(int $userId): float
    {
        $stmt = $this->db->prepare("SELECT working_days_per_week FROM contracts WHERE user_id = :u AND status = 'ACTIVE' ORDER BY id DESC LIMIT 1");
        $stmt->execute(['u' => $userId]);
        $days = $stmt->fetchColumn();
        return $days === false || $days === null ? 5.0 : (float) $days;
    }

    public function isPublicHoliday(string $date): bool
    {
        $year = (int) substr($date, 0, 4);
        PublicHolidays::ensureYear($this->db, $year);
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM public_holidays WHERE holiday_date = :d');
        $stmt->execute(['d' => $date]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function todayRecord(int $userId, string $date): ?array
    {
        $stmt = $this->db->prepare('SELECT status, check_in, check_out FROM attendance_records WHERE user_id = :u AND work_date = :d');
        $stmt->execute(['u' => $userId, 'd' => $date]);
        return $stmt->fetch() ?: null;
    }

    public function recordCheckIn(int $userId, string $date, string $time, string $status): void
    {
        $this->db->prepare(
            "INSERT INTO attendance_records (user_id, work_date, check_in, check_out, status, work_hours, ot_hours, note)
             VALUES (:u, :d, :t, NULL, :s, 0, 0, 'Chấm công khuôn mặt tại văn phòng')
             ON DUPLICATE KEY UPDATE check_in = :t2, check_out = NULL, status = :s2, work_hours = 0, note = 'Chấm công khuôn mặt tại văn phòng'"
        )->execute(['u' => $userId, 'd' => $date, 't' => $time, 't2' => $time, 's' => $status, 's2' => $status]);
    }

    public function recordCheckOut(int $userId, string $date, string $time, float $hours): void
    {
        $this->db->prepare('UPDATE attendance_records SET check_out = :t, work_hours = :h WHERE user_id = :u AND work_date = :d')
            ->execute(['t' => $time, 'h' => $hours, 'u' => $userId, 'd' => $date]);
    }

    /** Quá 09:30 mà chưa chấm vào: ghi ngày vắng, không tính công. Không ghi đè khi đã có giờ vào. */
    public function markAbsent(int $userId, string $date, string $note): void
    {
        $this->db->prepare(
            "INSERT INTO attendance_records (user_id, work_date, check_in, check_out, status, work_hours, ot_hours, note)
             VALUES (:u, :d, NULL, NULL, 'ABSENT', 0, 0, :n)
             ON DUPLICATE KEY UPDATE status = 'ABSENT', check_in = NULL, check_out = NULL, work_hours = 0, note = :n2
             "
        )->execute(['u' => $userId, 'd' => $date, 'n' => $note, 'n2' => $note]);
    }

    public function logPunch(int $userId, string $date, string $type, string $punchedAt, string $ip, float $distance): void
    {
        $this->db->prepare(
            'INSERT INTO attendance_punches (user_id, work_date, punch_type, punched_at, client_ip, face_distance)
             VALUES (:u, :d, :t, :p, :ip, :f)'
        )->execute(['u' => $userId, 'd' => $date, 't' => $type, 'p' => $punchedAt, 'ip' => $ip, 'f' => round($distance, 4)]);
    }
}
