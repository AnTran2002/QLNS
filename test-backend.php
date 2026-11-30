<?php
/**
 * Kiểm thử Back-End thuần (không cần CSDL, không cần PHPUnit):
 *   php test-backend.php          (hoặc trong Front-End: npm run test:backend)
 * Nạp trực tiếp mã thật trong Back-End/services — không sao chép, không thêm file vào Back-End.
 */
declare(strict_types=1);

$services = __DIR__ . '/Back-End/services/';
require $services . 'LeavePolicy.php';
require $services . 'PayrollEngine.php';
require $services . 'PayrollPeriodPolicy.php';
require $services . 'PayrollChangePolicy.php';
require $services . 'ContractSalaryAdjustmentPolicy.php';
require $services . 'ContractSchema.php';
require $services . 'PublicHolidays.php';
require __DIR__ . '/Back-End/controllers/EmployeeController.php';

$passed = 0;
$failed = [];

function check(string $name, $actual, $expected): void
{
    global $passed, $failed;
    if ($actual === $expected) {
        $passed++;
        echo "  \033[32m✓\033[0m $name\n";
    } else {
        $failed[] = $name;
        echo "  \033[31m✗\033[0m $name\n      mong đợi: " . var_export($expected, true) . "\n      thực tế:  " . var_export($actual, true) . "\n";
    }
}

function near(float $a, float $b, float $eps = 0.01): bool
{
    return abs($a - $b) < $eps;
}

echo "\nLeavePolicy::workdays\n";
check('T2–T3 = 2 ngày', LeavePolicy::workdays('2026-12-07', '2026-12-08'), ['2026-12-07', '2026-12-08']);
check('T7–CN = 0 ngày', LeavePolicy::workdays('2026-12-05', '2026-12-06'), []);
check('khoảng ngược = rỗng', LeavePolicy::workdays('2026-12-08', '2026-12-07'), []);
check('ngày sai định dạng = rỗng', LeavePolicy::workdays('2026-02-30', '2026-03-02'), []);
check('04/12 → 14/12 = 7 ngày', count(LeavePolicy::workdays('2026-12-04', '2026-12-14')), 7);

echo "\nLeavePolicy::annualQuota (BLLĐ 2019 Điều 113, 114)\n";
check('không có ngày vào làm → 12', LeavePolicy::annualQuota(null, 2026), 12);
check('vào làm 01/2026 → 12', LeavePolicy::annualQuota('2026-01-02', 2026), 12);
check('vào làm 07/2026 → 6 (tỉ lệ 6/12 tháng)', LeavePolicy::annualQuota('2026-07-15', 2026), 6);
check('vào làm 12/2026 → 1', LeavePolicy::annualQuota('2026-12-01', 2026), 1);
check('vào làm năm sau → 0', LeavePolicy::annualQuota('2027-01-01', 2026), 0);
check('đủ 4 năm → 12', LeavePolicy::annualQuota('2022-03-01', 2026), 12);
check('đủ 5 năm → 13', LeavePolicy::annualQuota('2021-03-01', 2026), 13);
check('đủ 10 năm → 14', LeavePolicy::annualQuota('2016-01-01', 2026), 14);
check('chấp nhận DATETIME', LeavePolicy::annualQuota('2021-03-01 08:00:00', 2026), 13);

