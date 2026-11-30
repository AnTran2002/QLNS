<?php

require_once __DIR__ . '/PayrollChangePolicy.php';
require_once __DIR__ . '/ContractAllowance.php';

class ContractSalaryAdjustmentPolicy
{
    private const SALARY_FIELDS = ['base_salary', 'insurance_salary'];
    private const COMPENSATION_FIELDS = ['base_salary', 'insurance_salary', 'allowance', 'dependents_count'];

    public static function effectiveMonth(?DateTimeImmutable $today = null): string
    {
        return ($today ?? new DateTimeImmutable('today'))
            ->modify('first day of next month')
            ->format('Y-m');
    }

    public static function validate(array $input): array
    {
        [$reasonError, $reason] = PayrollChangePolicy::validateReason($input['reason'] ?? null);
        if ($reasonError !== null) {
            return [$reasonError, null];
        }

        $values = [];
        foreach (self::SALARY_FIELDS as $field) {
            $value = $input[$field] ?? null;
            if (!is_numeric($value) || !is_finite((float) $value) || (float) $value < 0 || (float) $value > 9999999999) {
                return ["Trường {$field} phải là số không âm", null];
            }
            $values[$field] = round((float) $value, 2);
        }

        $dependents = filter_var($input['dependents_count'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => 99],
        ]);
        if ($dependents === false) {
            return ['dependents_count phải là số nguyên từ 0 đến 99', null];
        }

        [$allowanceError, $allowance] = ContractAllowance::fromInput($input['allowance_items'] ?? null);
        if ($allowanceError !== null) {
            return [$allowanceError, null];
        }
        $values['allowance_items'] = $allowance['items'];
        $values['allowance'] = $allowance['total'];

        $values['dependents_count'] = $dependents;
        $values['reason'] = $reason;
        return [null, $values];
    }

    public static function hasChanges(array $current, array $newValues): bool
    {
        foreach (self::COMPENSATION_FIELDS as $field) {
            if ((float) $current[$field] !== (float) $newValues[$field]) {
                return true;
            }
        }
        // Cùng tổng nhưng đổi cơ cấu giữa các khoản (VD chuyển từ ăn trưa sang đi lại) vẫn là thay đổi.
        $currentItems = ContractAllowance::itemsFrom($current['allowance_items'] ?? null, (float) $current['allowance']);
        foreach ($currentItems as $type => $amount) {
            if ((float) $amount !== (float) ($newValues['allowance_items'][$type] ?? 0)) {
                return true;
            }
        }
        return false;
    }

    public static function containsCompensationFields(array $input): bool
    {
        return array_intersect(array_merge(self::COMPENSATION_FIELDS, ['allowance_items']), array_keys($input)) !== [];
    }
}
