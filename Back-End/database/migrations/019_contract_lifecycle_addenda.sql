  -- Migration 019: vòng đời hợp đồng (trạng thái, chấm dứt) và phụ lục hợp đồng (thay đổi ngoài lương).
  -- Chạy MỘT LẦN trên database `qlns` (phpMyAdmin → chọn qlns → tab SQL → dán → Go).
  -- Nếu import mới QLNS-Database.sql đã có các thay đổi này thì KHÔNG cần chạy file này.

  USE `qlns`;

  ALTER TABLE `contracts`
    ADD COLUMN `status` enum('ACTIVE','TERMINATED') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'ACTIVE'
      COMMENT 'ACTIVE: đang hiệu lực; TERMINATED: đã chấm dứt' AFTER `document_id`,
    ADD COLUMN `termination_date` date DEFAULT NULL AFTER `status`,
    ADD COLUMN `termination_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `termination_date`,
    ADD COLUMN `terminated_by` int DEFAULT NULL AFTER `termination_reason`;

  CREATE TABLE IF NOT EXISTS `contract_addenda` (
    `id` bigint NOT NULL AUTO_INCREMENT,
    `contract_id` int NOT NULL,
    `field` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Trường thay đổi (xem ContractAddendumPolicy::FIELDS)',
    `old_value` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    `new_value` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
    `effective_date` date NOT NULL,
    `reason` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
    `created_by` int DEFAULT NULL,
    `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_addenda_contract` (`contract_id`),
    CONSTRAINT `fk_addenda_contract` FOREIGN KEY (`contract_id`) REFERENCES `contracts` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_addenda_actor` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
