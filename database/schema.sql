-- ============================================================
-- Somali National University Galmudug Branch
-- STUDENTS VOTING MANAGEMENT SYSTEM
-- Database Schema  (Social Affairs Officer, Students; Attendance Takers are students)
--
-- Naming note: for compatibility with the application code the tables keep
-- their original names:  classes = Faculties,  sections = Departments,
-- class_sections = which Departments belong to which Faculty.
-- Attendance Takers are students (attendance_takers); role admin = Social Affairs Officer.
-- ============================================================

CREATE DATABASE IF NOT EXISTS `snugm_voting` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `snugm_voting`;

SET FOREIGN_KEY_CHECKS = 0;

-- ------------------------------------------------------------
-- users : login accounts for all 3 roles
-- ------------------------------------------------------------
CREATE TABLE `users` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `admin_id` VARCHAR(30) DEFAULT NULL,
  `username` VARCHAR(50) NOT NULL,
  `full_name` VARCHAR(100) DEFAULT NULL,
  `position_title` VARCHAR(60) DEFAULT NULL,
  `email` VARCHAR(100) DEFAULT NULL,
  `phone` CHAR(9) DEFAULT NULL,
  `photo` VARCHAR(150) DEFAULT NULL,
  `password` VARCHAR(255) NOT NULL,
  `role` ENUM('admin','student') NOT NULL,
  `status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `failed_attempts` INT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until` DATETIME DEFAULT NULL,
  `must_change_password` TINYINT(1) NOT NULL DEFAULT 0,
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_users_admin_id` (`admin_id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- remember_tokens : "Remember Me" persistent login (selector/validator pattern)
-- ------------------------------------------------------------
CREATE TABLE `remember_tokens` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `selector` VARCHAR(24) NOT NULL,
  `validator_hash` VARCHAR(255) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_selector` (`selector`),
  KEY `idx_remember_user` (`user_id`),
  CONSTRAINT `fk_remember_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- password_resets : one-time codes (OTP) emailed for "Forgot Password"
-- ------------------------------------------------------------
CREATE TABLE `password_resets` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `otp_hash` VARCHAR(255) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_pr_user` (`user_id`),
  CONSTRAINT `fk_pr_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- classes = FACULTIES (e.g. Faculty of Computing & IT, code FCIT)
-- ------------------------------------------------------------
CREATE TABLE `classes` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(10) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_classes_code` (`code`),
  UNIQUE KEY `uq_classes_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- sections = DEPARTMENTS (e.g. Computer Science)
-- ------------------------------------------------------------
CREATE TABLE `sections` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_sections_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- class_sections : which sections exist under which class (relational)
-- ------------------------------------------------------------
CREATE TABLE `class_sections` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `class_id` INT UNSIGNED NOT NULL,
  `section_id` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_class_section` (`class_id`,`section_id`),
  CONSTRAINT `fk_cs_class` FOREIGN KEY (`class_id`) REFERENCES `classes`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cs_section` FOREIGN KEY (`section_id`) REFERENCES `sections`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- students (voters)
