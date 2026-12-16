-- Migration 035: email chưa khớp vị trí được giữ CV ĐÃ CHE để HR gán vị trí sau (trong 30 ngày).
-- Chạy MỘT LẦN trên database `qlns` (phpMyAdmin → chọn qlns → tab SQL → dán → Go).

USE `qlns`;

ALTER TABLE `inbound_emails`
  ADD COLUMN `cv_filename` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Tên CV đính kèm (đã làm sạch) khi chờ HR gán vị trí.' AFTER `error`,
  ADD COLUMN `cv_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'File CV ĐÃ CHE đang chờ HR gán vị trí. Xóa sau 30 ngày.' AFTER `cv_filename`;
