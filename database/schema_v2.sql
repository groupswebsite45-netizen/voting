-- ============================================================================
-- SOMALIA NATIONAL UNIVERSITY GALMUDUG BRANCH (SNU-GM)
-- STUDENTS VOTING MANAGEMENT SYSTEM — DATABASE SCHEMA v2
--
-- Based on the approved system architecture:
--   * Hierarchy: Social Affairs Officer > Election Committee Chairperson >
--     Committee Members (task-based) ; Faculty Manager ; Students
--   * Two-level candidate approval: Faculty Clearance -> Committee Final Approval
--   * Permanent Voter ID  SNU26#####  (never changes, never reused)
--   * Secret ballot: participation record and anonymous vote record are separate
--   * No Lecturer role
--
-- Target: MariaDB 10.4+ (XAMPP) / MySQL 8.0+.  Import with the mysql client:
--   "C:\xampp\mysql\bin\mysql.exe" -u root < database\schema_v2.sql
-- (phpMyAdmin also works; it understands the DELIMITER lines.)
--
-- Business rules that the DATABASE itself enforces are marked [DB RULE].
-- Everything else (who may press which button) is enforced in PHP through
-- the permission tables below.
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `snugm_v2` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `snugm_v2`;

SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================================
-- PART 1 — ACCESS CONTROL
-- ============================================================================

