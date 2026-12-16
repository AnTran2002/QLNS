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
require $services . 'PasswordPolicy.php';
require $services . 'ContractAddendumPolicy.php';
require $services . 'PayrollExtraPolicy.php';
require $services . 'OvertimePolicy.php';
require $services . 'SickLeavePolicy.php';
require $services . 'ContractRenewalPolicy.php';
require $services . 'WorkLocationPolicy.php';
require $services . 'PublicHolidays.php';
require __DIR__ . '/Back-End/controllers/EmployeeController.php';
require $services . 'PolicyKnowledge.php';
require $services . 'PolicyFacts.php';
require $services . 'PolicyIndex.php';
require $services . 'PersonalAnswers.php';
require $services . 'ChatActions.php';
require $services . 'CccdOcrService.php';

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
$lateNoCut = PayrollEngine::calculateDetailed(['base_salary' => 20000000, 'allowance' => 0, 'actual_days' => 20, 'standard_days' => 20, 'insurance_salary' => 20000000,
    'late_days' => [['date' => '2026-11-02', 'check_in' => '09:00', 'minutes' => 30, 'hours' => 0.5]]]);
check('đi muộn không trừ lương: Gross vẫn đủ 20 ngày công', $lateNoCut['gross_salary'], 20000000.0);
check('đi muộn không tạo dòng trừ trên phiếu', $lateNoCut['breakdown']['late']['lines'], []);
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
// BH theo ngày công: 1.575.000 × 15/22 (13 đi làm + 2 phép) = 1.073.863,64
check('NV002 tính lại Net cùng dữ liệu đầu vào (BH theo 15/22 ngày công)', near($r['net_salary'], 14_985_795.45), true);

$r = PayrollEngine::calculateNetSalary(20_000_000, 0, 22, 22, 8, 1.5, 0, 0, 2026);
check('phần OT cao hơn lương giờ bình thường được miễn thuế', $r['tax_exempt_overtime'], 454_545.45);
check('OT miễn thuế không bị cộng vào thu nhập tính thuế', $r['taxable_income'], 5_409_090.91);
check('thuế tính trên lương giờ thường và OT chịu thuế', $r['personal_tax'], 270_454.55);

$r = PayrollEngine::calculateNetSalary(10_000_000, 0, 0, 0);
check('công chuẩn 0 → không chia cho 0', $r['pro_rated_salary'], 0.0);

echo "\nTrợ cấp ốm đau BHXH (75%, không chịu thuế)\n";
$base = ['base_salary' => 15_000_000, 'allowance' => 0, 'insurance_salary' => 15_000_000, 'standard_days' => 22, 'actual_days' => 20, 'tax_year' => 2026];
$noSick = PayrollEngine::calculateDetailed($base);
$withSick = PayrollEngine::calculateDetailed($base + ['sick_leave_days' => 2]);
check('2 ngày ốm: trợ cấp = 15tr ÷ 22 × 2 × 75%', near($withSick['sick_benefit'], 1_022_727.27), true);
check('trợ cấp ốm không làm thay đổi Gross', $withSick['gross_salary'], $noSick['gross_salary']);
check('trợ cấp ốm không làm thay đổi thuế TNCN', $withSick['personal_tax'], $noSick['personal_tax']);
check('trợ cấp ốm cộng vào thực nhận (sai số làm tròn BH < 1đ)', near($withSick['net_salary'] - $noSick['net_salary'], 1_022_727.27, 1.0), true);
check('có dòng trợ cấp ốm trong bảng thu nhập', count(array_filter($withSick['breakdown']['earnings'], fn ($l) => $l['key'] === 'sick_benefit')), 1);

echo "\nThưởng, tạm ứng, khấu trừ khác\n";
$taxable = ['base_salary' => 30_000_000, 'allowance' => 0, 'insurance_salary' => 30_000_000, 'standard_days' => 22, 'actual_days' => 22, 'tax_year' => 2026];
$noBonus = PayrollEngine::calculateDetailed($taxable);
$bonus = PayrollEngine::calculateDetailed($taxable + ['bonus' => 2_000_000]);
check('thưởng cộng vào Gross', near($bonus['gross_salary'] - $noBonus['gross_salary'], 2_000_000), true);
check('thưởng chịu thuế TNCN (thuế tăng)', $bonus['personal_tax'] > $noBonus['personal_tax'], true);
$advance = PayrollEngine::calculateDetailed($base + ['advance' => 3_000_000]);
check('tạm ứng trừ đúng vào thực nhận', near($noSick['net_salary'] - $advance['net_salary'], 3_000_000), true);
check('tạm ứng không làm thay đổi Gross hay thuế', $advance['gross_salary'] === $noSick['gross_salary'] && $advance['personal_tax'] === $noSick['personal_tax'], true);
$deduction = PayrollEngine::calculateDetailed($base + ['deduction' => 500_000]);
check('khấu trừ khác trừ đúng vào thực nhận', near($noSick['net_salary'] - $deduction['net_salary'], 500_000), true);

echo "\nMiễn thuế phụ cấp theo khoản\n";
$withAllowance = ['base_salary' => 20_000_000, 'allowance' => 3_000_000, 'insurance_salary' => 15_000_000, 'standard_days' => 22, 'actual_days' => 22, 'tax_year' => 2026];
$taxNoExempt = PayrollEngine::calculateDetailed($withAllowance)['personal_tax'];
$exempt = PayrollEngine::calculateDetailed($withAllowance + ['allowance_exempt' => 2_000_000]);
check('khoản miễn thuế làm giảm thuế TNCN', $exempt['personal_tax'] < $taxNoExempt, true);
check('khoản miễn thuế không vượt phụ cấp thực nhận', PayrollEngine::calculateDetailed($withAllowance + ['allowance_exempt' => 9_000_000])['allowance_exempt'], 3_000_000.0);
check('mặc định không miễn thuế khoản nào (giữ hành vi cũ)', PayrollEngine::calculateDetailed($withAllowance)['allowance_exempt'], 0.0);

