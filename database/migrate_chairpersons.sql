-- Chairperson (Election Committee chair): a STUDENT with the second level of authority
-- after the Social Affairs Officer. At most 2 active chairpersons (enforced by the app).
CREATE TABLE IF NOT EXISTS `chairpersons` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `chair_code` VARCHAR(20) NOT NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_chair_code` (`chair_code`),
  UNIQUE KEY `uq_chair_student` (`student_id`),
  CONSTRAINT `fk_chair_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_chair_created_by` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
