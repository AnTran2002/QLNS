-- Migration 033: lọc CV bằng AI theo mô tả công việc (JD).
--  job_postings: JD với yêu cầu bắt buộc (must_have) và yêu cầu nên có (nice_to_have), dạng JSON danh sách chuỗi.
--  candidates: thêm CV đã nộp và kết quả chấm của AI. HR đọc kết quả rồi tự quyết định mời phỏng vấn hay không.
-- JD mẫu bên dưới chỉ để thử nghiệm; thay bằng JD thật trước khi dùng cho tuyển dụng thực.
-- Chạy MỘT LẦN trên database `qlns` (phpMyAdmin → chọn qlns → tab SQL → dán → Go).

USE `qlns`;

CREATE TABLE IF NOT EXISTS `job_postings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Tên vị trí tuyển dụng.',
  `department` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Phòng ban tuyển.',
  `description` text COLLATE utf8mb4_unicode_ci COMMENT 'Mô tả công việc.',
  `must_have` json NOT NULL COMMENT 'Yêu cầu bắt buộc: danh sách chuỗi. Thiếu bất kỳ mục nào thì CV không đạt.',
  `nice_to_have` json DEFAULT NULL COMMENT 'Yêu cầu nên có: danh sách chuỗi, chỉ cộng điểm.',
  `is_active` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 nếu đang tuyển.',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Mô tả công việc dùng để lọc CV.';

INSERT INTO `job_postings` (`title`, `department`, `description`, `must_have`, `nice_to_have`, `is_active`)
VALUES (
  'Nhân viên kinh doanh (JD mẫu)', 'Kinh doanh',
  'Tìm kiếm khách hàng doanh nghiệp, chăm sóc khách hàng hiện có, đạt chỉ tiêu doanh số hằng tháng.',
  JSON_ARRAY(
    'Tốt nghiệp cao đẳng trở lên',
    'Tối thiểu 1 năm kinh nghiệm bán hàng hoặc kinh doanh B2B',
    'Giao tiếp tốt tiếng Việt, đọc hiểu tài liệu tiếng Anh cơ bản'
  ),
  JSON_ARRAY('Có kinh nghiệm với khách hàng doanh nghiệp trong ngành phần mềm hoặc dịch vụ', 'Có chứng chỉ tin học văn phòng hoặc CRM'),
  1
);

ALTER TABLE `candidates`
  ADD COLUMN `job_posting_id` int DEFAULT NULL COMMENT 'JD mà ứng viên nộp CV vào.' AFTER `branch`,
  ADD COLUMN `cv_filename` varchar(255) DEFAULT NULL COMMENT 'Tên gốc file CV.' AFTER `job_posting_id`,
  ADD COLUMN `cv_path` varchar(255) DEFAULT NULL COMMENT 'Đường dẫn file CV lưu trên máy chủ.' AFTER `cv_filename`,
  ADD COLUMN `screening_score` tinyint DEFAULT NULL COMMENT 'Điểm AI chấm CV, 0–100.' AFTER `cv_path`,
  ADD COLUMN `screening_verdict` enum('MATCH','PARTIAL','NO_MATCH') DEFAULT NULL COMMENT 'MATCH: đạt đủ yêu cầu bắt buộc; PARTIAL: đạt một phần; NO_MATCH: thiếu yêu cầu bắt buộc.' AFTER `screening_score`,
  ADD COLUMN `screening_result` json DEFAULT NULL COMMENT 'Chi tiết chấm: từng yêu cầu bắt buộc, điểm mạnh, điểm cần lưu ý.' AFTER `screening_verdict`,
  ADD COLUMN `screened_at` datetime DEFAULT NULL COMMENT 'Thời điểm AI chấm CV.' AFTER `screening_result`,
  ADD KEY `idx_candidates_job` (`job_posting_id`),
  ADD CONSTRAINT `fk_candidates_job` FOREIGN KEY (`job_posting_id`) REFERENCES `job_postings` (`id`) ON DELETE SET NULL;
