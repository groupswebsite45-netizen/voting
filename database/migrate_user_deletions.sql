-- Users > Delete: removing a Social Affairs Officer account keeps a permanent record of who was
-- removed, by whom, when and why. Each record is printed as a numbered confirmation letter.
CREATE TABLE IF NOT EXISTS user_deletions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    letter_no VARCHAR(30) NOT NULL,
    user_ref INT UNSIGNED NOT NULL,
    admin_id VARCHAR(30) NULL,
    username VARCHAR(50) NOT NULL,
    full_name VARCHAR(100) NULL,
    position_title VARCHAR(60) NULL,
    phone VARCHAR(16) NULL,
    photo VARCHAR(255) NULL,
    account_created_at DATETIME NULL,
    reason VARCHAR(500) NOT NULL,
    deleted_by INT UNSIGNED NULL,
    deleted_by_name VARCHAR(100) NOT NULL,
    deleted_by_position VARCHAR(60) NULL,
    deleted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_deletion_letter (letter_no),
    KEY idx_user_deletion_date (deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
