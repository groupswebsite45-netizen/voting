-- Batch numbers repeat in every faculty (Batch-8 of Science, Batch-8 of Education ...).
-- Unique per faculty; the code carries the faculty code: SC-B8, EDO-B8.
ALTER TABLE batches DROP KEY uq_batches_number, ADD UNIQUE KEY uq_batches_faculty_number (class_id, batch_number);
ALTER TABLE batches MODIFY code VARCHAR(20) NOT NULL;
