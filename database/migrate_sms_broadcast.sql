-- Send SMS (Social Affairs Officer and Chairperson): a notice to all students, or to chosen
-- faculties and / or batches. Each broadcast keeps its own recipient list (with the final text,
-- e.g. with the student's name filled in) so it is sent in small chunks and can be resumed.
CREATE TABLE IF NOT EXISTS sms_broadcasts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    target_label VARCHAR(255) NOT NULL,
    message VARCHAR(480) NOT NULL,
    total INT UNSIGNED NOT NULL DEFAULT 0,
    sent INT UNSIGNED NOT NULL DEFAULT 0,
    failed INT UNSIGNED NOT NULL DEFAULT 0,
    skipped INT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('Sending','Done','Stopped') NOT NULL DEFAULT 'Sending',
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finished_at DATETIME NULL,
    KEY idx_bc_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sms_broadcast_recipients (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    broadcast_id INT UNSIGNED NOT NULL,
    phone CHAR(9) NOT NULL,
    student_names VARCHAR(255) NOT NULL,
    text VARCHAR(480) NOT NULL,
    status ENUM('Pending','Sent','Failed','Test') NOT NULL DEFAULT 'Pending',
    error VARCHAR(255) NULL,
    sent_at DATETIME NULL,
    KEY idx_bcr_status (broadcast_id, status),
    CONSTRAINT fk_bcr_broadcast FOREIGN KEY (broadcast_id) REFERENCES sms_broadcasts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
