-- Removes every demo record (students DM-001..DM-100 and the demo courses, batches, quizzes, exams, instructors, categories).
DELETE FROM students WHERE code LIKE 'DM-%';
DELETE FROM courses WHERE id IN (60,61);
DELETE FROM instructors WHERE id IN (60,61);
DELETE FROM categories WHERE id IN (60,61);
