-- Migration 013: trạng thái nhân viên mới + nhật ký chỉnh sửa hồ sơ.
-- Chạy MỘT LẦN trên database `qlns` (phpMyAdmin → chọn qlns → tab SQL → dán → Go).
-- Nếu import mới QLNS-Database.sql đã có các thay đổi này thì KHÔNG cần chạy file này.
--
-- Trạng thái cũ → mới:
--   'Đang làm việc' → 'Nhân viên chính thức'
--   'Nghỉ phép'     → 'Nhân viên chính thức' (nghỉ phép là một đơn, không phải trạng thái làm việc)
--   'Thử việc'      → giữ nguyên
--   'Đã thôi việc'  → trạng thái mới

USE `qlns`;

-- Bước 1: mở rộng enum để có cả giá trị cũ và mới trước khi chuyển dữ liệu.
ALTER TABLE `users`
  MODIFY `status` enum('Đang làm việc','Thử việc','Nghỉ phép','Nhân viên chính thức','Đã thôi việc')
    COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Đang làm việc' COMMENT 'Trạng thái làm việc';

-- Bước 2: chuyển dữ liệu sang giá trị mới.
UPDATE `users` SET `status` = 'Nhân viên chính thức' WHERE `status` IN ('Đang làm việc', 'Nghỉ phép');

-- Bước 3: chỉ giữ bộ giá trị mới.
ALTER TABLE `users`
  MODIFY `status` enum('Nhân viên chính thức','Thử việc','Đã thôi việc')
    COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Nhân viên chính thức' COMMENT 'Trạng thái làm việc';

-- Nhật ký chỉnh sửa hồ sơ: mỗi dòng là một trường đã đổi, cùng người sửa và thời điểm.
CREATE TABLE IF NOT EXISTS `user_profile_changes` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `changed_by` int DEFAULT NULL,
  `changed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `field` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `old_value` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `new_value` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_profile_changes_user` (`user_id`, `changed_at`),
  KEY `idx_profile_changes_actor` (`changed_by`),
  CONSTRAINT `fk_profile_changes_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_profile_changes_actor` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