echo "\nPasswordPolicy\n";
check('mật khẩu quá ngắn bị từ chối', PasswordPolicy::validateNew('abc12', 'old') !== null, true);
check('mật khẩu thiếu chữ số bị từ chối', PasswordPolicy::validateNew('abcdefgh', 'old') !== null, true);
check('mật khẩu thiếu chữ cái bị từ chối', PasswordPolicy::validateNew('12345678', 'old') !== null, true);
check('không được dùng 123456 làm mật khẩu mới', PasswordPolicy::validateNew('123456', 'old') !== null, true);
check('mật khẩu mới phải khác mật khẩu cũ', PasswordPolicy::validateNew('abcd1234', 'abcd1234') !== null, true);
check('mật khẩu mới hợp lệ được chấp nhận', PasswordPolicy::validateNew('Matkhau2026', 'old-pass'), null);
$tmp = PasswordPolicy::generateTemporary();
check('mật khẩu tạm dài 12 ký tự', strlen($tmp), 12);
check('mật khẩu tạm có cả chữ và số', (bool) preg_match('/[A-Za-z]/', $tmp) && (bool) preg_match('/[0-9]/', $tmp), true);
check('hai mật khẩu tạm khác nhau (ngẫu nhiên)', PasswordPolicy::generateTemporary() !== PasswordPolicy::generateTemporary(), true);
check('mật khẩu ban đầu của tài khoản mới là 123456', PasswordPolicy::INITIAL_PASSWORD, '123456');
check('đi làm chỉ có giờ vào, chưa có giờ ra → chưa tính ngày công', AttendanceDayPolicy::countsAsWorked('PRESENT', '08:10:00', null), false);
check('đi làm đủ giờ vào và giờ ra → tính 1 ngày công', AttendanceDayPolicy::countsAsWorked('PRESENT', '08:10:00', '17:30:00'), true);
check('làm từ xa chỉ có giờ vào → chưa tính ngày công', AttendanceDayPolicy::countsAsWorked('REMOTE', '08:04:39', null), false);
check('làm từ xa đủ giờ vào và giờ ra → tính ngày công', AttendanceDayPolicy::countsAsWorked('REMOTE', '08:04:39', '18:00:00'), true);
check('công tác không cần giờ vào/ra → tính đủ ngày công', AttendanceDayPolicy::countsAsWorked('BUSINESS_TRIP', null, null), true);
check('nghỉ phép không tính ngày công', AttendanceDayPolicy::countsAsWorked('LEAVE', null, null), false);
require $services . 'TerminationMinutesPolicy.php';
check('chấm dứt không có biên bản → bị từ chối', TerminationMinutesPolicy::validate(null, true, true) !== null, true);
check('biên bản thiếu chữ ký công ty → bị từ chối', TerminationMinutesPolicy::validate(['error' => 0, 'size' => 100, 'name' => 'bb.pdf'], false, true) !== null, true);
check('biên bản thiếu chữ ký người lao động → bị từ chối', TerminationMinutesPolicy::validate(['error' => 0, 'size' => 100, 'name' => 'bb.pdf'], true, false) !== null, true);
check('biên bản sai định dạng (.docx) → bị từ chối', TerminationMinutesPolicy::validate(['error' => 0, 'size' => 100, 'name' => 'bb.docx'], true, true) !== null, true);
check('biên bản quá 10 MB → bị từ chối', TerminationMinutesPolicy::validate(['error' => 0, 'size' => 11 * 1024 * 1024, 'name' => 'bb.pdf'], true, true) !== null, true);
check('biên bản PDF đủ chữ ký hai bên → hợp lệ', TerminationMinutesPolicy::validate(['error' => 0, 'size' => 100, 'name' => 'bb.pdf'], true, true), null);
check('khoá sổ kỳ 12 khi đang trong tháng 12 → bị chặn', PayrollPeriodPolicy::lockBlockedReason('2026-12', '2026-12-03') !== null, true);
check('khoá sổ kỳ 12 vào ngày cuối tháng 12 → vẫn bị chặn', PayrollPeriodPolicy::lockBlockedReason('2026-12', '2026-12-31') !== null, true);
check('khoá sổ kỳ 12 từ ngày 01/01/2027 → được phép', PayrollPeriodPolicy::lockBlockedReason('2026-12', '2027-01-01'), null);
check('đi muộn có đủ giờ vào/ra vẫn được tính công (không trừ lương)', AttendanceDayPolicy::countsAsWorked('LATE', '08:45:00', '17:30:00'), true);
check('mật khẩu ban đầu không được dùng làm mật khẩu mới', PasswordPolicy::validateNew('123456', 'abc') !== null, true);

echo "\nContractAddendumPolicy\n";
$today = '2026-12-02';
check('đổi chức danh hợp lệ', ContractAddendumPolicy::validate(['field' => 'job_title', 'value' => 'Kỹ sư phần mềm', 'effective_date' => $today, 'reason' => 'Thăng chức theo đánh giá năm'], $today)[0], null);
check('số giờ làm 9/ngày bị từ chối', ContractAddendumPolicy::validate(['field' => 'working_hours_per_day', 'value' => 9, 'effective_date' => $today, 'reason' => 'Thay đổi ca làm việc'], $today)[0] !== null, true);
check('nghỉ phép dưới 12 ngày bị từ chối', ContractAddendumPolicy::validate(['field' => 'annual_leave_days', 'value' => 10, 'effective_date' => $today, 'reason' => 'Điều chỉnh chính sách'], $today)[0] !== null, true);
check('ngày hiệu lực khác hôm nay bị từ chối', ContractAddendumPolicy::validate(['field' => 'job_title', 'value' => 'Trưởng nhóm', 'effective_date' => '2027-01-01', 'reason' => 'Thăng chức theo đánh giá'], $today)[0] !== null, true);
check('trường không hỗ trợ (lương) bị từ chối', ContractAddendumPolicy::validate(['field' => 'base_salary', 'value' => 20000000, 'effective_date' => $today, 'reason' => 'Thử đổi lương'], $today)[0] !== null, true);
check('lý do quá ngắn bị từ chối', ContractAddendumPolicy::validate(['field' => 'job_title', 'value' => 'A', 'effective_date' => $today, 'reason' => 'ngắn'], $today)[0] !== null, true);

echo "\nPayrollExtraPolicy\n";
check('khoản thưởng hợp lệ', PayrollExtraPolicy::validate(['kind' => 'BONUS', 'amount' => 1_000_000, 'reason' => 'Thưởng hoàn thành dự án Q4'])[0], null);
check('loại khoản sai bị từ chối', PayrollExtraPolicy::validate(['kind' => 'PHAT', 'amount' => 1000, 'reason' => 'Lý do đủ dài để kiểm tra'])[0] !== null, true);
check('số tiền 0 bị từ chối', PayrollExtraPolicy::validate(['kind' => 'ADVANCE', 'amount' => 0, 'reason' => 'Lý do đủ dài để kiểm tra'])[0] !== null, true);
check('điều chỉnh kỳ trước cho phép số âm', PayrollExtraPolicy::validatePriorCorrection(['gross_amount' => -250000, 'reason' => 'Sửa lỗi OT tháng trước'])[0], null);
check('điều chỉnh kỳ trước 0 bị từ chối', PayrollExtraPolicy::validatePriorCorrection(['gross_amount' => 0, 'reason' => 'Sửa lỗi OT tháng trước'])[0] !== null, true);