-- ------------------------------------------------------------
CREATE TABLE `students` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `voter_id` VARCHAR(20) NOT NULL,
  `student_id` VARCHAR(30) NOT NULL,
  `student_name` VARCHAR(100) NOT NULL,
  `gender` ENUM('Male','Female') NOT NULL DEFAULT 'Male',
  `class_id` INT UNSIGNED NOT NULL,
  `section_id` INT UNSIGNED NOT NULL,
  `status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `photo` VARCHAR(150) DEFAULT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_students_voter_id` (`voter_id`),
  UNIQUE KEY `uq_students_student_id` (`student_id`),
  UNIQUE KEY `uq_students_user_id` (`user_id`),
  KEY `idx_students_class_section` (`class_id`,`section_id`),
  KEY `idx_students_status` (`status`),
  CONSTRAINT `fk_students_class` FOREIGN KEY (`class_id`) REFERENCES `classes`(`id`),
  CONSTRAINT `fk_students_section` FOREIGN KEY (`section_id`) REFERENCES `sections`(`id`),
  CONSTRAINT `fk_students_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- attendance (recorded by the Social Affairs Officer or an Attendance Taker for their assigned faculty/department)
-- ------------------------------------------------------------
CREATE TABLE `attendance` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `student_id` INT UNSIGNED NOT NULL,
  `marked_by` INT UNSIGNED DEFAULT NULL,
  `class_id` INT UNSIGNED NOT NULL,
  `section_id` INT UNSIGNED NOT NULL,
  `attendance_date` DATE NOT NULL,
  `status` ENUM('Present','Absent','Excused','Late') NOT NULL DEFAULT 'Absent',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_attendance_student_date` (`student_id`,`attendance_date`,`class_id`,`section_id`),
  KEY `idx_attendance_date` (`attendance_date`),
  KEY `idx_attendance_marked_by` (`marked_by`),
  KEY `idx_attendance_class_section` (`class_id`,`section_id`),
  CONSTRAINT `fk_att_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_att_marked_by` FOREIGN KEY (`marked_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_att_class` FOREIGN KEY (`class_id`) REFERENCES `classes`(`id`),
  CONSTRAINT `fk_att_section` FOREIGN KEY (`section_id`) REFERENCES `sections`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- positions (Student Union President, Vice President, ...) — a student votes
-- once PER POSITION per election, not once per election overall.
-- ------------------------------------------------------------
CREATE TABLE `positions` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `position_id` VARCHAR(50) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `academic_year` VARCHAR(20) NOT NULL DEFAULT '2026-2027',
  `priority` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_positions_position_id` (`position_id`),
  UNIQUE KEY `uq_positions_name_year` (`name`,`academic_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- elections
-- ------------------------------------------------------------
CREATE TABLE `elections` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `election_id` VARCHAR(50) NOT NULL,
  `election_name` VARCHAR(150) NOT NULL,
  `election_year` YEAR NOT NULL,
  `academic_year` VARCHAR(20) NOT NULL DEFAULT '',
  `description` TEXT DEFAULT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `status` ENUM('Draft','Scheduled','Active','Closed','Cancelled') NOT NULL DEFAULT 'Draft',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_elections_election_id` (`election_id`),
  KEY `idx_election_status` (`status`),
  CONSTRAINT `fk_election_creator` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  CONSTRAINT `chk_election_dates` CHECK (`end_date` >= `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- election_positions : which positions are contested in which election
-- ------------------------------------------------------------
CREATE TABLE `election_positions` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `election_id` INT UNSIGNED NOT NULL,
  `position_id` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_election_position` (`election_id`,`position_id`),
  CONSTRAINT `fk_ep_election` FOREIGN KEY (`election_id`) REFERENCES `elections`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ep_position` FOREIGN KEY (`position_id`) REFERENCES `positions`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- candidates : each candidate is an existing student; they log in as that student
-- (no separate candidate account) and see their own votes under "My Votes".
-- ------------------------------------------------------------
CREATE TABLE `candidates` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `candidate_id` VARCHAR(20) NOT NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `election_id` INT UNSIGNED NOT NULL,
  `position_id` INT UNSIGNED NOT NULL,
  `position` VARCHAR(50) DEFAULT NULL,
  `candidate_name` VARCHAR(100) NOT NULL,
  `gender` ENUM('Male','Female') NOT NULL DEFAULT 'Male',
  `class_id` INT UNSIGNED NOT NULL,
  `section_id` INT UNSIGNED NOT NULL,
  `photo` VARCHAR(150) DEFAULT NULL,
  `candidate_profile` VARCHAR(255) DEFAULT NULL,
  `platform` TEXT DEFAULT NULL,
  `status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_candidates_candidate_id` (`candidate_id`),
  UNIQUE KEY `uq_candidate_student_election` (`student_id`,`election_id`),
  KEY `idx_candidates_election` (`election_id`),
  KEY `idx_candidates_position` (`position_id`),
  KEY `idx_candidates_status` (`status`),
  CONSTRAINT `fk_candidates_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_candidates_election` FOREIGN KEY (`election_id`) REFERENCES `elections`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_candidates_position` FOREIGN KEY (`position_id`) REFERENCES `positions`(`id`),
  CONSTRAINT `fk_candidates_class` FOREIGN KEY (`class_id`) REFERENCES `classes`(`id`),
  CONSTRAINT `fk_candidates_section` FOREIGN KEY (`section_id`) REFERENCES `sections`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- votes  (UNIQUE(election_id, student_id, position_id) is the mandatory
-- one-vote-per-position guard — a student votes once per position, and
-- can vote for multiple different positions in the same election.)
-- ------------------------------------------------------------
CREATE TABLE `votes` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `election_id` INT UNSIGNED NOT NULL,
  `position_id` INT UNSIGNED NOT NULL,
  `voter_id` VARCHAR(20) NOT NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `candidate_id` INT UNSIGNED NOT NULL,
  `voted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_election_student_position` (`election_id`,`student_id`,`position_id`),
  KEY `idx_votes_candidate` (`candidate_id`),
  KEY `idx_votes_position` (`position_id`),
  CONSTRAINT `fk_votes_election` FOREIGN KEY (`election_id`) REFERENCES `elections`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_votes_position` FOREIGN KEY (`position_id`) REFERENCES `positions`(`id`),
  CONSTRAINT `fk_votes_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_votes_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `candidates`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- attendance_takers : STUDENTS on the Election Committee who take attendance.
-- They log in with their own student account (no separate login).
-- ------------------------------------------------------------
CREATE TABLE `attendance_takers` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `taker_code` VARCHAR(20) NOT NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `status`     ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_at_code` (`taker_code`),
  UNIQUE KEY `uq_at_student` (`student_id`),
  CONSTRAINT `fk_at_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_at_creator` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- attendance_taker_scopes : the faculty/department pairs an attendance taker covers
CREATE TABLE `attendance_taker_scopes` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `taker_id`   INT UNSIGNED NOT NULL,
  `class_id`   INT UNSIGNED NOT NULL,
  `section_id` INT UNSIGNED NOT NULL,
  UNIQUE KEY `uq_ats_pair` (`taker_id`,`class_id`,`section_id`),
  CONSTRAINT `fk_ats_taker`   FOREIGN KEY (`taker_id`)   REFERENCES `attendance_takers`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ats_class`   FOREIGN KEY (`class_id`)   REFERENCES `classes`(`id`),
  CONSTRAINT `fk_ats_section` FOREIGN KEY (`section_id`) REFERENCES `sections`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- system_settings
-- ------------------------------------------------------------
CREATE TABLE `system_settings` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `setting_key` VARCHAR(100) NOT NULL,
  `setting_value` TEXT DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_settings_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- SEED DATA (default structure — edit from Admin > Faculties & Departments)
-- The faculties/departments below are a STARTING SAMPLE. Replace them with
-- the Galmudug Branch's real faculties and departments.
-- ============================================================

INSERT INTO `classes` (`code`,`name`) VALUES
('FCIT','Faculty of Computing & IT'),
('FEM','Faculty of Economics & Management'),
('FEDU','Faculty of Education'),
('FHS','Faculty of Health Sciences'),
('FLAW','Faculty of Law & Sharia'),
('FAGR','Faculty of Agriculture & Veterinary');

INSERT INTO `sections` (`name`) VALUES
('Computer Science'),('Information Technology'),
('Business Administration'),('Accounting & Finance'),('Economics'),
('Arts Education'),('Science Education'),
('Nursing & Midwifery'),('Public Health'),
('Law'),('Sharia & Islamic Studies'),
('Agriculture'),('Veterinary Medicine');

INSERT INTO `class_sections` (`class_id`,`section_id`)
SELECT c.id, s.id FROM `classes` c JOIN `sections` s ON
  (c.code='FCIT' AND s.name IN ('Computer Science','Information Technology')) OR
  (c.code='FEM'  AND s.name IN ('Business Administration','Accounting & Finance','Economics')) OR
  (c.code='FEDU' AND s.name IN ('Arts Education','Science Education')) OR
  (c.code='FHS'  AND s.name IN ('Nursing & Midwifery','Public Health')) OR
  (c.code='FLAW' AND s.name IN ('Law','Sharia & Islamic Studies')) OR
  (c.code='FAGR' AND s.name IN ('Agriculture','Veterinary Medicine'));

INSERT INTO `positions` (`position_id`,`name`,`academic_year`,`priority`) VALUES
('SNUGM-POS-269292','Student Union President','2026-2027',1),
('SNUGM-POS-267211','Vice President','2026-2027',2),
('SNUGM-POS-265130','Secretary General','2026-2027',3),
('SNUGM-POS-263049','Finance Secretary','2026-2027',4);

INSERT INTO `system_settings` (`setting_key`,`setting_value`) VALUES
('school_name','Somali National University Galmudug Branch'),
('school_short_name','SNU-GM'),
('school_address','Galmudug State, Somalia'),
('school_phone',''),
('school_email',''),
('default_academic_year','2026'),
('voter_id_prefix','SNU26'),
('candidate_id_prefix','SNUC26'),
('school_logo','snugm_logo.png');

-- Initial Admin account (username: admin / password: Admin@12345) — must change on first login
INSERT INTO `users` (`admin_id`,`username`,`full_name`,`email`,`password`,`role`,`status`,`must_change_password`) VALUES
('SNUGM-AD265214','admin','Social Affairs Officer',NULL,'$2y$10$dErr5V.UliAaXC1DBNoPuOVzxka0jcD16VKfB2iq3fzVzpyMjfDZm','admin','Active',1);

-- ============================================================
-- DEMO / TEST DATA (safe to delete before production use)
-- ============================================================

-- Demo students / voters (login = Student ID, seed password: Student@123)
INSERT INTO `users` (`username`,`email`,`password`,`role`,`status`,`must_change_password`) VALUES
('SNU2026001',NULL,'$2y$10$aemhR3ap6oggM3cfliMdkeJ3ccoBHxCfhpa4KKNfGfXwFveLiwyXi','student','Active',1),
('SNU2026002',NULL,'$2y$10$aemhR3ap6oggM3cfliMdkeJ3ccoBHxCfhpa4KKNfGfXwFveLiwyXi','student','Active',1),
('SNU2026003',NULL,'$2y$10$aemhR3ap6oggM3cfliMdkeJ3ccoBHxCfhpa4KKNfGfXwFveLiwyXi','student','Active',1),
('SNU2026004',NULL,'$2y$10$aemhR3ap6oggM3cfliMdkeJ3ccoBHxCfhpa4KKNfGfXwFveLiwyXi','student','Active',1);

INSERT INTO `students` (`voter_id`,`student_id`,`student_name`,`gender`,`class_id`,`section_id`,`status`,`user_id`)
SELECT 'SNU26124701','SNU2026001','Ahmed Jama','Male', c.id, s.id, 'Active', (SELECT id FROM users WHERE username='SNU2026001')
FROM classes c, sections s WHERE c.code='FCIT' AND s.name='Computer Science';

INSERT INTO `students` (`voter_id`,`student_id`,`student_name`,`gender`,`class_id`,`section_id`,`status`,`user_id`)
SELECT 'SNU26583102','SNU2026002','Hassan Ali','Male', c.id, s.id, 'Active', (SELECT id FROM users WHERE username='SNU2026002')
FROM classes c, sections s WHERE c.code='FCIT' AND s.name='Information Technology';

INSERT INTO `students` (`voter_id`,`student_id`,`student_name`,`gender`,`class_id`,`section_id`,`status`,`user_id`)
SELECT 'SNU26940203','SNU2026003','Abdi Noor','Male', c.id, s.id, 'Active', (SELECT id FROM users WHERE username='SNU2026003')
FROM classes c, sections s WHERE c.code='FEM' AND s.name='Business Administration';

INSERT INTO `students` (`voter_id`,`student_id`,`student_name`,`gender`,`class_id`,`section_id`,`status`,`user_id`)
SELECT 'SNU26371504','SNU2026004','Faduma Yusuf','Female', c.id, s.id, 'Active', (SELECT id FROM users WHERE username='SNU2026004')
FROM classes c, sections s WHERE c.code='FHS' AND s.name='Public Health';

-- Today's attendance demo (present so the demo vote flow works end-to-end)
INSERT INTO `attendance` (`student_id`,`marked_by`,`class_id`,`section_id`,`attendance_date`,`status`)
SELECT st.id, (SELECT id FROM users WHERE username='admin'), st.class_id, st.section_id, CURDATE(), 'Present'
FROM students st;

-- Demo election (Active, open for 21 days from import)
INSERT INTO `elections` (`election_id`,`election_name`,`election_year`,`academic_year`,`description`,`start_date`,`end_date`,`status`,`created_by`)
VALUES ('SNUGM-EL269145', 'SNU GALMUDUG STUDENT UNION ELECTION 2026', 2026, '2026-2027', 'Annual Student Union leadership election for academic year 2026-2027.',
        CURDATE(), DATE_ADD(CURDATE(), INTERVAL 21 DAY), 'Active',
        (SELECT id FROM users WHERE username='admin'));

INSERT INTO `election_positions` (`election_id`,`position_id`) SELECT e.id, p.id FROM `elections` e, `positions` p;

-- Demo candidates: Ahmed Jama & Abdi Noor run for President; Faduma Yusuf runs for Vice President.
INSERT INTO `candidates` (`candidate_id`,`student_id`,`election_id`,`position_id`,`position`,`candidate_name`,`gender`,`candidate_profile`,`class_id`,`section_id`,`status`)
SELECT 'SNUC261247', st.id, e.id, (SELECT id FROM positions WHERE name='Student Union President'), 'Student Union President', st.student_name, st.gender, IF(st.gender='Female','img/candidate_female_profile.png','img/candidate_male_profile.png'), st.class_id, st.section_id, 'Active'
FROM students st, elections e WHERE st.student_id='SNU2026001' AND e.status='Active' LIMIT 1;

INSERT INTO `candidates` (`candidate_id`,`student_id`,`election_id`,`position_id`,`position`,`candidate_name`,`gender`,`candidate_profile`,`class_id`,`section_id`,`status`)
SELECT 'SNUC265831', st.id, e.id, (SELECT id FROM positions WHERE name='Student Union President'), 'Student Union President', st.student_name, st.gender, IF(st.gender='Female','img/candidate_female_profile.png','img/candidate_male_profile.png'), st.class_id, st.section_id, 'Active'
FROM students st, elections e WHERE st.student_id='SNU2026003' AND e.status='Active' LIMIT 1;

INSERT INTO `candidates` (`candidate_id`,`student_id`,`election_id`,`position_id`,`position`,`candidate_name`,`gender`,`candidate_profile`,`class_id`,`section_id`,`status`)
SELECT 'SNUC263715', st.id, e.id, (SELECT id FROM positions WHERE name='Vice President'), 'Vice President', st.student_name, st.gender, IF(st.gender='Female','img/candidate_female_profile.png','img/candidate_male_profile.png'), st.class_id, st.section_id, 'Active'
FROM students st, elections e WHERE st.student_id='SNU2026004' AND e.status='Active' LIMIT 1;

-- Demo Attendance Taker: student SNU2026002 (Hassan Ali, FCIT / Information Technology) takes attendance for
-- FCIT Computer Science + Information Technology. He logs in with his own student account (SNU2026002 / Student@123).
INSERT INTO `attendance_takers` (`taker_code`,`student_id`,`status`,`created_by`)
SELECT 'SNUAT264821', s.id, 'Active', (SELECT id FROM users WHERE username='admin') FROM students s WHERE s.student_id='SNU2026002';
INSERT INTO `attendance_taker_scopes` (`taker_id`,`class_id`,`section_id`)
SELECT at.id, c.id, sec.id FROM attendance_takers at, classes c, sections sec
WHERE at.taker_code='SNUAT264821' AND c.code='FCIT' AND sec.name IN ('Computer Science','Information Technology');

-- ============================================================
-- ORGANIZATION: department codes, semesters, batches (see migrate_organization.sql)
-- ============================================================
-- Departments get an automatic code: faculty code + 2-digit number (FCIT01, FCIT02, …)
ALTER TABLE `sections` ADD COLUMN `code` VARCHAR(20) NULL AFTER `name`;
UPDATE `sections` s
JOIN (SELECT cs.section_id,
             CONCAT(c.code, LPAD(ROW_NUMBER() OVER (PARTITION BY cs.class_id ORDER BY cs.section_id), 2, '0')) AS new_code
      FROM class_sections cs JOIN classes c ON c.id = cs.class_id) x ON x.section_id = s.id
SET s.code = x.new_code;
UPDATE `sections` SET `code` = CONCAT('DEP', LPAD(`id`, 3, '0')) WHERE `code` IS NULL;   -- a department without a faculty (should not exist)
ALTER TABLE `sections` MODIFY `code` VARCHAR(20) NOT NULL, ADD UNIQUE KEY `uq_sections_code` (`code`);
ALTER TABLE `sections` MODIFY `status` ENUM('Active','Inactive','Closed') NOT NULL DEFAULT 'Active';

-- Fixed academic levels (not user-managed). Every batch is in one.
CREATE TABLE IF NOT EXISTS `semesters` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name`       VARCHAR(50) NOT NULL,
  `sort_order` TINYINT UNSIGNED NOT NULL,
  `status`     ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_semesters_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO `semesters` (`name`, `sort_order`) VALUES
('Foundation 1', 1), ('Foundation 2', 2),
('Semester 1', 3), ('Semester 2', 4), ('Semester 3', 5), ('Semester 4', 6),
('Semester 5', 7), ('Semester 6', 8), ('Semester 7', 9), ('Semester 8', 10);

-- Batches: belong to a faculty + department + semester. Batch number drives the code (1 -> B1).
CREATE TABLE IF NOT EXISTS `batches` (
  `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `class_id`     INT UNSIGNED NOT NULL COMMENT 'faculty',
  `section_id`   INT UNSIGNED NOT NULL COMMENT 'department',
  `semester_id`  INT UNSIGNED NOT NULL,
  `batch_number` INT UNSIGNED NOT NULL,
  `name`         VARCHAR(30) NOT NULL COMMENT 'e.g. Batch 2024',
  `code`         VARCHAR(10) NOT NULL,
  `status`       ENUM('Active','Inactive','Closed') NOT NULL DEFAULT 'Active',
  `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_batches_number` (`batch_number`),
  UNIQUE KEY `uq_batches_code` (`code`),
  CONSTRAINT `fk_batches_faculty`    FOREIGN KEY (`class_id`)    REFERENCES `classes`(`id`),
  CONSTRAINT `fk_batches_department` FOREIGN KEY (`section_id`)  REFERENCES `sections`(`id`),
  CONSTRAINT `fk_batches_semester`   FOREIGN KEY (`semester_id`) REFERENCES `semesters`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Students belong to a Batch (semester comes from the batch)
ALTER TABLE `students`
  ADD COLUMN `batch_id` INT UNSIGNED NULL AFTER `section_id`,
  ADD KEY `idx_students_batch` (`batch_id`),
  ADD CONSTRAINT `fk_students_batch` FOREIGN KEY (`batch_id`) REFERENCES `batches`(`id`);

-- Attendance remembers the student's batch + semester at the time it was marked
-- (students move to a new semester when their batch is promoted; history stays correct).
ALTER TABLE `attendance`
  ADD COLUMN `batch_id` INT UNSIGNED NULL AFTER `section_id`,
  ADD COLUMN `semester_id` INT UNSIGNED NULL AFTER `batch_id`,
  ADD KEY `idx_attendance_batch` (`batch_id`),
  ADD KEY `idx_attendance_semester` (`semester_id`),
  ADD CONSTRAINT `fk_att_batch` FOREIGN KEY (`batch_id`) REFERENCES `batches`(`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_att_semester` FOREIGN KEY (`semester_id`) REFERENCES `semesters`(`id`) ON DELETE SET NULL;

UPDATE `attendance` a JOIN `students` s ON s.id = a.student_id LEFT JOIN `batches` b ON b.id = s.batch_id
SET a.batch_id = s.batch_id, a.semester_id = b.semester_id
WHERE a.batch_id IS NULL;

-- Chairperson (Election Committee chair): a STUDENT with the second level of authority
-- after the Social Affairs Officer. At most 2 active chairpersons (enforced by the app).
CREATE TABLE IF NOT EXISTS `chairpersons` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `chair_code` VARCHAR(20) NOT NULL,
  `student_id` INT UNSIGNED NOT NULL,
  `status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_chair_code` (`chair_code`),
  UNIQUE KEY `uq_chair_student` (`student_id`),
  CONSTRAINT `fk_chair_student` FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_chair_created_by` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Student self Sign Up (account activation).
-- A student registered by the office gets a login account that is NOT activated:
-- the student activates it with Sign Up (Student ID + registered email -> email OTP -> own password).
ALTER TABLE `users` ADD COLUMN `activated_at` DATETIME NULL AFTER `must_change_password`;
-- Accounts that already exist keep working.
UPDATE `users` SET `activated_at` = COALESCE(`last_login_at`, `created_at`) WHERE `activated_at` IS NULL;

-- One OTP table for both flows.
ALTER TABLE `password_resets` ADD COLUMN `purpose` ENUM('reset','signup') NOT NULL DEFAULT 'reset' AFTER `user_id`;

-- Election stages printed in the official PowerPoint report (JSON list of {name, date, desc}).
ALTER TABLE `elections` ADD COLUMN `report_stages` TEXT NULL AFTER `description`;

-- ---- migrate_phone_sms.sql ----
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

-- ---- migrate_sms_hormuud.sql ----
-- Hormuud SMS API: new outbox mode + the MessageID Hormuud returns.
ALTER TABLE sms_outbox
    MODIFY mode ENUM('test','hormuud','gateway') NOT NULL DEFAULT 'test',
    ADD COLUMN provider_id VARCHAR(64) NULL AFTER status;

-- ---- migrate_student_fields.sql ----
-- Students are registered with: Student ID, Name, Faculty, Telephone, Batch.
-- Gender and photo now belong to candidates only; the department comes from the batch.
ALTER TABLE students MODIFY gender ENUM('Male','Female') NULL DEFAULT NULL;
-- Voter IDs are sequential: VSNUGM26 + 4 digits (VSNUGM260001, VSNUGM260002, ...).
UPDATE system_settings SET setting_value = 'VSNUGM26' WHERE setting_key = 'voter_id_prefix';

-- ---- migrate_remove_departments.sql ----
-- The system no longer has Departments or Semesters: Faculty -> Batch -> Student.
-- Students are registered with Student ID, Name, Gender, Faculty, Telephone and Batch.

-- students
ALTER TABLE students ADD KEY idx_students_class (class_id);
ALTER TABLE students DROP FOREIGN KEY fk_students_section;
ALTER TABLE students DROP KEY idx_students_class_section, DROP KEY fk_students_section, DROP COLUMN section_id, DROP COLUMN photo;

-- candidates (gender + photo stay on the candidate)
ALTER TABLE candidates DROP FOREIGN KEY fk_candidates_section;
ALTER TABLE candidates DROP KEY fk_candidates_section, DROP COLUMN section_id;

-- batches: belong to a faculty only
ALTER TABLE batches DROP FOREIGN KEY fk_batches_department, DROP FOREIGN KEY fk_batches_semester;
ALTER TABLE batches DROP KEY fk_batches_department, DROP KEY fk_batches_semester, DROP COLUMN section_id, DROP COLUMN semester_id;

-- attendance: one record per student per day
ALTER TABLE attendance ADD KEY idx_attendance_class (class_id), ADD UNIQUE KEY uq_attendance_student_day (student_id, attendance_date);
ALTER TABLE attendance DROP FOREIGN KEY fk_att_section, DROP FOREIGN KEY fk_att_semester;
ALTER TABLE attendance DROP KEY uq_attendance_student_date, DROP KEY idx_attendance_class_section, DROP KEY fk_att_section, DROP KEY idx_attendance_semester,
    DROP COLUMN section_id, DROP COLUMN semester_id;

-- attendance takers are assigned whole faculties
ALTER TABLE attendance_taker_scopes ADD UNIQUE KEY uq_ats_faculty (taker_id, class_id);
ALTER TABLE attendance_taker_scopes DROP FOREIGN KEY fk_ats_section;
ALTER TABLE attendance_taker_scopes DROP KEY uq_ats_pair, DROP KEY fk_ats_section, DROP COLUMN section_id;

DROP TABLE IF EXISTS class_sections;
DROP TABLE IF EXISTS sections;
DROP TABLE IF EXISTS semesters;

-- ---- migrate_batch_per_faculty.sql ----
-- Batch numbers repeat in every faculty (Batch-8 of Science, Batch-8 of Education ...).
-- Unique per faculty; the code carries the faculty code: SC-B8, EDO-B8.
ALTER TABLE batches DROP KEY uq_batches_number, ADD UNIQUE KEY uq_batches_faculty_number (class_id, batch_number);
ALTER TABLE batches MODIFY code VARCHAR(20) NOT NULL;

-- ---- migrate_import_checks.sql ----
-- Import real student lists even when some data is not yet correct; the office fixes it later.
-- (Data problems are worked out live from the data; only "gender guessed" has to be stored.)
-- 1) A phone may be shared (siblings) or not yet a 61/77 number: no unique key, room for raw numbers.
ALTER TABLE users DROP KEY uq_users_phone;
ALTER TABLE users MODIFY phone VARCHAR(15) NULL DEFAULT NULL, ADD KEY idx_users_phone (phone);
-- 2) Gender guessed from the first name stays "to check" until the office confirms it.
ALTER TABLE students ADD COLUMN gender_checked TINYINT(1) NOT NULL DEFAULT 1 AFTER gender;

