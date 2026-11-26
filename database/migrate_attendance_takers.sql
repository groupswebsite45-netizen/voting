-- ============================================================================
-- Migration: Lecturers  ->  Attendance Takers (Election Committee)
-- An Attendance Taker is a registered STUDENT who takes attendance for the
-- faculties/departments assigned to them. They log in with their normal
-- student account. Lecturer accounts and tables are removed.
--   "C:\xampp\mysql\bin\mysql.exe" -u root snugm_voting < database\migrate_attendance_takers.sql
-- ============================================================================
USE `snugm_voting`;

CREATE TABLE IF NOT EXISTS `attendance_takers` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `taker_code` VARCHAR(20) NOT NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `status`     ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_at_code` (`taker_code`),
  UNIQUE KEY `uq_at_student` (`student_id`),
  CONSTRAINT `fk_at_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_at_creator` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `attendance_taker_scopes` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `taker_id`   INT UNSIGNED NOT NULL,
  `class_id`   INT UNSIGNED NOT NULL,
  `section_id` INT UNSIGNED NOT NULL,
  UNIQUE KEY `uq_ats_pair` (`taker_id`,`class_id`,`section_id`),
  CONSTRAINT `fk_ats_taker`   FOREIGN KEY (`taker_id`)   REFERENCES `attendance_takers`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ats_class`   FOREIGN KEY (`class_id`)   REFERENCES `classes`(`id`),
  CONSTRAINT `fk_ats_section` FOREIGN KEY (`section_id`) REFERENCES `sections`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Remove the Lecturer role: its accounts, tables and the role value.
DELETE FROM `remember_tokens` WHERE `user_id` IN (SELECT `id` FROM `users` WHERE `role` = 'teacher');
DELETE FROM `users` WHERE `role` = 'teacher';
DROP TABLE IF EXISTS `teacher_classes`;
DROP TABLE IF EXISTS `teachers`;
ALTER TABLE `users` MODIFY `role` ENUM('admin','student') NOT NULL;