echo "\nBHXH theo tiền lương thực trả\n";
$noWork = PayrollEngine::calculateDetailed(['base_salary' => 15_000_000, 'allowance' => 1_500_000, 'insurance_salary' => 15_000_000, 'standard_days' => 22, 'actual_days' => 0, 'tax_year' => 2026]);
check('không công, không OT → không trích BHXH/BHYT/BHTN', $noWork['social_insurance'], 0.0);
check('không công → không tính phần công ty đóng', $noWork['breakdown']['employer']['total'], 0.0);
check('không công thì không có phụ cấp → thực nhận = 0 (không còn chỉ có phụ cấp)', $noWork['net_salary'], 0.0);
$noWorkSick = PayrollEngine::calculateDetailed(['base_salary' => 15_000_000, 'allowance' => 0, 'insurance_salary' => 15_000_000, 'standard_days' => 22, 'actual_days' => 0, 'sick_leave_days' => 2, 'tax_year' => 2026]);
check('trợ cấp ốm vẫn tính trên lương đóng BHXH đầy đủ', near($noWorkSick['sick_benefit'], 1_022_727.27), true);
$withWork = PayrollEngine::calculateDetailed(['base_salary' => 15_000_000, 'allowance' => 0, 'insurance_salary' => 15_000_000, 'standard_days' => 22, 'actual_days' => 9, 'tax_year' => 2026]);
check('13 ngày không lương (< 14) → trích BHXH theo 9/22 ngày công (1.575.000 × 9/22 = 644.318,18đ)', near($withWork['social_insurance'], 644_318.18), true);
$fewWork = PayrollEngine::calculateDetailed(['base_salary' => 15_000_000, 'allowance' => 0, 'insurance_salary' => 15_000_000, 'standard_days' => 22, 'actual_days' => 1, 'tax_year' => 2026]);
check('21 ngày không lương (≥ 14) → không trích BHXH/BHYT/BHTN', $fewWork['social_insurance'], 0.0);
check('21 ngày không lương (≥ 14) → không tính phần công ty đóng', $fewWork['breakdown']['employer']['total'], 0.0);
check('21 ngày không lương → thực nhận = gross (không còn bị âm)', near($fewWork['net_salary'], $fewWork['gross_salary']), true);
$edgeWork = PayrollEngine::calculateDetailed(['base_salary' => 15_000_000, 'allowance' => 0, 'insurance_salary' => 15_000_000, 'standard_days' => 22, 'actual_days' => 8, 'tax_year' => 2026]);
check('đúng 14 ngày không lương → không trích BHXH (ngưỡng 14 là có)', $edgeWork['social_insurance'], 0.0);
$midMonth = PayrollEngine::calculateDetailed(['base_salary' => 15_000_000, 'allowance' => 0, 'insurance_salary' => 15_000_000, 'standard_days' => 23, 'elapsed_standard_days' => 9, 'actual_days' => 9, 'tax_year' => 2026]);
check('kỳ đang mở: ngày chưa tới không tính là nghỉ không lương → trích BHXH theo 9/23 ngày công (616.304,35đ)', near($midMonth['social_insurance'], 616_304.35), true);
$sickWork = PayrollEngine::calculateDetailed(['base_salary' => 15_000_000, 'allowance' => 0, 'insurance_salary' => 15_000_000, 'standard_days' => 22, 'actual_days' => 8, 'sick_leave_days' => 6, 'tax_year' => 2026]);
check('14 ngày không lương nhưng 6 ngày là ốm (BHXH trợ cấp) → vẫn trích BHXH theo 8/22 ngày công (572.727,27đ)', near($sickWork['social_insurance'], 572_727.27), true);

echo "\nHoạt động ngày lễ: làm việc được trả 300% (không phải OT)\n";
$hol = PayrollEngine::calculateDetailed(['base_salary' => 21_000_000, 'allowance' => 0, 'insurance_salary' => 21_000_000, 'standard_days' => 21, 'actual_days' => 21, 'holiday_work_hours' => 8, 'tax_year' => 2026]);
$plain = PayrollEngine::calculateDetailed(['base_salary' => 21_000_000, 'allowance' => 0, 'insurance_salary' => 21_000_000, 'standard_days' => 21, 'actual_days' => 21, 'tax_year' => 2026]);
check('làm 8 giờ ngày lễ: thêm 300% lương giờ (125.000 × 8 × 3 = 3.000.000)', near($hol['gross_salary'] - $plain['gross_salary'], 3_000_000.0), true);
check('ngày lễ làm việc không tính vào giờ OT', $hol['breakdown']['attendance']['ot_hours'], 0.0);
$holTotal = PayrollEngine::calculateDetailed(['base_salary' => 21_000_000, 'allowance' => 0, 'insurance_salary' => 21_000_000, 'standard_days' => 21, 'actual_days' => 20, 'holiday_work_hours' => 8, 'tax_year' => 2026]);
check('đi làm 1 ngày lễ: tổng = 20 ngày công + 3 lần lương giờ (không cộng 100%)', near($holTotal['gross_salary'], 23_000_000.0), true);

echo "\nChấm công khuôn mặt và IP văn phòng\n";
require_once $services . 'AttendancePunchPolicy.php';
check('IP 127.0.0.1 nằm trong 127.0.0.1/32 (mô phỏng văn phòng)', AttendancePunchPolicy::ipInNetworks('127.0.0.1', ['127.0.0.1/32']), true);
check('IP ngoài dải văn phòng không được tính là văn phòng', AttendancePunchPolicy::ipInNetworks('203.0.113.7', ['203.0.113.0/24']) === true && AttendancePunchPolicy::ipInNetworks('198.51.100.9', ['203.0.113.0/24']) === false, true);
check('dải /24 bao đúng địa chỉ trong dải', AttendancePunchPolicy::ipInNetworks('203.0.113.200', ['203.0.113.0/24']), true);
check('IPv6 ::1 khớp đúng', AttendancePunchPolicy::ipInNetworks('::1', ['::1']), true);
$desc = array_fill(0, 128, 0.1);
$near = array_fill(0, 128, 0.1005);
$far = array_fill(0, 128, 0.5);
check('khoảng cách cùng người rất nhỏ → khớp', AttendancePunchPolicy::faceMatches(AttendancePunchPolicy::faceDistance($desc, $near)), true);
check('khoảng cách người khác → không khớp', AttendancePunchPolicy::faceMatches(AttendancePunchPolicy::faceDistance($desc, $far)), false);
check('sai kích thước đặc trưng → không khớp', AttendancePunchPolicy::faceMatches(AttendancePunchPolicy::faceDistance([0.1], $near)), false);
check('vào 08:25 là đúng giờ', AttendancePunchPolicy::statusForCheckIn('08:25:00'), 'PRESENT');
check('vào 08:45 là đi muộn', AttendancePunchPolicy::statusForCheckIn('08:45:00'), 'LATE');

echo "\nKhuôn mặt: ngưỡng chấm công chặt hơn và ngưỡng đăng ký lại chặt nhất\n";
check('ngưỡng chấm công là 0,3', AttendancePunchPolicy::FACE_THRESHOLD, 0.3);
check('ngưỡng đăng ký lại là 0,3', AttendancePunchPolicy::RE_ENROLL_THRESHOLD, 0.3);
check('cùng người 0,16 (đo thực tế) được chấp nhận', AttendancePunchPolicy::faceMatches(0.16), true);
check('người khác 0,49 (đo thực tế) bị từ chối khi chấm công', AttendancePunchPolicy::faceMatches(0.49), false);
check('người khác 0,49 bị từ chối khi đăng ký lại', AttendancePunchPolicy::faceMatches(0.49, AttendancePunchPolicy::RE_ENROLL_THRESHOLD), false);
check('chấm vào đến đúng 09:30 còn hợp lệ', AttendancePunchPolicy::checkInOpen('09:30:00'), true);
check('thứ Bảy, hợp đồng 5 ngày/tuần → không phải ngày làm', AttendancePunchPolicy::isWorkingDay('2026-12-12', 5.0, false), false);
check('thứ Bảy, hợp đồng 6 ngày/tuần → là ngày làm', AttendancePunchPolicy::isWorkingDay('2026-12-12', 6.0, false), true);
check('Chủ nhật luôn nghỉ', AttendancePunchPolicy::isWorkingDay('2026-12-13', 6.0, false), false);
check('thứ Hai bình thường là ngày làm', AttendancePunchPolicy::isWorkingDay('2026-12-14', 5.0, false), true);
check('ngày lễ (thứ Tư 02/09) là nghỉ dù là ngày trong tuần', AttendancePunchPolicy::isWorkingDay('2026-09-02', 5.0, true), false);
check('chấm vào lúc 09:30:01 đã quá hạn', AttendancePunchPolicy::checkInOpen('09:30:01'), false);
check('chấm vào lúc 08:30 còn hợp lệ', AttendancePunchPolicy::checkInOpen('08:30:00'), true);

