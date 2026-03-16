-- ============================================================
--  GRC Assignment System — Schema v3.0
--  Database: grc_assignment
-- ============================================================
SET FOREIGN_KEY_CHECKS = 0;

-- ── USERS ────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `users` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username`      VARCHAR(60)  NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name`     VARCHAR(120) NOT NULL DEFAULT '',
  `role`          ENUM('admin','chair','viewer') NOT NULL DEFAULT 'viewer',
  `is_active`     TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── DEPARTMENTS ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `departments` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`       VARCHAR(20)  NOT NULL UNIQUE,  -- e.g. CCS, COA, COE
  `name`       VARCHAR(120) NOT NULL,         -- e.g. College of Computer Studies
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── TEACHERS ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `teachers` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id`     VARCHAR(30)  NOT NULL UNIQUE,
  `full_name`       VARCHAR(120) NOT NULL,
  `email`           VARCHAR(120) NOT NULL DEFAULT '',
  `expertise_areas` TEXT         NOT NULL DEFAULT '[]',
  `available_days`  VARCHAR(100) NOT NULL DEFAULT '',
  `available_start` TIME         NOT NULL DEFAULT '07:00:00',
  `available_end`   TIME         NOT NULL DEFAULT '17:00:00',
  `qualification`   VARCHAR(100) NOT NULL DEFAULT '',
  `department`      VARCHAR(100) NOT NULL DEFAULT 'General Education',
  `employment_type` ENUM('Full-time','Part-time','Temporary') NOT NULL DEFAULT 'Full-time',
  `max_units`       TINYINT UNSIGNED NOT NULL DEFAULT 21,
  `status`          ENUM('active','inactive','on_leave') NOT NULL DEFAULT 'active',
  `ai_matched_at`   DATETIME     NULL DEFAULT NULL,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── SUBJECTS ─────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `subjects` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subject_code`   VARCHAR(20)  NOT NULL UNIQUE,
  `subject_name`   VARCHAR(150) NOT NULL,
  `subject_area`   VARCHAR(100) NOT NULL DEFAULT '',
  `department_id`  INT UNSIGNED NULL DEFAULT NULL,
  `units`          TINYINT UNSIGNED NOT NULL DEFAULT 3,
  `year_level`     ENUM('1st Year','2nd Year','3rd Year','4th Year','Graduate') NOT NULL DEFAULT '1st Year',
  `semester`       ENUM('1st Semester','2nd Semester','Summer') NOT NULL DEFAULT '1st Semester',
  -- Schedule fields (used for availability checking)
  `sched_days`     VARCHAR(50)  NOT NULL DEFAULT '',   -- e.g. Mon,Wed,Fri
  `sched_start`    TIME         NULL DEFAULT NULL,      -- e.g. 08:00:00
  `sched_end`      TIME         NULL DEFAULT NULL,      -- e.g. 09:30:00
  `description`    TEXT         NULL,
  `prerequisites`  VARCHAR(255) NOT NULL DEFAULT '',
  `status`         ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_subject_dept` FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── AI MATCH CACHE ───────────────────────────────────────
-- Stores Claude API results per teacher
-- Rebuilt every time teacher profile is saved
CREATE TABLE IF NOT EXISTS `teacher_subject_matches` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `teacher_id` INT UNSIGNED NOT NULL,
  `subject_id` INT UNSIGNED NOT NULL,
  `matched_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_teacher_subject` (`teacher_id`,`subject_id`),
  CONSTRAINT `fk_tsm_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tsm_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── ASSIGNMENTS ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `assignments` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `subject_id`      INT UNSIGNED NOT NULL,
  `teacher_id`      INT UNSIGNED NULL DEFAULT NULL,
  `semester`        ENUM('1st Semester','2nd Semester','Summer') NOT NULL,
  `academic_year`   VARCHAR(12)  NOT NULL,
  `year_level`      ENUM('1st Year','2nd Year','3rd Year','4th Year','Graduate') NOT NULL DEFAULT '1st Year',
  `units`           TINYINT UNSIGNED NOT NULL DEFAULT 3,
  `assignment_type` ENUM('auto','manual') NOT NULL DEFAULT 'auto',
  `rationale`       VARCHAR(255) NOT NULL DEFAULT '',
  `override_reason` TEXT         NULL,
  `is_overload`     TINYINT(1)   NOT NULL DEFAULT 0,
  `assigned_by`     INT UNSIGNED NULL DEFAULT NULL,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_subject_period` (`subject_id`,`semester`,`academic_year`),
  CONSTRAINT `fk_assign_subject` FOREIGN KEY (`subject_id`)  REFERENCES `subjects`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_assign_teacher` FOREIGN KEY (`teacher_id`)  REFERENCES `teachers`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_assign_user`    FOREIGN KEY (`assigned_by`) REFERENCES `users`(`id`)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── AUDIT LOG ────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `audit_log` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     INT UNSIGNED NULL DEFAULT NULL,
  `action`      VARCHAR(80)  NOT NULL,
  `entity_type` VARCHAR(40)  NOT NULL DEFAULT '',
  `entity_id`   INT UNSIGNED NOT NULL DEFAULT 0,
  `details`     TEXT         NULL,
  `ip_address`  VARCHAR(45)  NOT NULL DEFAULT '',
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── SEED DATA ────────────────────────────────────────────

