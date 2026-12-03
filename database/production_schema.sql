-- ===========================================================================
--  SNU-GM Student Voting Management System — PRODUCTION schema (fresh install)
--  Generated from a database with every migration applied (database/migrate_*.sql
--  are already included here; do NOT run them again on a database made from this file).
--  Contains: all tables (empty) + the faculties, batches and system settings.
--  Contains NO students, users, votes or secrets. The Social Affairs Officer (admin)
--  account is created separately after install.
-- ===========================================================================
SET NAMES utf8mb4;
SET time_zone = '+03:00';
SET FOREIGN_KEY_CHECKS = 0;
CREATE DATABASE IF NOT EXISTS `snugm_voting` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `snugm_voting`;

/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `attendance` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` int(10) unsigned NOT NULL,
  `marked_by` int(10) unsigned DEFAULT NULL,
  `class_id` int(10) unsigned NOT NULL,
  `batch_id` int(10) unsigned DEFAULT NULL,
  `attendance_date` date NOT NULL,
  `status` enum('Present','Absent','Excused','Late') NOT NULL DEFAULT 'Absent',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_attendance_student_day` (`student_id`,`attendance_date`),
  KEY `idx_attendance_date` (`attendance_date`),
  KEY `idx_attendance_marked_by` (`marked_by`),
  KEY `idx_attendance_batch` (`batch_id`),
  KEY `idx_attendance_class` (`class_id`),
  CONSTRAINT `fk_att_batch` FOREIGN KEY (`batch_id`) REFERENCES `batches` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_att_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`),
  CONSTRAINT `fk_att_marked_by` FOREIGN KEY (`marked_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_att_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `attendance_taker_scopes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `taker_id` int(10) unsigned NOT NULL,
  `class_id` int(10) unsigned NOT NULL,
  `batch_id` int(10) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ats_scope` (`taker_id`,`class_id`,`batch_id`),
  KEY `fk_ats_class` (`class_id`),
  KEY `fk_ats_batch` (`batch_id`),
  CONSTRAINT `fk_ats_batch` FOREIGN KEY (`batch_id`) REFERENCES `batches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ats_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`),
  CONSTRAINT `fk_ats_taker` FOREIGN KEY (`taker_id`) REFERENCES `attendance_takers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `attendance_takers` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `taker_code` varchar(20) NOT NULL,
  `student_id` int(10) unsigned NOT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_at_code` (`taker_code`),
  UNIQUE KEY `uq_at_student` (`student_id`),
  KEY `fk_at_creator` (`created_by`),
  CONSTRAINT `fk_at_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_at_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `batches` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `class_id` int(10) unsigned NOT NULL COMMENT 'faculty',
  `batch_number` int(10) unsigned NOT NULL,
  `name` varchar(30) NOT NULL COMMENT 'e.g. Batch 2024',
  `code` varchar(20) NOT NULL,
  `status` enum('Active','Inactive','Closed') NOT NULL DEFAULT 'Active',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_batches_code` (`code`),
  UNIQUE KEY `uq_batches_faculty_number` (`class_id`,`batch_number`),
  KEY `fk_batches_faculty` (`class_id`),
  CONSTRAINT `fk_batches_faculty` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `candidates` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `candidate_id` varchar(20) NOT NULL,
  `student_id` int(10) unsigned NOT NULL,
  `election_id` int(10) unsigned NOT NULL,
  `position_id` int(10) unsigned NOT NULL,
  `position` varchar(50) DEFAULT NULL,
  `candidate_name` varchar(100) NOT NULL,
  `gender` enum('Male','Female') NOT NULL DEFAULT 'Male',
  `class_id` int(10) unsigned NOT NULL,
  `photo` varchar(150) DEFAULT NULL,
  `candidate_profile` varchar(255) DEFAULT NULL,
  `platform` text DEFAULT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_candidates_candidate_id` (`candidate_id`),
  UNIQUE KEY `uq_candidate_student_election` (`student_id`,`election_id`),
  KEY `idx_candidates_election` (`election_id`),
  KEY `idx_candidates_position` (`position_id`),
  KEY `idx_candidates_status` (`status`),
  KEY `fk_candidates_class` (`class_id`),
  CONSTRAINT `fk_candidates_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`),
  CONSTRAINT `fk_candidates_election` FOREIGN KEY (`election_id`) REFERENCES `elections` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_candidates_position` FOREIGN KEY (`position_id`) REFERENCES `positions` (`id`),
  CONSTRAINT `fk_candidates_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `chairpersons` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `chair_code` varchar(20) NOT NULL,
  `student_id` int(10) unsigned NOT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_chair_code` (`chair_code`),
  UNIQUE KEY `uq_chair_student` (`student_id`),
  KEY `fk_chair_created_by` (`created_by`),
  CONSTRAINT `fk_chair_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_chair_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `classes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(10) NOT NULL,
  `name` varchar(100) NOT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_classes_code` (`code`),
  UNIQUE KEY `uq_classes_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `election_positions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `election_id` int(10) unsigned NOT NULL,
  `position_id` int(10) unsigned NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_election_position` (`election_id`,`position_id`),
  KEY `fk_ep_position` (`position_id`),
  CONSTRAINT `fk_ep_election` FOREIGN KEY (`election_id`) REFERENCES `elections` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ep_position` FOREIGN KEY (`position_id`) REFERENCES `positions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `elections` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `election_id` varchar(50) NOT NULL,
  `election_name` varchar(150) NOT NULL,
  `election_year` year(4) NOT NULL,
  `academic_year` varchar(20) NOT NULL DEFAULT '',
  `description` text DEFAULT NULL,
  `report_stages` text DEFAULT NULL,
  `start_date` date NOT NULL,
  `start_time` time NOT NULL DEFAULT '00:00:00',
  `end_date` date NOT NULL,
  `end_time` time NOT NULL DEFAULT '23:59:59',
  `status` enum('Draft','Scheduled','Active','Closed','Cancelled') NOT NULL DEFAULT 'Draft',
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_elections_election_id` (`election_id`),
  KEY `idx_election_status` (`status`),
  KEY `fk_election_creator` (`created_by`),
  CONSTRAINT `fk_election_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `chk_election_dates` CHECK (`end_date` >= `start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `password_resets` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `purpose` enum('reset','signup') NOT NULL DEFAULT 'reset',
  `otp_hash` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pr_user` (`user_id`),
  CONSTRAINT `fk_pr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `positions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `position_id` varchar(50) NOT NULL,
  `name` varchar(100) NOT NULL,
  `academic_year` varchar(20) NOT NULL DEFAULT '2026-2027',
  `priority` int(10) unsigned NOT NULL DEFAULT 0,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_positions_position_id` (`position_id`),
  UNIQUE KEY `uq_positions_name_year` (`name`,`academic_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `remember_tokens` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `selector` varchar(24) NOT NULL,
  `validator_hash` varchar(255) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_selector` (`selector`),
  KEY `idx_remember_user` (`user_id`),
  CONSTRAINT `fk_remember_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `sms_broadcast_recipients` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `broadcast_id` int(10) unsigned NOT NULL,
  `phone` char(9) NOT NULL,
  `student_names` varchar(255) NOT NULL,
  `text` varchar(480) NOT NULL,
  `status` enum('Pending','Sent','Failed','Test') NOT NULL DEFAULT 'Pending',
  `error` varchar(255) DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bcr_status` (`broadcast_id`,`status`),
  CONSTRAINT `fk_bcr_broadcast` FOREIGN KEY (`broadcast_id`) REFERENCES `sms_broadcasts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `sms_broadcasts` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `target_label` varchar(255) NOT NULL,
  `message` varchar(480) NOT NULL,
  `total` int(10) unsigned NOT NULL DEFAULT 0,
  `sent` int(10) unsigned NOT NULL DEFAULT 0,
  `failed` int(10) unsigned NOT NULL DEFAULT 0,
  `skipped` int(10) unsigned NOT NULL DEFAULT 0,
  `status` enum('Sending','Done','Stopped') NOT NULL DEFAULT 'Sending',
  `created_by` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `finished_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_bc_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `sms_outbox` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `phone` char(9) NOT NULL,
  `message` varchar(480) NOT NULL,
  `mode` enum('test','hormuud','gateway') NOT NULL DEFAULT 'test',
  `status` enum('Test','Sent','Failed') NOT NULL DEFAULT 'Test',
  `provider_id` varchar(64) DEFAULT NULL,
  `error` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_sms_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `students` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `voter_id` varchar(20) NOT NULL,
  `student_id` varchar(30) NOT NULL,
  `student_name` varchar(100) NOT NULL,
  `gender` enum('Male','Female') DEFAULT NULL,
  `gender_checked` tinyint(1) NOT NULL DEFAULT 1,
  `photo` varchar(150) DEFAULT NULL,
  `class_id` int(10) unsigned NOT NULL,
  `batch_id` int(10) unsigned DEFAULT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `user_id` int(10) unsigned DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_students_voter_id` (`voter_id`),
  UNIQUE KEY `uq_students_student_id` (`student_id`),
  UNIQUE KEY `uq_students_user_id` (`user_id`),
  KEY `idx_students_status` (`status`),
  KEY `idx_students_batch` (`batch_id`),
  KEY `idx_students_class` (`class_id`),
  CONSTRAINT `fk_students_batch` FOREIGN KEY (`batch_id`) REFERENCES `batches` (`id`),
  CONSTRAINT `fk_students_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`),
  CONSTRAINT `fk_students_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `system_settings` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_settings_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `admin_id` varchar(30) DEFAULT NULL,
  `username` varchar(50) NOT NULL,
  `full_name` varchar(100) DEFAULT NULL,
  `position_title` varchar(60) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone` varchar(15) DEFAULT NULL,
  `photo` varchar(150) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','student') NOT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `failed_attempts` int(10) unsigned NOT NULL DEFAULT 0,
  `locked_until` datetime DEFAULT NULL,
  `must_change_password` tinyint(1) NOT NULL DEFAULT 0,
  `activated_at` datetime DEFAULT NULL,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_admin_id` (`admin_id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role` (`role`),
  KEY `idx_users_phone` (`phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE IF NOT EXISTS `votes` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `election_id` int(10) unsigned NOT NULL,
  `position_id` int(10) unsigned NOT NULL,
  `voter_id` varchar(20) NOT NULL,
  `student_id` int(10) unsigned NOT NULL,
  `candidate_id` int(10) unsigned NOT NULL,
  `voted_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_election_student_position` (`election_id`,`student_id`,`position_id`),
  KEY `idx_votes_candidate` (`candidate_id`),
  KEY `idx_votes_position` (`position_id`),
  KEY `fk_votes_student` (`student_id`),
  CONSTRAINT `fk_votes_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `candidates` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_votes_election` FOREIGN KEY (`election_id`) REFERENCES `elections` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_votes_position` FOREIGN KEY (`position_id`) REFERENCES `positions` (`id`),
  CONSTRAINT `fk_votes_student` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

-- Faculties and batches
INSERT  IGNORE INTO `classes` VALUES (1,'ECO','Faculty of Economic and Management Science','Active','2026-11-30 11:15:08','2026-11-30 11:15:08');
INSERT  IGNORE INTO `classes` VALUES (2,'EDO','Faculty of Education','Active','2026-11-30 11:15:16','2026-11-30 11:15:16');
INSERT  IGNORE INTO `classes` VALUES (3,'HS','Faculty of Health Sciences and Tropical Medicine','Active','2026-11-30 11:15:29','2026-11-30 11:15:29');
INSERT  IGNORE INTO `classes` VALUES (4,'SC','Faculty of Science','Active','2026-11-30 11:16:08','2026-11-30 11:16:08');
INSERT  IGNORE INTO `classes` VALUES (5,'SH','Faculty of Sharia and Islamic Studies','Active','2026-11-30 11:16:27','2026-11-30 11:16:27');
INSERT  IGNORE INTO `classes` VALUES (6,'VET','Faculty of Veterinary Medicine and Animal Husbandry','Active','2026-11-30 11:16:32','2026-11-30 11:16:32');
INSERT  IGNORE INTO `batches` VALUES (1,1,9,'Batch-9','ECO-B9','Active','2026-11-30 11:15:08','2026-11-30 11:15:08');
INSERT  IGNORE INTO `batches` VALUES (2,1,10,'Batch-10','ECO-B10','Active','2026-11-30 11:15:10','2026-11-30 11:15:10');
INSERT  IGNORE INTO `batches` VALUES (3,1,11,'Batch-11','ECO-B11','Active','2026-11-30 11:15:12','2026-11-30 11:15:12');
INSERT  IGNORE INTO `batches` VALUES (4,1,13,'Batch-13','ECO-B13','Active','2026-11-30 11:15:13','2026-11-30 11:15:13');
INSERT  IGNORE INTO `batches` VALUES (5,2,8,'Batch-8','EDO-B8','Active','2026-11-30 11:15:16','2026-11-30 11:15:16');
INSERT  IGNORE INTO `batches` VALUES (6,2,10,'Batch-10','EDO-B10','Active','2026-11-30 11:15:17','2026-11-30 11:15:17');
INSERT  IGNORE INTO `batches` VALUES (7,2,11,'Batch-11','EDO-B11','Active','2026-11-30 11:15:18','2026-11-30 11:15:18');
INSERT  IGNORE INTO `batches` VALUES (8,2,12,'Batch-12','EDO-B12','Active','2026-11-30 11:15:20','2026-11-30 11:15:20');
INSERT  IGNORE INTO `batches` VALUES (9,2,13,'Batch-13','EDO-B13','Active','2026-11-30 11:15:27','2026-11-30 11:15:27');
INSERT  IGNORE INTO `batches` VALUES (10,3,6,'Batch-6','HS-B6','Active','2026-11-30 11:15:29','2026-11-30 11:15:29');
INSERT  IGNORE INTO `batches` VALUES (11,3,7,'Batch-7','HS-B7','Active','2026-11-30 11:15:29','2026-11-30 11:15:29');
INSERT  IGNORE INTO `batches` VALUES (12,3,8,'Batch-8','HS-B8','Active','2026-11-30 11:15:33','2026-11-30 11:15:33');
INSERT  IGNORE INTO `batches` VALUES (13,3,9,'Batch-9','HS-B9','Active','2026-11-30 11:15:38','2026-11-30 11:15:38');
INSERT  IGNORE INTO `batches` VALUES (14,3,10,'Batch-10','HS-B10','Active','2026-11-30 11:15:52','2026-11-30 11:15:52');
INSERT  IGNORE INTO `batches` VALUES (15,3,11,'Batch-11','HS-B11','Active','2026-11-30 11:16:01','2026-11-30 11:16:01');
INSERT  IGNORE INTO `batches` VALUES (16,4,4,'Batch-4','SC-B4','Active','2026-11-30 11:16:08','2026-11-30 11:16:08');
INSERT  IGNORE INTO `batches` VALUES (17,4,5,'Batch-5','SC-B5','Active','2026-11-30 11:16:13','2026-11-30 11:16:13');
INSERT  IGNORE INTO `batches` VALUES (18,4,6,'Batch-6','SC-B6','Active','2026-11-30 11:16:15','2026-11-30 11:16:15');
INSERT  IGNORE INTO `batches` VALUES (19,4,7,'Batch-7','SC-B7','Active','2026-11-30 11:16:17','2026-11-30 11:16:17');
INSERT  IGNORE INTO `batches` VALUES (20,4,8,'Batch-8','SC-B8','Active','2026-11-30 11:16:22','2026-11-30 11:16:22');
INSERT  IGNORE INTO `batches` VALUES (21,5,8,'Batch-8','SH-B8','Active','2026-11-30 11:16:27','2026-11-30 11:16:27');
INSERT  IGNORE INTO `batches` VALUES (22,5,10,'Batch-10','SH-B10','Active','2026-11-30 11:16:28','2026-11-30 11:16:28');
INSERT  IGNORE INTO `batches` VALUES (23,5,11,'Batch-11','SH-B11','Active','2026-11-30 11:16:30','2026-11-30 11:16:30');
INSERT  IGNORE INTO `batches` VALUES (24,6,13,'Batch-13','VET-B13','Active','2026-11-30 11:16:32','2026-11-30 11:16:32');

-- System settings (no API tokens)
INSERT  IGNORE INTO `system_settings` VALUES (1,'school_name','Somali National University Galmudug Branch','2026-11-23 11:57:07');
INSERT  IGNORE INTO `system_settings` VALUES (2,'school_address','Galmudug State, Somalia','2026-11-14 18:18:11');
INSERT  IGNORE INTO `system_settings` VALUES (3,'school_phone','','2026-11-14 18:18:11');
INSERT  IGNORE INTO `system_settings` VALUES (4,'school_email','','2026-11-14 18:18:11');
INSERT  IGNORE INTO `system_settings` VALUES (5,'default_academic_year','2026','2026-11-14 18:18:11');
INSERT  IGNORE INTO `system_settings` VALUES (6,'voter_id_prefix','VSNUGM26','2026-11-30 10:25:45');
INSERT  IGNORE INTO `system_settings` VALUES (7,'candidate_id_prefix','SNUC26','2026-11-14 18:18:11');
INSERT  IGNORE INTO `system_settings` VALUES (8,'school_logo','snugm_logo.png','2026-11-17 19:26:22');
INSERT  IGNORE INTO `system_settings` VALUES (9,'school_short_name','SNU-GM','2026-11-17 19:48:17');

SET FOREIGN_KEY_CHECKS = 1;
