<?php

require_once __DIR__ . '/PayrollConfig.php';
require_once __DIR__ . '/ContractAllowance.php';
require_once __DIR__ . '/LeavePolicy.php';
require_once __DIR__ . '/SickLeavePolicy.php';
require_once __DIR__ . '/OvertimePolicy.php';
require_once __DIR__ . '/AttendancePunchPolicy.php';
require_once __DIR__ . '/WorkLocationPolicy.php';
require_once __DIR__ . '/WeeklyReportPolicy.php';

/**
 * Quy tắc CÔNG KHAI của hệ thống, sinh trực tiếp từ hằng số trong code để luôn khớp với cách tính thật.
 * Không chứa dữ liệu của bất kỳ nhân viên nào. Dùng làm nguồn cho trợ lý Poly AI cùng với SRS.md và README.md.
 */
final class PolicyFacts
{
    /** @return array<int, array{title: string, body: string}> */
    public static function sections(): array
    {
        $y = 2026;
        $rules = PayrollConfig::taxRules($y);
        $brackets = [];
        foreach ($rules['brackets'] as [$from, $to, $rate]) {
            $brackets[] = sprintf('- Từ %s đến %s: %d%%', self::money($from), $to === null ? 'trở lên' : self::money($to), (int) round($rate * 100));
        }

        $sections = [
            ['title' => 'Quy tắc hệ thống › Bảo hiểm', 'body' => sprintf(
                "Mức lương đóng bảo hiểm tối đa là %s (gấp %d lần lương cơ sở %s).\n"
                . "Người lao động đóng: BHXH %s%%, BHYT %s%%, BHTN %s%%.\n"
                . "Người sử dụng lao động đóng: BHXH %s%%, BHYT %s%%, BHTN %s%%.\n"
                . 'Mức lương tối thiểu vùng: vùng I %s, vùng II %s, vùng III %s, vùng IV %s.',
                self::money(PayrollConfig::socialInsuranceCap()), PayrollConfig::INSURANCE_CAP_MULTIPLIER, self::money(PayrollConfig::REFERENCE_SALARY),
                self::pct(PayrollConfig::EMPLOYEE_RATES['bhxh']), self::pct(PayrollConfig::EMPLOYEE_RATES['bhyt']), self::pct(PayrollConfig::EMPLOYEE_RATES['bhtn']),
                self::pct(PayrollConfig::EMPLOYER_RATES['bhxh']), self::pct(PayrollConfig::EMPLOYER_RATES['bhyt']), self::pct(PayrollConfig::EMPLOYER_RATES['bhtn']),
                self::money(PayrollConfig::REGIONAL_MINIMUM_WAGE['I']), self::money(PayrollConfig::REGIONAL_MINIMUM_WAGE['II']),
                self::money(PayrollConfig::REGIONAL_MINIMUM_WAGE['III']), self::money(PayrollConfig::REGIONAL_MINIMUM_WAGE['IV'])
            )],
            ['title' => 'Quy tắc hệ thống › Thuế thu nhập cá nhân', 'body' => sprintf(
                "Áp dụng cho kỳ tính thuế từ năm %d (Luật Thuế TNCN số 109/2025/QH15).\n"
                . "Giảm trừ bản thân: %s/tháng. Giảm trừ mỗi người phụ thuộc: %s/tháng.\n"
                . "Biểu thuế lũy tiến từng phần:\n%s",
                $y, self::money($rules['personal_deduction']), self::money($rules['dependent_deduction']), implode("\n", $brackets)
            )],
            ['title' => 'Quy tắc hệ thống › Làm thêm giờ', 'body' => sprintf(
                "Hệ số lương làm thêm: ngày thường %d%%, nghỉ tuần %d%%, ngày lễ %d%% lương giờ.\n"
                . "Giờ làm thêm tối đa %d giờ mỗi tháng và %d giờ mỗi năm.\n"
                . "Mỗi phiếu làm thêm tối đa %d phút. Phải tạo phiếu trong vòng %d ngày kể từ ngày làm thêm; quá hạn cần HR tạo phiếu ngoại lệ.\n"
                . 'Chỉ giờ làm thêm trên phiếu đã được HR duyệt mới được tính lương.',
                (int) round(PayrollConfig::OT_MULTIPLIERS['weekday'] * 100), (int) round(PayrollConfig::OT_MULTIPLIERS['weekend'] * 100), (int) round(PayrollConfig::OT_MULTIPLIERS['holiday'] * 100),
                PayrollConfig::MAX_OT_HOURS_PER_MONTH, PayrollConfig::MAX_OT_HOURS_PER_YEAR,
                OvertimePolicy::MAX_REQUEST_MINUTES, OvertimePolicy::REQUEST_DEADLINE_DAYS
            )],
            ['title' => 'Quy tắc hệ thống › Nghỉ phép năm', 'body' => sprintf(
                "Quỹ phép năm cơ bản %d ngày. Năm đầu làm việc tính theo tỉ lệ số tháng còn lại, tính cả tháng vào làm.\n"
                . "Cứ đủ %d năm thâm niên được cộng thêm 1 ngày phép.\n"
                . "Một đơn nghỉ phép tối đa %d ngày làm việc. Phép năm không được dưới %d ngày theo hợp đồng.\n"
                . 'Đơn còn chờ duyệt mà ngày kết thúc đã qua sẽ được hệ thống tự từ chối, kèm lý do và thông báo cho nhân viên. Muốn nghỉ thì tạo đơn mới.',
                LeavePolicy::BASE_ANNUAL_DAYS, LeavePolicy::SENIORITY_STEP_YEARS, LeavePolicy::MAX_WORKDAYS, PayrollConfig::MIN_ANNUAL_LEAVE_DAYS
            )],
            ['title' => 'Quy tắc hệ thống › Nghỉ việc riêng có lương', 'body' => self::personalEvents()],
            ['title' => 'Quy tắc hệ thống › Phụ cấp và trợ cấp của công ty', 'body' => self::allowances()],
            ['title' => 'Quy tắc hệ thống › Ốm đau và trợ cấp', 'body' => sprintf(
                "Trợ cấp ốm đau bằng %d%% lương đóng bảo hiểm theo ngày công.\n"
                . 'Số ngày ốm được hưởng trong năm phụ thuộc số năm đóng BHXH: dưới 15 năm 30 ngày, từ 15 đến dưới 30 năm 40 ngày, từ 30 năm trở lên 60 ngày.',
                (int) round(PayrollConfig::SICK_BENEFIT_RATE * 100)
            )],
            ['title' => 'Quy tắc hệ thống › Bảo hiểm khi nghỉ không lương', 'body' => sprintf(
                "Người không được hưởng lương từ %d ngày làm việc trở lên trong tháng thì không đóng BHXH, BHYT, BHTN tháng đó, cả phần người lao động và người sử dụng lao động (Luật BHXH 2024, khoản 5 Điều 33).\n"
                . 'Ngày ốm được BHXH trợ cấp không tính là ngày không lương. Kỳ đang mở chỉ đếm các ngày đã qua.',
                PayrollConfig::BHXH_UNPAID_DAYS_THRESHOLD
            )],
            ['title' => 'Quy tắc hệ thống › Thử việc', 'body' => sprintf(
                "Thời gian thử việc tối đa: quản lý doanh nghiệp %d ngày; trình độ cao đẳng trở lên %d ngày; trung cấp và kỹ thuật viên %d ngày; công việc khác %d ngày làm việc.\n"
                . 'Lương thử việc không thấp hơn %d%% lương chính thức.',
                PayrollConfig::MAX_PROBATION_DAYS['MANAGER'], PayrollConfig::MAX_PROBATION_DAYS['HIGH_SKILL'],
                PayrollConfig::MAX_PROBATION_DAYS['MID_SKILL'], PayrollConfig::MAX_PROBATION_DAYS['OTHER'],
                (int) round(PayrollConfig::MIN_PROBATION_SALARY_RATE * 100)
            )],
            ['title' => 'Quy tắc hệ thống › Chấm công khuôn mặt và giờ làm việc', 'body' => sprintf(
                "Ca hành chính từ %s đến %s. Chấm vào đến hết %s; sau %s không được tính công trong ngày.\n"
                . "Giờ làm tính trong ca, trừ 1 giờ nghỉ trưa cố định, tối đa 8 giờ mỗi ngày.\n"
                . 'Đi muộn (chấm vào sau 08:30 nhưng trước 09:30) vẫn được tính 1 công và không bị trừ lương.',
                AttendancePunchPolicy::SHIFT_START, AttendancePunchPolicy::SHIFT_END,
                AttendancePunchPolicy::CHECKIN_DEADLINE, AttendancePunchPolicy::CHECKIN_DEADLINE
            )],
            ['title' => 'Quy tắc hệ thống › Trạng thái ngày công', 'body' => "PRESENT: đi làm tại văn phòng.\n"
                . "LATE: đi làm tại văn phòng nhưng vào sau 08:30; vẫn tính công.\n"
                . "REMOTE: làm việc từ xa theo phiếu đã được HR duyệt; được tính công.\n"
                . "BUSINESS_TRIP: công tác theo phiếu đã được HR duyệt; tính đủ ngày công.\n"
                . "LEAVE: nghỉ phép theo đơn đã được HR duyệt. Đây không phải trạng thái làm việc từ xa.\n"
                . 'ABSENT: nghỉ không phép hoặc chấm công quá hạn; không tính công.'],
            ['title' => 'Quy tắc hệ thống › Làm từ xa và công tác', 'body' => sprintf(
                "Làm từ xa tối đa %d ngày mỗi tháng, phiếu nằm trong một tháng.\n"
                . 'Công tác tối đa %d ngày làm việc mỗi phiếu. Phiếu do HR duyệt; người tạo phiếu không tự duyệt.',
                WorkLocationPolicy::REMOTE_MONTHLY_DAYS, WorkLocationPolicy::MAX_TRIP_WORKDAYS
            )],
            ['title' => 'Quy tắc hệ thống › Báo cáo công việc hằng tuần', 'body' => sprintf(
                'Tuần có ngày làm từ xa đã duyệt phải nộp báo cáo công việc, từ %d đến %d ký tự.',
                WeeklyReportPolicy::MIN_LENGTH, WeeklyReportPolicy::MAX_LENGTH
            )],
            ['title' => 'Quy tắc hệ thống › Giới hạn khoản thu hồi', 'body' => sprintf(
                'Khi thu hồi tiền do sửa sai kỳ đã chi trả, mỗi tháng chỉ thu tối đa %d%% thực nhận; thực nhận không bao giờ âm.',
                (int) round(PayrollConfig::RECOVERY_MAX_RATE * 100)
            )],
        ];
        return array_merge($sections, self::screenGuide());
    }

