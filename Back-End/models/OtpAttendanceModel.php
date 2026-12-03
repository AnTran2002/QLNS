<?php

require_once __DIR__ . '/BaseModel.php';
require_once __DIR__ . '/../services/OtpPolicy.php';
require_once __DIR__ . '/../services/AttendancePunchPolicy.php';

/** Mã OTP chấm vào làm từ xa/công tác và ghi chấm công (migration 027). */
class OtpAttendanceModel extends BaseModel
{
    /** Mã gần nhất của (nhân viên, ngày làm việc, loại), kể cả đã dùng. */
    public function latest(int $userId, string $date, string $type): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM attendance_otps WHERE user_id = :u AND work_date = :d AND punch_type = :t ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute(['u' => $userId, 'd' => $date, 't' => $type]);
        return $stmt->fetch() ?: null;
    }

    public function create(int $userId, string $date, string $type, string $codeHash, string $expiresAt, string $sentAt): int
    {
        $this->db->prepare(
            'INSERT INTO attendance_otps (user_id, work_date, punch_type, code_hash, sent_at, expires_at)
             VALUES (:u, :d, :t, :h, :s, :e)'
        )->execute(['u' => $userId, 'd' => $date, 't' => $type, 'h' => $codeHash, 's' => $sentAt, 'e' => $expiresAt]);
        return (int) $this->db->lastInsertId();
    }

    public function incrementAttempts(int $id): void
    {
        $this->db->prepare('UPDATE attendance_otps SET attempts = attempts + 1 WHERE id = :id')->execute(['id' => $id]);
    }

    public function consume(int $id, string $consumedAt): void
    {
        $this->db->prepare('UPDATE attendance_otps SET consumed_at = :c WHERE id = :id')->execute(['c' => $consumedAt, 'id' => $id]);
    }

    /** Ghi giờ vào cho ngày làm từ xa/công tác, giữ nguyên trạng thái REMOTE/BUSINESS_TRIP. */
    public function recordCheckIn(int $userId, string $date, string $time): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE attendance_records SET check_in = :t
             WHERE user_id = :u AND work_date = :d AND status IN ('REMOTE', 'BUSINESS_TRIP') AND check_in IS NULL"
        );
        $stmt->execute(['t' => $time, 'u' => $userId, 'd' => $date]);
        return $stmt->rowCount() > 0;
    }

    /** Ghi giờ ra. Giờ làm vẫn theo phiếu đã duyệt (8 giờ), không đổi theo giờ chấm. */
    public function recordCheckOut(int $userId, string $date, string $time): bool
    {
        // Làm từ xa: giờ làm tính theo giờ vào/ra thật (trừ nghỉ trưa, tối đa 8 giờ).
        // Công tác: giữ 8 giờ mặc định, chỉ ghi giờ ra.
        $in = $this->db->prepare(
            "SELECT status, check_in FROM attendance_records
             WHERE user_id = :u AND work_date = :d AND status IN ('REMOTE', 'BUSINESS_TRIP') AND check_in IS NOT NULL AND check_out IS NULL"
        );
        $in->execute(['u' => $userId, 'd' => $date]);
        $row = $in->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return false;
        }
        $hours = $row['status'] === 'REMOTE'
            ? AttendancePunchPolicy::workHours(substr((string) $row['check_in'], 0, 8), $time)
            : 8.0;
        $stmt = $this->db->prepare(
            "UPDATE attendance_records SET check_out = :t, work_hours = :h
             WHERE user_id = :u AND work_date = :d AND status IN ('REMOTE', 'BUSINESS_TRIP') AND check_in IS NOT NULL AND check_out IS NULL"
        );
        $stmt->execute(['t' => $time, 'h' => $hours, 'u' => $userId, 'd' => $date]);
        return $stmt->rowCount() > 0;
    }

    public function logPunch(int $userId, string $date, string $type, string $punchedAt, string $ip, string $method): void
    {
        $this->db->prepare(
            'INSERT INTO attendance_punches (user_id, work_date, punch_type, punched_at, client_ip, face_distance, method)
             VALUES (:u, :d, :t, :p, :ip, 0, :m)'
        )->execute(['u' => $userId, 'd' => $date, 't' => $type, 'p' => $punchedAt, 'ip' => $ip, 'm' => $method]);
    }
}
