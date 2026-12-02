-- Migration 026: chấm công vào/ra bằng IP văn phòng + nhận diện khuôn mặt.
--  office_networks: danh sách dải IP văn phòng (HR quản lý). Bản mô phỏng có 127.0.0.1 và ::1 (localhost) — xoá khi triển khai thật.
--  face_templates: đặc trưng khuôn mặt đã đăng ký (128 số, đã mã hoá phía trình duyệt, không lưu ảnh) và thời điểm đồng ý.
--  attendance_punches: nhật ký từng lần chấm vào/ra (IP, độ khớp khuôn mặt, thời điểm).
-- Chạy MỘT LẦN trên database `qlns` (phpMyAdmin → chọn qlns → tab SQL → dán → Go).

USE `qlns`;

CREATE TABLE IF NOT EXISTS `office_networks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `label` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `cidr` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'IP hoặc dải CIDR, ví dụ 203.0.113.0/24',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `office_networks` (`label`, `cidr`) VALUES
  ('Mô phỏng localhost (IPv4) — XOÁ khi triển khai', '127.0.0.1/32'),
  ('Mô phỏng localhost (IPv6) — XOÁ khi triển khai', '::1/128');

CREATE TABLE IF NOT EXISTS `face_templates` (
  `user_id` int NOT NULL,
  `descriptor` json NOT NULL COMMENT 'Đặc trưng khuôn mặt 128 số',
  `consent_at` datetime NOT NULL COMMENT 'Thời điểm nhân viên đồng ý',
  `enrolled_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  CONSTRAINT `fk_face_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `attendance_punches` (
  `id` bigint NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `work_date` date NOT NULL,
  `punch_type` enum('IN','OUT') COLLATE utf8mb4_unicode_ci NOT NULL,
  `punched_at` datetime NOT NULL,
  `client_ip` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `face_distance` decimal(6,4) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_punch_user_date` (`user_id`, `work_date`),
  CONSTRAINT `fk_punch_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
