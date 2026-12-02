<?php

require_once __DIR__ . '/../services/WeeklyReportPolicy.php';
require_once __DIR__ . '/../models/WeeklyReportModel.php';

/** Báo cáo công việc hằng tuần. Tuần có ngày làm từ xa đã duyệt thì bắt buộc. */
class WeeklyReportController
{
    /** GET: 8 tuần gần nhất của chính mình, mỗi tuần: có bắt buộc không, đã nộp chưa. POST: nộp báo cáo tuần. */
    public function employee()
    {
        if (!require_method('GET', 'POST') || !require_auth()) {
            return;
        }
        $userId = (int) $_SESSION['user_id'];
        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        $model = new WeeklyReportModel();

        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $thisWeek = WeeklyReportPolicy::weekStart($today);
            $from = (new DateTimeImmutable($thisWeek))->modify('-7 weeks')->format('Y-m-d');
            $requiredDays = $model->approvedRemoteDays($userId, $from, $today);
            $required = [];
            foreach ($requiredDays as $d) {
                $required[WeeklyReportPolicy::weekStart($d)] = true;
            }
            $reports = $model->reportsFor($userId, $from);
            $rows = [];
            for ($i = 0; $i < 8; $i++) {
                $week = (new DateTimeImmutable($thisWeek))->modify("-{$i} weeks")->format('Y-m-d');
                $rows[] = [
                    'week_start' => $week,
                    'required' => isset($required[$week]),
                    'report' => $reports[$week] ?? null,
                ];
            }
            return json_response(200, $rows, 'Lấy danh sách báo cáo tuần thành công');
        }

        $input = read_json_body() ?? [];
        $week = (string) ($input['week_start'] ?? '');
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $week);
        if (!$parsed || $parsed->format('Y-m-d') !== $week || !WeeklyReportPolicy::isMonday($week)) {
            return json_response(422, null, 'week_start phải là ngày thứ Hai của tuần (YYYY-MM-DD)');
        }
        if (!WeeklyReportPolicy::isNotFuture($week, $today)) {
            return json_response(422, null, 'Không nộp báo cáo cho tuần chưa diễn ra');
        }
        $content = trim((string) ($input['content'] ?? ''));
        if ($error = WeeklyReportPolicy::validateContent($content)) {
            return json_response(422, null, $error);
        }
        $model->upsert($userId, $week, mb_substr($content, 0, 2000));
        json_response(200, ['week_start' => $week], 'Đã nộp báo cáo công việc tuần');
    }

    /** GET (HR): nhân viên có ngày làm từ xa đã duyệt trong tuần nhưng chưa nộp báo cáo. */
    public function missing()
    {
        if (!require_method('GET') || !require_permission('HR')) {
            return;
        }
        $week = (string) ($_GET['week_start'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $week) || !WeeklyReportPolicy::isMonday($week)) {
            return json_response(400, null, 'week_start phải là ngày thứ Hai (YYYY-MM-DD)');
        }
        $end = (new DateTimeImmutable($week))->modify('+6 days')->format('Y-m-d');
        json_response(200, (new WeeklyReportModel())->missingForWeek($week, $end), 'Danh sách nhân viên chưa nộp báo cáo tuần');
    }
}
