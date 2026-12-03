-- Import real student lists even when some data is not yet correct; the office fixes it later.
-- (Data problems are worked out live from the data; only "gender guessed" has to be stored.)
-- 1) A phone may be shared (siblings) or not yet a 61/77 number: no unique key, room for raw numbers.
ALTER TABLE users DROP KEY uq_users_phone;
ALTER TABLE users MODIFY phone VARCHAR(15) NULL DEFAULT NULL, ADD KEY idx_users_phone (phone);
-- 2) Gender guessed from the first name stays "to check" until the office confirms it.
ALTER TABLE students ADD COLUMN gender_checked TINYINT(1) NOT NULL DEFAULT 1 AFTER gender;