    /** Các khoản phụ cấp và trợ cấp của công ty (số tiền cụ thể ghi trong hợp đồng từng nhân viên). */
    private static function allowances(): string
    {
        $lines = [];
        foreach (ContractAllowance::TYPES as $key => $label) {
            $lines[] = '- ' . $label;
        }
        return "Phụ cấp cố định ghi trong hợp đồng, gồm các khoản:\n" . implode("\n", $lines) . "\n"
            . 'Số tiền cụ thể của từng khoản do hợp đồng từng nhân viên quy định; HR xem và cập nhật trong hồ sơ hợp đồng.'
            . "\nTrợ cấp ốm đau BHXH do quỹ BHXH chi trả (xem mục ốm đau), không phải phụ cấp của công ty."
            . "\nHiện các khoản phụ cấp được tính là thu nhập chịu thuế TNCN; mức miễn thuế theo từng khoản đang chờ kế toán xác nhận.";
    }

    private static function personalEvents(): string
    {
        $lines = [];
        foreach (LeavePolicy::PERSONAL_PAID_EVENTS as $ev) {
            $lines[] = sprintf('- %s: tối đa %d ngày làm việc', $ev['label'], $ev['max_workdays']);
        }
        return "Nghỉ việc riêng hưởng lương theo sự kiện:\n" . implode("\n", $lines);
    }

