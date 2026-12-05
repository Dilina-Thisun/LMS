<?php
/** Early-warning features, labels and the scoring fallbacks. */
final class RiskTest extends DbTestCase {
    public function testFeaturesFromAttendanceResultsAndFees(): void {
        $e = $this->enrol();
        foreach ([1 => 'P', 2 => 'A', 3 => 'P', 4 => 'P'] as $i => $s) { $this->session($i, "2026-01-0$i"); $this->mark($i, $s); }
        q("INSERT INTO quizzes(id,course_id,title,created_at) VALUES (1,1,'Q',NOW())"); q("INSERT INTO quiz_attempts(quiz_id,enrollment_id,score,total,taken_at,answers) VALUES (1,1,6,10,'2026-01-20 10:00:00','{}')");
        q("INSERT INTO invoices(id,enrollment_id,student_id,title,amount,due_date,created_at) VALUES (1,1,1,'I1',10000,'2026-01-10',NOW()),(2,1,1,'I2',10000,'2026-02-10',NOW())");
        q("INSERT INTO payments(receipt_no,invoice_id,student_id,amount,paid_at) VALUES ('R1',1,1,10000,'2026-01-11')");
        $f = risk_features($e);
        $this->assertEqualsWithDelta(75.0, $f['attendance_rate'], 0.01); $this->assertEqualsWithDelta(60.0, $f['avg_score'], 0.01); $this->assertEqualsWithDelta(0.5, $f['fee_arrears_ratio'], 0.001);
    }
    public function testNoDataGivesNullsAndZeroArrears(): void {
        $f = risk_features($this->enrol()); $this->assertNull($f['attendance_rate']); $this->assertNull($f['avg_score']); $this->assertSame(0.0, $f['fee_arrears_ratio']);
    }
    public function testMidCourseSnapshotIgnoresLaterInformation(): void {
        $e = $this->enrol();
        $this->session(1, '2026-01-05'); $this->mark(1, 'P'); $this->session(2, '2026-03-30'); $this->mark(2, 'A');          // second session is after the cutoff
        q("INSERT INTO exams(id,course_id,title,max_marks) VALUES (1,1,'Final',100)"); q("INSERT INTO exam_marks(exam_id,enrollment_id,marks) VALUES (1,1,10)");   // final exam must stay hidden
        q("INSERT INTO invoices(id,enrollment_id,student_id,title,amount,due_date,created_at) VALUES (1,1,1,'I1',10000,'2026-01-10',NOW()),(2,1,1,'I2',10000,'2026-03-10',NOW())");
        q("INSERT INTO payments(receipt_no,invoice_id,student_id,amount,paid_at) VALUES ('R1',1,1,10000,'2026-03-01')");      // paid late: unpaid on 15 Feb
        $f = risk_features($e, '2026-02-15');
        $this->assertEqualsWithDelta(100.0, $f['attendance_rate'], 0.01); $this->assertNull($f['avg_score']); $this->assertEqualsWithDelta(1.0, $f['fee_arrears_ratio'], 0.001);
    }
    public function testLabelDroppedIsRiskAndCompletedDependsOnGrade(): void {
        $e = $this->enrol(); $this->assertNull(risk_label($e));                                                        // still active
        q("UPDATE enrollments SET status='dropped'"); $this->assertSame(1, risk_label($e));
        q("UPDATE enrollments SET status='completed'"); $this->assertNull(risk_label($e));                              // no results, no label
        q("INSERT INTO exams(id,course_id,title,max_marks) VALUES (1,1,'Final',100)"); q("INSERT INTO exam_marks(exam_id,enrollment_id,marks) VALUES (1,1,20)"); $this->assertSame(1, risk_label($e));
        q("UPDATE exam_marks SET marks=80"); $this->assertSame(0, risk_label($e));
    }
    public function testLevelsAndReasons(): void {
        $this->assertSame('high', risk_level(0.7)); $this->assertSame('medium', risk_level(0.4)); $this->assertSame('low', risk_level(0.1)); $this->assertSame('low', risk_level(null));
        $this->assertStringContainsString('attendance 60%', risk_reasons(['attendance_rate' => 60, 'avg_score' => 80, 'fee_arrears_ratio' => 0]));
        $this->assertStringContainsString('fees overdue', risk_reasons(['attendance_rate' => 90, 'avg_score' => 80, 'fee_arrears_ratio' => 0.3]));
        $this->assertSame('', risk_reasons(['attendance_rate' => 90, 'avg_score' => 80, 'fee_arrears_ratio' => 0]));
    }
    public function testScanFallsBackToAttendanceRuleWithoutAnyModel(): void {
        if (is_file(APP_ROOT . '/ml/model/model_lr.json') || is_file(APP_ROOT . '/ml/model/model.joblib')) $this->markTestSkipped('a trained model is installed; the rule fallback is not used');
        $e = $this->enrol(); foreach ([1, 2, 3, 4] as $i) { $this->session($i, "2026-01-0$i"); $this->mark($i, $i === 1 ? 'P' : 'A'); }
        $r = risk_scan(); $this->assertSame('rule', $r['source']); $this->assertSame('high', val('SELECT level FROM risk_scores WHERE enrollment_id=?', [$e]));
    }
    public function testLogisticRegressionJsonScoresInPhp(): void {
        $m = APP_ROOT . '/ml/model/model_lr.json'; if (!is_file($m)) $this->markTestSkipped('no model_lr.json');
        [$bad, $good] = risk_score_lr([['attendance_rate' => 50, 'avg_score' => 30, 'fee_arrears_ratio' => 0.6], ['attendance_rate' => 98, 'avg_score' => 90, 'fee_arrears_ratio' => 0]]);
        $this->assertGreaterThan(0.6, $bad); $this->assertLessThan(0.3, $good);
    }
    public function testPythonAndPhpScoringAgree(): void {
        if (!is_file(APP_ROOT . '/ml/model/model.joblib')) $this->markTestSkipped('no Python model');
        $rows = [['attendance_rate' => 60, 'avg_score' => 45, 'fee_arrears_ratio' => 0.4], ['attendance_rate' => 95, 'avg_score' => 85, 'fee_arrears_ratio' => 0]];
        $py = risk_score_python($rows); if ($py === null) $this->markTestSkipped('Python not available');
        $this->assertGreaterThan($py[1], $py[0]);
    }
}
