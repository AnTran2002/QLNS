<?php

require_once __DIR__ . '/PayrollConfig.php';

/**
 * Phụ lục hợp đồng: thay đổi các điều khoản KHÔNG phải lương (chức danh, chi nhánh, phòng ban, thời giờ làm việc, nghỉ phép).
 * Thay đổi lương vẫn đi qua điều chỉnh lương (ContractSalaryAdjustmentPolicy).
 * Hàm thuần để kiểm thử độc lập.
 */
final class ContractAddendumPolicy
{
    /** field => [nhãn, kiểu] — kiểu: text | int */
    public const FIELDS = [
        'job_title' => ['Chức danh', 'text'],
        'branch_id' => ['Chi nhánh', 'int'],
        'department' => ['Phòng ban', 'text'],
        'working_hours_per_day' => ['Số giờ làm việc mỗi ngày', 'int'],
        'working_days_per_week' => ['Số ngày làm việc mỗi tuần', 'int'],
        'annual_leave_days' => ['Số ngày nghỉ phép năm', 'int'],
    ];

    /**
     * @return array{0: ?string, 1: ?array} [lỗi | null, ['field', 'value', 'effective_date', 'reason'] | null]
     */
    public static function validate(array $input, string $today): array
    {
        $field = (string) ($input['field'] ?? '');
        if (!array_key_exists($field, self::FIELDS)) {
            return ['Trường thay đổi không được hỗ trợ bằng phụ lục', null];
        }
        [$label, $type] = self::FIELDS[$field];

        $raw = $input['value'] ?? null;
        if ($raw === null || trim((string) $raw) === '') {
            return ["Thiếu giá trị mới cho {$label}", null];
        }
        if ($type === 'int') {
            if (!is_numeric($raw) || (float) $raw != (int) $raw || (int) $raw < 0) {
                return ["{$label} phải là số nguyên không âm", null];
            }
            $value = (int) $raw;
        } else {
            $value = trim((string) $raw);
            if (mb_strlen($value, 'UTF-8') > 150) {
                return ["{$label} không được vượt quá 150 ký tự", null];
            }
        }

        // Ràng buộc pháp lý cho từng trường (cùng ngưỡng với ContractValidator).
        if ($field === 'working_hours_per_day' && ($value < 1 || $value > PayrollConfig::MAX_HOURS_PER_DAY)) {
            return ['Số giờ làm việc mỗi ngày phải từ 1 đến ' . PayrollConfig::MAX_HOURS_PER_DAY . ' giờ (Điều 105 BLLĐ 2019)', null];
        }
        if ($field === 'working_days_per_week' && ($value < 1 || $value > 6)) {
            return ['Số ngày làm việc mỗi tuần phải từ 1 đến 6 ngày', null];
        }
        if ($field === 'annual_leave_days' && $value < PayrollConfig::MIN_ANNUAL_LEAVE_DAYS) {
            return ['Nghỉ phép năm tối thiểu ' . PayrollConfig::MIN_ANNUAL_LEAVE_DAYS . ' ngày (Điều 113 BLLĐ 2019)', null];
        }
        if ($field === 'branch_id' && $value < 1) {
            return ['Chi nhánh không hợp lệ', null];
        }

        // Ngày hiệu lực: hệ thống áp dụng ngay, nên chỉ cho phép hôm nay.
        $effective = (string) ($input['effective_date'] ?? $today);
        if ($effective !== $today) {
            return ['Phụ lục được áp dụng ngay trong ngày ghi nhận; ngày hiệu lực phải là hôm nay (' . $today . ')', null];
        }

        $reason = trim((string) ($input['reason'] ?? ''));
        $len = mb_strlen($reason, 'UTF-8');
        if ($len < 10 || $len > 500) {
            return ['Lý do thay đổi cần từ 10 đến 500 ký tự', null];
        }

        return [null, ['field' => $field, 'value' => $value, 'effective_date' => $effective, 'reason' => $reason]];
    }
}
