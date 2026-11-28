-- =====================================================================
--  LMS 2.0 — OPTIONAL demo data (2 courses, 2 batches, 5 students, fees, attendance, a quiz, grades)
--  Use it to try every screen before entering real records.
--  HOW: phpMyAdmin -> click the `lms` database on the left -> Import -> choose this file.
--  Re-importing is safe (rows that already exist are skipped).
-- =====================================================================
SET NAMES utf8mb4;

INSERT IGNORE INTO categories (id, name) VALUES (1, 'IT'), (2, 'Languages');

INSERT IGNORE INTO instructors (id, name, phone, email) VALUES
 (1, 'Mr. Kasun Fernando', '0771234567', 'kasun@example.com'),
 (2, 'Ms. Nadeesha Perera', '0712345678', NULL);

INSERT IGNORE INTO courses (id, code, title, category_id, description, fee, duration, status, created_at) VALUES
 (1, 'WD101', 'Web Development', 1, 'HTML, CSS and a first website, step by step.', 30000, '3 months', 'published', '2026-08-01 09:00:00'),
 (2, 'EN101', 'Spoken English', 2, 'Everyday conversation for work and study.', 12000, '2 months', 'published', '2026-08-01 09:30:00');

INSERT IGNORE INTO sections (id, course_id, title, sort) VALUES
 (1, 1, 'HTML Basics', 1), (2, 1, 'CSS Styling', 2), (3, 2, 'Everyday Conversation', 1);

INSERT IGNORE INTO lessons (id, section_id, title, type, content, minutes, sort) VALUES
 (1, 1, 'What is HTML?', 'text', 'HTML describes the structure of a web page using tags such as <h1>, <p> and <a>.', 20, 1),
 (2, 1, 'Headings and paragraphs', 'text', 'Use <h1>–<h6> for headings and <p> for paragraphs.', 25, 2),
 (3, 2, 'Selectors and colours', 'text', 'CSS selects elements and styles them: colour, spacing, fonts.', 30, 1),
 (4, 3, 'Greetings and introductions', 'text', 'Practise: Hello, my name is … Nice to meet you.', 30, 1),
 (5, 3, 'At the shop', 'text', 'Practise asking prices and quantities politely.', 30, 2);

INSERT IGNORE INTO batches (id, course_id, name, instructor_id, start_date, end_date, schedule, capacity, status) VALUES
 (1, 1, '2026 Weekend A', 1, '2026-09-05', '2026-12-06', 'Sat & Sun 9.00 – 12.00', 20, 'running'),
 (2, 2, '2026 Evening B', 2, '2026-10-01', '2026-11-30', 'Mon & Wed 6.00 – 8.00 pm', 15, 'open');

INSERT IGNORE INTO students (id, code, first_name, last_name, gender, phone, address, guardian_name, guardian_phone, custom, status, created_at) VALUES
 (1, 'STU-0001', 'Nimal', 'Perera', 'Male', '0771110001', 'Gampaha', 'S. Perera', '0771110009', '{}', 'active', '2026-08-20 10:00:00'),
 (2, 'STU-0002', 'Kamala', 'Silva', 'Female', '0771110002', 'Weliweriya', 'R. Silva', '0771110008', '{}', 'active', '2026-08-21 10:00:00'),
 (3, 'STU-0003', 'සුනිල්', 'ප්‍රනාන්දු', 'Male', '0771110003', 'Kiribathgoda', NULL, NULL, '{}', 'active', '2026-08-22 10:00:00'),
 (4, 'STU-0004', 'Ayesha', 'Fernando', 'Female', '0771110004', 'Negombo', NULL, NULL, '{}', 'active', '2026-09-25 10:00:00'),
 (5, 'STU-0005', 'Ruwan', 'Jayasinghe', 'Male', '0771110005', 'Ja-Ela', NULL, NULL, '{}', 'active', '2026-09-26 10:00:00');

INSERT IGNORE INTO enrollments (id, student_id, batch_id, enrolled_at, status) VALUES
 (1, 1, 1, '2026-09-01 10:00:00', 'active'), (2, 2, 1, '2026-09-01 10:30:00', 'active'), (3, 3, 1, '2026-09-02 09:00:00', 'active'),
 (4, 4, 2, '2026-09-28 10:00:00', 'active'), (5, 5, 2, '2026-09-29 10:00:00', 'active'), (6, 1, 2, '2026-10-02 10:00:00', 'active');

INSERT IGNORE INTO lesson_progress (enrollment_id, lesson_id, done_at) VALUES
 (1, 1, '2026-09-06 11:00:00'), (1, 2, '2026-09-13 11:00:00'), (1, 3, '2026-09-20 11:00:00'), (2, 1, '2026-09-06 11:30:00'), (3, 1, '2026-09-06 11:45:00');

