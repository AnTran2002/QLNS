-- Migration 020: nhật ký điều chỉnh giờ làm thêm (OT) theo giờ ra thực tế.
-- Mọi thay đổi ot_hours do đối chiếu OT tạo ra đều được ghi lại: giá trị cũ, giá trị mới, lý do, người thực hiện.
-- Chạy MỘT LẦN trên database `qlns` (phpMyAdmin → chọn qlns → tab SQL → dán → Go).

USE `qlns`;

CREATE TABLE IF NOT EXISTS `attendance_ot_corrections` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `period_id` int NOT NULL COMMENT 'Kỳ lương đang nháp khi điều chỉnh',
  `attendance_id` int NOT NULL,
  `user_id` int NOT NULL,
  `work_date` date NOT NULL,
  `old_ot_hours` decimal(4,2) NOT NULL,
  `new_ot_hours` decimal(4,2) NOT NULL,
  `reason` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ot_corr_period` (`period_id`),
  CONSTRAINT `fk_ot_corr_period` FOREIGN KEY (`period_id`) REFERENCES `payroll_periods` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ot_corr_attendance` FOREIGN KEY (`attendance_id`) REFERENCES `attendance_records` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ot_corr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ot_corr_actor` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
