-- Migration 014: phụ cấp cố định chia theo từng khoản (ăn trưa, đi lại, điện thoại, khác).
-- Cột `allowance` vẫn là TỔNG phụ cấp và được tính lương như cũ; `allowance_items` lưu chi tiết từng khoản.
-- Hợp đồng/điều chỉnh cũ có allowance_items = NULL → được hiểu là toàn bộ phụ cấp thuộc khoản "khác".
-- Chạy MỘT LẦN trên database `qlns` (phpMyAdmin → chọn qlns → tab SQL → dán → Go).
-- Nếu import mới QLNS-Database.sql đã có cột này thì KHÔNG cần chạy file này.

USE `qlns`;

ALTER TABLE `contracts`
  ADD COLUMN `allowance_items` json DEFAULT NULL COMMENT 'Phụ cấp theo khoản: meal, transport, phone, other' AFTER `allowance`;

ALTER TABLE `contract_salary_adjustments`
  ADD COLUMN `previous_allowance_items` json DEFAULT NULL COMMENT 'Phụ cấp theo khoản trước khi điều chỉnh' AFTER `previous_allowance`,
  ADD COLUMN `allowance_items` json DEFAULT NULL COMMENT 'Phụ cấp theo khoản sau khi điều chỉnh' AFTER `allowance`;
