-- Candidates > Delete: removing a registered candidate keeps a permanent record of who was
-- removed, by whom, when and why. Each record is printed as a numbered confirmation letter.
CREATE TABLE IF NOT EXISTS candidate_deletions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    letter_no VARCHAR(30) NOT NULL,
    candidate_ref INT UNSIGNED NOT NULL,
    candidate_code VARCHAR(20) NOT NULL,
    student_code VARCHAR(30) NULL,
    candidate_name VARCHAR(100) NOT NULL,
    gender ENUM('Male','Female') NULL,
    class_name VARCHAR(100) NULL,
    position_name VARCHAR(100) NULL,
    election_name VARCHAR(150) NULL,
    photo VARCHAR(255) NULL,
    candidate_profile VARCHAR(255) NULL,
    registered_at DATETIME NULL,
    reason VARCHAR(500) NOT NULL,
    deleted_by INT UNSIGNED NULL,
    deleted_by_name VARCHAR(100) NOT NULL,
    deleted_by_position VARCHAR(60) NULL,
    deleted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_candidate_deletion_letter (letter_no),
    KEY idx_candidate_deletion_date (deleted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
