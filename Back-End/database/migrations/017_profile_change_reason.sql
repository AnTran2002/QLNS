-- Migration 017: lý do thay đổi hồ sơ nhân viên (bắt buộc khi sửa hồ sơ).
-- Chạy MỘT LẦN trên database `qlns` (phpMyAdmin → chọn qlns → tab SQL → dán → Go).
-- Nếu import mới QLNS-Database.sql đã có cột này thì KHÔNG cần chạy file này.

USE `qlns`;

ALTER TABLE `user_profile_changes`
  ADD COLUMN `reason` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '' COMMENT 'Lý do thay đổi hồ sơ' AFTER `new_value`;