-- 1. roles : the five official roles (there is no Lecturer role)
CREATE TABLE `roles` (
  `id`          TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code`        VARCHAR(30)  NOT NULL,
  `name`        VARCHAR(60)  NOT NULL,
  `level`       TINYINT UNSIGNED NOT NULL COMMENT '1 = highest authority',
  `description` VARCHAR(255) DEFAULT NULL,
  UNIQUE KEY `uq_roles_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. users : one login account per person
CREATE TABLE `users` (
  `id`                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `role_id`              TINYINT UNSIGNED NOT NULL,
  `username`             VARCHAR(50)  NOT NULL COMMENT 'Students log in with their Student ID',
  `password_hash`        VARCHAR(255) NOT NULL,
  `full_name`            VARCHAR(150) NOT NULL,
  `email`                VARCHAR(150) DEFAULT NULL,
  `phone`                VARCHAR(20)  DEFAULT NULL,
  `photo`                VARCHAR(150) DEFAULT NULL,
  `status`               ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `must_change_password` TINYINT(1) NOT NULL DEFAULT 1,
  `failed_attempts`      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until`         DATETIME DEFAULT NULL,
  `last_login_at`        DATETIME DEFAULT NULL,
  `created_by`           INT UNSIGNED DEFAULT NULL,
  `created_at`           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role` (`role_id`),
  CONSTRAINT `fk_users_role`    FOREIGN KEY (`role_id`)    REFERENCES `roles`(`id`),
  CONSTRAINT `fk_users_creator` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- permissions : every action the system can authorise.
-- NOTE: there is deliberately NO permission for changing election results.
CREATE TABLE `permissions` (
  `id`          SMALLINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code`        VARCHAR(60)  NOT NULL,
  `module`      VARCHAR(40)  NOT NULL,
  `description` VARCHAR(255) NOT NULL,
  UNIQUE KEY `uq_permissions_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- role_permissions : permissions a role always has
CREATE TABLE `role_permissions` (
  `role_id`       TINYINT UNSIGNED  NOT NULL,
  `permission_id` SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (`role_id`,`permission_id`),
  CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`)       REFERENCES `roles`(`id`)       ON DELETE CASCADE,
  CONSTRAINT `fk_rp_perm` FOREIGN KEY (`permission_id`) REFERENCES `permissions`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- task_permissions : permissions a Committee Member gains ONLY while assigned a task
-- (see committee_assignments). Effective permissions of a member =
--   role_permissions(committee_member)  UNION  task_permissions(active assignments).
CREATE TABLE `task_permissions` (
  `task`          ENUM('registration','attendance','verification','guidance','monitoring','reports') NOT NULL,
  `permission_id` SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (`task`,`permission_id`),
  CONSTRAINT `fk_tp_perm` FOREIGN KEY (`permission_id`) REFERENCES `permissions`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- "Remember me" logins (selector/validator pattern) and password-reset codes
CREATE TABLE `remember_tokens` (
  `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id`        INT UNSIGNED NOT NULL,
  `selector`       VARCHAR(24)  NOT NULL,
  `validator_hash` VARCHAR(255) NOT NULL,
  `expires_at`     DATETIME NOT NULL,
  `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_rt_selector` (`selector`),
  CONSTRAINT `fk_rt_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `password_resets` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id`    INT UNSIGNED NOT NULL,
  `otp_hash`   VARCHAR(255) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `attempts`   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_pr_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `system_settings` (
  `setting_key`   VARCHAR(100) NOT NULL PRIMARY KEY,
  `setting_value` TEXT DEFAULT NULL,
  `updated_by`    INT UNSIGNED DEFAULT NULL,
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_settings_user` FOREIGN KEY (`updated_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- PART 2 — ACADEMIC STRUCTURE
-- ============================================================================

-- 4. faculties ; each faculty has (at most) one Faculty Manager
CREATE TABLE `faculties` (
  `id`              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code`            VARCHAR(10)  NOT NULL,
  `name`            VARCHAR(150) NOT NULL,
  `manager_user_id` INT UNSIGNED DEFAULT NULL COMMENT 'user with role faculty_manager',
  `status`          ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_faculties_code` (`code`),
  UNIQUE KEY `uq_faculties_name` (`name`),
  UNIQUE KEY `uq_faculties_manager` (`manager_user_id`),
  CONSTRAINT `fk_faculties_manager` FOREIGN KEY (`manager_user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. departments ; every department belongs to exactly one faculty
CREATE TABLE `departments` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `faculty_id` INT UNSIGNED NOT NULL,
  `code`       VARCHAR(10)  DEFAULT NULL,
  `name`       VARCHAR(150) NOT NULL,
  `status`     ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_departments_faculty_name` (`faculty_id`,`name`),
  UNIQUE KEY `uq_departments_id_faculty` (`id`,`faculty_id`) COMMENT 'target of the student composite FK',
  CONSTRAINT `fk_departments_faculty` FOREIGN KEY (`faculty_id`) REFERENCES `faculties`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. batches (intake cohorts, e.g. "Batch 2026")
CREATE TABLE `batches` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name`        VARCHAR(50) NOT NULL,
  `intake_year` YEAR NOT NULL,
  `status`      ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  UNIQUE KEY `uq_batches_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. semesters (1 - 8)
CREATE TABLE `semesters` (
  `id`     TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `number` TINYINT UNSIGNED NOT NULL,
  `name`   VARCHAR(30) NOT NULL,
  UNIQUE KEY `uq_semesters_number` (`number`),
  CONSTRAINT `chk_semester_range` CHECK (`number` BETWEEN 1 AND 8)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. students
--   student_id : entered by hand (academic ID)
--   voter_id   : generated by the system, SNU26 + 5 random digits, PERMANENT
CREATE TABLE `students` (
  `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id`       INT UNSIGNED DEFAULT NULL,
  `student_id`    VARCHAR(30)  NOT NULL,
  `voter_id`      VARCHAR(10)  NOT NULL,
  `student_name`  VARCHAR(150) NOT NULL,
  `gender`        ENUM('Male','Female') DEFAULT NULL,
  `telephone`     VARCHAR(20)  NOT NULL,
  `email`         VARCHAR(150) DEFAULT NULL,
  `photo`         VARCHAR(150) DEFAULT NULL,
  `faculty_id`    INT UNSIGNED NOT NULL,
  `department_id` INT UNSIGNED NOT NULL,
  `batch_id`      INT UNSIGNED NOT NULL,
  `semester_id`   TINYINT UNSIGNED NOT NULL,
  `status`        ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `registered_by` INT UNSIGNED DEFAULT NULL,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_students_student_id` (`student_id`),
  UNIQUE KEY `uq_students_voter_id` (`voter_id`),           -- [DB RULE] unique voter id
  UNIQUE KEY `uq_students_email` (`email`),
  UNIQUE KEY `uq_students_user` (`user_id`),
  KEY `idx_students_faculty_dept` (`faculty_id`,`department_id`),
  KEY `idx_students_status` (`status`),
  CONSTRAINT `chk_voter_id_format` CHECK (`voter_id` REGEXP '^SNU26[0-9]{5}$'),   -- [DB RULE]
  CONSTRAINT `fk_students_user`     FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_students_faculty`  FOREIGN KEY (`faculty_id`) REFERENCES `faculties`(`id`),
  -- [DB RULE] the department must belong to the student's faculty
  CONSTRAINT `fk_students_dept`     FOREIGN KEY (`department_id`,`faculty_id`) REFERENCES `departments`(`id`,`faculty_id`),
  CONSTRAINT `fk_students_batch`    FOREIGN KEY (`batch_id`) REFERENCES `batches`(`id`),
  CONSTRAINT `fk_students_semester` FOREIGN KEY (`semester_id`) REFERENCES `semesters`(`id`),
  CONSTRAINT `fk_students_regby`    FOREIGN KEY (`registered_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- PART 3 — ELECTION COMMITTEE
-- ============================================================================

-- 8. committee_members (the Chairperson is also a row here, member_type = chairperson)
CREATE TABLE `committee_members` (
  `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id`      INT UNSIGNED NOT NULL,
  `member_type`  ENUM('chairperson','member') NOT NULL DEFAULT 'member',
  `title`        VARCHAR(80) DEFAULT NULL COMMENT 'e.g. Registration Member',
  `status`       ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `appointed_by` INT UNSIGNED DEFAULT NULL,
  `appointed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  -- [DB RULE] only ONE active Chairperson at a time
  `active_chair_flag` TINYINT AS (IF(`member_type` = 'chairperson' AND `status` = 'Active', 1, NULL)) PERSISTENT,
  UNIQUE KEY `uq_cm_user` (`user_id`),
  UNIQUE KEY `uq_cm_one_active_chair` (`active_chair_flag`),
  CONSTRAINT `fk_cm_user`      FOREIGN KEY (`user_id`)      REFERENCES `users`(`id`),
  CONSTRAINT `fk_cm_appointer` FOREIGN KEY (`appointed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. committee_assignments : the tasks a member is given for one election,
--    optionally limited to one faculty (e.g. attendance desk at FCIT)
CREATE TABLE `committee_assignments` (
  `id`                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `committee_member_id` INT UNSIGNED NOT NULL,
  `election_id`         INT UNSIGNED NOT NULL,
  `task`                ENUM('registration','attendance','verification','guidance','monitoring','reports') NOT NULL,
  `faculty_id`          INT UNSIGNED DEFAULT NULL COMMENT 'NULL = all faculties',
  `status`              ENUM('Active','Revoked') NOT NULL DEFAULT 'Active',
  `assigned_by`         INT UNSIGNED DEFAULT NULL,
  `assigned_at`         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_ca_member_election_task_fac` (`committee_member_id`,`election_id`,`task`,`faculty_id`),
  KEY `idx_ca_election` (`election_id`),
  CONSTRAINT `fk_ca_member`   FOREIGN KEY (`committee_member_id`) REFERENCES `committee_members`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ca_election` FOREIGN KEY (`election_id`) REFERENCES `elections`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ca_faculty`  FOREIGN KEY (`faculty_id`)  REFERENCES `faculties`(`id`),
  CONSTRAINT `fk_ca_assigner` FOREIGN KEY (`assigned_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- PART 4 — ELECTIONS, POSITIONS, CANDIDATES
-- ============================================================================

-- 10. elections
CREATE TABLE `elections` (
  `id`                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `election_code`        VARCHAR(30)  NOT NULL,
  `name`                 VARCHAR(150) NOT NULL,
  `academic_year`        VARCHAR(20)  NOT NULL,
  `description`          TEXT DEFAULT NULL,
  `application_opens_at` DATETIME NOT NULL,
  `application_closes_at` DATETIME NOT NULL,
  `voting_starts_at`     DATETIME NOT NULL,
  `voting_ends_at`       DATETIME NOT NULL,
  `status`               ENUM('Draft','Applications Open','Candidate Review','Scheduled','Voting Open','Voting Closed','Results Published','Cancelled') NOT NULL DEFAULT 'Draft',
  `created_by`           INT UNSIGNED DEFAULT NULL,
  `results_published_by` INT UNSIGNED DEFAULT NULL,
  `results_published_at` DATETIME DEFAULT NULL,
  `created_at`           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_elections_code` (`election_code`),
  KEY `idx_elections_status` (`status`),
  CONSTRAINT `chk_election_windows` CHECK (`application_closes_at` > `application_opens_at`
                                       AND `voting_starts_at` >= `application_closes_at`
                                       AND `voting_ends_at` > `voting_starts_at`),
  CONSTRAINT `fk_elections_creator`   FOREIGN KEY (`created_by`)           REFERENCES `users`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_elections_publisher` FOREIGN KEY (`results_published_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. positions : belong to one election
CREATE TABLE `positions` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `election_id` INT UNSIGNED NOT NULL,
  `name`        VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `seats`       TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `priority`    SMALLINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'ballot order',
  `status`      ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  UNIQUE KEY `uq_positions_election_name` (`election_id`,`name`),
  UNIQUE KEY `uq_positions_id_election` (`id`,`election_id`),
  CONSTRAINT `chk_positions_seats` CHECK (`seats` >= 1),
  CONSTRAINT `fk_positions_election` FOREIGN KEY (`election_id`) REFERENCES `elections`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. candidates : one application per student per election
CREATE TABLE `candidates` (
  `id`                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `candidate_code`        VARCHAR(20)  NOT NULL,
  `election_id`           INT UNSIGNED NOT NULL,
  `position_id`           INT UNSIGNED NOT NULL,
  `student_id`            INT UNSIGNED NOT NULL,
  `platform`              TEXT DEFAULT NULL,
  `photo`                 VARCHAR(150) DEFAULT NULL,
  `status`                ENUM('Draft','Submitted','Faculty Cleared','Faculty Rejected','Committee Reviewed','Approved','Rejected','Withdrawn') NOT NULL DEFAULT 'Draft',
  `submitted_at`          DATETIME DEFAULT NULL,
  `committee_reviewed_by` INT UNSIGNED DEFAULT NULL,
  `committee_reviewed_at` DATETIME DEFAULT NULL,
  `committee_review_note` TEXT DEFAULT NULL,
  `final_decision_by`     INT UNSIGNED DEFAULT NULL COMMENT 'Chairperson',
  `final_decision_at`     DATETIME DEFAULT NULL,
  `rejection_reason`      TEXT DEFAULT NULL,
  `registered_by`         INT UNSIGNED DEFAULT NULL COMMENT 'Registration member, or NULL when the student applied',
  `created_at`            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_candidates_code` (`candidate_code`),
  UNIQUE KEY `uq_candidates_student_election` (`student_id`,`election_id`),   -- [DB RULE] one position per student per election
  UNIQUE KEY `uq_candidates_id_election_position` (`id`,`election_id`,`position_id`),
  KEY `idx_candidates_status` (`status`),
  -- [DB RULE] a rejection must store its reason
  CONSTRAINT `chk_candidates_reject_reason` CHECK (`status` NOT IN ('Rejected','Faculty Rejected') OR `rejection_reason` IS NOT NULL),
  CONSTRAINT `fk_candidates_election` FOREIGN KEY (`election_id`) REFERENCES `elections`(`id`),
  -- [DB RULE] the position must belong to the same election
  CONSTRAINT `fk_candidates_position` FOREIGN KEY (`position_id`,`election_id`) REFERENCES `positions`(`id`,`election_id`),
  CONSTRAINT `fk_candidates_student`  FOREIGN KEY (`student_id`)  REFERENCES `students`(`id`),
  CONSTRAINT `fk_candidates_reviewer` FOREIGN KEY (`committee_reviewed_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_candidates_decider`  FOREIGN KEY (`final_decision_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_candidates_regby`    FOREIGN KEY (`registered_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. candidate_documents : the 4 required documents
CREATE TABLE `candidate_documents` (
  `id`            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `candidate_id`  INT UNSIGNED NOT NULL,
  `document_type` ENUM('application_form','transcript','recommendation_letter','permission_letter') NOT NULL,
  `file_path`     VARCHAR(255) NOT NULL COMMENT 'stored outside the web root, random file name',
  `original_name` VARCHAR(255) NOT NULL,
  `mime_type`     VARCHAR(100) NOT NULL,
  `file_size`     INT UNSIGNED NOT NULL,
  `sha256`        CHAR(64)     NOT NULL,
  `uploaded_by`   INT UNSIGNED DEFAULT NULL,
  `uploaded_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `review_status` ENUM('Pending','Verified','Rejected') NOT NULL DEFAULT 'Pending',
  `reviewed_by`   INT UNSIGNED DEFAULT NULL,
  `reviewed_at`   DATETIME DEFAULT NULL,
  `review_note`   VARCHAR(500) DEFAULT NULL,
  UNIQUE KEY `uq_cd_candidate_type` (`candidate_id`,`document_type`),
  CONSTRAINT `chk_cd_reject_note` CHECK (`review_status` <> 'Rejected' OR `review_note` IS NOT NULL),
  CONSTRAINT `fk_cd_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `candidates`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cd_uploader`  FOREIGN KEY (`uploaded_by`)  REFERENCES `users`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cd_reviewer`  FOREIGN KEY (`reviewed_by`)  REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. faculty_clearances : the Faculty Manager's decision (one per candidacy)
CREATE TABLE `faculty_clearances` (
  `id`                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `candidate_id`        INT UNSIGNED NOT NULL,
  `faculty_id`          INT UNSIGNED NOT NULL,
  `transcript_verified` TINYINT(1) NOT NULL DEFAULT 0,
  `gpa`                 DECIMAL(3,2) DEFAULT NULL,
  `academically_eligible` TINYINT(1) NOT NULL DEFAULT 0,
  `decision`            ENUM('Pending','Cleared','Rejected') NOT NULL DEFAULT 'Pending',
  `reason`              TEXT DEFAULT NULL,
  `decided_by`          INT UNSIGNED DEFAULT NULL COMMENT 'Faculty Manager',
  `decided_at`          DATETIME DEFAULT NULL,
  `created_at`          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_fc_candidate` (`candidate_id`),
  -- [DB RULE] clearance only with a verified transcript + eligibility; rejection needs a reason
  CONSTRAINT `chk_fc_cleared` CHECK (`decision` <> 'Cleared' OR (`transcript_verified` = 1 AND `academically_eligible` = 1)),
  CONSTRAINT `chk_fc_reason`  CHECK (`decision` <> 'Rejected' OR `reason` IS NOT NULL),
  CONSTRAINT `fk_fc_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `candidates`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fc_faculty`   FOREIGN KEY (`faculty_id`)   REFERENCES `faculties`(`id`),
  CONSTRAINT `fk_fc_decider`   FOREIGN KEY (`decided_by`)   REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- PART 5 — ELECTION DAY
-- ============================================================================

-- 15. election_attendance : recorded by the Attendance Member
CREATE TABLE `election_attendance` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `election_id` INT UNSIGNED NOT NULL,
  `student_id`  INT UNSIGNED NOT NULL,
  `status`      ENUM('Present','Absent') NOT NULL,
  `marked_by`   INT UNSIGNED DEFAULT NULL,
  `marked_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_ea_election_student` (`election_id`,`student_id`),
  CONSTRAINT `fk_ea_election` FOREIGN KEY (`election_id`) REFERENCES `elections`(`id`),
  CONSTRAINT `fk_ea_student`  FOREIGN KEY (`student_id`)  REFERENCES `students`(`id`),
  CONSTRAINT `fk_ea_marker`   FOREIGN KEY (`marked_by`)   REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. voter_verifications : identity check by the Verification Member
CREATE TABLE `voter_verifications` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `election_id` INT UNSIGNED NOT NULL,
  `student_id`  INT UNSIGNED NOT NULL,
  `method`      ENUM('Student Card','National ID','Voter ID Card','Other') NOT NULL,
  `status`      ENUM('Verified','Rejected') NOT NULL,
  `note`        VARCHAR(255) DEFAULT NULL,
  `verified_by` INT UNSIGNED DEFAULT NULL,
  `verified_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_vv_election_student` (`election_id`,`student_id`),
  CONSTRAINT `chk_vv_reject_note` CHECK (`status` <> 'Rejected' OR `note` IS NOT NULL),
  CONSTRAINT `fk_vv_election` FOREIGN KEY (`election_id`) REFERENCES `elections`(`id`),
  CONSTRAINT `fk_vv_student`  FOREIGN KEY (`student_id`)  REFERENCES `students`(`id`),
  CONSTRAINT `fk_vv_verifier` FOREIGN KEY (`verified_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- PART 6 — SECRET BALLOT
--   voting_status = WHO voted (record A)    votes = WHAT was voted (record B)
--   There is NO column, key or timestamp that joins the two.
-- ============================================================================

-- 17. voting_status (Voter Participation Record).
--     One row per student per election: the whole ballot (every position) is
--     submitted once, so a second ballot — and so a second vote for any
--     position — is impossible.  [DB RULE]
CREATE TABLE `voting_status` (
  `id`                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `election_id`         INT UNSIGNED NOT NULL,
  `student_id`          INT UNSIGNED NOT NULL,
  `verification_status` ENUM('Verified') NOT NULL DEFAULT 'Verified',
  `positions_voted`     TINYINT UNSIGNED NOT NULL,
  `voted_at`            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_vs_election_student` (`election_id`,`student_id`),
  CONSTRAINT `fk_vs_election` FOREIGN KEY (`election_id`) REFERENCES `elections`(`id`),
  CONSTRAINT `fk_vs_student`  FOREIGN KEY (`student_id`)  REFERENCES `students`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 18. votes (Anonymous Vote Record).
--     * no student column, no timestamp, no auto-increment id
--     * vote_ref / ballot_ref are random 128-bit values made with random_bytes()
--       in PHP and never stored anywhere else, so insert order cannot be used
--       to match a vote to a voting_status row.
CREATE TABLE `votes` (
  `vote_ref`     CHAR(32) NOT NULL PRIMARY KEY,
  `ballot_ref`   CHAR(32) NOT NULL COMMENT 'same value for every position on one ballot',
  `election_id`  INT UNSIGNED NOT NULL,
  `position_id`  INT UNSIGNED NOT NULL,
  `candidate_id` INT UNSIGNED NOT NULL,
  UNIQUE KEY `uq_votes_ballot_position` (`ballot_ref`,`position_id`),   -- [DB RULE] one vote per position per ballot
  KEY `idx_votes_count` (`election_id`,`position_id`,`candidate_id`),
  CONSTRAINT `chk_votes_refs` CHECK (`vote_ref` REGEXP '^[0-9a-f]{32}$' AND `ballot_ref` REGEXP '^[0-9a-f]{32}$'),
  CONSTRAINT `fk_votes_election` FOREIGN KEY (`election_id`) REFERENCES `elections`(`id`),
  -- [DB RULE] the candidate must stand for this position in this election
  CONSTRAINT `fk_votes_candidate` FOREIGN KEY (`candidate_id`,`election_id`,`position_id`)
      REFERENCES `candidates`(`id`,`election_id`,`position_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 19. election_results : counted from `votes`, then certified
CREATE TABLE `election_results` (
  `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `election_id`  INT UNSIGNED NOT NULL,
  `position_id`  INT UNSIGNED NOT NULL,
  `candidate_id` INT UNSIGNED NOT NULL,
  `total_votes`  INT UNSIGNED NOT NULL,
  `rank_no`      SMALLINT UNSIGNED NOT NULL,
  `is_winner`    TINYINT(1) NOT NULL DEFAULT 0,
  `status`       ENUM('Provisional','Certified') NOT NULL DEFAULT 'Provisional',
  `counted_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `certified_by` INT UNSIGNED DEFAULT NULL,
  `certified_at` DATETIME DEFAULT NULL,
  UNIQUE KEY `uq_er_election_candidate` (`election_id`,`candidate_id`),
  KEY `idx_er_position` (`election_id`,`position_id`),
  CONSTRAINT `chk_er_certified` CHECK (`status` <> 'Certified' OR (`certified_by` IS NOT NULL AND `certified_at` IS NOT NULL)),
  CONSTRAINT `fk_er_candidate` FOREIGN KEY (`candidate_id`,`election_id`,`position_id`)
      REFERENCES `candidates`(`id`,`election_id`,`position_id`),
  CONSTRAINT `fk_er_certifier` FOREIGN KEY (`certified_by`) REFERENCES `users`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 20. audit_logs : append-only record of what users did.
--     NEVER write a voter's candidate choice here.
CREATE TABLE `audit_logs` (
  `id`          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id`     INT UNSIGNED DEFAULT NULL,
  `role_code`   VARCHAR(30)  DEFAULT NULL,
  `action`      VARCHAR(60)  NOT NULL COMMENT 'e.g. student.register, candidate.approve',
  `entity_type` VARCHAR(40)  DEFAULT NULL,
  `entity_id`   VARCHAR(40)  DEFAULT NULL,
  `details`     LONGTEXT     DEFAULT NULL,
  `ip_address`  VARCHAR(45)  DEFAULT NULL,
  `user_agent`  VARCHAR(255) DEFAULT NULL,
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_audit_user` (`user_id`),
  KEY `idx_audit_entity` (`entity_type`,`entity_id`),
  KEY `idx_audit_created` (`created_at`),
  CONSTRAINT `chk_audit_details_json` CHECK (`details` IS NULL OR JSON_VALID(`details`)),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- PART 7 — TRIGGERS  (rules the database refuses to break, whatever the PHP does)
-- ============================================================================
DELIMITER $$

-- [DB RULE] Voter ID is permanent: it can never be changed.
CREATE TRIGGER `trg_students_voter_id_permanent` BEFORE UPDATE ON `students`
FOR EACH ROW
BEGIN
  IF NEW.voter_id <> OLD.voter_id THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Voter ID is permanent and cannot be changed.';
  END IF;
END$$

-- [DB RULE] Students are never deleted (so a Voter ID is never freed for someone else).
CREATE TRIGGER `trg_students_no_delete` BEFORE DELETE ON `students`
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Students cannot be deleted. Set the status to Inactive instead.';
END$$

-- [DB RULE] A candidate cannot be created already approved.
CREATE TRIGGER `trg_candidates_insert_status` BEFORE INSERT ON `candidates`
FOR EACH ROW
BEGIN
  IF NEW.status IN ('Faculty Cleared','Committee Reviewed','Approved') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'A new candidacy must start as Draft or Submitted.';
  END IF;
END$$

-- [DB RULE] Final approval needs: Faculty Clearance = Cleared, all 4 documents
-- Verified, a recorded decider. A faculty-rejected application cannot be approved.
CREATE TRIGGER `trg_candidates_approval_gate` BEFORE UPDATE ON `candidates`
FOR EACH ROW
BEGIN
  IF NEW.status = 'Approved' AND OLD.status <> 'Approved' THEN
    IF NOT EXISTS (SELECT 1 FROM faculty_clearances fc WHERE fc.candidate_id = NEW.id AND fc.decision = 'Cleared') THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Final approval requires Faculty Clearance.';
    END IF;
    IF (SELECT COUNT(*) FROM candidate_documents cd WHERE cd.candidate_id = NEW.id AND cd.review_status = 'Verified') < 4 THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Final approval requires all 4 documents to be verified.';
    END IF;
    IF NEW.final_decision_by IS NULL THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Final approval must record who approved it.';
    END IF;
  END IF;
END$$

-- [DB RULE] A student may only cast a ballot after election attendance (Present)
-- and identity verification (Verified), and only while that student is Active.
CREATE TRIGGER `trg_voting_status_gate` BEFORE INSERT ON `voting_status`
FOR EACH ROW
BEGIN
  IF NOT EXISTS (SELECT 1 FROM election_attendance ea
                 WHERE ea.election_id = NEW.election_id AND ea.student_id = NEW.student_id AND ea.status = 'Present') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Student has no Present election attendance and cannot vote.';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM voter_verifications vv
                 WHERE vv.election_id = NEW.election_id AND vv.student_id = NEW.student_id AND vv.status = 'Verified') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Student identity has not been verified and cannot vote.';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM students s WHERE s.id = NEW.student_id AND s.status = 'Active') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Inactive students cannot vote.';
  END IF;
END$$

-- [DB RULE] Votes only for Approved candidates.
CREATE TRIGGER `trg_votes_approved_candidate` BEFORE INSERT ON `votes`
FOR EACH ROW
BEGIN
  IF NOT EXISTS (SELECT 1 FROM candidates c WHERE c.id = NEW.candidate_id AND c.status = 'Approved') THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Votes can only be cast for approved candidates.';
  END IF;
END$$

-- [DB RULE] Cast votes and participation records can never be edited or deleted.
CREATE TRIGGER `trg_votes_no_update` BEFORE UPDATE ON `votes`
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cast votes cannot be changed.';
END$$

CREATE TRIGGER `trg_votes_no_delete` BEFORE DELETE ON `votes`
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cast votes cannot be deleted.';
END$$

CREATE TRIGGER `trg_voting_status_no_update` BEFORE UPDATE ON `voting_status`
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Voting records cannot be changed.';
END$$

CREATE TRIGGER `trg_voting_status_no_delete` BEFORE DELETE ON `voting_status`
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Voting records cannot be deleted.';
END$$

-- [DB RULE] Certified results are frozen.
CREATE TRIGGER `trg_results_certified_update` BEFORE UPDATE ON `election_results`
FOR EACH ROW
BEGIN
  IF OLD.status = 'Certified' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Certified results cannot be changed.';
  END IF;
END$$

CREATE TRIGGER `trg_results_certified_delete` BEFORE DELETE ON `election_results`
FOR EACH ROW
BEGIN
  IF OLD.status = 'Certified' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Certified results cannot be deleted.';
  END IF;
END$$

-- [DB RULE] The audit log is append-only.
CREATE TRIGGER `trg_audit_no_update` BEFORE UPDATE ON `audit_logs`
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit logs cannot be changed.';
END$$

CREATE TRIGGER `trg_audit_no_delete` BEFORE DELETE ON `audit_logs`
FOR EACH ROW
BEGIN
  SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Audit logs cannot be deleted.';
END$$

DELIMITER ;

-- ============================================================================
-- PART 8 — SEED DATA (roles, permissions, matrix, semesters, settings, first account)
-- ============================================================================

INSERT INTO `roles` (`id`,`code`,`name`,`level`,`description`) VALUES
(1,'social_affairs','Social Affairs Officer',1,'Highest authority: oversees the whole system and process'),
(2,'chairperson','Election Committee Chairperson',2,'Leads the committee; final candidate approval'),
(3,'committee_member','Election Committee Member',3,'Works only on the tasks assigned to them'),
(4,'faculty_manager','Faculty Manager',3,'Academic verification and Faculty Clearance for one faculty'),
(5,'student','Student',4,'Registered student, voter, and (if approved) candidate');

INSERT INTO `permissions` (`code`,`module`,`description`) VALUES
-- system administration
('users.manage','System','Create/disable staff accounts and assign roles'),
('settings.manage','System','Edit system settings'),
('audit.view','System','Read the audit log'),
('backup.run','System','Run / download database backups'),
('faculties.manage','Academic','Manage faculties, departments, batches, semesters'),
-- committee
('committee.view','Committee','View committee members'),
('committee.manage','Committee','Appoint/remove members and assign tasks'),
-- students
('students.view','Students','View student records'),
('students.register','Students','Register / edit students (Voter ID is generated)'),
-- candidates
('candidates.view','Candidates','View candidate applications'),
('candidates.register','Candidates','Register a candidate application for a student'),
('candidates.review','Candidates','Review candidate documents and eligibility'),
('candidates.final_approve','Candidates','Approve or reject a candidate (final decision)'),
('clearance.decide','Candidates','Verify transcript and give/refuse Faculty Clearance'),
-- elections
('elections.manage','Elections','Create elections, positions and schedule'),
('elections.monitor','Elections','Watch turnout and progress during voting'),
-- election day
('attendance.mark','Election Day','Record election-day attendance'),
('verification.perform','Election Day','Verify voter identity'),
('guidance.assist','Election Day','Look up a voter and direct them to voting'),
-- results & reports
('reports.view','Reports','View and export election reports'),
('results.count','Results','Count votes into provisional results after voting closes'),
('results.certify','Results','Certify and publish the final results'),
-- student self-service
('self.profile','Student','View own profile and Voter ID'),
('self.vote','Student','Cast own ballot'),
('self.apply','Student','Apply as a candidate and upload own documents');

-- role -> permissions (the Role-Permission Matrix; see docs/SNUGM_V2_DESIGN.md)
INSERT INTO `role_permissions` (`role_id`,`permission_id`)
SELECT 1, id FROM permissions WHERE code IN
 ('users.manage','settings.manage','audit.view','backup.run','faculties.manage',
  'committee.view','committee.manage','students.view','students.register',
  'candidates.view','elections.manage','elections.monitor','reports.view',
  'results.count','results.certify');

INSERT INTO `role_permissions` (`role_id`,`permission_id`)
SELECT 2, id FROM permissions WHERE code IN
 ('committee.view','committee.manage','students.view','students.register',
  'candidates.view','candidates.register','candidates.review','candidates.final_approve',
  'elections.monitor','attendance.mark','verification.perform','guidance.assist',
  'reports.view','results.count');

INSERT INTO `role_permissions` (`role_id`,`permission_id`)
SELECT 3, id FROM permissions WHERE code IN ('committee.view','candidates.view','candidates.review');

INSERT INTO `role_permissions` (`role_id`,`permission_id`)
SELECT 4, id FROM permissions WHERE code IN ('students.view','candidates.view','clearance.decide');

INSERT INTO `role_permissions` (`role_id`,`permission_id`)
SELECT 5, id FROM permissions WHERE code IN ('self.profile','self.vote','self.apply');

-- task -> permissions (extra rights a Committee Member gets only while assigned)
INSERT INTO `task_permissions` (`task`,`permission_id`)
SELECT 'registration', id FROM permissions WHERE code IN ('students.view','students.register','candidates.register');
INSERT INTO `task_permissions` (`task`,`permission_id`)
SELECT 'attendance',   id FROM permissions WHERE code IN ('students.view','attendance.mark');
INSERT INTO `task_permissions` (`task`,`permission_id`)
SELECT 'verification', id FROM permissions WHERE code IN ('students.view','verification.perform');
INSERT INTO `task_permissions` (`task`,`permission_id`)
SELECT 'guidance',     id FROM permissions WHERE code IN ('guidance.assist');
INSERT INTO `task_permissions` (`task`,`permission_id`)
SELECT 'monitoring',   id FROM permissions WHERE code IN ('elections.monitor');
INSERT INTO `task_permissions` (`task`,`permission_id`)
SELECT 'reports',      id FROM permissions WHERE code IN ('reports.view');

INSERT INTO `semesters` (`number`,`name`) VALUES
(1,'Semester 1'),(2,'Semester 2'),(3,'Semester 3'),(4,'Semester 4'),
(5,'Semester 5'),(6,'Semester 6'),(7,'Semester 7'),(8,'Semester 8');

INSERT INTO `system_settings` (`setting_key`,`setting_value`) VALUES
('school_name','Somali National University Galmudug Branch'),
('school_short_name','SNU-GM'),
('school_address','Galmudug State, Somalia'),
('school_logo','snugm_logo.png'),
('voter_id_prefix','SNU26'),
('voter_id_digits','5'),
('candidate_code_prefix','SNUC26'),
('required_candidate_documents','application_form,transcript,recommendation_letter,permission_letter');

-- First account: Social Affairs Officer
-- username: socialaffairs   password: Admin@12345   (must be changed at first login)
INSERT INTO `users` (`role_id`,`username`,`password_hash`,`full_name`,`status`,`must_change_password`) VALUES
(1,'socialaffairs','$2y$10$dErr5V.UliAaXC1DBNoPuOVzxka0jcD16VKfB2iq3fzVzpyMjfDZm','Social Affairs Officer','Active',1);
