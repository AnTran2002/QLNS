-- Migration 029: biên bản chấm dứt hợp đồng có chữ ký của cả hai bên.
--  termination_minutes_filename / _path: file biên bản đã ký (PDF/JPG/PNG).
--  termination_signed_by_company / _by_employee: HR xác nhận đã có chữ ký của công ty và người lao động.
-- Chạy MỘT LẦN trên database `qlns` sau khi được duyệt (phpMyAdmin → chọn qlns → tab SQL → dán → Go).

USE `qlns`;

ALTER TABLE `contracts`
  ADD COLUMN `termination_minutes_filename` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  ADD COLUMN `termination_minutes_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  ADD COLUMN `termination_signed_by_company` tinyint(1) NOT NULL DEFAULT 0,
  ADD COLUMN `termination_signed_by_employee` tinyint(1) NOT NULL DEFAULT 0;
