-- =====================================================================
-- Migration: ràng buộc NOT NULL và CHECK cho các trường bắt buộc
-- Cơ sở dữ liệu: qlns (MySQL 8.0.16 trở lên, để CHECK có hiệu lực)
-- Ghi chú: DDL trong MySQL không nằm trong transaction. Hãy sao lưu trước.
-- Cách chạy: (1) chạy phần KIỂM TRA; (2) xử lý mọi dòng lỗi; (3) chạy phần THỰC THI.
-- Đánh số lại tên tệp theo quy ước migration hiện có trước khi đưa vào dự án.
-- =====================================================================

-- ===== PHẦN 1: KIỂM TRA (chạy trước, không thay đổi dữ liệu) =====
-- Kiểm tra NULL ở các cột sẽ chuyển sang NOT NULL. Số dòng > 0 nghĩa là phải xử lý dữ liệu trước.
SELECT 'contracts.contract_number' AS kiem_tra, COUNT(*) AS so_dong_null FROM `contracts` WHERE `contract_number` IS NULL;
SELECT 'contracts.contract_type' AS kiem_tra, COUNT(*) AS so_dong_null FROM `contracts` WHERE `contract_type` IS NULL;
SELECT 'contracts.start_date' AS kiem_tra, COUNT(*) AS so_dong_null FROM `contracts` WHERE `start_date` IS NULL;
SELECT 'contracts.job_title' AS kiem_tra, COUNT(*) AS so_dong_null FROM `contracts` WHERE `job_title` IS NULL;
SELECT 'contracts.annual_leave_days' AS kiem_tra, COUNT(*) AS so_dong_null FROM `contracts` WHERE `annual_leave_days` IS NULL;
SELECT 'contracts.dependents_count' AS kiem_tra, COUNT(*) AS so_dong_null FROM `contracts` WHERE `dependents_count` IS NULL;
SELECT 'contracts.allowance' AS kiem_tra, COUNT(*) AS so_dong_null FROM `contracts` WHERE `allowance` IS NULL;
SELECT 'users.joined_at' AS kiem_tra, COUNT(*) AS so_dong_null FROM `users` WHERE `joined_at` IS NULL;
SELECT 'contracts.working_hours_per_day' AS kiem_tra, COUNT(*) AS so_dong_null FROM `contracts` WHERE `working_hours_per_day` IS NULL;
SELECT 'contracts.working_days_per_week' AS kiem_tra, COUNT(*) AS so_dong_null FROM `contracts` WHERE `working_days_per_week` IS NULL;
SELECT 'contracts.payment_method' AS kiem_tra, COUNT(*) AS so_dong_null FROM `contracts` WHERE `payment_method` IS NULL;
SELECT 'contracts.signed_date' AS kiem_tra, COUNT(*) AS so_dong_null FROM `contracts` WHERE `signed_date` IS NULL;
SELECT 'payroll_periods.status' AS kiem_tra, COUNT(*) AS so_dong_null FROM `payroll_periods` WHERE `status` IS NULL;
SELECT 'payroll_periods.standard_days' AS kiem_tra, COUNT(*) AS so_dong_null FROM `payroll_periods` WHERE `standard_days` IS NULL;
SELECT 'payroll_periods.created_at' AS kiem_tra, COUNT(*) AS so_dong_null FROM `payroll_periods` WHERE `created_at` IS NULL;
SELECT 'payroll_items.ot_hours' AS kiem_tra, COUNT(*) AS so_dong_null FROM `payroll_items` WHERE `ot_hours` IS NULL;
-- Số kỳ đã khóa/chi trả cần điền locked_at/locked_by (xem phần backfill ở PHẦN 2).
SELECT status, COUNT(*) AS so_ky FROM `payroll_periods` WHERE status IN ('LOCKED','PAID') GROUP BY status;
-- Kiểm tra vi phạm ràng buộc CHECK. Số dòng > 0 nghĩa là phải xử lý dữ liệu trước.
SELECT 'contracts: số giờ làm việc ngoài khoảng 0–24' AS kiem_tra, COUNT(*) AS so_dong_loi FROM `contracts` WHERE NOT (working_hours_per_day > 0 AND working_hours_per_day <= 24);
SELECT 'contracts: số ngày làm việc ngoài khoảng 0–7' AS kiem_tra, COUNT(*) AS so_dong_loi FROM `contracts` WHERE NOT (working_days_per_week > 0 AND working_days_per_week <= 7);
SELECT 'contracts: ngày trả lương ngoài khoảng 1–31' AS kiem_tra, COUNT(*) AS so_dong_loi FROM `contracts` WHERE NOT (pay_day BETWEEN 1 AND 31);
SELECT 'contracts: end_date theo loại hợp đồng' AS kiem_tra, COUNT(*) AS so_dong_loi FROM `contracts` WHERE NOT ((contract_type = 'INDEFINITE' AND end_date IS NULL) OR (contract_type = 'FIXED_TERM' AND end_date IS NOT NULL));
SELECT 'contracts: ngày kết thúc trước ngày bắt đầu' AS kiem_tra, COUNT(*) AS so_dong_loi FROM `contracts` WHERE NOT (end_date IS NULL OR end_date >= start_date);
SELECT 'payroll_periods: kỳ PAID thiếu paid_at/paid_by' AS kiem_tra, COUNT(*) AS so_dong_loi FROM `payroll_periods` WHERE NOT (status <> 'PAID' OR (paid_at IS NOT NULL AND paid_by IS NOT NULL));
SELECT 'attendance_records: ngày đi làm thiếu giờ vào' AS kiem_tra, COUNT(*) AS so_dong_loi FROM `attendance_records` WHERE NOT (status NOT IN ('PRESENT','LATE','REMOTE','BUSINESS_TRIP') OR check_in IS NOT NULL);
SELECT 'attendance_records: ngày nghỉ vẫn có giờ vào' AS kiem_tra, COUNT(*) AS so_dong_loi FROM `attendance_records` WHERE NOT (status NOT IN ('LEAVE','ABSENT') OR check_in IS NULL);
SELECT 'leave_requests: ngày kết thúc trước ngày bắt đầu' AS kiem_tra, COUNT(*) AS so_dong_loi FROM `leave_requests` WHERE NOT (end_date >= start_date);
SELECT 'leave_requests: đơn từ chối thiếu lý do' AS kiem_tra, COUNT(*) AS so_dong_loi FROM `leave_requests` WHERE NOT (status <> 'REJECTED' OR (review_note IS NOT NULL AND review_note <> ''));
SELECT 'leave_requests: đơn đã duyệt thiếu người/thời điểm duyệt' AS kiem_tra, COUNT(*) AS so_dong_loi FROM `leave_requests` WHERE NOT (status NOT IN ('APPROVED','REJECTED') OR (reviewer_id IS NOT NULL AND reviewed_at IS NOT NULL));
SELECT 'overtime_requests: khung giờ sai hoặc vượt 4 giờ' AS kiem_tra, COUNT(*) AS so_dong_loi FROM `overtime_requests` WHERE NOT (TIME_TO_SEC(end_time) - TIME_TO_SEC(start_time) BETWEEN 1 AND 14400);
SELECT 'overtime_requests: phiếu đã duyệt thiếu người/thời điểm duyệt' AS kiem_tra, COUNT(*) AS so_dong_loi FROM `overtime_requests` WHERE NOT (status NOT IN ('APPROVED','REJECTED') OR (reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL));

