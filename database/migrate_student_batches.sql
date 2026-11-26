-- ============================================================================
-- Migration: link students to a Batch. The student's semester comes from the
-- batch (batches.semester_id), so moving a batch to the next semester moves
-- every student in it. Existing students keep batch_id NULL until edited.
--   "C:\xampp\mysql\bin\mysql.exe" -u root snugm_voting < database\migrate_student_batches.sql
-- ============================================================================
USE `snugm_voting`;
ALTER TABLE `students`
  ADD COLUMN `batch_id` INT UNSIGNED NULL AFTER `section_id`,
  ADD KEY `idx_students_batch` (`batch_id`),
  ADD CONSTRAINT `fk_students_batch` FOREIGN KEY (`batch_id`) REFERENCES `batches`(`id`);
