-- Migration 022:
--  (1) users.bhxh_years: số năm đóng BHXH, dùng để áp trần ngày hưởng ốm đau (30/40/60 ngày/năm).
--  (2) contracts.status thêm 'ENDED': hợp đồng cũ đã được gia hạn bằng hợp đồng mới.
-- Chạy MỘT LẦN trên database `qlns` (phpMyAdmin → chọn qlns → tab SQL → dán → Go).
-- Dữ liệu số năm đóng BHXH của tài khoản mẫu là DỮ LIỆU DEMO, không phải số liệu BHXH thật.

USE `qlns`;

ALTER TABLE `users`
  ADD COLUMN `bhxh_years` int DEFAULT NULL COMMENT 'Số năm đóng BHXH (NULL = chưa khai báo, áp mức thấp nhất)';

ALTER TABLE `contracts`
  MODIFY COLUMN `status` enum('ACTIVE','TERMINATED','ENDED') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'ACTIVE'
    COMMENT 'ACTIVE: đang hiệu lực; TERMINATED: đã chấm dứt; ENDED: đã gia hạn bằng hợp đồng mới';
