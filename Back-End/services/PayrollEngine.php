<?php

require_once __DIR__ . '/PayrollConfig.php';

/**
 * Bộ máy tính lương Gross → Net theo luật Việt Nam.
 *
 * Trình tự (mỗi bước đều được ghi lại trong `breakdown` để nhân viên đối chiếu):
 *  1. Lương theo ngày công  = Lương HĐ × hệ số (thử việc) ÷ công chuẩn × (ngày đi làm + ngày phép/lễ hưởng lương)
 *  2. Phụ cấp cố định theo hợp đồng
 *  3. Làm thêm giờ          = Lương giờ × (giờ ngày thường × 150% + giờ nghỉ tuần × 200% + giờ lễ × 300%)
 *  4. Bảo hiểm bắt buộc     = BHXH 8% + BHYT 1,5% (trần 20 × lương cơ sở) + BHTN 1% (trần 20 × lương tối thiểu vùng)
 *  5. Thuế TNCN             = biểu lũy tiến trên (Gross − BH − giảm trừ gia cảnh − phần OT miễn thuế)
 *  6. Thực nhận             = Gross − BH − Thuế
 */
class PayrollEngine
{
    /**
     * Giữ chữ ký cũ cho các nơi gọi hiện có — mọi giờ OT được tính theo `$otRate`.
     */
    public static function calculateNetSalary($baseSalary, $allowance, $actualDays, $standardDays, $otHours = 0, $otRate = 1.5, $dependents = 0, $insuranceSalary = null, ?int $taxYear = null)
    {
        return self::calculateDetailed([
            'base_salary' => $baseSalary,
            'allowance' => $allowance,
            'actual_days' => $actualDays,
            'standard_days' => $standardDays,
            'ot_hours' => $otHours,
            'ot_rate' => $otRate,
            'dependents' => $dependents,
            'insurance_salary' => $insuranceSalary,
            'tax_year' => $taxYear,
        ]);
    }

