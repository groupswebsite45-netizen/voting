-- Attendance remembers the student's batch + semester at the time it was marked
-- (students move to a new semester when their batch is promoted; history stays correct).
ALTER TABLE `attendance`
  ADD COLUMN `batch_id` INT UNSIGNED NULL AFTER `section_id`,
  ADD COLUMN `semester_id` INT UNSIGNED NULL AFTER `batch_id`,
  ADD KEY `idx_attendance_batch` (`batch_id`),
  ADD KEY `idx_attendance_semester` (`semester_id`),
  ADD CONSTRAINT `fk_att_batch` FOREIGN KEY (`batch_id`) REFERENCES `batches`(`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_att_semester` FOREIGN KEY (`semester_id`) REFERENCES `semesters`(`id`) ON DELETE SET NULL;

UPDATE `attendance` a JOIN `students` s ON s.id = a.student_id LEFT JOIN `batches` b ON b.id = s.batch_id
SET a.batch_id = s.batch_id, a.semester_id = b.semester_id
WHERE a.batch_id IS NULL;