echo "\nLeavePolicy::validate\n";
$today = '2026-11-20';
$ok = ['type' => 'ANNUAL', 'start_date' => '2026-12-07', 'end_date' => '2026-12-08', 'reason' => 'Về quê'];
check('đơn hợp lệ', LeavePolicy::validate($ok, $today), [null, ['2026-12-07', '2026-12-08']]);
check('loại sai', LeavePolicy::validate(['type' => 'X'] + $ok, $today)[0], 'Loại nghỉ không hợp lệ');
check('ngày sai định dạng', LeavePolicy::validate(['start_date' => '07/12/2026'] + $ok, $today)[0], 'Ngày bắt đầu / kết thúc phải có dạng YYYY-MM-DD');
check('kết thúc trước bắt đầu', LeavePolicy::validate(['end_date' => '2026-12-01'] + $ok, $today)[0], 'Ngày kết thúc phải sau hoặc trùng ngày bắt đầu');
check('vắt sang năm khác', LeavePolicy::validate(['end_date' => '2027-01-04'] + $ok, $today)[0], 'Đơn không được kéo dài sang năm khác — hãy tách thành 2 đơn');
check('phép năm ở quá khứ', LeavePolicy::validate(['start_date' => '2026-11-19', 'end_date' => '2026-11-19'] + $ok, $today)[0], 'Ngày bắt đầu không được ở quá khứ');
check('nghỉ ốm ở quá khứ cũng bị chặn', LeavePolicy::validate(['type' => 'SICK', 'start_date' => '2026-11-10', 'end_date' => '2026-11-10'] + $ok, $today)[0], 'Ngày bắt đầu không được ở quá khứ');
check('nghỉ ốm bắt đầu hôm nay hợp lệ', LeavePolicy::validate(['type' => 'SICK', 'start_date' => $today, 'end_date' => $today] + $ok, $today)[0], null);
check('chỉ cuối tuần', LeavePolicy::validate(['start_date' => '2026-12-05', 'end_date' => '2026-12-06'] + $ok, $today)[0], 'Khoảng thời gian đã chọn không có ngày làm việc nào (T2–T6)');
check('quá 30 ngày làm việc (05/01 → 20/02)', LeavePolicy::validate(['start_date' => '2026-01-05', 'end_date' => '2026-02-20'] + $ok, '2026-01-01')[0], 'Mỗi đơn tối đa 30 ngày làm việc');
check('lý do quá ngắn', LeavePolicy::validate(['reason' => ' a '] + $ok, $today)[0], 'Lý do cần từ 3 đến 500 ký tự');
check('lý do tiếng Việt 3 ký tự (mb_strlen)', LeavePolicy::validate(['reason' => 'Ốm!'] + $ok, $today)[0], null);
$paidPersonalLeave = [
    'type' => 'OTHER',
    'personal_event' => 'SELF_MARRIAGE',
    'start_date' => '2026-12-07',
    'end_date' => '2026-12-09',
    'reason' => 'Đăng ký nghỉ do kết hôn',
];
check('nghỉ việc riêng hưởng lương cần chọn sự kiện Điều 115', LeavePolicy::validate(array_diff_key($paidPersonalLeave, ['personal_event' => true]), $today)[0], 'Chọn sự kiện nghỉ việc riêng hưởng lương theo Điều 115 Bộ luật Lao động');
check('chấp nhận sự kiện kết hôn trong giới hạn 3 ngày', LeavePolicy::validate($paidPersonalLeave, $today)[0], null);
check(
    'giới hạn nghỉ khi con kết hôn còn 1 ngày',
    LeavePolicy::validate(array_merge($paidPersonalLeave, ['personal_event' => 'CHILD_MARRIAGE']), $today)[0],
    'Sự kiện này không được vượt quá 1 ngày nghỉ theo Điều 115 Bộ luật Lao động'
);

