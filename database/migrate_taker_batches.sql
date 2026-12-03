-- ---- migrate_taker_batches.sql ----
-- An Attendance Taker covers ONE faculty and either all its batches (batch_id NULL)
-- or chosen batches of it (one row per batch).
ALTER TABLE attendance_taker_scopes
  ADD COLUMN batch_id INT UNSIGNED NULL AFTER class_id,
  ADD UNIQUE KEY uq_ats_scope (taker_id, class_id, batch_id),
  ADD CONSTRAINT fk_ats_batch FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE CASCADE;
ALTER TABLE attendance_taker_scopes DROP KEY uq_ats_faculty;
