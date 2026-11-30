-- Migration 015: xác nhận đã chi trả cho kỳ lương (LOCKED → PAID).
-- Kế toán bấm "Xác nhận đã chi trả" sau khi đã chuyển khoản; hệ thống lưu người xác nhận và thời điểm.
-- Chạy MỘT LẦN trên database `qlns` (phpMyAdmin → chọn qlns → tab SQL → dán → Go).
-- Nếu import mới QLNS-Database.sql đã có các cột này thì KHÔNG cần chạy file này.

USE `qlns`;

ALTER TABLE `payroll_periods`
  ADD COLUMN `paid_at` datetime DEFAULT NULL COMMENT 'Thời điểm kế toán xác nhận đã chi trả' AFTER `created_at`,
  ADD COLUMN `paid_by` int DEFAULT NULL COMMENT 'Người xác nhận đã chi trả' AFTER `paid_at`,
  ADD CONSTRAINT `fk_payroll_paid_by` FOREIGN KEY (`paid_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;
