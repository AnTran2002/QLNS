-- Migration 018: (1) buộc đổi mật khẩu ở lần đăng nhập đầu; (2) thưởng, tạm ứng, khấu trừ khác trong kỳ lương.
-- Chạy MỘT LẦN trên database `qlns` (phpMyAdmin → chọn qlns → tab SQL → dán → Go).
-- Nếu import mới QLNS-Database.sql đã có các thay đổi này thì KHÔNG cần chạy file này.
-- Yêu cầu: đã chạy 016_payroll_prior_period_adjustments.sql (bảng payroll_adjustments dùng cho sửa sai kỳ đã chi trả).

USE `qlns`;

-- Tài khoản tạo từ hợp đồng được cấp mật khẩu tạm ngẫu nhiên và phải đổi ở lần đăng nhập đầu.
ALTER TABLE `users`
  ADD COLUMN `must_change_password` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = bắt buộc đổi mật khẩu trước khi dùng hệ thống';

-- Tài khoản đã tồn tại trước migration này KHÔNG bị ép đổi mật khẩu tự động;
-- muốn buộc đổi cho toàn bộ tài khoản dùng mật khẩu mẫu, chạy: UPDATE users SET must_change_password = 1;

CREATE TABLE IF NOT EXISTS `payroll_extras` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `period_id` int NOT NULL,
  `user_id` int NOT NULL,
  `kind` enum('BONUS','ADVANCE','DEDUCTION') COLLATE utf8mb4_unicode_ci NOT NULL
    COMMENT 'BONUS: thưởng (chịu thuế, cộng Gross); ADVANCE: tạm ứng; DEDUCTION: khấu trừ khác (trừ vào thực nhận)',
  `amount` decimal(15,2) NOT NULL,
  `reason` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_extras_period_user` (`period_id`, `user_id`),
  CONSTRAINT `fk_extras_period` FOREIGN KEY (`period_id`) REFERENCES `payroll_periods` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_extras_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_extras_actor` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
