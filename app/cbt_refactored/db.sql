-- CBT System schema
-- NOTE: this replaces the schema shipped in the original zip, which was out of
-- sync with the application code (missing `exams` table, missing columns on
-- `results` and `settings` that the PHP code reads/writes). Import this file
-- on a fresh database before deploying.

CREATE DATABASE IF NOT EXISTS cbt_system
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE cbt_system;

-- Admin accounts. Create the first admin with bin/create-admin.php (CLI only) —
-- do NOT insert a hardcoded default admin here.
CREATE TABLE admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(150) NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Password reset tokens for admin accounts. Only a SHA-256 hash of the token
-- is stored — the raw token exists only in the emailed link, never at rest.
-- A row is single-use (used_at) and short-lived (expires_at).
CREATE TABLE password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at TIMESTAMP NOT NULL,
    used_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE CASCADE
);

CREATE TABLE students (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    reg_no VARCHAR(50) NOT NULL UNIQUE,
    class_name VARCHAR(50) NOT NULL,
    pin_hash VARCHAR(255) NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE subjects (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subject_name VARCHAR(100) NOT NULL
);

CREATE TABLE questions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subject_id INT NOT NULL,
    question_text TEXT NOT NULL,
    option_a VARCHAR(255) NOT NULL,
    option_b VARCHAR(255) NOT NULL,
    option_c VARCHAR(255) NOT NULL,
    option_d VARCHAR(255) NOT NULL,
    correct_option ENUM('A','B','C','D') NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
);

-- Exam sessions students can take. Used by index.php / login.php / dashboard.php / exam.php.
CREATE TABLE exams (
    id INT AUTO_INCREMENT PRIMARY KEY,
    subject_id INT NOT NULL,
    exam_title VARCHAR(150) NOT NULL,
    duration_minutes INT NOT NULL DEFAULT 30,
    total_questions INT NOT NULL DEFAULT 40,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
);

-- One row per completed attempt. Practice mode allows multiple attempts;
-- normal mode is enforced by login.php before a new attempt starts.
CREATE TABLE results (
    id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    subject_id INT NOT NULL,
    exam_id INT NOT NULL,
    score INT NOT NULL,
    total_questions INT NOT NULL,
    percentage DECIMAL(5,2) NOT NULL DEFAULT 0,
    time_remaining INT NOT NULL DEFAULT 0,
    flagged_overtime TINYINT(1) NOT NULL DEFAULT 0,
    attempt_number INT NOT NULL DEFAULT 1,
    attempt_token CHAR(64) NOT NULL UNIQUE,
    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
    FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
    FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE
);

CREATE TABLE settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    school_name VARCHAR(150) DEFAULT 'My CBT Institution',
    school_logo VARCHAR(255) DEFAULT 'uploads/school-logo.png',
    primary_color VARCHAR(20) DEFAULT '#0f172a',
    practice_mode TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Seed data
INSERT INTO subjects (subject_name) VALUES
('English Language'),
('Mathematics'),
('Computer Studies'),
('Biology'),
('Chemistry');

INSERT INTO settings (school_name, practice_mode) VALUES ('My CBT Institution', 0);