-- ===== PHẦN 2: THỰC THI (chỉ chạy khi mọi kiểm tra đều bằng 0) =====
-- Ví dụ xử lý dữ liệu thiếu (KHÔNG tự chạy, cần quyết định nghiệp vụ):
-- UPDATE users SET joined_at = <ngày vào làm thực tế> WHERE joined_at IS NULL;
-- UPDATE contracts SET annual_leave_days = <số ngày phép theo hợp đồng> WHERE annual_leave_days IS NULL;
-- UPDATE contracts SET contract_number = <số hợp đồng thực tế> WHERE contract_number IS NULL;
-- Bảng contracts
ALTER TABLE `contracts` MODIFY `contract_number` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Số hợp đồng.';
ALTER TABLE `contracts` MODIFY `contract_type` enum('INDEFINITE','FIXED_TERM') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Loại hợp đồng: INDEFINITE không xác định thời hạn, FIXED_TERM xác định thời hạn.';
ALTER TABLE `contracts` MODIFY `start_date` date NOT NULL COMMENT 'Ngày bắt đầu hiệu lực hợp đồng.';
ALTER TABLE `contracts` MODIFY `job_title` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Chức danh công việc.';
ALTER TABLE `contracts` MODIFY `annual_leave_days` int NOT NULL COMMENT 'Số ngày phép năm theo hợp đồng.';
ALTER TABLE `contracts` MODIFY `dependents_count` int NOT NULL DEFAULT 0 COMMENT 'Số người phụ thuộc (giảm trừ gia cảnh)';
ALTER TABLE `contracts` MODIFY `allowance` decimal(12,2) NOT NULL DEFAULT 0.00 COMMENT 'Phụ cấp cố định hàng tháng';
ALTER TABLE `contracts` MODIFY `working_hours_per_day` decimal(4,1) NOT NULL DEFAULT 8.0 COMMENT 'Số giờ làm việc mỗi ngày theo hợp đồng.';
ALTER TABLE `contracts` MODIFY `working_days_per_week` decimal(3,1) NOT NULL DEFAULT 5.0 COMMENT 'Số ngày làm việc mỗi tuần theo hợp đồng.';
ALTER TABLE `contracts` MODIFY `payment_method` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Chuyển khoản' COMMENT 'Hình thức trả lương (chuyển khoản, tiền mặt).';
-- Ngày trả lương thực tế là ngày 10 hằng tháng.
UPDATE contracts SET pay_day = 10 WHERE pay_day IS NULL;
ALTER TABLE `contracts` MODIFY `pay_day` tinyint NOT NULL DEFAULT 10 COMMENT 'Ngày trả lương trong tháng.';
ALTER TABLE `contracts` MODIFY `signed_date` date NOT NULL COMMENT 'Ngày ký hợp đồng.';
-- Ngày ký: GIẢ ĐỊNH lấy ngày bắt đầu hiệu lực khi chưa có. Bỏ dấu -- để áp dụng khi đã xác nhận.
-- UPDATE contracts SET signed_date = start_date WHERE signed_date IS NULL;
ALTER TABLE `contracts` ADD CONSTRAINT `chk_contract_hours` CHECK (working_hours_per_day > 0 AND working_hours_per_day <= 24);
ALTER TABLE `contracts` ADD CONSTRAINT `chk_contract_days` CHECK (working_days_per_week > 0 AND working_days_per_week <= 7);
ALTER TABLE `contracts` ADD CONSTRAINT `chk_contract_payday` CHECK (pay_day BETWEEN 1 AND 31);
ALTER TABLE `contracts` ADD CONSTRAINT `chk_contract_end_date` CHECK ((contract_type = 'INDEFINITE' AND end_date IS NULL) OR (contract_type = 'FIXED_TERM' AND end_date IS NOT NULL));
ALTER TABLE `contracts` ADD CONSTRAINT `chk_contract_dates` CHECK (end_date IS NULL OR end_date >= start_date);

