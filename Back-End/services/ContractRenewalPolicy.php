<?php

/**
 * Gia hạn hợp đồng lao động (Bộ luật Lao động 2019, Điều 20):
 *  - Hợp đồng xác định thời hạn tối đa 36 tháng.
 *  - Sau hai lần ký hợp đồng xác định thời hạn liên tiếp mà người lao động vẫn làm việc,
 *    lần tiếp theo phải là hợp đồng không xác định thời hạn.
 * Hàm thuần để kiểm thử độc lập. Cần đối chiếu văn bản gốc trước khi áp dụng thật.
 */
final class ContractRenewalPolicy
{
    public const MAX_FIXED_TERM_MONTHS = 36;

    /**
     * Loại hợp đồng của lần gia hạn, dựa trên số hợp đồng xác định thời hạn đã ký (kể cả hợp đồng hiện tại).
     * Đã có 2 hợp đồng xác định thời hạn → bắt buộc chuyển sang không xác định thời hạn.
     */
    public static function renewalType(int $fixedTermSignedSoFar): string
    {
        return $fixedTermSignedSoFar >= 2 ? 'INDEFINITE' : 'FIXED_TERM';
    }

    /** Ngày bắt đầu hợp đồng mới: ngay sau ngày hết hạn hợp đồng cũ, không trước hôm nay. */
    public static function newStart(string $currentEnd, string $today): string
    {
        $next = (new DateTimeImmutable($currentEnd))->modify('+1 day')->format('Y-m-d');
        return max($next, $today);
    }

    /** @return string|null lỗi hoặc null nếu ngày kết thúc hợp lệ */
    public static function validateFixedEnd(string $start, string $end): ?string
    {
        $s = new DateTimeImmutable($start);
        $e = DateTimeImmutable::createFromFormat('!Y-m-d', $end);
        if (!$e || $e->format('Y-m-d') !== $end) {
            return 'Ngày kết thúc phải có dạng YYYY-MM-DD';
        }
        if ($e <= $s) {
            return 'Ngày kết thúc phải sau ngày bắt đầu hợp đồng mới';
        }
        if ($e > $s->modify('+' . self::MAX_FIXED_TERM_MONTHS . ' months')) {
            return 'Hợp đồng xác định thời hạn tối đa ' . self::MAX_FIXED_TERM_MONTHS . ' tháng (Điều 20 BLLĐ 2019)';
        }
        return null;
    }
}