echo "\nOTP chấm công từ xa/công tác\n";
require_once $services . 'OtpPolicy.php';
$otpHash = OtpPolicy::hashCode('042817');
$expiry = 1000 + OtpPolicy::TTL_SECONDS;
check('mã OTP đúng trong hạn → OK', OtpPolicy::check('042817', $otpHash, 0, $expiry, false, 1000), 'OK');
check('mã sai → WRONG', OtpPolicy::check('042818', $otpHash, 0, $expiry, false, 1000), 'WRONG');
check('mã đúng nhưng hết hạn → EXPIRED', OtpPolicy::check('042817', $otpHash, 0, $expiry, false, $expiry + 1), 'EXPIRED');
check('mã đúng đúng tới giây hết hạn → vẫn OK', OtpPolicy::check('042817', $otpHash, 0, $expiry, false, $expiry), 'OK');
check('mã đã dùng → USED', OtpPolicy::check('042817', $otpHash, 0, $expiry, true, 1000), 'USED');
check('sai đủ số lần → LOCKED ngay cả khi mã đúng', OtpPolicy::check('042817', $otpHash, OtpPolicy::MAX_ATTEMPTS, $expiry, false, 1000), 'LOCKED');
check('mã có số 0 đầu vẫn khớp', OtpPolicy::check('000123', OtpPolicy::hashCode('000123'), 0, $expiry, false, 1000), 'OK');
$gen = OtpPolicy::generateCode();
check('mã sinh ra đủ 6 chữ số', preg_match('/^\d{6}$/', $gen) === 1, true);
check('gửi lại trước 60 giây bị chặn', OtpPolicy::canResend(1000, 1059), false);
check('gửi lại sau đúng 60 giây được phép', OtpPolicy::canResend(1000, 1060), true);
check('che email: a***@gmail.com', OtpPolicy::maskEmail('adrian@gmail.com'), 'a***@gmail.com');

echo "\nNghỉ không phép khi không có giờ chấm công\n";
require_once $services . 'AttendanceDayPolicy.php';
check('PRESENT không có giờ vào và giờ ra → ABSENT', AttendanceDayPolicy::effectiveStatus('PRESENT', null, null), 'ABSENT');
check('LATE không có giờ nào → ABSENT', AttendanceDayPolicy::effectiveStatus('LATE', '', null), 'ABSENT');
check('PRESENT có giờ vào → giữ nguyên', AttendanceDayPolicy::effectiveStatus('PRESENT', '08:25:00', null), 'PRESENT');
check('PRESENT chỉ có giờ ra → giữ nguyên (không phải trường hợp không chấm)', AttendanceDayPolicy::effectiveStatus('PRESENT', null, '17:30:00'), 'PRESENT');
check('LEAVE không giờ → giữ nguyên (nghỉ đã duyệt)', AttendanceDayPolicy::effectiveStatus('LEAVE', null, null), 'LEAVE');
check('REMOTE không giờ → giữ nguyên (từ xa đã duyệt)', AttendanceDayPolicy::effectiveStatus('REMOTE', null, null), 'REMOTE');
check('BUSINESS_TRIP không giờ → giữ nguyên (công tác đã duyệt)', AttendanceDayPolicy::effectiveStatus('BUSINESS_TRIP', null, null), 'BUSINESS_TRIP');
check('ngày không có bản ghi và không có phiếu duyệt → vắng không phép', AttendanceDayPolicy::isUnexcusedMissingDay(false, false), true);
check('ngày không có bản ghi nhưng có phiếu nghỉ đã duyệt → không vắng', AttendanceDayPolicy::isUnexcusedMissingDay(false, true), false);
check('ngày đã có bản ghi → không xử lý như ngày thiếu', AttendanceDayPolicy::isUnexcusedMissingDay(true, false), false);

echo "\nTrợ lý hỏi đáp chính sách (tìm mục tài liệu)\n";
require_once $services . 'PolicyKnowledge.php';
$md = "# Tổng quan\nHệ thống QLNS.\n## Làm thêm giờ\nOT tối đa 40 giờ mỗi tháng theo phiếu đã duyệt.\n## Nghỉ phép\nNghỉ phép năm 12 ngày.";
$secs = PolicyKnowledge::split($md, 'SRS.md');
check('tách được 3 mục theo tiêu đề', count($secs), 3);
$hit = PolicyKnowledge::rank($secs, 'OT tối đa bao nhiêu giờ một tháng?');
check('câu hỏi về OT tìm đúng mục làm thêm giờ đầu tiên', ($hit[0]['title'] ?? '') === 'SRS.md › Làm thêm giờ', true);
check('câu hỏi không liên quan không trả mục nào', PolicyKnowledge::rank($secs, 'thời tiết hôm nay thế nào'), []);
check('giới hạn số mục trả về', count(PolicyKnowledge::rank($secs, 'nghỉ phép OT tổng quan hệ thống', 2)), 2);
check('câu hỏi toàn ký tự đặc biệt không lỗi', PolicyKnowledge::rank($secs, '???'), []);
check('câu hỏi ngoài lề không trùng từ nào không được coi là liên quan', PolicyKnowledge::rank($secs, 'nấu phở bò ngon hôm nay'), []);
check('một từ đơn trùng tiêu đề không đủ để coi là liên quan', PolicyKnowledge::rank($secs, 'tổng sáng nay'), []);
check('vào 08:25, ra 17:40 → 8 giờ (trừ nghỉ trưa, tối đa 8)', AttendancePunchPolicy::workHours('08:25:00', '17:40:00'), 8.0);
check('vào 08:30, ra 12:30 → 3 giờ', AttendancePunchPolicy::workHours('08:30:00', '12:30:00'), 3.0);

echo "\nLàm việc từ xa (4 ngày/tháng) và công tác (đủ ngày công)\n";
$todayW = '2026-12-02';
check('từ xa 4 ngày (T2–T5) hợp lệ', WorkLocationPolicy::validate('REMOTE', '2026-12-07', '2026-12-10', 'Làm việc từ xa theo kế hoạch', $todayW)[0], null);
check('từ xa 5 ngày trong một phiếu bị chặn', WorkLocationPolicy::validate('REMOTE', '2026-12-07', '2026-12-11', 'Làm việc từ xa theo kế hoạch', $todayW)[0] !== null, true);
check('từ xa kéo sang tháng khác bị chặn', WorkLocationPolicy::validate('REMOTE', '2026-11-30', '2026-12-02', 'Làm việc từ xa theo kế hoạch', $todayW)[0] !== null, true);
check('phiếu bắt đầu trước hôm nay bị chặn', WorkLocationPolicy::validate('BUSINESS_TRIP', '2026-11-20', '2026-11-21', 'Đi công tác khách hàng', $todayW)[0] !== null, true);
check('công tác 10 ngày làm việc hợp lệ', WorkLocationPolicy::validate('BUSINESS_TRIP', '2026-12-07', '2026-12-18', 'Đi công tác khách hàng', $todayW)[0], null);
check('công tác mục đích quá ngắn bị chặn', WorkLocationPolicy::validate('BUSINESS_TRIP', '2026-12-07', '2026-12-08', 'ngắn', $todayW)[0] !== null, true);
check('loại phiếu sai bị chặn', WorkLocationPolicy::validate('HOME', '2026-12-07', '2026-12-08', 'Làm việc từ xa theo kế hoạch', $todayW)[0] !== null, true);
check('đã dùng 3 ngày → còn 1 ngày từ xa', WorkLocationPolicy::remoteDaysLeft(3), 1);
check('đã dùng đủ 4 ngày → còn 0', WorkLocationPolicy::remoteDaysLeft(4), 0);

