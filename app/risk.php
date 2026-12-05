<?php
/** Early-warning function: finds students who may drop out or fail, from attendance, assessment results and fee arrears.
 *  Scoring order: (1) Python model (ml/predict.py), (2) logistic regression coefficients in ml/model/model_lr.json scored in PHP,
 *  (3) the simple rule "attendance below the threshold". The result is advice for staff, never an automatic decision. */

function risk_python(): string { return defined('RISK_PYTHON') ? RISK_PYTHON : (stripos(PHP_OS, 'WIN') === 0 ? 'python' : 'python3'); }
function risk_model_info(): ?array { $f = APP_ROOT . '/ml/model/metrics.json'; return is_file($f) ? json_decode(file_get_contents($f), true) : null; }

/**
 * Feature values for one enrolment. With $cutoff (Y-m-d) only information known on that date is used,
 * which gives a mid-course snapshot for building training data. Without it, everything recorded so far is used.
 */
function risk_features(int $eid, ?string $cutoff = null): array {
    $e = row('SELECT b.course_id FROM enrollments e JOIN batches b ON b.id=e.batch_id WHERE e.id=?', [$eid]);
    if (!$e) return ['attendance_rate' => null, 'avg_score' => null, 'fee_arrears_ratio' => 0.0, 'sessions' => 0, 'results' => 0];
    $asOf = $cutoff ?: date('Y-m-d');

    $p = [$eid]; $w = '';
    if ($cutoff) { $w = ' AND s.`date` <= ?'; $p[] = $cutoff; }
    $a = row("SELECT COUNT(*) n, COALESCE(SUM(m.status IN ('P','L')),0) p FROM att_marks m JOIN att_sessions s ON s.id=m.session_id WHERE m.enrollment_id=?" . $w, $p);
    $att = $a['n'] > 0 ? $a['p'] / $a['n'] * 100 : null;

    $earn = $max = 0.0; $results = 0; $cid = $e['course_id'];
    $qp = [$eid, $eid]; $qw = '';
    if ($cutoff) { $qw = ' AND DATE(a.taken_at) <= ?'; $qp = [$eid, $cutoff, $eid, $cutoff]; }
    $sub = fn($col) => "(SELECT $col FROM quiz_attempts a WHERE a.quiz_id=qz.id AND a.enrollment_id=?$qw ORDER BY a.score DESC LIMIT 1)";
    foreach (rows('SELECT ' . $sub('a.score') . ' AS sc, ' . $sub('a.total') . ' AS tot FROM quizzes qz WHERE qz.course_id=?', array_merge($qp, [$cid])) as $r)
        if ($r['sc'] !== null && $r['tot'] > 0) { $earn += $r['sc']; $max += $r['tot']; $results++; }
    $sp = [$eid, $cid]; $sw = '';
    if ($cutoff) { $sw = ' AND s.submitted_at <= ?'; $sp[] = $cutoff; }
    foreach (rows('SELECT a.max_marks, s.marks FROM assignments a JOIN submissions s ON s.assignment_id=a.id AND s.enrollment_id=? WHERE a.course_id=? AND s.marks IS NOT NULL' . $sw, $sp) as $r)
        if ($r['max_marks'] > 0) { $earn += $r['marks']; $max += $r['max_marks']; $results++; }
    if (!$cutoff)   // final exams are only used for live scoring; a mid-course snapshot must not see them
        foreach (rows('SELECT x.max_marks, m.marks FROM exams x JOIN exam_marks m ON m.exam_id=x.id AND m.enrollment_id=? WHERE x.course_id=? AND m.marks IS NOT NULL', [$eid, $cid]) as $r)
            if ($r['max_marks'] > 0) { $earn += $r['marks']; $max += $r['max_marks']; $results++; }
    $score = $max > 0 ? $earn / $max * 100 : null;

    $f = row('SELECT COALESCE(SUM(i.amount),0) AS due, COALESCE(SUM(GREATEST(i.amount - COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.invoice_id=i.id AND p.paid_at <= ?),0), 0)),0) AS owed
              FROM invoices i WHERE i.enrollment_id=? AND i.due_date <= ?', [$asOf, $eid, $asOf]);
    $ratio = $f['due'] > 0 ? min(1.0, $f['owed'] / $f['due']) : 0.0;
    return ['attendance_rate' => $att === null ? null : round($att, 1), 'avg_score' => $score === null ? null : round($score, 1),
            'fee_arrears_ratio' => round($ratio, 3), 'sessions' => (int)$a['n'], 'results' => $results];
}

/** 1 = dropped, or completed with the lowest grade; 0 = completed with a pass; null = outcome not known yet. */
function risk_label(int $eid): ?int {
    $s = val('SELECT status FROM enrollments WHERE id=?', [$eid]);
    if ($s === 'dropped') return 1;
    if ($s !== 'completed') return null;
    $g = enrollment_grade($eid);
    if ($g['pct'] === null) return null;
    return $g['grade'] === val('SELECT grade FROM grade_scale ORDER BY min_pct ASC LIMIT 1') ? 1 : 0;
}

function risk_level(?float $score): string { return $score === null ? 'low' : ($score >= 0.6 ? 'high' : ($score >= 0.35 ? 'medium' : 'low')); }

function risk_reasons(array $f): string {
    $r = []; $thr = (float)setting('att_threshold', '75');
    if ($f['attendance_rate'] !== null && $f['attendance_rate'] < $thr) $r[] = 'attendance ' . round($f['attendance_rate']) . '%';
    if ($f['avg_score'] !== null && $f['avg_score'] < 50) $r[] = 'average result ' . round($f['avg_score']) . '%';
    if ($f['fee_arrears_ratio'] > 0) $r[] = round($f['fee_arrears_ratio'] * 100) . '% of fees overdue';
    return implode(', ', $r);
}

/** Scores with the Python model. Returns a list of probabilities in input order, or null if Python / the model is not available. */
function risk_score_python(array $rows): ?array {
    if (!is_file(APP_ROOT . '/ml/model/model.joblib') || !function_exists('proc_open')) return null;
    $p = @proc_open([risk_python(), APP_ROOT . '/ml/predict.py'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($p)) return null;
    fwrite($pipes[0], json_encode($rows)); fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($p) !== 0) return null;
    $d = json_decode($out, true);
    return is_array($d) && count($d) === count($rows) ? array_map(fn($x) => (float)$x['score'], $d) : null;
}

/** Scores with the exported logistic regression (plain PHP, no Python needed). */
function risk_score_lr(array $rows): ?array {
    $f = APP_ROOT . '/ml/model/model_lr.json';
    if (!is_file($f)) return null;
    $m = json_decode(file_get_contents($f), true); $out = [];
    foreach ($rows as $r) {
        $z = $m['intercept'];
        foreach ($m['features'] as $i => $name) { $x = $r[$name] ?? null; if ($x === null) $x = $m['median'][$i]; $z += $m['coef'][$i] * (($x - $m['mean'][$i]) / ($m['scale'][$i] ?: 1)); }
        $out[] = 1 / (1 + exp(-$z));
    }
    return $out;
}

/** Recomputes the risk score of every active enrolment in an open or running batch. Returns counts for the dashboard message. */
function risk_scan(): array {
    $list = rows("SELECT e.id FROM enrollments e JOIN batches b ON b.id=e.batch_id WHERE e.status='active' AND b.status IN ('open','running')");
    $feat = []; $ids = [];
    foreach ($list as $r) { $f = risk_features((int)$r['id']); if ($f['sessions'] === 0 && $f['results'] === 0) continue; $feat[] = $f; $ids[] = (int)$r['id']; }
    $scores = $feat ? risk_score_python($feat) : []; $src = 'model';
    if ($scores === null) { $scores = risk_score_lr($feat); $src = 'lr'; }
    $thr = (float)setting('att_threshold', '75'); $now = date('Y-m-d H:i:s'); $n = ['high' => 0, 'medium' => 0, 'low' => 0];
    db()->exec('DELETE FROM risk_scores');
    foreach ($ids as $i => $eid) {
        $f = $feat[$i];
        if ($scores === null) { $sc = null; $lv = ($f['attendance_rate'] !== null && $f['attendance_rate'] < $thr) ? 'high' : 'low'; $s = 'rule'; }
        else { $sc = $scores[$i]; $lv = risk_level($sc); $s = $src; }
        $n[$lv]++;
        q('INSERT INTO risk_scores(enrollment_id,score,level,source,features,reasons,scored_at) VALUES(?,?,?,?,?,?,?)', [$eid, $sc, $lv, $s, json_encode($f), risk_reasons($f), $now]);
    }
    return ['scored' => count($ids), 'source' => $ids ? ($scores === null ? 'rule' : $src) : '', 'levels' => $n];
}
