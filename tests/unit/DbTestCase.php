<?php
use PHPUnit\Framework\TestCase;

/** Each test starts from empty business tables (settings and the grade scale stay). */
abstract class DbTestCase extends TestCase {
    protected function setUp(): void {
        $pdo = db(); $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach (['ai_drafts', 'risk_scores', 'payments', 'invoices', 'exam_marks', 'exams', 'submissions', 'assignments', 'quiz_attempts', 'questions', 'quizzes',
                  'att_marks', 'att_sessions', 'lesson_progress', 'enrollments', 'batches', 'courses', 'students', 'instructors', 'categories'] as $t) $pdo->exec("TRUNCATE TABLE $t");
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
        unset($GLOBALS['_settings']);
    }
    /** Course + batch + student + enrolment. Returns the enrolment id. */
    protected function enrol(string $start = '2026-01-05', string $end = '2026-04-05', string $status = 'active'): int {
        q("INSERT INTO courses(id,code,title,fee,status,created_at) VALUES (1,'C1','Course',30000,'published',NOW())");
        q("INSERT INTO batches(id,course_id,name,start_date,end_date,status) VALUES (1,1,'B1',?,?,'running')", [$start, $end]);
        q("INSERT INTO students(id,code,first_name,created_at) VALUES (1,'S1','Test',NOW())");
        q("INSERT INTO enrollments(id,student_id,batch_id,enrolled_at,status) VALUES (1,1,1,NOW(),?)", [$status]);
        return 1;
    }
    protected function session(int $id, string $date): void { q("INSERT INTO att_sessions(id,batch_id,`date`) VALUES (?,1,?)", [$id, $date]); }
    protected function mark(int $session, string $st): void { q("INSERT INTO att_marks(session_id,enrollment_id,status) VALUES (?,1,?)", [$session, $st]); }
}
