<?php

require_once __DIR__ . '/../services/LeavePolicy.php';

/** Báo cáo công việc hằng tuần (migration 025) và ngày làm từ xa đã duyệt để xác định tuần bắt buộc. */
class WeeklyReportModel extends BaseModel
{
    /** Ngày làm từ xa đã duyệt của nhân viên trong [from, to]. */
    public function approvedRemoteDays(int $userId, string $from, string $to): array
    {
        $stmt = $this->db->prepare(
            "SELECT start_date, end_date FROM work_location_requests
             WHERE user_id = :u AND type = 'REMOTE' AND status = 'APPROVED' AND start_date <= :to AND end_date >= :from"
        );
        $stmt->execute(['u' => $userId, 'from' => $from, 'to' => $to]);
        $days = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            foreach (LeavePolicy::workdays(max($r['start_date'], $from), min($r['end_date'], $to)) as $d) {
                $days[$d] = true;
            }
        }
        return array_keys($days);
    }

    /** Báo cáo của nhân viên từ ngày $from trở đi, khoá là thứ Hai của tuần. */
    public function reportsFor(int $userId, string $from): array
    {
        $stmt = $this->db->prepare(
            'SELECT week_start, content, submitted_at FROM weekly_work_reports WHERE user_id = :u AND week_start >= :from'
        );
        $stmt->execute(['u' => $userId, 'from' => $from]);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $map[$r['week_start']] = $r;
        }
        return $map;
    }

    public function upsert(int $userId, string $weekStart, string $content): void
    {
        $this->db->prepare(
            'INSERT INTO weekly_work_reports (user_id, week_start, content) VALUES (:u, :w, :c)
             ON DUPLICATE KEY UPDATE content = VALUES(content), submitted_at = CURRENT_TIMESTAMP'
        )->execute(['u' => $userId, 'w' => $weekStart, 'c' => $content]);
    }

    /** Nhân viên có ngày làm từ xa đã duyệt trong tuần nhưng chưa nộp báo cáo. */
    public function missingForWeek(string $weekStart, string $weekEnd): array
    {
        $stmt = $this->db->prepare(
            "SELECT DISTINCT u.id AS user_id, u.employee_code, u.full_name
             FROM work_location_requests r JOIN users u ON u.id = r.user_id
             WHERE r.type = 'REMOTE' AND r.status = 'APPROVED' AND r.start_date <= :end AND r.end_date >= :start
               AND NOT EXISTS (SELECT 1 FROM weekly_work_reports w WHERE w.user_id = u.id AND w.week_start = :week)
             ORDER BY u.employee_code"
        );
        $stmt->execute(['start' => $weekStart, 'end' => $weekEnd, 'week' => $weekStart]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