echo "\nQuy tắc kỳ lương và điều chỉnh lương\n";
$periodToday = new DateTimeImmutable('2026-11-22');
check('không tạo kỳ lương trong quá khứ', PayrollPeriodPolicy::validateCreationMonth('2026-10', $periodToday), 'Không thể tạo kỳ lương cho tháng đã qua');
check('cho tạo kỳ lương tháng hiện tại', PayrollPeriodPolicy::validateCreationMonth('2026-11', $periodToday), null);
check('cho tạo kỳ lương tương lai', PayrollPeriodPolicy::validateCreationMonth('2026-12', $periodToday), null);
check('từ chối tháng không hợp lệ', PayrollPeriodPolicy::validateCreationMonth('2026-13', $periodToday), 'month_year phải có định dạng YYYY-MM');
check('điều chỉnh lương hiệu lực tháng kế tiếp', ContractSalaryAdjustmentPolicy::effectiveMonth($periodToday), '2026-12');
check('tháng 12 chuyển hiệu lực sang tháng 1 năm sau', ContractSalaryAdjustmentPolicy::effectiveMonth(new DateTimeImmutable('2026-12-22')), '2027-01');
$salaryInput = ['base_salary' => '20000000', 'insurance_salary' => '18000000', 'allowance_items' => ['meal' => '1000000', 'transport' => '500000', 'phone' => '500000'], 'dependents_count' => '1', 'reason' => 'Điều chỉnh lương'];
$currentContract = ['base_salary' => 20000000, 'insurance_salary' => 18000000, 'allowance' => 2000000, 'allowance_items' => json_encode(['meal' => 1000000, 'transport' => 500000, 'phone' => 500000]), 'dependents_count' => 1];
$newAdjustment = ContractSalaryAdjustmentPolicy::validate($salaryInput)[1];
check('lý do quá ngắn bị từ chối', PayrollChangePolicy::validateReason('lý do')[0], 'Lý do cần cụ thể, từ 10 đến 500 ký tự');
check('lý do dài hơn giới hạn bị từ chối', PayrollChangePolicy::validateReason(str_repeat('a', 501))[0], 'Lý do cần cụ thể, từ 10 đến 500 ký tự');
check('lý do tiếng Việt cụ thể hợp lệ', PayrollChangePolicy::validateReason('Điều chỉnh mức OT')[0], null);
check('bắt buộc lý do điều chỉnh lương', ContractSalaryAdjustmentPolicy::validate(array_merge($salaryInput, ['reason' => '  ']))[0], 'Lý do cần cụ thể, từ 10 đến 500 ký tự');
check('chấp nhận điều chỉnh lương hợp lệ', ContractSalaryAdjustmentPolicy::validate($salaryInput)[0], null);
check('phải có thay đổi mới tạo điều chỉnh', ContractSalaryAdjustmentPolicy::hasChanges($currentContract, $newAdjustment), false);
check('đổi cơ cấu phụ cấp dù cùng tổng vẫn là thay đổi', ContractSalaryAdjustmentPolicy::hasChanges($currentContract, array_merge($newAdjustment, ['allowance_items' => ['meal' => 500000, 'transport' => 1000000, 'phone' => 500000, 'other' => 0]])), true);
check('điều chỉnh có thay đổi so với hiện tại', ContractSalaryAdjustmentPolicy::hasChanges($currentContract, array_merge($newAdjustment, ['base_salary' => 21000000])), true);
check('tổng phụ cấp = tổng các khoản', $newAdjustment['allowance'], 2000000.0);
check('khoản phụ cấp âm bị từ chối', ContractSalaryAdjustmentPolicy::validate(array_merge($salaryInput, ['allowance_items' => ['meal' => '-1']]))[0], 'Phụ cấp ăn trưa phải là số không âm');
check('chặn sửa lương qua form hồ sơ', ContractSalaryAdjustmentPolicy::containsCompensationFields(['base_salary' => 21000000]), true);
check('cho phép cập nhật hồ sơ không có lương', ContractSalaryAdjustmentPolicy::containsCompensationFields(['full_name' => 'Nguyễn Văn An']), false);
check('đọc nhãn phụ cấp theo mẫu cũ về khoản phụ cấp khác', ContractSchema::labelIndex()[ContractSchema::normalizeLabel('Phụ cấp cố định (VNĐ/tháng)')] ?? null, 'allowance_other');
check('Tết Nguyên đán 2026 mùng 1 là 17/02/2026', PublicHolidays::lunarToSolar(1, 1, 2026), '2026-02-17');
check('Tết Nguyên đán 2025 mùng 1 là 29/01/2025', PublicHolidays::lunarToSolar(1, 1, 2025), '2025-01-29');
check('Giỗ Tổ Hùng Vương 2025 là 07/04/2025', PublicHolidays::lunarToSolar(10, 3, 2025), '2025-04-07');
check('ngày lễ 2026 có Giỗ Tổ và nghỉ bù Thứ Hai 27/04', PublicHolidays::forYear(2026)['2026-04-27'] ?? null, 'Giỗ Tổ Hùng Vương (nghỉ bù)');
check('Tết 2026 kéo dài 5 ngày từ 16/02', PublicHolidays::forYear(2026)['2026-02-16'] ?? null, 'Tết Nguyên đán');
$holidayWork = PayrollEngine::calculateDetailed(['base_salary' => 20000000, 'allowance' => 0, 'actual_days' => 19, 'standard_days' => 20, 'ot_hours' => 8, 'ot_holiday_hours' => 8, 'insurance_salary' => 20000000]);
check('đi làm ngày lễ: 19 ngày thường + 1 ngày lễ (300%) = 22tr', $holidayWork['gross_salary'], 22000000.0);
$priorAdj = PayrollEngine::calculateDetailed(['base_salary' => 20000000, 'allowance' => 0, 'actual_days' => 20, 'standard_days' => 20, 'insurance_salary' => 20000000, 'prior_adjustment' => 1000000]);
check('khoản điều chỉnh kỳ trước cộng vào Gross', $priorAdj['gross_salary'], 21000000.0);
check('Ngày Văn hóa Việt Nam 24/11 là ngày nghỉ hưởng lương', PublicHolidays::forYear(2026)['2026-11-24'] ?? null, 'Ngày Văn hóa Việt Nam');
echo "\nPayrollEngine::calculateNetSalary\n";
// Kỳ 2026: 20tr lương + 2tr phụ cấp, BH 10,5% trên 20tr, không người phụ thuộc
$r = PayrollEngine::calculateNetSalary(20_000_000, 2_000_000, 22, 22, 0, 1.5, 0, null, 2026);
check('gross = lương + phụ cấp', $r['gross_salary'], 22_000_000.0);
check('BHXH+BHYT+BHTN = 10,5%', $r['social_insurance'], 2_100_000.0);
check('giảm trừ bản thân theo kỳ tính thuế 2026', $r['tax_deduction'], 15_500_000.0);
check('thu nhập tính thuế sau bảo hiểm và giảm trừ', $r['taxable_income'], 4_400_000.0);
check('thuế TNCN 2026 bậc 1 = 5%', $r['personal_tax'], 220_000.0);
check('net = gross − BH − thuế', $r['net_salary'], 19_680_000.0);

