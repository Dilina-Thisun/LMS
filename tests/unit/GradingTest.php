<?php
/** Quiz marking, grade scale and gradebook percentage. */
final class GradingTest extends DbTestCase {
    public function testGradeScaleBoundaries(): void {
        foreach ([[100, 'A'], [75, 'A'], [74.9, 'B'], [65, 'B'], [50, 'C'], [49.9, 'S'], [35, 'S'], [34.9, 'F'], [0, 'F']] as [$pct, $g]) $this->assertSame($g, grade_for((float)$pct), "$pct%");
    }
    public function testMcqAndTrueFalseAreExact(): void {
        $this->assertSame(2.0, grade_answer(['type' => 'mcq', 'answer' => '1', 'marks' => 2], '1'));
        $this->assertSame(0.0, grade_answer(['type' => 'mcq', 'answer' => '1', 'marks' => 2], '0'));
        $this->assertSame(1.0, grade_answer(['type' => 'tf', 'answer' => 'true', 'marks' => 1], 'true'));
        $this->assertSame(0.0, grade_answer(['type' => 'tf', 'answer' => 'true', 'marks' => 1], 'false'));
    }
    public function testShortAnswerIgnoresCaseAndAcceptsAlternatives(): void {
        $q = ['type' => 'short', 'answer' => 'HTML | hypertext markup language', 'marks' => 1];
        $this->assertSame(1.0, grade_answer($q, 'html'));
        $this->assertSame(1.0, grade_answer($q, 'Hypertext Markup Language'));
        $this->assertSame(0.0, grade_answer($q, 'css'));
    }
    public function testBlankAnswerScoresZero(): void { $this->assertSame(0.0, grade_answer(['type' => 'short', 'answer' => 'x', 'marks' => 1], '  ')); }

    public function testGradebookUsesBestQuizAttemptPlusAssignmentsAndExams(): void {
        $e = $this->enrol();
        q("INSERT INTO quizzes(id,course_id,title,created_at) VALUES (1,1,'Q1',NOW())");
        q("INSERT INTO quiz_attempts(quiz_id,enrollment_id,score,total,taken_at,answers) VALUES (1,1,4,10,NOW(),'{}'),(1,1,8,10,NOW(),'{}')");   // best = 8/10
        q("INSERT INTO assignments(id,course_id,title,max_marks) VALUES (1,1,'A1',50)"); q("INSERT INTO submissions(assignment_id,enrollment_id,marks) VALUES (1,1,30)");
        q("INSERT INTO exams(id,course_id,title,max_marks) VALUES (1,1,'E1',40)"); q("INSERT INTO exam_marks(exam_id,enrollment_id,marks) VALUES (1,1,22)");
        $g = enrollment_grade($e);
        $this->assertEqualsWithDelta((8 + 30 + 22) / (10 + 50 + 40) * 100, $g['pct'], 0.001);   // 60%
        $this->assertSame('C', $g['grade']);
    }
    public function testItemsWithoutResultsAreIgnored(): void {
        $e = $this->enrol(); q("INSERT INTO assignments(id,course_id,title,max_marks) VALUES (1,1,'A1',50)");
        $g = enrollment_grade($e); $this->assertNull($g['pct']); $this->assertSame('—', $g['grade']);
    }
    public function testAttendanceRateCountsPresentAndLate(): void {
        $e = $this->enrol(); foreach ([1 => 'P', 2 => 'L', 3 => 'A', 4 => 'A'] as $i => $s) { $this->session($i, "2026-01-0$i"); $this->mark($i, $s); }
        $this->assertEqualsWithDelta(50.0, enrollment_attendance($e), 0.001);
    }
}
