-- Migration 024: phiếu làm việc từ xa (REMOTE) và phiếu công tác (BUSINESS_TRIP), HR duyệt.
--  REMOTE: tối đa 4 ngày làm việc/tháng. BUSINESS_TRIP: tính đủ ngày công cho mỗi ngày làm việc trong phiếu.
-- Chạy MỘT LẦN trên database `qlns` (phpMyAdmin → chọn qlns → tab SQL → dán → Go).

USE `qlns`;

ALTER TABLE `attendance_records`
  MODIFY COLUMN `status` enum('PRESENT','LATE','REMOTE','BUSINESS_TRIP','LEAVE','ABSENT') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'PRESENT';

CREATE TABLE IF NOT EXISTS `work_location_requests` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `type` enum('REMOTE','BUSINESS_TRIP') COLLATE utf8mb4_unicode_ci NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `days` int NOT NULL COMMENT 'Số ngày làm việc thứ 2–6 trong phiếu',
  `purpose` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('PENDING','APPROVED','REJECTED','CANCELLED') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'PENDING',
  `created_by` int DEFAULT NULL,
  `reviewed_by` int DEFAULT NULL,
  `reviewed_at` timestamp NULL DEFAULT NULL,
  `review_note` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_wlr_user` (`user_id`, `start_date`),
  KEY `idx_wlr_status` (`status`),
  CONSTRAINT `fk_wlr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wlr_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_wlr_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
