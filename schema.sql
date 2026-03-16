-- ============================================================
--  GRC Assignment System — Database Schema
--  Database: grc_assignment
--  Engine:   InnoDB | Charset: utf8mb4
--  Version:  1.0.0
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";

-- ============================================================
-- 1. USERS  (login, roles)
-- ============================================================
CREATE TABLE IF NOT EXISTS `users` (
  `id`            INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  `username`      VARCHAR(60)      NOT NULL UNIQUE,
  `password_hash` VARCHAR(255)     NOT NULL,
  `full_name`     VARCHAR(120)     NOT NULL DEFAULT '',
  `role`          ENUM('admin','chair','viewer') NOT NULL DEFAULT 'viewer',
  `is_active`     TINYINT(1)       NOT NULL DEFAULT 1,
  `created_at`    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed: admin + program chair
INSERT IGNORE INTO `users` (`username`, `password_hash`, `full_name`, `role`, `is_active`) VALUES
('admin', '$2y$10$placeholder_will_be_updated_by_setup', 'System Administrator', 'admin',  1),
('chair', '$2y$10$placeholder_will_be_updated_by_setup', 'Program Chair',        'chair',  1);


-- ============================================================
-- 2. TEACHERS  (faculty profiles)
-- ============================================================
CREATE TABLE IF NOT EXISTS `teachers` (
  `id`               INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `employee_id`      VARCHAR(30)    NOT NULL UNIQUE,          -- e.g. EMP-001
  `full_name`        VARCHAR(120)   NOT NULL,
  `email`            VARCHAR(120)   NOT NULL DEFAULT '',
  -- expertise stored as JSON array  e.g. ["Mathematics","Statistics"]
  `expertise_areas`  TEXT           NOT NULL DEFAULT '[]',
  -- availability
  `available_days`   VARCHAR(100)   NOT NULL DEFAULT '',      -- e.g. Mon,Tue,Wed
  `available_start`  TIME           NOT NULL DEFAULT '07:00:00',
  `available_end`    TIME           NOT NULL DEFAULT '17:00:00',
  -- profile
  `qualification`    VARCHAR(100)   NOT NULL DEFAULT '',      -- e.g. PhD, MS, BSc
  `department`       VARCHAR(100)   NOT NULL DEFAULT 'General Education',
  `employment_type`  ENUM('Full-time','Part-time','Temporary') NOT NULL DEFAULT 'Full-time',
  `max_units`        TINYINT UNSIGNED NOT NULL DEFAULT 21,    -- overload threshold
  `status`           ENUM('active','inactive','on_leave')     NOT NULL DEFAULT 'active',
  `created_at`       DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_teachers_status`  (`status`),
  KEY `idx_teachers_empid`   (`employee_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 3. SUBJECTS  (course catalog)
-- ============================================================
CREATE TABLE IF NOT EXISTS `subjects` (
  `id`            INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `subject_code`  VARCHAR(20)    NOT NULL UNIQUE,   -- e.g. IT101
  `subject_name`  VARCHAR(150)   NOT NULL,
  `subject_area`  VARCHAR(100)   NOT NULL DEFAULT '',  -- from SUBJECT_AREAS constant
  `units`         TINYINT UNSIGNED NOT NULL DEFAULT 3,
  `year_level`    ENUM('1st Year','2nd Year','3rd Year','4th Year','Graduate') NOT NULL DEFAULT '1st Year',
  `semester`      ENUM('1st Semester','2nd Semester','Summer') NOT NULL DEFAULT '1st Semester',
  `description`   TEXT           NULL,
  `prerequisites` VARCHAR(255)   NOT NULL DEFAULT '',  -- comma-separated subject codes
  `status`        ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `created_at`    DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_subjects_status`     (`status`),
  KEY `idx_subjects_year_sem`   (`year_level`, `semester`),
  KEY `idx_subjects_code`       (`subject_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 4. ASSIGNMENTS  (core — teacher ↔ subject mapping)
-- ============================================================
CREATE TABLE IF NOT EXISTS `assignments` (
  `id`               INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `subject_id`       INT UNSIGNED   NOT NULL,
  `teacher_id`       INT UNSIGNED   NULL DEFAULT NULL,   -- NULL = unassigned
  `semester`         ENUM('1st Semester','2nd Semester','Summer') NOT NULL,
  `academic_year`    VARCHAR(12)    NOT NULL,             -- e.g. 2025-2026
  `year_level`       ENUM('1st Year','2nd Year','3rd Year','4th Year','Graduate') NOT NULL DEFAULT '1st Year',
  `units`            TINYINT UNSIGNED NOT NULL DEFAULT 3, -- snapshot of subject units
  `assignment_type`  ENUM('auto','manual') NOT NULL DEFAULT 'auto',
  `rationale`        VARCHAR(255)   NOT NULL DEFAULT '',  -- "Expertise Match", "Availability", "Manual Override"
  `override_reason`  TEXT           NULL,                 -- filled on manual override
  `is_overload`      TINYINT(1)     NOT NULL DEFAULT 0,   -- 1 if teacher exceeds max_units
  `assigned_by`      INT UNSIGNED   NULL DEFAULT NULL,    -- FK to users.id
  `created_at`       DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  -- one subject can only appear once per semester+year
  UNIQUE KEY `uq_subject_period` (`subject_id`, `semester`, `academic_year`),
  KEY `idx_assignments_teacher`  (`teacher_id`),
  KEY `idx_assignments_period`   (`semester`, `academic_year`),
  KEY `idx_assignments_overload` (`is_overload`),
  CONSTRAINT `fk_assign_subject`
    FOREIGN KEY (`subject_id`)  REFERENCES `subjects`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_assign_teacher`
    FOREIGN KEY (`teacher_id`)  REFERENCES `teachers`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_assign_user`
    FOREIGN KEY (`assigned_by`) REFERENCES `users`(`id`)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- 5. AUDIT_LOG  (used by logAudit() in Config.php)
-- ============================================================
CREATE TABLE IF NOT EXISTS `audit_log` (
  `id`          INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `user_id`     INT UNSIGNED   NULL DEFAULT NULL,
  `action`      VARCHAR(80)    NOT NULL,              -- e.g. AUTO_ASSIGN, OVERRIDE, DELETE
  `entity_type` VARCHAR(40)    NOT NULL DEFAULT '',   -- e.g. assignment, teacher, subject
  `entity_id`   INT UNSIGNED   NOT NULL DEFAULT 0,
  `details`     TEXT           NULL,
  `ip_address`  VARCHAR(45)    NOT NULL DEFAULT '',
  `created_at`  DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_user`   (`user_id`),
  KEY `idx_audit_action` (`action`),
  KEY `idx_audit_date`   (`created_at`),
  CONSTRAINT `fk_audit_user`
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- SAMPLE SEED DATA
-- ============================================================

-- 5 Sample Teachers
INSERT IGNORE INTO `teachers`
  (`employee_id`, `full_name`, `email`, `expertise_areas`, `available_days`, `available_start`, `available_end`, `qualification`, `department`, `employment_type`, `max_units`, `status`)
VALUES
('EMP-001', 'Dr. Maria Santos',   'msantos@grc.edu.ph',   '["Mathematics","Calculus","Statistics","Linear Algebra"]',           'Mon,Tue,Wed,Thu,Fri', '07:30:00', '17:00:00', 'PhD Mathematics',        'General Education', 'Full-time', 21, 'active'),
('EMP-002', 'Prof. Juan Dela Cruz','jdelacruz@grc.edu.ph', '["Programming","Data Structures","Algorithms","Web Development"]',   'Mon,Wed,Fri',         '08:00:00', '18:00:00', 'MS Computer Science',    'Information Technology', 'Full-time', 21, 'active'),
('EMP-003', 'Engr. Ana Reyes',    'areyes@grc.edu.ph',    '["Networking","Computer Engineering","Hardware","Operating Systems"]','Tue,Thu',             '07:00:00', '16:00:00', 'MS Computer Engineering','Computer Engineering',   'Full-time', 21, 'active'),
('EMP-004', 'Prof. Carlos Bautista','cbautista@grc.edu.ph','["Database Systems","Software Engineering","Systems Analysis"]',     'Mon,Tue,Wed,Thu',     '09:00:00', '17:00:00', 'MS Information Systems', 'Information Technology', 'Full-time', 18, 'active'),
('EMP-005', 'Dr. Liza Mendoza',   'lmendoza@grc.edu.ph',  '["Artificial Intelligence","Machine Learning","Discrete Mathematics","Algorithms"]', 'Wed,Thu,Fri', '10:00:00', '18:00:00', 'PhD Computer Science', 'Computer Science', 'Part-time', 12, 'active');

-- 10 Sample Subjects
INSERT IGNORE INTO `subjects`
  (`subject_code`, `subject_name`, `subject_area`, `units`, `year_level`, `semester`, `prerequisites`, `status`)
VALUES
('MATH101', 'College Algebra',           'Mathematics',          3, '1st Year', '1st Semester', '',         'active'),
('MATH102', 'Calculus I',                'Calculus',             3, '1st Year', '2nd Semester', 'MATH101',  'active'),
('IT101',   'Introduction to Computing', 'Information Technology',3,'1st Year', '1st Semester', '',         'active'),
('IT102',   'Programming Fundamentals',  'Programming',          3, '1st Year', '2nd Semester', 'IT101',    'active'),
('IT201',   'Data Structures & Algorithms','Data Structures',    3, '2nd Year', '1st Semester', 'IT102',    'active'),
('IT202',   'Database Management Systems','Database Systems',    3, '2nd Year', '1st Semester', 'IT102',    'active'),
('IT203',   'Computer Networks',         'Networking',           3, '2nd Year', '2nd Semester', 'IT101',    'active'),
('IT301',   'Software Engineering',      'Software Engineering', 3, '3rd Year', '1st Semester', 'IT201',    'active'),
('IT302',   'Web Development',           'Web Development',      3, '3rd Year', '1st Semester', 'IT102',    'active'),
('IT401',   'Artificial Intelligence',   'Artificial Intelligence',3,'4th Year','1st Semester', 'IT201',    'active');


SET FOREIGN_KEY_CHECKS = 1;
