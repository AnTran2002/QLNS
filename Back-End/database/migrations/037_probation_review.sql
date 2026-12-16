-- Migration 037: xét kết quả thử việc để chuyển sang hợp đồng chính thức.
--  probation_reviews: mỗi lần HR xét sau khi hết thời gian thử việc (ĐẠT / KHÔNG ĐẠT).
--  Chỉ ĐẠT mới được tạo hợp đồng chính thức (qua contract_documents.user_id).
-- Chạy MỘT LẦN trên database `qlns` (phpMyAdmin → chọn qlns → tab SQL → dán → Go).

USE `qlns`;

CREATE TABLE IF NOT EXISTS `probation_reviews` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL COMMENT 'Nhân viên đang thử việc được xét.',
  `contract_id` int DEFAULT NULL COMMENT 'Hợp đồng thử việc đang hiệu lực tại thời điểm xét.',
  `decision` enum('PASS','FAIL') COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'PASS: đạt, được ký hợp đồng chính thức; FAIL: không đạt.',
  `note` varchar(1000) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Nhận xét của HR.',
  `reviewed_by` int NOT NULL COMMENT 'Người xét (HR).',
  `reviewed_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_probation_reviews_user` (`user_id`),
  CONSTRAINT `fk_probation_reviews_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_probation_reviews_contract` FOREIGN KEY (`contract_id`) REFERENCES `contracts` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Kết quả xét thử việc trước khi ký hợp đồng chính thức.';
