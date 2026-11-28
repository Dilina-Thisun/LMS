-- =====================================================================
--  LMS 2.0 — complete MySQL / MariaDB database
--  27 tables · InnoDB · utf8mb4 (Sinhala / Tamil safe) · foreign keys · indexes
--  + all default settings, grading scale and the first admin account.
--
--  HOW TO IMPORT (phpMyAdmin):  open phpMyAdmin -> "Import" tab -> choose this file -> Go.
--  It creates the database `lms` by itself. Safe to import again: nothing is overwritten or duplicated.
--  (Using a different database name? Change the two `lms` words just below.)
--
--  The app also does all of this automatically on first run, so importing is optional.
--  First login: admin / admin123  (you are forced to choose a new password straight away).
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `lms` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `lms`;
SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
--  TABLES
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(64) NOT NULL,
  name VARCHAR(150) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(16) NOT NULL DEFAULT 'admin',
  must_change TINYINT(1) NOT NULL DEFAULT 0,
  last_login DATETIME NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(64) NOT NULL PRIMARY KEY,
  v MEDIUMTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS activity (
  id INT AUTO_INCREMENT PRIMARY KEY,
  logged_at DATETIME NOT NULL,
  action VARCHAR(100) NOT NULL,
  detail TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  UNIQUE KEY uq_categories_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS instructors (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  phone VARCHAR(40) NULL,
  email VARCHAR(150) NULL,
  notes TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS custom_fields (
  id INT AUTO_INCREMENT PRIMARY KEY,
  label VARCHAR(150) NOT NULL,
  type VARCHAR(20) NOT NULL DEFAULT 'text',
  options TEXT NULL,
  required TINYINT(1) NOT NULL DEFAULT 0,
  sort INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS students (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL,
  first_name VARCHAR(100) NOT NULL,
  last_name VARCHAR(100) NULL,
  gender VARCHAR(20) NULL,
  dob DATE NULL,
  nic VARCHAR(40) NULL,
  phone VARCHAR(40) NULL,
  email VARCHAR(150) NULL,
  address TEXT NULL,
  guardian_name VARCHAR(150) NULL,
  guardian_phone VARCHAR(40) NULL,
  photo MEDIUMTEXT NULL,
  custom TEXT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'active',
  notes TEXT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uq_students_code (code),
  KEY idx_students_status (status),
  KEY idx_students_name (first_name, last_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS courses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NULL,
  title VARCHAR(255) NOT NULL,
  category_id INT NULL,
  description TEXT NULL,
  fee DECIMAL(12,2) NOT NULL DEFAULT 0,
  duration VARCHAR(80) NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'draft',
  created_at DATETIME NOT NULL,
  CONSTRAINT fk_courses_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sections (
  id INT AUTO_INCREMENT PRIMARY KEY,
  course_id INT NOT NULL,
  title VARCHAR(255) NOT NULL,
  sort INT NOT NULL DEFAULT 0,
  CONSTRAINT fk_sections_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lessons (
  id INT AUTO_INCREMENT PRIMARY KEY,
  section_id INT NOT NULL,
  title VARCHAR(255) NOT NULL,
  type VARCHAR(16) NOT NULL DEFAULT 'text',
  content MEDIUMTEXT NULL,
  url VARCHAR(1000) NULL,
  file VARCHAR(64) NULL,
  minutes INT NOT NULL DEFAULT 0,
  sort INT NOT NULL DEFAULT 0,
  CONSTRAINT fk_lessons_section FOREIGN KEY (section_id) REFERENCES sections(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS batches (
  id INT AUTO_INCREMENT PRIMARY KEY,
  course_id INT NOT NULL,
  name VARCHAR(150) NOT NULL,
  instructor_id INT NULL,
  start_date DATE NULL,
  end_date DATE NULL,
  schedule VARCHAR(255) NULL,
  capacity INT NOT NULL DEFAULT 0,
  status VARCHAR(16) NOT NULL DEFAULT 'open',
  CONSTRAINT fk_batches_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
  CONSTRAINT fk_batches_instructor FOREIGN KEY (instructor_id) REFERENCES instructors(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS enrollments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  batch_id INT NOT NULL,
  enrolled_at DATETIME NOT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'active',
  completed_at DATE NULL,
  UNIQUE KEY uq_enrollment (student_id, batch_id),
  KEY idx_enr_batch (batch_id),
  CONSTRAINT fk_enr_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  CONSTRAINT fk_enr_batch FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lesson_progress (
  enrollment_id INT NOT NULL,
  lesson_id INT NOT NULL,
  done_at DATETIME NULL,
  PRIMARY KEY (enrollment_id, lesson_id),
  CONSTRAINT fk_lp_enr FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE,
  CONSTRAINT fk_lp_lesson FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS quizzes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  course_id INT NOT NULL,
  title VARCHAR(255) NOT NULL,
  pass_pct INT NOT NULL DEFAULT 50,
  minutes INT NOT NULL DEFAULT 0,
  created_at DATETIME NULL,
  CONSTRAINT fk_quizzes_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS questions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  quiz_id INT NOT NULL,
  type VARCHAR(10) NOT NULL,
  body TEXT NOT NULL,
  options TEXT NULL,
  answer TEXT NULL,
  marks DECIMAL(8,2) NOT NULL DEFAULT 1,
  sort INT NOT NULL DEFAULT 0,
  CONSTRAINT fk_questions_quiz FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS quiz_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  quiz_id INT NOT NULL,
  enrollment_id INT NOT NULL,
  score DECIMAL(8,2) NOT NULL,
  total DECIMAL(8,2) NOT NULL,
  taken_at DATETIME NOT NULL,
  answers TEXT NULL,
  KEY idx_attempt_enr (enrollment_id),
  CONSTRAINT fk_att_quiz FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE,
  CONSTRAINT fk_att_enr FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assignments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  course_id INT NOT NULL,
  title VARCHAR(255) NOT NULL,
  description TEXT NULL,
  due_date DATE NULL,
  max_marks DECIMAL(8,2) NOT NULL DEFAULT 100,
  CONSTRAINT fk_assign_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS submissions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  assignment_id INT NOT NULL,
  enrollment_id INT NOT NULL,
  submitted_at DATE NULL,
  file VARCHAR(64) NULL,
  note TEXT NULL,
  marks DECIMAL(8,2) NULL,
  feedback TEXT NULL,
  UNIQUE KEY uq_submission (assignment_id, enrollment_id),
  CONSTRAINT fk_sub_assign FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,
  CONSTRAINT fk_sub_enr FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exams (
  id INT AUTO_INCREMENT PRIMARY KEY,
  course_id INT NOT NULL,
  title VARCHAR(255) NOT NULL,
  max_marks DECIMAL(8,2) NOT NULL DEFAULT 100,
  exam_date DATE NULL,
  CONSTRAINT fk_exams_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS exam_marks (
  exam_id INT NOT NULL,
  enrollment_id INT NOT NULL,
  marks DECIMAL(8,2) NULL,
  PRIMARY KEY (exam_id, enrollment_id),
  CONSTRAINT fk_em_exam FOREIGN KEY (exam_id) REFERENCES exams(id) ON DELETE CASCADE,
  CONSTRAINT fk_em_enr FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS grade_scale (
  id INT AUTO_INCREMENT PRIMARY KEY,
  grade VARCHAR(8) NOT NULL,
  min_pct DECIMAL(5,2) NOT NULL,
  remark VARCHAR(100) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS att_sessions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  batch_id INT NOT NULL,
  `date` DATE NOT NULL,
  topic VARCHAR(255) NULL,
  UNIQUE KEY uq_att_session (batch_id, `date`),
  CONSTRAINT fk_attses_batch FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS att_marks (
  session_id INT NOT NULL,
  enrollment_id INT NOT NULL,
  status CHAR(1) NOT NULL,
  PRIMARY KEY (session_id, enrollment_id),
  KEY idx_attm_enr (enrollment_id),
  CONSTRAINT fk_attm_session FOREIGN KEY (session_id) REFERENCES att_sessions(id) ON DELETE CASCADE,
  CONSTRAINT fk_attm_enr FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoices (
  id INT AUTO_INCREMENT PRIMARY KEY,
  enrollment_id INT NULL,
  student_id INT NOT NULL,
  title VARCHAR(255) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  due_date DATE NULL,
  created_at DATETIME NOT NULL,
  KEY idx_inv_student (student_id),
  KEY idx_inv_due (due_date),
  CONSTRAINT fk_inv_enr FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE SET NULL,
  CONSTRAINT fk_inv_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  receipt_no VARCHAR(32) NOT NULL,
  invoice_id INT NULL,
  student_id INT NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  method VARCHAR(40) NULL,
  paid_at DATE NOT NULL,
  note VARCHAR(255) NULL,
  UNIQUE KEY uq_receipt (receipt_no),
  KEY idx_pay_invoice (invoice_id),
  KEY idx_pay_date (paid_at),
  CONSTRAINT fk_pay_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE SET NULL,
  CONSTRAINT fk_pay_student FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS announcements (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(255) NOT NULL,
  body TEXT NULL,
  batch_id INT NULL,
  pinned TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  CONSTRAINT fk_ann_batch FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS certificates (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cert_no VARCHAR(40) NOT NULL,
  enrollment_id INT NOT NULL,
  issued_at DATE NOT NULL,
  grade VARCHAR(8) NULL,
  UNIQUE KEY uq_cert_no (cert_no),
  UNIQUE KEY uq_cert_enr (enrollment_id),
  CONSTRAINT fk_cert_enr FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
--  DEFAULT DATA  (INSERT IGNORE / NOT EXISTS: re-importing never overwrites your changes)
-- ---------------------------------------------------------------------

INSERT IGNORE INTO settings (k, v) VALUES
  ('schema_version', '1'),
  ('institute_name', 'My Institute'),
  ('tagline', ''),
  ('address', ''),
  ('phone', ''),
  ('email', ''),
  ('currency', 'Rs.'),
  ('logo', ''),
  ('accent', '#0E7C66'),
  ('sidebar', '#14261F'),
  ('theme', 'light'),
  ('language', 'en'),
  ('timezone', 'Asia/Colombo'),
  ('modules_off', '[]'),
  ('last_backup', ''),
  ('last_auto_backup', ''),
  ('student_prefix', 'STU'),
  ('receipt_footer', 'Thank you for your payment.'),
  ('att_threshold', '75'),
  ('cert_title', 'Certificate of Completion'),
  ('cert_body', 'This is to certify that {student} has successfully completed the course {course} ({batch}) with grade {grade}.'),
  ('cert_signer', ''),
  ('cert_signer_title', 'Director');

INSERT INTO grade_scale (grade, min_pct, remark)
SELECT g.grade, g.min_pct, g.remark FROM (
  SELECT 'A' AS grade, 75 AS min_pct, 'Distinction' AS remark UNION ALL
  SELECT 'B', 65, 'Very good' UNION ALL
  SELECT 'C', 50, 'Credit' UNION ALL
  SELECT 'S', 35, 'Pass' UNION ALL
  SELECT 'F', 0, 'Fail'
) AS g
WHERE NOT EXISTS (SELECT 1 FROM grade_scale);

INSERT IGNORE INTO users (username, name, password_hash, role, must_change, created_at)
VALUES ('admin', 'Administrator', '$2y$10$/Z4OFodDv39eybRihAtI6O3rgo8UKJa79OhWbke.PztHWG8Z4zBny', 'admin', 1, NOW());