echo "\nChốt chặn thực nhận không âm; thu hồi tối đa 30% thực nhận\n";
$rec = ['base_salary' => 10_000_000, 'allowance' => 0, 'insurance_salary' => 10_000_000, 'standard_days' => 22, 'actual_days' => 22, 'tax_year' => 2026];
$r1 = PayrollEngine::calculateDetailed($rec + ['recovery' => 1_500_000]);
check('thu hồi 1,5tr (trong giới hạn 30%) được trừ đủ', $r1['breakdown']['extras']['recovery_applied'], 1_500_000.0);
check('thực nhận = 8,95tr − 1,5tr = 7,45tr', near($r1['net_salary'], 7_450_000.0), true);
$r2 = PayrollEngine::calculateDetailed($rec + ['recovery' => 5_000_000]);
check('thu hồi 5tr chỉ trừ tối đa 30% thực nhận (2.685.000đ)', near($r2['breakdown']['extras']['recovery_applied'], 2_685_000.0), true);
check('phần còn lại 2.315.000đ chuyển sang kỳ sau (không mất)', near($r2['breakdown']['extras']['recovery_remaining'], 2_315_000.0), true);
check('thực nhận sau thu hồi = 6.265.000đ', near($r2['net_salary'], 6_265_000.0), true);
$r3 = PayrollEngine::calculateDetailed(['base_salary' => 15_000_000, 'allowance' => 1_500_000, 'insurance_salary' => 15_000_000, 'standard_days' => 22, 'actual_days' => 0, 'tax_year' => 2026, 'recovery' => 1_500_000]);
check('không đi làm thì không có phụ cấp (0 đồng), thu hồi không có gì để trừ → thực nhận = 0', near($r3['net_salary'], 0.0), true);
check('không đi làm → phụ cấp không được cộng vào gross', near($r3['gross_salary'], 0.0), true);
$r4 = PayrollEngine::calculateDetailed(['base_salary' => 10_000_000, 'allowance' => 0, 'insurance_salary' => 10_000_000, 'standard_days' => 22, 'actual_days' => 0, 'tax_year' => 2026, 'recovery' => 1_500_000]);
check('không có thực nhận → không trừ được, thực nhận không âm (= 0)', $r4['net_salary'], 0.0);
$r5 = PayrollEngine::calculateDetailed($rec + ['advance' => 20_000_000]);
check('tạm ứng vượt thực nhận → thực nhận = 0, không âm', $r5['net_salary'], 0.0);
check('tạm ứng vượt phần còn lại được ghi nhận chưa trừ', near($r5['breakdown']['extras']['deduction_unapplied'], 11_050_000.0), true);

echo "\nTrần ngày ốm đau theo số năm đóng BHXH\n";
check('chưa rõ số năm đóng → 30 ngày', SickLeavePolicy::maxDays(null), 30);
check('đóng 10 năm → 30 ngày', SickLeavePolicy::maxDays(10), 30);
check('đóng 15 năm → 40 ngày', SickLeavePolicy::maxDays(15), 40);
check('đóng 30 năm → 60 ngày', SickLeavePolicy::maxDays(30), 60);
check('trong năm đã dùng 28/30, tháng này xin 5 → còn 2 ngày được hưởng', SickLeavePolicy::allowedThisMonth(30, 28, 5), 2.0);
check('đã hết trần → 0 ngày', SickLeavePolicy::allowedThisMonth(30, 35, 3), 0.0);

echo "\nGia hạn hợp đồng (Điều 20 BLLĐ 2019)\n";
check('hợp đồng xác định thời hạn thứ 2 vẫn là xác định thời hạn', ContractRenewalPolicy::renewalType(1), 'FIXED_TERM');
check('đã ký 2 hợp đồng xác định thời hạn → gia hạn thành không xác định thời hạn', ContractRenewalPolicy::renewalType(2), 'INDEFINITE');
check('ngày bắt đầu mới = ngay sau ngày hết hạn', ContractRenewalPolicy::newStart('2026-11-30', '2026-12-02'), '2026-12-02');
check('hết hạn đã lâu → bắt đầu từ hôm nay', ContractRenewalPolicy::newStart('2026-01-31', '2026-12-02'), '2026-12-02');
check('gia hạn 12 tháng hợp lệ', ContractRenewalPolicy::validateFixedEnd('2026-12-02', '2027-12-01'), null);
check('gia hạn quá 36 tháng bị từ chối', ContractRenewalPolicy::validateFixedEnd('2026-12-02', '2030-01-01') !== null, true);
check('ngày kết thúc trước ngày bắt đầu bị từ chối', ContractRenewalPolicy::validateFixedEnd('2026-12-02', '2026-06-01') !== null, true);

echo "\nOvertimePolicy (không bỏ phút, chỉ làm tròn lên)\n";
check('ra đúng giờ kết thúc ca → 0 giờ OT', OvertimePolicy::hoursFromCheckout('17:30', '17:30'), 0.0);
check('ra trước giờ kết thúc ca → 0 giờ OT (không âm)', OvertimePolicy::hoursFromCheckout('17:30', '17:29'), 0.0);
check('1 phút sau ca → làm tròn lên 0,02 giờ (không bỏ qua)', OvertimePolicy::hoursFromCheckout('17:30', '17:31'), 0.02);
check('16 phút sau ca → 0,27 giờ (không còn 0)', OvertimePolicy::hoursFromCheckout('17:30', '17:46'), 0.27);
check('90 phút sau ca → 1,5 giờ', OvertimePolicy::hoursFromCheckout('17:30', '19:00'), 1.5);
check('150 phút sau ca → 2,5 giờ', OvertimePolicy::hoursFromCheckout('17:30', '20:00'), 2.5);
check('thứ Hai là ngày làm việc', OvertimePolicy::isWeekday('2026-11-02'), true);
check('thứ Bảy không phải ngày làm việc theo ca', OvertimePolicy::isWeekday('2026-11-07'), false);

echo "\nOT theo phiếu làm thêm đã duyệt (phần giao nhau với giờ thực tế)\n";
check('phiếu 17:30–19:00, ra 19:00 → 90 phút', OvertimePolicy::overlapMinutes('17:30', '19:00', '17:30', '19:00'), 90);
check('phiếu 17:30–19:00, ra 18:15 → 45 phút (chỉ tính phần thực tế)', OvertimePolicy::overlapMinutes('17:30', '19:00', '17:30', '18:15'), 45);
check('phiếu 18:00–19:00, ra 17:45 (không ở lại) → 0 phút', OvertimePolicy::overlapMinutes('18:00', '19:00', '17:30', '17:45'), 0);
check('không có phiếu → 0 phút, không tự suy ra OT', OvertimePolicy::overlapMinutes('00:00', '00:00', '17:30', '20:00'), 0);
check('90 phút → 1,5 giờ', OvertimePolicy::hoursFromMinutes(90), 1.5);
check('16 phút → 0,27 giờ (làm tròn lên)', OvertimePolicy::hoursFromMinutes(16), 0.27);
check('khung giờ hợp lệ 17:30–19:00', OvertimePolicy::validateWindow('17:30', '19:00'), null);
check('giờ kết thúc trước giờ bắt đầu → lỗi', OvertimePolicy::validateWindow('19:00', '17:30') !== null, true);
check('phiếu quá 4 giờ bị từ chối (không quá 50% giờ làm bình thường)', OvertimePolicy::validateWindow('17:30', '22:00') !== null, true);
check('phiếu đúng 4 giờ được chấp nhận', OvertimePolicy::validateWindow('17:30', '21:30'), null);
check('hạn tạo phiếu: ngày làm 25/11 → hạn 02/12', OvertimePolicy::requestDeadline('2026-11-25'), '2026-12-02');
check('hôm nay trong hạn → được tạo phiếu', OvertimePolicy::withinRequestDeadline('2026-11-25', '2026-12-02'), true);
check('quá hạn 1 ngày → không được tạo phiếu thường', OvertimePolicy::withinRequestDeadline('2026-11-25', '2026-12-03'), false);
check('giới hạn tháng 40 giờ = 2400 phút', OvertimePolicy::MONTHLY_LIMIT_MINUTES, 2400);

