-- Migration 023: hạn tạo phiếu làm thêm và phiếu ngoại lệ do HR tạo khi quá hạn.
--  created_by: người tạo phiếu (nhân viên tự tạo, hoặc HR tạo phiếu ngoại lệ). HR tạo thì không được tự duyệt.
--  late_exception / late_reason: phiếu được HR mở sau hạn, kèm lý do quá hạn.
-- Chạy MỘT LẦN trên database `qlns` (phpMyAdmin → chọn qlns → tab SQL → dán → Go).

USE `qlns`;

ALTER TABLE `overtime_requests`
  ADD COLUMN `created_by` int DEFAULT NULL COMMENT 'Người tạo phiếu' AFTER `review_note`,
  ADD COLUMN `late_exception` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = phiếu ngoại lệ do HR mở sau hạn' AFTER `created_by`,
  ADD COLUMN `late_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Lý do quá hạn' AFTER `late_exception`,
  ADD CONSTRAINT `fk_ot_req_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;
