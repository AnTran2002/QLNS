USE `qlns`;

CREATE TABLE IF NOT EXISTS `user_roles` (
  `user_id` int NOT NULL,
  `role_key` enum('HR','ACCOUNTANT') NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`, `role_key`),
  KEY `idx_user_roles_role` (`role_key`),
  CONSTRAINT `fk_user_roles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Existing admins become HR staff; accounting access is based on the employee's department.
INSERT IGNORE INTO `user_roles` (`user_id`, `role_key`)
SELECT `id`, 'HR'
FROM `users`
WHERE `role` = 'ADMIN' OR `department` = 'Nhân sự';

INSERT IGNORE INTO `user_roles` (`user_id`, `role_key`)
SELECT `id`, 'ACCOUNTANT'
FROM `users`
WHERE `department` = 'Kế toán';

UPDATE `users` SET `role` = 'EMPLOYEE' WHERE `role` = 'ADMIN';
ALTER TABLE `users`
  MODIFY `role` enum('EMPLOYEE') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
  NOT NULL DEFAULT 'EMPLOYEE'
  COMMENT 'Mọi tài khoản đều là nhân viên; quyền nghiệp vụ lưu tại user_roles';
