-- Student self Sign Up (account activation).
-- A student registered by the office gets a login account that is NOT activated:
-- the student activates it with Sign Up (Student ID + registered email -> email OTP -> own password).
ALTER TABLE `users` ADD COLUMN `activated_at` DATETIME NULL AFTER `must_change_password`;
-- Accounts that already exist keep working.
UPDATE `users` SET `activated_at` = COALESCE(`last_login_at`, `created_at`) WHERE `activated_at` IS NULL;

-- One OTP table for both flows.
ALTER TABLE `password_resets` ADD COLUMN `purpose` ENUM('reset','signup') NOT NULL DEFAULT 'reset' AFTER `user_id`;
