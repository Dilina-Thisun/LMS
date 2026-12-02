-- AI-supported functions (schema version 2). Safe to run twice.
-- ai_drafts: questions drafted by the LLM. They live here until an instructor accepts them;
-- only accepted/edited drafts are copied into `questions`, so students never see unreviewed AI output.
CREATE TABLE IF NOT EXISTS ai_drafts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  quiz_id INT NOT NULL,
  lesson_id INT NULL,
  type VARCHAR(10) NOT NULL,
  body TEXT NOT NULL,
  options TEXT NULL,
  answer TEXT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'pending',   -- pending | accepted | edited | rejected
  rating TINYINT NULL,                              -- instructor rating 1-5 (objective O4)
  model VARCHAR(64) NULL,
  question_id INT NULL,
  created_at DATETIME NOT NULL,
  decided_at DATETIME NULL,
  KEY idx_draft_quiz (quiz_id, status),
  CONSTRAINT fk_draft_quiz FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
