-- Migration 032: theo dõi ứng viên từ lúc phỏng vấn đến khi có tài khoản nhân viên.
--  Trạng thái đi theo thứ tự: INTERVIEWING → PASSED → OFFER_SENT → CONTRACT_DRAFTED → SIGNED → HIRED.
--  REJECTED: không đạt hoặc ứng viên từ chối (đứng riêng, không quay lại).
--  Các bước CONTRACT_DRAFTED, SIGNED, HIRED do hệ thống tự cập nhật khi tạo nháp, khi tải scan, khi duyệt hợp đồng.
-- Chạy MỘT LẦN trên database `qlns` (phpMyAdmin → chọn qlns → tab SQL → dán → Go).

USE `qlns`;

CREATE TABLE IF NOT EXISTS `candidates` (
  `id` int NOT NULL AUTO_INCREMENT,
  `full_name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Họ và tên ứng viên.',
  `email` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Email liên hệ, dùng để gửi thư thông báo.',
  `phone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Số điện thoại liên hệ.',
  `position` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Vị trí ứng tuyển / dự kiến nhận.',
  `department` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Phòng ban dự kiến.',
  `branch` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Chi nhánh làm việc dự kiến.',
  `status` enum('INTERVIEWING','PASSED','OFFER_SENT','CONTRACT_DRAFTED','SIGNED','HIRED','REJECTED') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'INTERVIEWING' COMMENT 'Trạng thái hiện tại của ứng viên.',
  `status_note` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Ghi chú của lần chuyển trạng thái gần nhất.',
  `contract_document_id` int DEFAULT NULL COMMENT 'Hồ sơ hợp đồng nháp đã tạo cho ứng viên này.',
  `created_by` int DEFAULT NULL COMMENT 'Nhân sự tạo hồ sơ ứng viên.',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_candidates_status` (`status`),
  KEY `idx_candidates_doc` (`contract_document_id`),
  CONSTRAINT `fk_candidates_doc` FOREIGN KEY (`contract_document_id`) REFERENCES `contract_documents` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_candidates_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Ứng viên: theo dõi từ phỏng vấn đến khi có tài khoản nhân viên.';
