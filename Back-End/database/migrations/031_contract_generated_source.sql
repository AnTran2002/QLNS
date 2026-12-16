-- Migration 031: hồ sơ hợp đồng có thể được HỆ THỐNG TẠO từ thông tin ứng viên (đọc CCCD bằng OCR + nhân sự bổ sung),
-- không chỉ do nhân sự tải file .docx lên. Hồ sơ GENERATED được in, ký, rồi tải bản scan và duyệt như bình thường.
-- Chạy MỘT LẦN trên database `qlns` (phpMyAdmin → chọn qlns → tab SQL → dán → Go).

USE `qlns`;

ALTER TABLE `contract_documents`
  MODIFY `source` enum('HR','GENERATED') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'HR'
  COMMENT 'HR: nhân sự tải file .docx lên. GENERATED: hệ thống tạo từ thông tin ứng viên.';
