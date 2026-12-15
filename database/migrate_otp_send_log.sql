-- Sign Up / Forgot Password: one row per code sent by SMS, so each account can be limited to
-- 3 codes a day per purpose with a growing wait (now -> 2 minutes -> 6 minutes).
-- password_resets keeps only the live code, so it cannot be used to count.
CREATE TABLE IF NOT EXISTS otp_send_log (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    purpose VARCHAR(20) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_otp_send_user (user_id, purpose, created_at),
    CONSTRAINT fk_otp_send_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