$r = PayrollEngine::calculateNetSalary(20_000_000, 2_000_000, 22, 22, 0, 1.5, 0, null, 2025);
check('kỳ 2025 vẫn dùng mức giảm trừ cũ', $r['tax_deduction'], 11_000_000.0);
check('kỳ 2025 vẫn dùng biểu thuế 7 bậc', $r['personal_tax'], 640_000.0);

foreach ([10_000_000 => 500_000, 30_000_000 => 2_500_000, 60_000_000 => 8_500_000, 100_000_000 => 20_500_000] as $taxableIncome => $expectedTax) {
    $r = PayrollEngine::calculateNetSalary($taxableIncome + 15_500_000, 0, 22, 22, 0, 1.5, 0, 0, 2026);
    check("biểu thuế 2026 tại ngưỡng {$taxableIncome}", $r['personal_tax'], (float) $expectedTax);
}

$r = PayrollEngine::calculateNetSalary(22_000_000, 0, 11, 22, 8, 1.5, 0);
check('nửa tháng công → lương theo tỉ lệ', $r['pro_rated_salary'], 11_000_000.0);
check('OT 8h × 1,5 × lương giờ (22tr/176h)', $r['ot_pay'], 1_500_000.0);

$r = PayrollEngine::calculateNetSalary(15_000_000, 0, 22, 22, 0, 1.5, 2, 15_000_000, 2026);
check('2 người phụ thuộc năm 2026 → giảm trừ 15,5tr + 12,4tr', $r['tax_deduction'], 27_900_000.0);
check('thu nhập dưới giảm trừ → thuế 0', $r['personal_tax'], 0.0);

$r = PayrollEngine::calculateNetSalary(18_500_000, 2_500_000, 22, 22, 8, 1.5, 1, 15_000_000);
check('mẫu NV002 tháng 10 dùng giảm trừ và biểu thuế 2026', $r['personal_tax'], 0.0);
check('mẫu NV002 tháng 10 net theo quy tắc 2026', near($r['net_salary'], 20_686_363.64), true);

$r = PayrollEngine::calculateDetailed([
    'base_salary' => 18_500_000,
    'allowance' => 2_500_000,
    'insurance_salary' => 15_000_000,
    'dependents' => 1,
    'standard_days' => 22,
    'actual_days' => 13,
    'paid_leave_days' => 2,
    'ot_hours' => 6,
    'tax_year' => 2026,
]);
check('NV002 tính lại Gross theo 13 công, 2 ngày phép và OT 6 giờ', near($r['gross_salary'], 16_059_659.09), true);
check('NV002 tính lại Net cùng dữ liệu đầu vào', near($r['net_salary'], 14_484_659.09), true);

$r = PayrollEngine::calculateNetSalary(20_000_000, 0, 22, 22, 8, 1.5, 0, 0, 2026);
check('phần OT cao hơn lương giờ bình thường được miễn thuế', $r['tax_exempt_overtime'], 454_545.45);
check('OT miễn thuế không bị cộng vào thu nhập tính thuế', $r['taxable_income'], 5_409_090.91);
check('thuế tính trên lương giờ thường và OT chịu thuế', $r['personal_tax'], 270_454.55);

$r = PayrollEngine::calculateNetSalary(10_000_000, 0, 0, 0);
check('công chuẩn 0 → không chia cho 0', $r['pro_rated_salary'], 0.0);

$total = $passed + count($failed);
echo "\n" . ($failed ? "\033[31m✗ {$passed}/{$total} đạt\033[0m\n" : "\033[32m✓ {$passed}/{$total} đạt\033[0m\n");
exit($failed ? 1 : 0);
