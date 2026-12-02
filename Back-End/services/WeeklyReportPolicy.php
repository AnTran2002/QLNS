<?php

/**
 * Báo cáo công việc hằng tuần (migration 025). Hàm thuần để kiểm thử độc lập.
 * Tuần tính từ thứ Hai đến Chủ nhật. Bắt buộc cho tuần có ít nhất một ngày làm từ xa đã được duyệt.
 */
final class WeeklyReportPolicy
{
    public const MIN_LENGTH = 50;
    public const MAX_LENGTH = 2000;

    /** Thứ Hai của tuần chứa ngày $date (YYYY-MM-DD). */
    public static function weekStart(string $date): string
    {
        $d = new DateTimeImmutable($date);
        $offset = ((int) $d->format('N')) - 1;
        return $d->modify("-{$offset} days")->format('Y-m-d');
    }

    public static function isMonday(string $date): bool
    {
        return (int) (new DateTimeImmutable($date))->format('N') === 1;
    }

    /** Tuần đã kết thúc hoặc đang diễn ra (không nộp báo cáo cho tuần tương lai). */
    public static function isNotFuture(string $weekStart, string $today): bool
    {
        return $weekStart <= self::weekStart($today);
    }

    /** @return string|null lỗi hoặc null nếu nội dung hợp lệ */
    public static function validateContent(string $content): ?string
    {
        $len = mb_strlen(trim($content), 'UTF-8');
        if ($len < self::MIN_LENGTH || $len > self::MAX_LENGTH) {
            return 'Báo cáo cần từ ' . self::MIN_LENGTH . ' đến ' . self::MAX_LENGTH . ' ký tự (nêu rõ công việc đã làm trong tuần)';
        }
        return null;
    }
}