INSERT IGNORE INTO `users` (`username`,`password_hash`,`full_name`,`role`) VALUES
('admin','$2y$10$dummy','System Administrator','admin'),
('chair','$2y$10$dummy','Program Chair','chair');

INSERT IGNORE INTO `departments` (`code`,`name`) VALUES
('CCS', 'College of Computer Studies'),
('COA', 'College of Accountancy'),
('COE', 'College of Education'),
('CAS', 'College of Arts and Sciences'),
('CON', 'College of Nursing');

INSERT IGNORE INTO `teachers`
  (`employee_id`,`full_name`,`email`,`expertise_areas`,`available_days`,`available_start`,`available_end`,`qualification`,`department`,`employment_type`,`max_units`,`status`)
VALUES
('EMP-001','Dr. Maria Santos','msantos@grc.edu.ph','["Mathematics","Calculus","Statistics","Linear Algebra"]','Mon,Tue,Wed,Thu,Fri','07:30:00','17:00:00','PhD Mathematics','General Education','Full-time',21,'active'),
('EMP-002','Prof. Juan Dela Cruz','jdelacruz@grc.edu.ph','["Programming","Data Structures","Algorithms","Web Development"]','Mon,Wed,Fri','08:00:00','18:00:00','MS Computer Science','Information Technology','Full-time',21,'active'),
('EMP-003','Engr. Ana Reyes','areyes@grc.edu.ph','["Networking","Computer Engineering","Hardware","Operating Systems"]','Tue,Thu','07:00:00','16:00:00','MS Computer Engineering','Computer Engineering','Full-time',21,'active'),
('EMP-004','Prof. Carlos Bautista','cbautista@grc.edu.ph','["Database Systems","Software Engineering","Systems Analysis"]','Mon,Tue,Wed,Thu','09:00:00','17:00:00','MS Information Systems','Information Technology','Full-time',18,'active'),
('EMP-005','Dr. Liza Mendoza','lmendoza@grc.edu.ph','["Artificial Intelligence","Discrete Mathematics","Algorithms"]','Wed,Thu,Fri','10:00:00','18:00:00','PhD Computer Science','Computer Science','Part-time',12,'active');

INSERT IGNORE INTO `subjects`
  (`subject_code`,`subject_name`,`subject_area`,`department_id`,`units`,`year_level`,`semester`,`sched_days`,`sched_start`,`sched_end`,`prerequisites`,`status`)
VALUES
('MATH101','College Algebra','Mathematics',1,3,'1st Year','1st Semester','Mon,Wed,Fri','08:00:00','09:00:00','','active'),
('IT101','Introduction to Computing','Information Technology',1,3,'1st Year','1st Semester','Tue,Thu','10:00:00','11:30:00','','active'),
('IT102','Programming Fundamentals','Programming',1,3,'1st Year','2nd Semester','Mon,Wed,Fri','09:00:00','10:00:00','IT101','active'),
('IT201','Data Structures','Data Structures',1,3,'2nd Year','1st Semester','Tue,Thu','08:00:00','09:30:00','IT102','active'),
('IT202','Database Management','Database Systems',1,3,'2nd Year','1st Semester','Mon,Wed','13:00:00','14:30:00','IT102','active'),
('IT203','Computer Networks','Networking',1,3,'2nd Year','2nd Semester','Tue,Thu','13:00:00','14:30:00','IT101','active'),
('IT301','Software Engineering','Software Engineering',1,3,'3rd Year','1st Semester','Mon,Wed,Fri','10:00:00','11:00:00','IT201','active'),
('IT401','Artificial Intelligence','Artificial Intelligence',1,3,'4th Year','1st Semester','Wed,Fri','14:00:00','15:30:00','IT201','active');

SET FOREIGN_KEY_CHECKS = 1;


-- ============================================================
--  GRC Assignment System — Migration v3 (MariaDB compatible)
--  Run this in phpMyAdmin SQL tab
-- ============================================================

-- 1. Create departments table first (subjects depends on it)
CREATE TABLE IF NOT EXISTS `departments` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`       VARCHAR(20)  NOT NULL UNIQUE,
  `name`       VARCHAR(120) NOT NULL,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 2. Seed departments
INSERT IGNORE INTO `departments` (`code`,`name`) VALUES
('CCS', 'College of Computer Studies'),
('COA', 'College of Accountancy'),
('COE', 'College of Education'),
('CAS', 'College of Arts and Sciences'),
('CON', 'College of Nursing');

-- 4. Add foreign key for department_id (separate statement)
ALTER TABLE `subjects`
  ADD CONSTRAINT `fk_subject_dept`
  FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE SET NULL;

-- 5. Add ai_matched_at to teachers
ALTER TABLE `teachers`
  ADD COLUMN `ai_matched_at` DATETIME NULL DEFAULT NULL AFTER `status`;

-- 6. Create AI match cache table
CREATE TABLE IF NOT EXISTS `teacher_subject_matches` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `teacher_id` INT UNSIGNED NOT NULL,
  `subject_id` INT UNSIGNED NOT NULL,
  `matched_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_teacher_subject` (`teacher_id`,`subject_id`),
  CONSTRAINT `fk_tsm_teacher` FOREIGN KEY (`teacher_id`) REFERENCES `teachers`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_tsm_subject` FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;