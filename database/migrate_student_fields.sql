-- Students are registered with: Student ID, Name, Faculty, Telephone, Batch.
-- Gender and photo now belong to candidates only; the department comes from the batch.
ALTER TABLE students MODIFY gender ENUM('Male','Female') NULL DEFAULT NULL;
-- Voter IDs are sequential: VSNUGM26 + 4 digits (VSNUGM260001, VSNUGM260002, ...).
UPDATE system_settings SET setting_value = 'VSNUGM26' WHERE setting_key = 'voter_id_prefix';