echo "\nPhiếu OT: chỉ tạo sau khi khung giờ đã qua, và giờ ra khớp khung (sai số 10 phút)\n";
check('phiếu kết thúc 19:00 lúc 18:59:59 → chưa được tạo', OvertimePolicy::windowHasEnded('2026-12-03 19:00:00', '2026-12-03 18:59:59'), false);
check('phiếu kết thúc 19:00 lúc 19:00:00 → được tạo (đã qua)', OvertimePolicy::windowHasEnded('2026-12-03 19:00:00', '2026-12-03 19:00:00'), true);
check('đang làm lúc 10:00, phiếu 17:30–19:00 → chưa được tạo', OvertimePolicy::windowHasEnded('2026-12-03 19:00:00', '2026-12-03 10:00:00'), false);
check('ra 18:50 với phiếu kết thúc 19:00 (sớm đúng 10 phút) → hợp lệ', OvertimePolicy::checkoutMatchesWindow('18:50:00', '19:00:00'), true);
check('ra 18:49:59 với phiếu kết thúc 19:00 (sớm hơn 10 phút 1 giây) → không hợp lệ', OvertimePolicy::checkoutMatchesWindow('18:49:59', '19:00:00'), false);
check('ra 17:35 với phiếu 17:30–19:00 → không hợp lệ', OvertimePolicy::checkoutMatchesWindow('17:35:00', '19:00:00'), false);
check('ra 19:10 với phiếu kết thúc 19:00 (muộn) → hợp lệ', OvertimePolicy::checkoutMatchesWindow('19:10:00', '19:00:00'), true);
check('ra 19:10 với phiếu kết thúc 19:30 → không hợp lệ', OvertimePolicy::checkoutMatchesWindow('19:10:00', '19:30:00'), false);

echo "\nPoly AI: phân loại câu hỏi cá nhân (từ khoá, không cần CSDL hay AI)\n";
check('đi muộn mấy lần → late', PersonalAnswers::classify('tôi đi muộn mấy lần tháng này'), 'late');
check('hôm nay đã chấm công chưa → today', PersonalAnswers::classify('hôm nay tôi đã chấm công chưa'), 'today');
check('báo cáo tuần tôi nộp chưa → report', PersonalAnswers::classify('báo cáo tuần này tôi nộp chưa'), 'report');
check('bảo hiểm bị trừ bao nhiêu → insurance', PersonalAnswers::classify('bảo hiểm của tôi bị trừ bao nhiêu'), 'insurance');
check('hôm nay bao nhiêu người đi muộn → hr (tổng hợp)', PersonalAnswers::classify('hôm nay có bao nhiêu người đi muộn'), 'hr');
check('lương trong hợp đồng của tôi → contract', PersonalAnswers::classify('lương trong hợp đồng của tôi là bao nhiêu'), 'contract');
check('ngày nghỉ lễ tháng này → holidays', PersonalAnswers::classify('tháng này có ngày nghỉ lễ nào không'), 'holidays');
check('câu chính sách không gắn với dữ liệu của tôi → null', PersonalAnswers::classify('làm thêm giờ tối đa bao nhiêu giờ một tháng'), null);
check('"xin nghỉ phép" nhận là yêu cầu tạo đơn', ChatActions::isLeaveRequest('xin nghỉ phép thứ hai tuần sau'), true);
check('câu hỏi về quy định nghỉ phép không phải yêu cầu tạo đơn', ChatActions::isLeaveRequest('nghỉ phép được bao nhiêu ngày một năm'), false);

echo "\nTài liệu chính sách: bộ câu hỏi chuẩn tìm đúng mục (từ khoá, không cần AI)\n";
$policyCorpus = PolicyIndex::corpus();
// Câu hỏi chuẩn: mục đúng phải nằm trong các mục được chọn (tối đa 4). Thêm câu mới khi có lỗi thật từ phản hồi 👎.
$golden = [
    ['làm thêm giờ tối đa bao nhiêu giờ một tháng', 'Làm thêm giờ'],
    ['ngày lễ được trả bao nhiêu phần trăm lương', 'ngày lễ'],
    ['làm từ xa tối đa mấy ngày một tháng', 'từ xa'],
    ['thuế thu nhập cá nhân tính như thế nào', 'Thuế thu nhập'],
    ['thử việc tối đa bao nhiêu ngày', 'Thử việc'],
    ['hợp đồng xác định thời hạn là gì', 'xác định thời hạn'],
    ['chấm công khuôn mặt cần điều kiện gì', 'khuôn mặt'],
    ['báo cáo công việc tuần bắt buộc khi nào', 'Báo cáo công việc'],
    ['nghỉ phép năm được bao nhiêu ngày', 'Nghỉ phép năm'],
    ['mật khẩu tạm có phải đổi không', 'Mật khẩu tạm'],
    ['phụ cấp ăn trưa là khoản gì', 'Phụ cấp'],
    ['quá hạn tạo phiếu làm thêm thì làm sao', 'Hạn tạo phiếu'],
    ['đi muộn sau mấy giờ', 'Chấm vào'],
    ['OTP chấm công từ xa hết hạn lúc nào', 'FR-20'],
    ['nghỉ ốm được hưởng bao nhiêu phần trăm lương', 'ốm đau'],
    ['tăng ca tối đa bao nhiêu giờ một tháng', 'Làm thêm giờ'],
    ['bhxh đóng bao nhiêu phần trăm', 'Bảo hiểm'],
    ['giảm trừ gia cảnh cho bản thân là bao nhiêu', 'Thuế thu nhập'],
];
// Đã biết là chưa đạt với tìm từ khoá: ghi cảnh báo, không tính là lỗi. Sửa tài liệu hoặc bộ lọc rồi chuyển lên danh sách trên.
$knownGaps = [];
foreach ($golden as [$question, $expect]) {
    $titles = array_map(fn (array $s) => $s['title'], PolicyKnowledge::rank($policyCorpus, $question));
    $hit = count(array_filter($titles, fn (string $t) => mb_stripos($t, $expect) !== false)) > 0;
    check("tìm mục chứa \"{$expect}\": {$question}", $hit, true);
}
foreach ($knownGaps as [$question, $expect]) {
    $titles = array_map(fn (array $s) => $s['title'], PolicyKnowledge::rank($policyCorpus, $question));
    $hit = count(array_filter($titles, fn (string $t) => mb_stripos($t, $expect) !== false)) > 0;
    echo "  \033[33m!\033[0m lỗ hổng đã biết" . ($hit ? ' (hiện đã đạt)' : '') . ": {$question}\n";
}

