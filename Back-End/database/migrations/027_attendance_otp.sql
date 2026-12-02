-- Migration 027: chấm công làm từ xa và công tác.
--  attendance_otps: mã OTP CHẤM VÀO cho một ngày làm từ xa/công tác đã duyệt (chỉ lưu hash).
--     work_date: ngày làm việc mà mã dùng cho; sent_at: lúc gửi (có thể trước ngày làm việc vài ngày);
--     expires_at: 09:30 của ngày làm việc (hết hạn chấm vào).
--  attendance_punches.method: FACE (khuôn mặt), OTP (chấm vào bằng mã), REMOTE (chấm ra từ xa, không cần OTP).
-- Chạy MỘT LẦN trên database `qlns` sau khi được duyệt (phpMyAdmin → chọn qlns → tab SQL → dán → Go).

USE `qlns`;

CREATE TABLE IF NOT EXISTS `attendance_otps` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `work_date` date NOT NULL COMMENT 'Ngày làm việc mà mã dùng để chấm vào',
  `punch_type` enum('IN','OUT') COLLATE utf8mb4_unicode_ci NOT NULL,
  `code_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'password_hash của mã 6 số, không lưu mã gốc',
  `sent_at` datetime NOT NULL COMMENT 'Thời điểm gửi mã',
  `expires_at` datetime NOT NULL COMMENT '09:30 của ngày làm việc',
  `attempts` tinyint NOT NULL DEFAULT 0,
  `consumed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_otp_user_day` (`user_id`, `work_date`, `punch_type`),
  CONSTRAINT `fk_otp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `attendance_punches`
  ADD COLUMN `method` enum('FACE','OTP','REMOTE') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'FACE' AFTER `face_distance`;
