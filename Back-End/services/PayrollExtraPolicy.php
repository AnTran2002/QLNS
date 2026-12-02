<?php

/**
 * Khoản thưởng, tạm ứng, khấu trừ khác trong kỳ lương (và sửa sai cho kỳ đã chi trả).
 * Hàm thuần để kiểm thử độc lập.
 */
final class PayrollExtraPolicy
{
    /** kind => [nhãn, cách ảnh hưởng] */
    public const KINDS = [
        'BONUS' => ['Thưởng', 'Cộng vào Gross, chịu thuế TNCN'],
        'ADVANCE' => ['Tạm ứng lương', 'Trừ vào thực nhận, không chịu thuế'],
        'DEDUCTION' => ['Khấu trừ khác', 'Trừ vào thực nhận (phạt, bồi hoàn đã có thoả thuận)'],
    ];

    /** @return array{0: ?string, 1: ?array} */
    public static function validate(array $input): array
    {
        $kind = (string) ($input['kind'] ?? '');
        if (!array_key_exists($kind, self::KINDS)) {
            return ['Loại khoản không hợp lệ (BONUS, ADVANCE, DEDUCTION)', null];
        }
        if (!is_numeric($input['amount'] ?? null) || !is_finite((float) $input['amount'])) {
            return ['Số tiền phải là số', null];
        }
        $amount = round((float) $input['amount'], 2);
        if ($amount <= 0 || $amount > 9999999999) {
            return ['Số tiền phải lớn hơn 0 và không vượt quá 9.999.999.999đ', null];
        }
        $reason = trim((string) ($input['reason'] ?? ''));
        $len = mb_strlen($reason, 'UTF-8');
        if ($len < 10 || $len > 500) {
            return ['Lý do cần từ 10 đến 500 ký tự', null];
        }
        return [null, ['kind' => $kind, 'amount' => $amount, 'reason' => $reason]];
    }

    /**
     * Khoản điều chỉnh sai sót cho kỳ đã chi trả: số tiền có thể âm (trừ lại), phải có lý do.
     * @return array{0: ?string, 1: ?array}
     */
    public static function validatePriorCorrection(array $input): array
    {
        if (!is_numeric($input['gross_amount'] ?? null) || !is_finite((float) $input['gross_amount'])) {
            return ['Số tiền điều chỉnh phải là số', null];
        }
        $amount = round((float) $input['gross_amount'], 2);
        if ($amount == 0.0 || abs($amount) > 9999999999) {
            return ['Số tiền điều chỉnh phải khác 0 và không vượt quá 9.999.999.999đ', null];
        }
        $reason = trim((string) ($input['reason'] ?? ''));
        $len = mb_strlen($reason, 'UTF-8');
        if ($len < 10 || $len > 500) {
            return ['Lý do cần từ 10 đến 500 ký tự', null];
        }
        return [null, ['gross_amount' => $amount, 'reason' => $reason]];
    }
}
