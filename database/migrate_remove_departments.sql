-- The system no longer has Departments or Semesters: Faculty -> Batch -> Student.
-- Students are registered with Student ID, Name, Gender, Faculty, Telephone and Batch.

-- students
ALTER TABLE students ADD KEY idx_students_class (class_id);
ALTER TABLE students DROP FOREIGN KEY fk_students_section;
ALTER TABLE students DROP KEY idx_students_class_section, DROP KEY fk_students_section, DROP COLUMN section_id, DROP COLUMN photo;

-- candidates (gender + photo stay on the candidate)
ALTER TABLE candidates DROP FOREIGN KEY fk_candidates_section;
ALTER TABLE candidates DROP KEY fk_candidates_section, DROP COLUMN section_id;

-- batches: belong to a faculty only
ALTER TABLE batches DROP FOREIGN KEY fk_batches_department, DROP FOREIGN KEY fk_batches_semester;
ALTER TABLE batches DROP KEY fk_batches_department, DROP KEY fk_batches_semester, DROP COLUMN section_id, DROP COLUMN semester_id;

-- attendance: one record per student per day
ALTER TABLE attendance ADD KEY idx_attendance_class (class_id), ADD UNIQUE KEY uq_attendance_student_day (student_id, attendance_date);
ALTER TABLE attendance DROP FOREIGN KEY fk_att_section, DROP FOREIGN KEY fk_att_semester;
ALTER TABLE attendance DROP KEY uq_attendance_student_date, DROP KEY idx_attendance_class_section, DROP KEY fk_att_section, DROP KEY idx_attendance_semester,
    DROP COLUMN section_id, DROP COLUMN semester_id;

-- attendance takers are assigned whole faculties
ALTER TABLE attendance_taker_scopes ADD UNIQUE KEY uq_ats_faculty (taker_id, class_id);
ALTER TABLE attendance_taker_scopes DROP FOREIGN KEY fk_ats_section;
ALTER TABLE attendance_taker_scopes DROP KEY uq_ats_pair, DROP KEY fk_ats_section, DROP COLUMN section_id;

DROP TABLE IF EXISTS class_sections;
DROP TABLE IF EXISTS sections;
DROP TABLE IF EXISTS semesters;
