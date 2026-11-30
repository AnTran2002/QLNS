-- Migration 016: khoản điều chỉnh kỳ trước (chênh lệch của kỳ đã chi trả được ghi vào kỳ sau, có lý do).
-- Kỳ đã khóa/đã chi trả giữ nguyên số liệu; phần chênh lệch cộng vào thu nhập Gross của kỳ đích.
-- Chạy MỘT LẦN trên database `qlns` (phpMyAdmin → chọn qlns → tab SQL → dán → Go).
-- Nếu import mới QLNS-Database.sql đã có bảng này thì KHÔNG cần chạy file này.

USE `qlns`;

CREATE TABLE IF NOT EXISTS `payroll_adjustments` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `source_period_id` int NOT NULL COMMENT 'Kỳ đã chi trả có chênh lệch',
  `target_period_id` int NOT NULL COMMENT 'Kỳ được cộng khoản điều chỉnh',
  `gross_amount` decimal(12,2) NOT NULL COMMENT 'Chênh lệch Gross (âm = trừ, cần sự đồng ý của người lao động)',
  `reason` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_prior_adj_target` (`target_period_id`, `user_id`),
  KEY `idx_prior_adj_source` (`source_period_id`, `user_id`),
  CONSTRAINT `fk_prior_adj_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_prior_adj_source` FOREIGN KEY (`source_period_id`) REFERENCES `payroll_periods` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_prior_adj_target` FOREIGN KEY (`target_period_id`) REFERENCES `payroll_periods` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_prior_adj_actor` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