    /** Hướng dẫn tìm từng chức năng trong menu (không có dữ liệu cá nhân). */
    private static function screenGuide(): array
    {
        return [
            ['title' => 'Hướng dẫn màn hình › Nhân viên', 'body' => "Cá nhân: Tổng quan, Hồ sơ, Phiếu lương (xem và tải phiếu đã chi), Đồng nghiệp (cùng phòng ban), Thông báo.\n"
                . "Chấm công & thời gian: Chấm công (xem ngày công theo ngày), Chấm công khuôn mặt (đăng ký khuôn mặt, chấm vào/ra tại văn phòng; làm từ xa thì chấm bằng mã OTP), Làm thêm giờ (tạo phiếu OT, xem trạng thái duyệt), Nghỉ phép (tạo đơn, xem quỹ phép), Từ xa & công tác (tạo phiếu và báo cáo tuần).\n"
                . 'Trợ lý Poly AI nằm ở nút tròn góc dưới phải.'],
            ['title' => 'Hướng dẫn màn hình › Nhân sự (HR)', 'body' => "Nhân sự: Tổng quan, Hợp đồng & hồ sơ (Hợp đồng: tạo, gia hạn, chấm dứt, phụ lục; Hồ sơ: tải hợp đồng .docx, đọc CCCD, duyệt hồ sơ để tạo tài khoản), Nhân viên, Phòng ban.\n"
                . "Chấm công và thời gian: Nghỉ phép (duyệt đơn), Làm thêm giờ (duyệt phiếu OT, phiếu ngoại lệ), Từ xa và công tác (duyệt phiếu, theo dõi báo cáo tuần thiếu), Mạng văn phòng (dải IP dùng để chấm khuôn mặt)."],
            ['title' => 'Hướng dẫn màn hình › Kế toán', 'body' => "Tổng quan; Chấm công và OT (lưới ngày công và OT theo phiếu đã duyệt, kiểm tra OT); Bảng lương (tính lương, khoá sổ, đánh dấu đã chi, xuất bảng chuyển khoản và phiếu lương)."],
        ];
    }

    private static function money(int|float $n): string
    {
        return number_format((float) $n, 0, ',', '.') . ' đồng';
    }

    private static function pct(float $rate): string
    {
        return rtrim(rtrim(number_format($rate * 100, 1, ',', ''), '0'), ',');
    }
}