-- Bảng users
ALTER TABLE `users` MODIFY `joined_at` date NOT NULL COMMENT 'Ngày gia nhập';

-- Bảng payroll_periods
ALTER TABLE `payroll_periods` MODIFY `status` enum('DRAFT','LOCKED','PAID') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'DRAFT' COMMENT 'Trạng thái kỳ lương: Nháp -> Đã khóa -> Đã trả';
ALTER TABLE `payroll_periods` MODIFY `standard_days` int NOT NULL DEFAULT 22 COMMENT 'Số ngày công chuẩn trong tháng';
ALTER TABLE `payroll_periods` MODIFY `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Thời điểm tạo kỳ lương.';
ALTER TABLE `payroll_periods` ADD COLUMN `locked_at` DATETIME NULL COMMENT 'Thời điểm kế toán khóa sổ kỳ lương.' AFTER `created_at`, ADD COLUMN `locked_by` INT NULL COMMENT 'Tài khoản kế toán khóa sổ kỳ lương.' AFTER `locked_at`;
ALTER TABLE `payroll_periods` ADD CONSTRAINT `fk_payroll_locked_by` FOREIGN KEY (`locked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;
-- Điền locked_at/locked_by cho kỳ đã LOCKED hoặc PAID. Kỳ PAID luôn được khóa sổ trước khi chi trả, nên cũng cần điền.
-- locked_by: kế toán có thao tác mới nhất trong kỳ (payroll_change_logs), chỉ lấy tài khoản có vai trò ACCOUNTANT.
-- locked_at: thời điểm thao tác mới nhất đó. Kỳ không có nhật ký thì để NULL, bước kiểm tra sẽ báo lỗi để xử lý thủ công.
UPDATE payroll_periods p SET p.locked_by = (SELECT l.changed_by FROM payroll_change_logs l JOIN user_roles r ON r.user_id = l.changed_by AND r.role_key = 'ACCOUNTANT' WHERE l.period_id = p.id ORDER BY l.created_at DESC, l.id DESC LIMIT 1), p.locked_at = (SELECT MAX(l.created_at) FROM payroll_change_logs l JOIN user_roles r ON r.user_id = l.changed_by AND r.role_key = 'ACCOUNTANT' WHERE l.period_id = p.id) WHERE p.status IN ('LOCKED','PAID') AND p.locked_at IS NULL;
-- Bổ sung: kỳ vẫn thiếu người khóa sổ thì lấy người lập khoản thưởng, tạm ứng, khấu trừ hoặc điều chỉnh của kỳ đó.
UPDATE payroll_periods p SET p.locked_by = COALESCE((SELECT e.created_by FROM payroll_extras e WHERE e.period_id = p.id AND e.created_by IS NOT NULL ORDER BY e.created_at DESC LIMIT 1), (SELECT a.created_by FROM payroll_adjustments a WHERE a.target_period_id = p.id AND a.created_by IS NOT NULL ORDER BY a.created_at DESC LIMIT 1)) WHERE p.status IN ('LOCKED','PAID') AND p.locked_by IS NULL;
SELECT 'payroll_periods: kỳ LOCKED/PAID còn thiếu locked_at/locked_by' AS kiem_tra, COUNT(*) AS so_dong_loi FROM `payroll_periods` WHERE status IN ('LOCKED','PAID') AND (locked_at IS NULL OR locked_by IS NULL);
SELECT 'payroll_periods: kỳ PAID được chi trả trước khi khóa sổ' AS kiem_tra, COUNT(*) AS so_dong_loi FROM `payroll_periods` WHERE paid_at IS NOT NULL AND locked_at IS NOT NULL AND paid_at < locked_at;
ALTER TABLE `payroll_periods` ADD CONSTRAINT `chk_period_order` CHECK (paid_at IS NULL OR locked_at IS NULL OR paid_at >= locked_at);
ALTER TABLE `payroll_periods` ADD CONSTRAINT `chk_period_locked` CHECK (status = 'DRAFT' OR (locked_at IS NOT NULL AND locked_by IS NOT NULL));
ALTER TABLE `payroll_periods` ADD CONSTRAINT `chk_period_paid` CHECK (status <> 'PAID' OR (paid_at IS NOT NULL AND paid_by IS NOT NULL));