INSERT IGNORE INTO invoices (id, enrollment_id, student_id, title, amount, due_date, created_at) VALUES
 (1, 1, 1, 'Installment 1/3 — Web Development', 10000, '2026-09-05', '2026-09-01 10:00:00'),
 (2, 1, 1, 'Installment 2/3 — Web Development', 10000, '2026-10-05', '2026-09-01 10:00:00'),
 (3, 1, 1, 'Installment 3/3 — Web Development', 10000, '2026-11-05', '2026-09-01 10:00:00'),
 (4, 2, 2, 'Course fee — Web Development', 30000, '2026-09-10', '2026-09-01 10:30:00'),
 (5, 3, 3, 'Installment 1/2 — Web Development', 15000, '2026-09-05', '2026-09-02 09:00:00'),
 (6, 3, 3, 'Installment 2/2 — Web Development', 15000, '2026-10-20', '2026-09-02 09:00:00'),
 (7, 4, 4, 'Course fee — Spoken English', 12000, '2026-10-05', '2026-09-28 10:00:00'),
 (8, 5, 5, 'Course fee — Spoken English', 12000, '2026-11-05', '2026-09-29 10:00:00'),
 (9, 6, 1, 'Course fee — Spoken English', 12000, '2026-10-30', '2026-10-02 10:00:00');

INSERT IGNORE INTO payments (id, receipt_no, invoice_id, student_id, amount, method, paid_at, note) VALUES
 (1, 'RCT-00001', 1, 1, 10000, 'Cash', '2026-09-05', NULL),
 (2, 'RCT-00002', 2, 1, 10000, 'Bank transfer', '2026-10-04', NULL),
 (3, 'RCT-00003', 5, 3, 15000, 'Cash', '2026-09-05', NULL),
 (4, 'RCT-00004', 7, 4, 6000, 'Cash', '2026-10-05', 'Part payment');

INSERT IGNORE INTO att_sessions (id, batch_id, `date`, topic) VALUES
 (1, 1, '2026-10-03', 'HTML structure'), (2, 1, '2026-10-04', 'Forms'), (3, 1, '2026-10-10', 'CSS intro'), (4, 2, '2026-10-05', 'Greetings');

INSERT IGNORE INTO att_marks (session_id, enrollment_id, status) VALUES
 (1, 1, 'P'), (1, 2, 'P'), (1, 3, 'P'),
 (2, 1, 'P'), (2, 2, 'A'), (2, 3, 'P'),
 (3, 1, 'P'), (3, 2, 'A'), (3, 3, 'L'),
 (4, 4, 'P'), (4, 5, 'P'), (4, 6, 'L');

INSERT IGNORE INTO quizzes (id, course_id, title, pass_pct, minutes, created_at) VALUES (1, 1, 'HTML Basics Quiz', 50, 10, '2026-09-20 10:00:00');

INSERT IGNORE INTO questions (id, quiz_id, type, body, options, answer, marks, sort) VALUES
 (1, 1, 'mcq', 'Which tag creates a link?', '["<p>","<a>","<div>"]', '1', 2, 1),
 (2, 1, 'tf', 'HTML is a programming language.', NULL, 'false', 1, 2),
 (3, 1, 'short', 'What does CSS stand for?', NULL, 'Cascading Style Sheets|Cascading Style Sheet', 2, 3);

INSERT IGNORE INTO quiz_attempts (id, quiz_id, enrollment_id, score, total, taken_at, answers) VALUES
 (1, 1, 1, 5, 5, '2026-10-06 11:00:00', '{"1":"1","2":"false","3":"cascading style sheets"}'),
 (2, 1, 2, 2, 5, '2026-10-06 11:20:00', '{"1":"1","2":"true","3":""}');

INSERT IGNORE INTO assignments (id, course_id, title, description, due_date, max_marks) VALUES
 (1, 1, 'Build a personal landing page', 'Create a one-page site with a heading, an image and a contact link.', '2026-10-30', 100);

INSERT IGNORE INTO submissions (id, assignment_id, enrollment_id, submitted_at, marks, feedback) VALUES
 (1, 1, 1, '2026-10-20', 82, 'Clean layout.'), (2, 1, 2, '2026-10-22', 64, 'Check the spacing and colours.');

INSERT IGNORE INTO exams (id, course_id, title, max_marks, exam_date) VALUES (1, 1, 'Mid-term Practical', 100, '2026-10-12');

INSERT IGNORE INTO exam_marks (exam_id, enrollment_id, marks) VALUES (1, 1, 74), (1, 2, 58), (1, 3, 66);

INSERT IGNORE INTO announcements (id, title, body, batch_id, pinned, created_at) VALUES
 (1, 'Welcome to the new term', 'Classes for the Weekend A batch continue every Saturday and Sunday at 9.00 am.', NULL, 1, '2026-10-01 08:00:00'),
 (2, 'Mid-term practical results', 'Results are available from the office.', 1, 0, '2026-10-14 08:00:00');