    /**
     * @param array $in base_salary, allowance, actual_days, standard_days, ot_hours,
     *                  [ot_weekend_hours, ot_holiday_hours, ot_rate, dependents, insurance_salary,
     *                   tax_year, region, salary_rate, paid_leave_days, holiday_days,
     *                   late_count, unpaid_leave_days, absent_days, sick_leave_days, remote_days]
     */
    public static function calculateDetailed(array $in): array
    {
        $baseSalary = (float) ($in['base_salary'] ?? 0);
        $allowance = (float) ($in['allowance'] ?? 0);
        $actualDays = (float) ($in['actual_days'] ?? 0);
        $standardDays = (float) ($in['standard_days'] ?? 0);
        $otHours = max(0.0, (float) ($in['ot_hours'] ?? 0));
        $otWeekend = max(0.0, (float) ($in['ot_weekend_hours'] ?? 0));
        $otHoliday = max(0.0, (float) ($in['ot_holiday_hours'] ?? 0));
        $otWeekend = min($otWeekend, $otHours);
        $otHoliday = min($otHoliday, $otHours - $otWeekend);
        $otWeekday = $otHours - $otWeekend - $otHoliday;
        $otRateWeekday = (float) ($in['ot_rate'] ?? PayrollConfig::OT_MULTIPLIERS['weekday']);
        $dependents = max(0, (int) ($in['dependents'] ?? 0));
        $insuranceSalary = ($in['insurance_salary'] ?? null) === null ? $baseSalary : (float) $in['insurance_salary'];
        $taxYear = (int) ($in['tax_year'] ?? date('Y'));
        $region = (string) ($in['region'] ?? 'I');
        $salaryRate = (float) ($in['salary_rate'] ?? 1.0);
        if ($salaryRate <= 0 || $salaryRate > 1) {
            $salaryRate = 1.0;
        }
        $paidLeaveDays = max(0.0, (float) ($in['paid_leave_days'] ?? 0));
        $holidayDays = max(0.0, (float) ($in['holiday_days'] ?? 0));
        // Khoản điều chỉnh chênh lệch của kỳ đã chi trả trước đó (có thể âm).
        $priorAdjustment = (float) ($in['prior_adjustment'] ?? 0);
        // Thưởng: chịu thuế, cộng vào Gross. Tạm ứng và khấu trừ khác: chỉ trừ vào thực nhận, không ảnh hưởng thuế/BH.
        $bonus = max(0.0, (float) ($in['bonus'] ?? 0));
        $advance = max(0.0, (float) ($in['advance'] ?? 0));
        $deduction = max(0.0, (float) ($in['deduction'] ?? 0));
        // Không trừ lương khi đi muộn: BLLĐ 2019 Điều 127 khoản 2 cấm cắt lương thay cho xử lý kỷ luật.
        // Đi muộn vẫn được ghi nhận trong chấm công, nhưng không ảnh hưởng số tiền lương.
        $lateHours = 0.0;
        // Thu hồi tiền đã chi sai của kỳ trước (số dương = số tiền cần thu hồi; bị giới hạn 30% thực nhận).
        $recovery = max(0.0, (float) ($in['recovery'] ?? 0));
        // Phần phụ cấp được miễn thuế TNCN (không vượt phụ cấp thực nhận).
        $allowanceExempt = min($allowance, max(0.0, (float) ($in['allowance_exempt'] ?? 0)));

        // ---- 1. Lương theo ngày công ----
        $effectiveBase = $baseSalary * $salaryRate;
        $dailyRate = $standardDays > 0 ? $effectiveBase / $standardDays : 0.0;
        $missingDays = max(0.0, $standardDays - $actualDays);
        $paidHolidayDays = min($holidayDays, $missingDays);
        $paidLeaveCounted = min($paidLeaveDays, max(0.0, $missingDays - $paidHolidayDays));
        $paidDays = $actualDays + $paidHolidayDays + $paidLeaveCounted;
        // Phụ cấp chỉ phát sinh khi có ngày được trả (đi làm hoặc nghỉ có lương). Không có ngày nào thì không có phụ cấp.
        if ($paidDays <= 0) {
            $allowance = 0.0;
        }
        $allowanceExempt = min($allowance, $allowanceExempt);

        $workedPay = $dailyRate * $actualDays;
        $holidayPay = $dailyRate * $paidHolidayDays;
        $leavePay = $dailyRate * $paidLeaveCounted;
        $proRatedBaseSalary = $workedPay + $holidayPay + $leavePay;

        // ---- 3. Làm thêm giờ ----
        $standardHours = $standardDays * PayrollConfig::STANDARD_HOURS_PER_DAY;
        $hourlyRate = $standardHours > 0 ? $effectiveBase / $standardHours : 0.0;
        $otMultipliers = [
            'weekday' => $otRateWeekday,
            'weekend' => PayrollConfig::OT_MULTIPLIERS['weekend'],
            'holiday' => PayrollConfig::OT_MULTIPLIERS['holiday'],
        ];
        $otHoursByType = ['weekday' => $otWeekday, 'weekend' => $otWeekend, 'holiday' => $otHoliday];
        $otPay = 0.0;
        $taxExemptOvertime = 0.0;
        $otLines = [];
        $otLabels = [
            'weekday' => 'Làm thêm ngày thường',
            'weekend' => 'Làm thêm ngày nghỉ hằng tuần',
            'holiday' => 'Làm thêm ngày lễ, Tết',
        ];
        foreach ($otHoursByType as $type => $hours) {
            $multiplier = $otMultipliers[$type];
            $amount = $hours * $hourlyRate * $multiplier;
            $otPay += $amount;
            if ($multiplier > 1) {
                $taxExemptOvertime += $hours * $hourlyRate * ($multiplier - 1);
            }
            if ($hours > 0) {
                $otLines[] = [
                    'key' => 'ot_' . $type,
                    'label' => $otLabels[$type] . ' (' . self::pct($multiplier) . ')',
                    'formula' => self::num($hours) . ' giờ × ' . self::money($hourlyRate) . ' × ' . self::pct($multiplier),
                    'quantity' => round($hours, 2),
                    'unit_rate' => round($hourlyRate * $multiplier, 2),
                    'amount' => round($amount, 2),
                    'taxable' => round($hours * $hourlyRate, 2),
                ];
            }
        }

        // ---- Làm việc vào ngày lễ, tết (Điều 98 BLLĐ 2019): trả TỔNG 300% lương giờ cho giờ đã làm ----
        // Ngày lễ đã đi làm không nằm trong ngày công thường (PayrollInputs), nên đây là toàn bộ tiền công ngày đó.
        // Không phải giờ làm thêm (OT), không cần phiếu.
        $holidayWorkHours = max(0.0, (float) ($in['holiday_work_hours'] ?? 0));
        if ($holidayWorkHours > 0) {
            $holidayMultiplier = PayrollConfig::OT_MULTIPLIERS['holiday'];
            $hwAmount = $holidayWorkHours * $hourlyRate * $holidayMultiplier;
            $otPay += $hwAmount;
            $taxExemptOvertime += $holidayWorkHours * $hourlyRate * ($holidayMultiplier - 1);
            $otLines[] = [
                'key' => 'holiday_work',
                'label' => 'Làm việc ngày lễ, tết (300%, Điều 98 BLLĐ 2019)',
                'formula' => self::num($holidayWorkHours) . ' giờ × ' . self::money($hourlyRate) . ' × ' . self::pct($holidayMultiplier),
                'quantity' => round($holidayWorkHours, 2),
                'unit_rate' => round($hourlyRate * $holidayMultiplier, 2),
                'amount' => round($hwAmount, 2),
                'taxable' => round($holidayWorkHours * $hourlyRate, 2),
            ];
        }

        // ---- 2 + tổng Gross ----
        $lateDeduction = 0.0;
        $lateLines = [];
        $grossSalary = $proRatedBaseSalary + $allowance + $otPay + $priorAdjustment + $bonus - $lateDeduction;

        // ---- 4. Bảo hiểm bắt buộc ----
        $siCap = PayrollConfig::socialInsuranceCap();
        $uiCap = PayrollConfig::unemploymentInsuranceCap($region);
        $siBase = min($insuranceSalary, $siCap);
        $uiBase = min($insuranceSalary, $uiCap);
        $insuranceLines = [];
        $socialInsurance = 0.0;
        // BHXH/BHYT/BHTN được trích theo tiền lương thực trả trong kỳ. Không có lương (không đi làm, không OT,
        // không thưởng) thì không trích và không tính phần công ty đóng; phần $siBase vẫn dùng cho trợ cấp ốm đau.
        $insuranceWage = $proRatedBaseSalary + $otPay + $bonus;
        // Luật BHXH 2024 (khoản 5 Điều 33): không được hưởng lương từ 14 ngày làm việc trở lên trong tháng
        // thì không đóng BHXH tháng đó (cả phần người lao động và người sử dụng lao động).
        // Ngày ốm được BHXH trợ cấp không tính vào số ngày không lương.
        // Chỉ đếm các ngày đã qua (elapsed_standard_days); ngày chưa tới của kỳ đang mở không được tính là nghỉ không lương.
        $elapsedDays = isset($in['elapsed_standard_days'])
            ? min($standardDays, max(0.0, (float) $in['elapsed_standard_days']))
            : $standardDays;
        $unpaidWorkDays = max(0.0, $elapsedDays - $paidDays - max(0.0, (float) ($in['sick_leave_days'] ?? 0)));
        $contributes = $insuranceWage > 0 && $unpaidWorkDays < PayrollConfig::BHXH_UNPAID_DAYS_THRESHOLD;
        // Lương đóng BH theo ngày công thực tế trong kỳ: (ngày đi làm + ngày nghỉ hưởng lương) ÷ công chuẩn.
        // Đây là ước tính để nhân sự xem xét đóng; hệ thống chưa ghi nhận việc đã nộp BHXH.
        $contribRatio = $standardDays > 0 ? min(1.0, $paidDays / $standardDays) : 0.0;
        $contribSi = $contributes ? $siBase * $contribRatio : 0.0;
        $contribUi = $contributes ? $uiBase * $contribRatio : 0.0;
        $insuranceSpec = [
            'bhxh' => ['Bảo hiểm xã hội (BHXH)', $contribSi, $siCap],
            'bhyt' => ['Bảo hiểm y tế (BHYT)', $contribSi, $siCap],
            'bhtn' => ['Bảo hiểm thất nghiệp (BHTN)', $contribUi, $uiCap],
        ];
        $daysText = rtrim(rtrim(number_format($paidDays, 1, ',', ''), '0'), ',');
        $standardText = rtrim(rtrim(number_format($standardDays, 1, ',', ''), '0'), ',');
        $employerLines = [];
        $employerTotal = 0.0;
        foreach ($insuranceSpec as $key => [$label, $base, $cap]) {
            $rate = PayrollConfig::EMPLOYEE_RATES[$key];
            $amount = $base * $rate;
            $socialInsurance += $amount;
            $fullBase = $key === 'bhtn' ? $uiBase : $siBase;
            $formula = $contributes && $contribRatio < 1
                ? self::money($fullBase) . ' × ' . $daysText . '/' . $standardText . ' ngày × ' . self::pct($rate)
                : self::money($base) . ' × ' . self::pct($rate);
            $insuranceLines[] = [
                'key' => $key,
                'label' => $label,
                'rate' => $rate,
                'base' => round($base, 2),
                'cap' => $cap,
                'capped' => $insuranceSalary > $cap,
                'formula' => $formula,
                'amount' => round($amount, 2),
            ];
            $employerRate = PayrollConfig::EMPLOYER_RATES[$key];
            $employerAmount = $base * $employerRate;
            $employerTotal += $employerAmount;
            $employerLines[] = [
                'key' => $key,
                'label' => $label,
                'rate' => $employerRate,
                'formula' => self::money($base) . ' × ' . self::pct($employerRate),
                'amount' => round($employerAmount, 2),
            ];
        }

        // ---- 4b. Trợ cấp ốm đau BHXH: quỹ BHXH chi trả, không tính vào Gross, không chịu thuế ----
        $sickDays = max(0.0, (float) ($in['sick_leave_days'] ?? 0));
        $sickBenefit = $standardDays > 0 ? $siBase / $standardDays * $sickDays * PayrollConfig::SICK_BENEFIT_RATE : 0.0;

        // ---- 5. Thuế TNCN ----
        $taxRules = PayrollConfig::taxRules($taxYear);
        $personalDeduction = $taxRules['personal_deduction'];
        $dependentDeduction = $dependents * $taxRules['dependent_deduction'];
        $taxDeduction = $personalDeduction + $dependentDeduction;
        $totalDeduction = $socialInsurance + $taxDeduction;
        $taxableIncome = $grossSalary - $totalDeduction - $taxExemptOvertime - $allowanceExempt;
        $taxBrackets = [];
        $personalTax = 0.0;
        if ($taxableIncome > 0) {
            [$personalTax, $taxBrackets] = self::progressiveTax($taxableIncome, $taxRules['brackets']);
        } else {
            $taxableIncome = 0.0;
        }

        // ---- 6. Thực nhận ----
        // ---- Chốt chặn thực nhận ----
        // Thực nhận trước khi trừ các khoản khấu trừ = gross − BH − thuế + trợ cấp ốm đau.
        $netBeforeDeductions = $grossSalary - $socialInsurance - $personalTax + $sickBenefit;
        $netBase = max(0.0, $netBeforeDeductions);
        // Tạm ứng và khấu trừ khác không được vượt phần thực nhận còn lại (thực nhận không bao giờ âm).
        $postApplied = min($advance + $deduction, $netBase);
        $postUnapplied = ($advance + $deduction) - $postApplied;
        $afterPost = $netBase - $postApplied;
        // Thu hồi tiền đã chi sai (BLLĐ 2019 Điều 102, theo nguồn tra cứu): không quá 30% thực nhận sau BH và thuế.
        $recoveryCap = floor($netBase * PayrollConfig::RECOVERY_MAX_RATE * 100) / 100;
        $recoveryApplied = min($recovery, $recoveryCap, $afterPost);
        $recoveryRemaining = $recovery - $recoveryApplied;
        $netSalary = $afterPost - $recoveryApplied;

        $earnings = [];
        $earnings[] = [
            'key' => 'worked_pay',
            'label' => 'Lương theo ngày đi làm thực tế',
            'formula' => self::money($effectiveBase) . ' ÷ ' . self::num($standardDays) . ' công × ' . self::num($actualDays) . ' ngày',
            'quantity' => $actualDays,
            'unit_rate' => round($dailyRate, 2),
            'amount' => round($workedPay, 2),
        ];
        if ($paidLeaveCounted > 0) {
            $earnings[] = [
                'key' => 'paid_leave_pay',
                'label' => 'Lương ngày nghỉ phép năm có hưởng lương (Điều 113)',
                'formula' => self::money($dailyRate) . ' × ' . self::num($paidLeaveCounted) . ' ngày',
                'quantity' => $paidLeaveCounted,
                'unit_rate' => round($dailyRate, 2),
                'amount' => round($leavePay, 2),
            ];
        }
        if ($paidHolidayDays > 0) {
            $earnings[] = [
                'key' => 'holiday_pay',
                'label' => 'Lương ngày lễ, Tết được nghỉ hưởng nguyên lương (Điều 112)',
                'formula' => self::money($dailyRate) . ' × ' . self::num($paidHolidayDays) . ' ngày',
                'quantity' => $paidHolidayDays,
                'unit_rate' => round($dailyRate, 2),
                'amount' => round($holidayPay, 2),
            ];
        }
        if ($allowance > 0) {
            $earnings[] = [
                'key' => 'allowance',
                'label' => 'Phụ cấp cố định theo hợp đồng',
                'formula' => 'Theo hợp đồng lao động',
                'quantity' => 1,
                'unit_rate' => round($allowance, 2),
                'amount' => round($allowance, 2),
            ];
        }
        if ($priorAdjustment != 0.0) {
            $earnings[] = [
                'key' => 'prior_adjustment',
                'label' => 'Điều chỉnh chênh lệch kỳ trước',
                'formula' => 'Theo biên bản điều chỉnh của kỳ trước',
                'quantity' => 1,
                'unit_rate' => round($priorAdjustment, 2),
                'amount' => round($priorAdjustment, 2),
            ];
        }
        if ($bonus > 0) {
            $earnings[] = [
                'key' => 'bonus',
                'label' => 'Thưởng (chịu thuế TNCN)',
                'formula' => 'Theo quyết định thưởng của kỳ',
                'quantity' => 1,
                'unit_rate' => round($bonus, 2),
                'amount' => round($bonus, 2),
            ];
        }
        if ($sickBenefit > 0) {
            $earnings[] = [
                'key' => 'sick_benefit',
                'label' => 'Trợ cấp ốm đau BHXH chi trả (75%, không chịu thuế)',
                'formula' => self::money($siBase) . ' ÷ ' . self::num($standardDays) . ' công × ' . self::num($sickDays) . ' ngày × ' . self::pct(PayrollConfig::SICK_BENEFIT_RATE),
                'quantity' => $sickDays,
                'unit_rate' => round($siBase / max(1, $standardDays) * PayrollConfig::SICK_BENEFIT_RATE, 2),
                'amount' => round($sickBenefit, 2),
            ];
        }
        $earnings = array_merge($earnings, $otLines);

        $notes = [];
        if ($salaryRate < 1) {
            $notes[] = 'Đang trong thời gian thử việc: hưởng ' . self::pct($salaryRate) . ' mức lương hợp đồng (tối thiểu 85% theo Điều 26 BLLĐ 2019).';
        }
        if ($insuranceSalary > $siCap) {
            $notes[] = 'Lương đóng BHXH/BHYT vượt trần 20 lần lương cơ sở (' . self::money($siCap) . ') nên chỉ đóng trên mức trần.';
        }
        if ($taxExemptOvertime > 0) {
            $notes[] = 'Phần tiền làm thêm cao hơn lương giờ bình thường (' . self::money($taxExemptOvertime) . ') được miễn thuế TNCN.';
        }
        if ($paidLeaveDays > $paidLeaveCounted) {
            $notes[] = 'Một phần ngày phép không cộng thêm vì đã đủ công chuẩn trong tháng.';
        }
        if ($recoveryRemaining > 0.001) {
            $notes[] = 'Khoản thu hồi chưa trừ hết ' . self::money($recoveryRemaining) . ' vì không vượt quá 30% thực nhận trong kỳ này; phần còn lại cần kế toán tạo khoản thu hồi mới ở kỳ sau.';
        }
        if ($postUnapplied > 0.001) {
            $notes[] = 'Tạm ứng/khấu trừ vượt phần thực nhận nên chỉ trừ được ' . self::money($postApplied) . ' trong kỳ này.';
        }
        if ($taxableIncome <= 0) {
            $notes[] = 'Thu nhập sau giảm trừ chưa đến ngưỡng chịu thuế nên thuế TNCN = 0đ.';
        }
        if (!$contributes && $insuranceSalary > 0) {
            $notes[] = $insuranceWage <= 0
                ? 'Kỳ này không có lương thực trả nên không trích BHXH/BHYT/BHTN.'
                : 'Không được hưởng lương từ ' . PayrollConfig::BHXH_UNPAID_DAYS_THRESHOLD . ' ngày làm việc trở lên trong tháng (' . self::num($unpaidWorkDays) . ' ngày) nên không đóng BHXH/BHYT/BHTN tháng này (Luật BHXH 2024, khoản 5 Điều 33).';
        }

        $breakdown = [
            'version' => 2,
            'tax_year' => $taxYear,
            'inputs' => [
                'base_salary' => round($baseSalary, 2),
                'salary_rate' => $salaryRate,
                'effective_base_salary' => round($effectiveBase, 2),
                'insurance_salary' => round($insuranceSalary, 2),
                'allowance' => round($allowance, 2),
                'dependents' => $dependents,
                'standard_days' => $standardDays,
                'standard_hours' => $standardHours,
                'daily_rate' => round($dailyRate, 2),
                'hourly_rate' => round($hourlyRate, 2),
                'region' => $region,
            ],
            'attendance' => [
                'actual_days' => $actualDays,
                'paid_leave_days' => $paidLeaveDays,
                'paid_leave_days_counted' => $paidLeaveCounted,
                'holiday_days' => $holidayDays,
                'holiday_days_counted' => $paidHolidayDays,
                'paid_days' => $paidDays,
                'unpaid_days' => max(0.0, $standardDays - $paidDays),
                'late_count' => (int) ($in['late_count'] ?? 0),
                'remote_days' => (float) ($in['remote_days'] ?? 0),
                'unpaid_leave_days' => (float) ($in['unpaid_leave_days'] ?? 0),
                'sick_leave_days' => (float) ($in['sick_leave_days'] ?? 0),
                'absent_days' => (float) ($in['absent_days'] ?? 0),
                'ot_hours' => $otHours,
                'ot_weekday_hours' => $otWeekday,
                'ot_weekend_hours' => $otWeekend,
                'ot_holiday_hours' => $otHoliday,
            ],
            'earnings' => $earnings,
            'late' => [
                'lines' => $lateLines,
                'total_hours' => round($lateHours, 2),
                'amount' => round($lateDeduction, 2),
            ],
            'insurance' => $insuranceLines,
            'tax' => [
                'gross_income' => round($grossSalary, 2),
                'insurance_deduction' => round($socialInsurance, 2),
                'personal_deduction' => $personalDeduction,
                'dependent_deduction_each' => $taxRules['dependent_deduction'],
                'dependents' => $dependents,
                'dependent_deduction' => $dependentDeduction,
                'tax_exempt_overtime' => round($taxExemptOvertime, 2),
                'taxable_income' => round($taxableIncome, 2),
                'brackets' => $taxBrackets,
                'personal_tax' => round($personalTax, 2),
                'effective_rate' => $grossSalary > 0 ? round($personalTax / $grossSalary, 4) : 0,
            ],
            'employer' => [
                'lines' => $employerLines,
                'total' => round($employerTotal, 2),
                'total_cost' => round($grossSalary + $employerTotal, 2),
            ],
            'summary' => [
                'gross_salary' => round($grossSalary, 2),
                'total_insurance' => round($socialInsurance, 2),
                'personal_tax' => round($personalTax, 2),
                'total_withheld' => round($socialInsurance + $personalTax, 2),
                'net_salary' => round($netSalary, 2),
            ],
            'extras' => [
                'bonus' => round($bonus, 2),
                'sick_benefit' => round($sickBenefit, 2),
                'advance' => round($advance, 2),
                'deduction' => round($deduction, 2),
                'allowance_exempt' => round($allowanceExempt, 2),
                'recovery_applied' => round($recoveryApplied, 2),
                'recovery_remaining' => round($recoveryRemaining, 2),
                'deduction_unapplied' => round($postUnapplied, 2),
            ],
            'notes' => $notes,
        ];

        return [
            'base_salary' => round($baseSalary, 2),
            'actual_days' => $actualDays,
            'standard_days' => $standardDays,
            'ot_hours' => $otHours,
            'pro_rated_salary' => round($proRatedBaseSalary, 2),
            'allowance' => round($allowance, 2),
            'ot_pay' => round($otPay, 2),
            'late_hours' => $lateHours,
            'late_deduction' => round($lateDeduction, 2),
            'gross_salary' => round($grossSalary, 2),
            'social_insurance' => round($socialInsurance, 2),
            'tax_deduction' => round($taxDeduction, 2),
            'tax_exempt_overtime' => round($taxExemptOvertime, 2),
            'total_deduction' => round($totalDeduction, 2),
            'taxable_income' => round($taxableIncome, 2),
            'personal_tax' => round($personalTax, 2),
            'bonus' => round($bonus, 2),
            'sick_benefit' => round($sickBenefit, 2),
            'advance' => round($advance, 2),
            'deduction' => round($deduction, 2),
            'allowance_exempt' => round($allowanceExempt, 2),
            'recovery_applied' => round($recoveryApplied, 2),
            'recovery_remaining' => round($recoveryRemaining, 2),
            'deduction_unapplied' => round($postUnapplied, 2),
            'net_salary' => round($netSalary, 2),
            'breakdown' => $breakdown,
        ];
    }

    /** @return array{0: float, 1: array} tổng thuế và chi tiết từng bậc đã áp dụng */
    private static function progressiveTax(float $income, array $brackets): array
    {
        $tax = 0.0;
        $lines = [];
        foreach ($brackets as $i => [$from, $to, $rate]) {
            if ($income <= $from) {
                break;
            }
            $upper = $to === null ? $income : min($income, $to);
            $portion = $upper - $from;
            $amount = $portion * $rate;
            $tax += $amount;
            $lines[] = [
                'level' => $i + 1,
                'from' => $from,
                'to' => $to,
                'rate' => $rate,
                'taxable' => round($portion, 2),
                'tax' => round($amount, 2),
                'formula' => self::money($portion) . ' × ' . self::pct($rate),
            ];
        }
        return [$tax, $lines];
    }

    private static function money(float $value): string
    {
        return number_format(round($value), 0, ',', '.') . 'đ';
    }

    private static function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
    }

    private static function pct(float $rate): string
    {
        return self::num($rate * 100) . '%';
    }
}
