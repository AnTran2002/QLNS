<?php

/**
 * Phụ cấp cố định của hợp đồng, chia theo từng khoản.
 * `allowance` (tổng) luôn bằng tổng các khoản; tính lương vẫn dùng tổng như cũ.
 */
final class ContractAllowance
{
    /** Khoản phụ cấp dành cho nhân viên văn phòng + khoản "khác" cho hợp đồng cũ chưa phân loại. */
    public const TYPES = [
        'meal' => 'Ăn trưa',
        'transport' => 'Đi lại',
        'phone' => 'Điện thoại / internet',
        'other' => 'Phụ cấp khác',
    ];

    /**
     * Kiểm tra số tiền từng khoản gửi lên. Khoản bỏ trống coi như 0.
     * @return array{0: ?string, 1: ?array} [thông báo lỗi | null, ['items' => [...], 'total' => float] | null]
     */
    public static function fromInput($input): array
    {
        if (!is_array($input)) {
            return ['Thiếu chi tiết phụ cấp theo từng khoản', null];
        }
        $items = [];
        foreach (array_keys(self::TYPES) as $key) {
            $value = $input[$key] ?? 0;
            if ($value === '' || $value === null) {
                $value = 0;
            }
            if (!is_numeric($value) || !is_finite((float) $value) || (float) $value < 0 || (float) $value > 9999999999) {
                return ['Phụ cấp ' . mb_strtolower(self::TYPES[$key], 'UTF-8') . ' phải là số không âm', null];
            }
            $items[$key] = round((float) $value, 2);
        }
        return [null, ['items' => $items, 'total' => round(array_sum($items), 2)]];
    }

    /**
     * Chi tiết đã lưu (JSON). Hợp đồng cũ chưa có chi tiết → toàn bộ phụ cấp là khoản "khác".
     * @return array<string, float>
     */
    public static function itemsFrom(?string $json, float $total): array
    {
        $decoded = $json !== null && $json !== '' ? json_decode($json, true) : null;
        if (!is_array($decoded)) {
            $legacy = array_fill_keys(array_keys(self::TYPES), 0.0);
            $legacy['other'] = round($total, 2);
            return $legacy;
        }
        $items = [];
        foreach (array_keys(self::TYPES) as $key) {
            $items[$key] = round((float) ($decoded[$key] ?? 0), 2);
        }
        return $items;
    }
}