echo "\nChỉ mục chính sách: trạng thái không gọi API\n";
$status = PolicyIndex::status($policyCorpus);
check('trạng thái có đủ khoá has_cache và fresh', array_keys($status), ['has_cache', 'fresh']);
check('tài liệu khác với chỉ mục đã lưu → fresh = false', PolicyIndex::status([['title' => 'Mục thử', 'body' => 'nội dung khác']])['fresh'], false);

echo "\nOCR CCCD: tách trường từ dòng văn bản (không gọi Tesseract)\n";
$cccd = CccdOcrService::parse([
    ['text' => 'CỘNG HÒA XÃ HỘI CHỦ NGHĨA VIỆT NAM', 'conf' => 95.0],
    ['text' => 'Số / No. 079095012345', 'conf' => 90.0],
    ['text' => 'Họ và tên / Full name: Nguyễn Văn An', 'conf' => 88.0],
    ['text' => 'Ngày sinh / Date of birth: 15/04/1990', 'conf' => 91.0],
    ['text' => 'Giới tính / Sex: Nam', 'conf' => 93.0],
    ['text' => 'Nơi thường trú / Place of residence: 12 Lê Lợi, Quận 1,', 'conf' => 80.0],
    ['text' => 'TP. Hồ Chí Minh', 'conf' => 85.0],
    ['text' => 'Có giá trị đến: 15/04/2030', 'conf' => 90.0],
]);
check('số CCCD lấy đủ 12 chữ số', $cccd['fields']['id_number'], '079095012345');
check('họ tên viết hoa, bỏ nhãn song ngữ', $cccd['fields']['full_name'], 'NGUYỄN VĂN AN');
check('ngày sinh không lấy nhầm ngày hết hạn', $cccd['fields']['date_of_birth'], '15/04/1990');
check('giới tính', $cccd['fields']['gender'], 'Nam');
check('địa chỉ gộp 2 dòng, dừng trước "Có giá trị"', $cccd['fields']['address'], '12 Lê Lợi, Quận 1, TP. Hồ Chí Minh');
check('đủ trường với độ tin cậy cao → không cần HR kiểm tra', $cccd['needs_review'], false);

$partial = CccdOcrService::parse([['text' => 'Họ và tên / Full name:', 'conf' => 40.0], ['text' => 'TRẦN THỊ BÌNH', 'conf' => 45.0]]);
check('trường độ tin cậy thấp và thiếu số CCCD → cần HR kiểm tra', $partial['needs_review'], true);
check('thiếu số CCCD thì trả về null', $partial['fields']['id_number'], null);

// Dòng OCR thật từ ảnh CCCD chụp bằng điện thoại: có dòng rác từ hoa văn nền chen giữa nhãn và họ tên,
// chữ số bị nhầm thành chữ (O, @).
$photo = CccdOcrService::parse([
    ['text' => 'Em sex. 001202010473', 'conf' => 61.0],
    ['text' => '. Ầ Họ và tên / Full name', 'conf' => 80.0],
    ['text' => '779G _=m ` z', 'conf' => 26.0],
    ['text' => 'F~ "<4 TRẤN VĂN ÁN :', 'conf' => 51.0],
    ['text' => '! : Ngày sinh / Date of birth 2O/O6/2002', 'conf' => 73.0],
]);
check('ảnh chụp: bỏ qua dòng rác, lấy cụm in hoa làm họ tên', $photo['fields']['full_name'], 'TRẤN VĂN ÁN');
check('ảnh chụp: ngày sinh sửa O → 0', $photo['fields']['date_of_birth'], '20/06/2002');
check('ảnh chụp: số CCCD đọc được', $photo['fields']['id_number'], '001202010473');
check('sửa chữ số bị nhầm (O, @, l) trong cụm số', CccdOcrService::fixDigits('ID 00l2O2O1O473 ngày 20/O@/2002'), 'ID 001202010473 ngày 20/00/2002');
check('không đụng tới chữ thường trong câu', CccdOcrService::fixDigits('Họ và tên Lê Lợi'), 'Họ và tên Lê Lợi');

echo "\nOCR CCCD: khôi phục dấu họ tên\n";
check('sửa dấu theo từ điển: TRẤN VĂN ÁN → TRẦN VĂN AN', VietnameseName::restore('TRẤN VĂN ÁN')['name'], 'TRẦN VĂN AN');
check('tách cụm dính liền: TRÀNVĂNAN → TRẦN VĂN AN', VietnameseName::restore('TRÀNVĂNAN')['name'], 'TRẦN VĂN AN');
check('âm tiết đã đúng thì giữ (VÂN không đổi thành VĂN)', VietnameseName::restore('LÊ THỊ VÂN')['name'], 'LÊ THỊ VÂN');
check('có MRZ: chữ cái theo MRZ dù OCR hỏng', VietnameseName::restore('G M Z', 'TRAN VAN AN')['name'], 'TRẦN VĂN AN');
check('có MRZ và mọi âm tiết trong từ điển → verified', VietnameseName::restore('Ÿ TRÀNVĂNAN', 'TRAN VAN AN')['verified'], true);
check('không có MRZ → chưa verified', VietnameseName::restore('TRẦN VĂN AN')['verified'], false);
check('âm tiết hợp lệ', VietnameseName::isSyllable('Nghĩa'), true);
check('chữ rác không phải âm tiết', [VietnameseName::isSyllable('oFexuy'), VietnameseName::isSyllable('Oátg')], [false, false]);

echo "\nOCR CCCD: địa chỉ\n";
check('lọc chữ rác khỏi địa chỉ', CccdOcrService::cleanAddress('Thôn Đông Tây é Oátg oFexuy Vân Nội, Đông Anh, Hà Nội . |'), ['Thôn Đông Tây é Vân Nội, Đông Anh, Hà Nội', 2]);
check('giữ số nhà và chữ viết tắt', CccdOcrService::cleanAddress('Số 18/3 ngõ 45, P. Khương Trung, TP. Hà Nội'), ['Số 18/3 ngõ 45, P. Khương Trung, TP. Hà Nội', 0]);
$addr = CccdOcrService::parse([['text' => 'Nơi thường trú / Place of residence: Thôn Đông Tây oFexuy', 'conf' => 90.0]]);
check('địa chỉ có chữ rác → độ tin cậy dưới ngưỡng', $addr['confidence']['address'] < CccdOcrService::REVIEW_CONFIDENCE, true);

echo "\nOCR CCCD: mặt sau và MRZ\n";
check('chữ số kiểm MRZ (ví dụ ICAO 9303: 520727 → 3)', CccdOcrService::mrzCheck('520727'), 3);
$mrz = CccdOcrService::parseMrz([
    ['text' => 'IDVNM2020104731001202010473<<0', 'conf' => 90.0],
    ['text' => 'Q206204M2706203VNM<<<<<<<<<<<4', 'conf' => 90.0],
    ['text' => 'TRAN<<VANKANK<<<<<<KKKKKKKKKKKK', 'conf' => 90.0],
]);
check('MRZ: số CCCD 12 số, chữ số kiểm hợp lệ', [$mrz['id_number'], $mrz['valid']['id_number']], ['001202010473', true]);
check('MRZ: ngày sinh (sửa Q → 0) và giới tính', [$mrz['date_of_birth'], $mrz['gender'], $mrz['valid']['date_of_birth']], ['20/06/2002', 'Nam', true]);
check('MRZ: họ tên, sửa "<" bị đọc thành K', $mrz['name'], 'TRAN VAN AN');
check('MRZ: giữ K thật (KHANH)', CccdOcrService::parseMrz([['text' => 'LE<<THIKKHANH<<<<<<<<<<<<<<<<<', 'conf' => 90.0]])['name'], 'LE THI KHANH');
$bad = CccdOcrService::parseMrz([['text' => 'IDVNM2020104739001202010473<<0', 'conf' => 90.0]]);
check('MRZ: sai chữ số kiểm → không hợp lệ', $bad['valid']['id_number'], false);