-- Bảng payroll_items
ALTER TABLE `payroll_items` MODIFY `ot_hours` float NOT NULL DEFAULT 0 COMMENT 'Số giờ làm thêm (OT)';

-- Bảng attendance_records
ALTER TABLE `attendance_records` ADD CONSTRAINT `chk_att_checkin` CHECK (status NOT IN ('PRESENT','LATE','REMOTE','BUSINESS_TRIP') OR check_in IS NOT NULL);
ALTER TABLE `attendance_records` ADD CONSTRAINT `chk_att_no_checkin` CHECK (status NOT IN ('LEAVE','ABSENT') OR check_in IS NULL);

-- Bảng leave_requests
ALTER TABLE `leave_requests` ADD CONSTRAINT `chk_leave_dates` CHECK (end_date >= start_date);
ALTER TABLE `leave_requests` ADD CONSTRAINT `chk_leave_reject_note` CHECK (status <> 'REJECTED' OR (review_note IS NOT NULL AND review_note <> ''));
ALTER TABLE `leave_requests` ADD CONSTRAINT `chk_leave_reviewed` CHECK (status NOT IN ('APPROVED','REJECTED') OR (reviewer_id IS NOT NULL AND reviewed_at IS NOT NULL));

-- Bảng overtime_requests
ALTER TABLE `overtime_requests` ADD CONSTRAINT `chk_ot_duration` CHECK (TIME_TO_SEC(end_time) - TIME_TO_SEC(start_time) BETWEEN 1 AND 14400);
ALTER TABLE `overtime_requests` ADD CONSTRAINT `chk_ot_reviewed` CHECK (status NOT IN ('APPROVED','REJECTED') OR (reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL));
