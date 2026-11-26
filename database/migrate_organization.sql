-- ============================================================================
-- Migration: Organization (Faculties / Departments / Batches), same structure
-- as xaadirin_system. Existing tables keep their names: classes = faculties,
-- sections = departments (one faculty each, through class_sections).
--   "C:\xampp\mysql\bin\mysql.exe" -u root snugm_voting < database\migrate_organization.sql
-- ============================================================================
USE `snugm_voting`;

-- Departments get an automatic code: faculty code + 2-digit number (FCIT01, FCIT02, …)
ALTER TABLE `sections` ADD COLUMN `code` VARCHAR(20) NULL AFTER `name`;
UPDATE `sections` s
JOIN (SELECT cs.section_id,
             CONCAT(c.code, LPAD(ROW_NUMBER() OVER (PARTITION BY cs.class_id ORDER BY cs.section_id), 2, '0')) AS new_code
      FROM class_sections cs JOIN classes c ON c.id = cs.class_id) x ON x.section_id = s.id
SET s.code = x.new_code;
UPDATE `sections` SET `code` = CONCAT('DEP', LPAD(`id`, 3, '0')) WHERE `code` IS NULL;   -- a department without a faculty (should not exist)
ALTER TABLE `sections` MODIFY `code` VARCHAR(20) NOT NULL, ADD UNIQUE KEY `uq_sections_code` (`code`);
ALTER TABLE `sections` MODIFY `status` ENUM('Active','Inactive','Closed') NOT NULL DEFAULT 'Active';

-- Fixed academic levels (not user-managed). Every batch is in one.
CREATE TABLE IF NOT EXISTS `semesters` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name`       VARCHAR(50) NOT NULL,
  `sort_order` TINYINT UNSIGNED NOT NULL,
  `status`     ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_semesters_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO `semesters` (`name`, `sort_order`) VALUES
('Foundation 1', 1), ('Foundation 2', 2),
('Semester 1', 3), ('Semester 2', 4), ('Semester 3', 5), ('Semester 4', 6),
('Semester 5', 7), ('Semester 6', 8), ('Semester 7', 9), ('Semester 8', 10);

-- Batches: belong to a faculty + department + semester. Batch number drives the code (1 -> B1).
CREATE TABLE IF NOT EXISTS `batches` (
  `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `class_id`     INT UNSIGNED NOT NULL COMMENT 'faculty',
  `section_id`   INT UNSIGNED NOT NULL COMMENT 'department',
  `semester_id`  INT UNSIGNED NOT NULL,
  `batch_number` INT UNSIGNED NOT NULL,
  `name`         VARCHAR(30) NOT NULL COMMENT 'e.g. Batch 2024',
  `code`         VARCHAR(10) NOT NULL,
  `status`       ENUM('Active','Inactive','Closed') NOT NULL DEFAULT 'Active',
  `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_batches_number` (`batch_number`),
  UNIQUE KEY `uq_batches_code` (`code`),
  CONSTRAINT `fk_batches_faculty`    FOREIGN KEY (`class_id`)    REFERENCES `classes`(`id`),
  CONSTRAINT `fk_batches_department` FOREIGN KEY (`section_id`)  REFERENCES `sections`(`id`),
  CONSTRAINT `fk_batches_semester`   FOREIGN KEY (`semester_id`) REFERENCES `semesters`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
