-- Students may upload their own profile picture (My Profile); without one the default
-- male / female picture from img/ is shown.
ALTER TABLE students ADD COLUMN photo VARCHAR(150) NULL DEFAULT NULL AFTER gender_checked;
