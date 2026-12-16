-- Migration 036: thư mời phỏng vấn trước khi HR được đạt/không tiếp nhận ứng viên.
--  candidates.invited_at: thời điểm gửi thư mời phỏng vấn (NULL = chưa gửi).
--  candidates.invite_note: nội dung thời gian/địa điểm đã ghi trong thư mời.
-- Chạy MỘT LẦN trên database `qlns` (phpMyAdmin → chọn qlns → tab SQL → dán → Go).

USE `qlns`;

ALTER TABLE `candidates`
  ADD COLUMN `invited_at` datetime DEFAULT NULL COMMENT 'Thời điểm gửi thư mời phỏng vấn.' AFTER `cv_purged_at`,
  ADD COLUMN `invite_note` varchar(400) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Thời gian và địa điểm phỏng vấn trong thư mời.' AFTER `invited_at`;
