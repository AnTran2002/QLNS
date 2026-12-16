-- Migration 034: nhận hồ sơ qua email (Gmail dùng chung) và chính sách lưu trữ.
--  candidates.source: MANUAL (HR nhập) hoặc EMAIL (nhận từ hộp thư).
--  candidates.email_message_id: Message-ID của email, để không xử lý trùng.
--  candidates.closed_at: thời điểm ứng viên bị từ chối; dùng để tính hạn lưu (6 tháng).
--  candidates.cv_purged_at: thời điểm CV và thông tin chấm đã bị xóa theo chính sách.
--  inbound_emails: nhật ký email nhận được (người gửi, tiêu đề, kết quả). Giữ 30 ngày rồi xóa.
--  Email gốc và nội dung thư KHÔNG được lưu; chỉ lưu CV đính kèm.
-- Chạy MỘT LẦN trên database `qlns` (phpMyAdmin → chọn qlns → tab SQL → dán → Go).

USE `qlns`;

ALTER TABLE `candidates`
  ADD COLUMN `source` enum('MANUAL','EMAIL') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'MANUAL' COMMENT 'MANUAL: HR nhập; EMAIL: nhận từ hộp thư tuyển dụng.' AFTER `status_note`,
  ADD COLUMN `email_message_id` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Message-ID của email ứng tuyển (chống xử lý trùng).' AFTER `source`,
  ADD COLUMN `closed_at` datetime DEFAULT NULL COMMENT 'Thời điểm từ chối ứng viên; hết 6 tháng thì xóa CV.' AFTER `email_message_id`,
  ADD COLUMN `cv_purged_at` datetime DEFAULT NULL COMMENT 'Thời điểm CV và thông tin chấm đã bị xóa theo chính sách lưu trữ.' AFTER `closed_at`,
  ADD UNIQUE KEY `uq_candidates_email` (`email_message_id`);

CREATE TABLE IF NOT EXISTS `inbound_emails` (
  `id` int NOT NULL AUTO_INCREMENT,
  `message_id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Message-ID của email.',
  `from_email` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Địa chỉ người gửi.',
  `subject` varchar(300) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Tiêu đề email.',
  `received_at` datetime DEFAULT NULL COMMENT 'Thời điểm nhận email.',
  `status` enum('MATCHED','UNMATCHED','NO_CV','ERROR') COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'MATCHED: đã tạo ứng viên; UNMATCHED: không khớp vị trí nào; NO_CV: không có CV; ERROR: lỗi đọc CV.',
  `job_posting_id` int DEFAULT NULL,
  `candidate_id` int DEFAULT NULL,
  `error` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `processed_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_inbound_message` (`message_id`),
  KEY `idx_inbound_processed` (`processed_at`),
  CONSTRAINT `fk_inbound_job` FOREIGN KEY (`job_posting_id`) REFERENCES `job_postings` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_inbound_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `candidates` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Nhật ký email ứng tuyển nhận từ hộp thư. Giữ 30 ngày.';