$backLines = [
    ['text' => 'Đặc điểm nhân dạng / Personal identification:', 'conf' => 90.0],
    ['text' => 'Ngày, tháng, năm / Date, month, year: 15/08/2021', 'conf' => 92.0],
    ['text' => 'CỤC TRƯỞNG CỤC CẢNH SÁT', 'conf' => 85.0],
    ['text' => 'QUẢN LÝ HÀNH CHÍNH VỀ TRẬT TỰ XÃ HỘI', 'conf' => 80.0],
];
$backParsed = CccdOcrService::parseBack($backLines);
check('mặt sau: ngày cấp', $backParsed['fields']['issued_date'], '15/08/2021');
check('mặt sau: nơi cấp thẻ gắn chip 2021', $backParsed['fields']['issued_place'], CccdOcrService::PLACE_TTXH);
check('mặt sau mẫu 2024: bỏ qua ngày hết hạn, nơi cấp Bộ Công an', CccdOcrService::parseBack([
    ['text' => 'Nơi cư trú / Place of residence: Hà Nội', 'conf' => 90.0],
    ['text' => 'Ngày, tháng, năm hết hạn / Date of expiry: 20/06/2042', 'conf' => 90.0],
    ['text' => 'Ngày, tháng, năm cấp / Date of issue: 01/07/2024', 'conf' => 90.0],
])['fields'], ['issued_date' => '01/07/2024', 'issued_place' => CccdOcrService::PLACE_BCA]);
check('nơi cấp viết tắt nhận diện được', [CccdOcrService::issuedPlaceKey('Cục CS QLHC về TTXH'), CccdOcrService::issuedPlaceKey('Cục Cảnh sát ĐKQL cư trú và DLQG về dân cư')], [CccdOcrService::PLACE_TTXH, CccdOcrService::PLACE_DKQL]);

$both = CccdOcrService::combine($photo, $backParsed + ['mrz' => $mrz]);
check('hai mặt: họ tên đúng dấu, độ tin cậy cao nhờ MRZ', [$both['fields']['full_name'], $both['confidence']['full_name'] >= 85], ['TRẦN VĂN AN', true]);
check('hai mặt: MRZ xác nhận số CCCD và ngày sinh', [$both['confidence']['id_number'], $both['confidence']['date_of_birth']], [95.0, 95.0]);
check('hai mặt: có ngày cấp và nơi cấp', [$both['fields']['issued_date'], $both['fields']['issued_place']], ['15/08/2021', CccdOcrService::PLACE_TTXH]);
$onlyBack = CccdOcrService::combine(null, $backParsed + ['mrz' => $mrz]);
check('chỉ mặt sau: vẫn có họ tên đúng dấu từ MRZ + từ điển', $onlyBack['fields']['full_name'], 'TRẦN VĂN AN');
$frontOnly = CccdOcrService::combine($photo, null);
check('chỉ mặt trước: không có trường ngày/nơi cấp', array_key_exists('issued_date', $frontOnly['fields']), false);
$cmp = CccdOcrService::compare($both['fields'], ['national_id_issued_date' => '2021-08-15', 'national_id_issued_place' => 'Cục CS QLHC về TTXH']);
$byField = array_column($cmp['items'], 'status', 'field');
check('đối chiếu ngày cấp và nơi cấp viết tắt với hợp đồng', [$byField['issued_date'], $byField['issued_place']], ['match', 'match']);
check('chỉ mặt trước: không đối chiếu ngày/nơi cấp', isset(array_column(CccdOcrService::compare($frontOnly['fields'], [])['items'], 'status', 'field')['issued_date']), false);

$tsv = "level\tpage_num\tblock_num\tpar_num\tline_num\tword_num\tleft\ttop\twidth\theight\tconf\ttext\n"
    . "5\t1\t1\t1\t1\t1\t0\t0\t10\t10\t90.5\tNguyễn\n"
    . "5\t1\t1\t1\t1\t2\t0\t0\t10\t10\t80.5\tVăn\n"
    . "5\t1\t1\t1\t2\t1\t0\t0\t10\t10\t-1\t\n"
    . "4\t1\t1\t1\t1\t0\t0\t0\t10\t10\t-1\t\n";
$lines = CccdOcrService::linesFromTsv($tsv);
check('TSV: gom từ theo dòng, bỏ dòng rỗng và bản ghi không phải từ', count($lines), 1);
check('TSV: độ tin cậy trung bình của dòng', $lines[0]['conf'], 85.5);

echo "\nOCR CCCD: đối chiếu với hợp đồng\n";
$raw = ['full_name' => 'Nguyễn Văn An', 'national_id' => '079095012345', 'date_of_birth' => '1990-04-15', 'gender' => 'Nam', 'address' => '12 Lê Lợi, Quận 1, TP Hồ Chí Minh'];
$same = CccdOcrService::compare($cccd['fields'], $raw);
check('khớp hết → all_match', $same['all_match'], true);
check('bỏ dấu khi so tên: NGUYEN VAN AN khớp Nguyễn Văn An', CccdOcrService::normText('NGUYEN VAN AN') === CccdOcrService::normText('Nguyễn Văn An'), true);
check('ngày dd/mm/yyyy khớp yyyy-mm-dd', CccdOcrService::normDate('15/04/1990') === CccdOcrService::normDate('1990-04-15'), true);
$wrongId = CccdOcrService::compare($cccd['fields'], array_merge($raw, ['national_id' => '079095012346']));
check('số CCCD lệch 1 chữ số → mismatch', $wrongId['items'][1]['status'], 'mismatch');
check('một trường lệch → không all_match', $wrongId['all_match'], false);
$noRead = CccdOcrService::compare(['full_name' => null, 'id_number' => '079095012345'], $raw);
check('trường không đọc được → not_read', $noRead['items'][0]['status'], 'not_read');
$missing = CccdOcrService::compare($cccd['fields'], ['full_name' => 'Nguyễn Văn An']);
check('hợp đồng thiếu trường → not_in_contract', $missing['items'][1]['status'], 'not_in_contract');

echo "\nĐơn nghỉ quá hạn: tự từ chối\n";
check('đơn kết thúc hôm qua là quá hạn', LeavePolicy::isOverdue('2026-12-08', '2026-12-09'), true);
check('đơn kết thúc hôm nay chưa quá hạn', LeavePolicy::isOverdue('2026-12-09', '2026-12-09'), false);
check('đơn chưa bắt đầu chưa quá hạn', LeavePolicy::isOverdue('2026-12-20', '2026-12-09'), false);
check('lý do tự từ chối có ngày kết thúc dd/mm/yyyy', str_contains(LeavePolicy::autoRejectNote('2026-12-08'), 'kết thúc ngày 08/12/2026'), true);
check('lý do tự từ chối ≥ 3 ký tự và ≤ 500', mb_strlen(LeavePolicy::autoRejectNote('2026-12-08')) <= 500, true);

$total = $passed + count($failed);
echo "\n" . ($failed ? "\033[31m✗ {$passed}/{$total} đạt\033[0m\n" : "\033[32m✓ {$passed}/{$total} đạt\033[0m\n");
exit($failed ? 1 : 0);