-- ---- migrate_student_photo.sql ----
-- Students may upload their own profile picture (My Profile); without one the default
-- male / female picture from img/ is shown.
ALTER TABLE students ADD COLUMN photo VARCHAR(150) NULL DEFAULT NULL AFTER gender_checked;

-- ---- migrate_taker_batches.sql ----
-- An Attendance Taker covers ONE faculty and either all its batches (batch_id NULL)
-- or chosen batches of it (one row per batch).
ALTER TABLE attendance_taker_scopes
  ADD COLUMN batch_id INT UNSIGNED NULL AFTER class_id,
  ADD UNIQUE KEY uq_ats_scope (taker_id, class_id, batch_id),
  ADD CONSTRAINT fk_ats_batch FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE CASCADE;
ALTER TABLE attendance_taker_scopes DROP KEY uq_ats_faculty;

-- ---- migrate_election_times.sql ----
-- Elections open and close at a time of day (Africa/Mogadishu). One-day elections: same start and end date.
ALTER TABLE elections
  ADD COLUMN start_time TIME NOT NULL DEFAULT '00:00:00' AFTER start_date,
  ADD COLUMN end_time   TIME NOT NULL DEFAULT '23:59:59' AFTER end_date;

-- ---- migrate_sms_broadcast.sql ----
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
