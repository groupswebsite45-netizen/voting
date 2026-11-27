-- Phone (Hormuud 61/77) replaces email for students; codes are sent by SMS.
-- users.phone already exists (CHAR(9), stored as 61xxxxxxx / 77xxxxxxx).
ALTER TABLE users ADD UNIQUE KEY uq_users_phone (phone);

-- Every SMS the system sends (test mode: the only copy; gateway mode: a log).
CREATE TABLE IF NOT EXISTS sms_outbox (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    phone CHAR(9) NOT NULL,
    message VARCHAR(480) NOT NULL,
    mode ENUM('test','gateway') NOT NULL DEFAULT 'test',
    status ENUM('Test','Sent','Failed') NOT NULL DEFAULT 'Test',
    error VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_sms_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
