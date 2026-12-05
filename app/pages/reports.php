<?php
$a = get('a', 'hub'); $today = date('Y-m-d');
$from = get('from', date('Y-m-01')); $to = get('to', $today);

if ($a === 'transcript') {
    $s = row('SELECT s.*, ' . SNAME . ' AS sname FROM students s WHERE s.id=?', [(int)get('student')]); if (!$s) redirect('reports');
    $enr = rows('SELECT e.id, e.status, e.completed_at, b.course_id, b.name AS batch, c.title AS course FROM enrollments e JOIN batches b ON b.id=e.batch_id JOIN courses c ON c.id=b.course_id WHERE e.student_id=? ORDER BY e.id', [$s['id']]);
    print_start('Transcript — ' . $s['sname']);
    echo '<div class="doc">' . letterhead() . '<h2>Academic transcript</h2><p><b>' . e($s['sname']) . '</b> (' . e($s['code']) . ')' . ($s['dob'] ? ' · born ' . fdate($s['dob']) : '') . '</p>';
    echo '<table class="tbl wide"><thead><tr><th>Course</th><th>Batch</th><th>Status</th><th>Attendance</th><th>Result</th><th>Grade</th></tr></thead>';
    foreach ($enr as $r) { $g = enrollment_grade($r['id']); echo '<tr><td>' . e($r['course']) . '</td><td>' . e($r['batch']) . '</td><td>' . e(ucfirst($r['status'])) . '</td><td>' . pct(enrollment_attendance($r['id'])) . '</td><td>' . pct($g['pct']) . '</td><td><b>' . e($g['grade']) . '</b></td></tr>'; }
    echo '</table><p class="muted small">Printed ' . fdate($today) . '. Grades are computed from recorded quiz, assignment and exam results.</p></div>';
    print_end(); exit;
}
if ($a === 'ml_csv') {   // anonymised mid-course snapshot of finished enrolments, for training the early-warning model
    $salt = setting('ml_salt', ''); if ($salt === '') { $salt = bin2hex(random_bytes(8)); set_setting('ml_salt', $salt); }
    $o = [];
    foreach (rows("SELECT e.id, e.student_id, b.start_date, b.end_date FROM enrollments e JOIN batches b ON b.id=e.batch_id WHERE e.status IN ('completed','dropped') AND b.start_date IS NOT NULL AND b.end_date IS NOT NULL") as $r) {
        $y = risk_label((int)$r['id']); if ($y === null) continue;
        $cut = date('Y-m-d', (int)((strtotime($r['start_date']) + strtotime($r['end_date'])) / 2));
        $f = risk_features((int)$r['id'], $cut); if ($f['sessions'] === 0 && $f['results'] === 0) continue;
        $o[] = [substr(sha1($salt . $r['student_id'] . '-' . $r['id']), 0, 10), $f['attendance_rate'], $f['avg_score'], $f['fee_arrears_ratio'], $y];
    }
    csv_out('early-warning-data', ['rid', 'attendance_rate', 'avg_score', 'fee_arrears_ratio', 'at_risk'], $o);
}
if ($a === 'ai_csv') {
    csv_out('ai-quiz-drafts', ['id', 'quiz_id', 'type', 'status', 'rating', 'model', 'created_at', 'decided_at'],
            array_map('array_values', rows("SELECT id, quiz_id, type, status, rating, model, created_at, decided_at FROM ai_drafts ORDER BY id")));
}
if ($a === 'income_csv' || $a === 'outstanding_csv' || $a === 'courses_csv') {
    if ($a === 'income_csv') csv_out('income', ['Date', 'Receipt', 'Student', 'Method', 'Amount'], array_map('array_values', rows('SELECT p.paid_at, p.receipt_no, ' . SNAME . ', p.method, p.amount FROM payments p JOIN students s ON s.id=p.student_id WHERE p.paid_at BETWEEN ? AND ? ORDER BY p.paid_at', [$from, $to])));
    if ($a === 'outstanding_csv') { $o = []; foreach (rows('SELECT * FROM (' . invoice_sql() . ') AS inv WHERE paid < amount - 0.005 ORDER BY due_date') as $i) $o[] = [$i['scode'], $i['sname'], $i['title'], $i['due_date'], $i['amount'], $i['paid'], round($i['amount'] - $i['paid'], 2), invoice_status($i)]; csv_out('outstanding', ['Code', 'Student', 'Invoice', 'Due', 'Amount', 'Paid', 'Balance', 'Status'], $o); }
}

view_start(); ?>
<div class="page-head"><h1><?= e(t('Reports')) ?></h1></div>
<div class="tabs"><?php foreach (['hub' => 'Overview', 'income' => 'Income', 'outstanding' => 'Outstanding fees', 'courses' => 'Courses', 'attendance' => 'Attendance'] as $k => $l): ?><a class="<?= $a === $k ? 'on' : '' ?>" href="<?= url('reports', ['a' => $k]) ?>"><?= $l ?></a><?php endforeach; ?></div>

<?php if ($a === 'income'):
    $rows = rows('SELECT SUBSTR(paid_at, 1, 7) AS m, COUNT(*) AS n, SUM(amount) AS total FROM payments WHERE paid_at BETWEEN ? AND ? GROUP BY m ORDER BY m', [$from, $to]);
    $by = rows('SELECT method, SUM(amount) AS total FROM payments WHERE paid_at BETWEEN ? AND ? GROUP BY method ORDER BY total DESC', [$from, $to]); $sum = array_sum(array_column($rows, 'total')); ?>
<form class="toolbar" method="get"><input type="hidden" name="r" value="reports"><input type="hidden" name="a" value="income">From <input type="date" name="from" value="<?= e($from) ?>"> to <input type="date" name="to" value="<?= e($to) ?>"><button class="btn">Show</button>
  <span class="grow"></span><a class="btn" href="<?= url('reports', ['a' => 'income_csv', 'from' => $from, 'to' => $to]) ?>">Export CSV</a></form>
<div class="stats3"><div><small>Total collected</small><b><?= money($sum) ?></b></div><div><small>Payments</small><b><?= array_sum(array_column($rows, 'n')) ?></b></div><div><small>Months</small><b><?= count($rows) ?></b></div></div>
<div class="cols"><section class="panel"><h2>By month</h2><canvas id="inc" height="140"></canvas></section>
<section class="panel"><h2>By method</h2><table class="tbl"><?php foreach ($by as $r): ?><tr><td><?= e($r['method']) ?></td><td class="right"><?= money($r['total']) ?></td></tr><?php endforeach; ?><?php if (!$by): ?><tr><td class="muted">No payments in this period.</td></tr><?php endif; ?></table></section></div>
<script src="assets/vendor/chart.umd.js"></script><script>var cs=getComputedStyle(document.documentElement);new Chart(document.getElementById('inc'),{type:'bar',data:{labels:<?= json_encode(array_column($rows, 'm')) ?>,datasets:[{data:<?= json_encode(array_map('floatval', array_column($rows, 'total'))) ?>,backgroundColor:cs.getPropertyValue('--accent').trim(),borderRadius:4}]},options:{plugins:{legend:{display:false}},scales:{x:{ticks:{color:cs.getPropertyValue('--muted').trim()},grid:{display:false}},y:{beginAtZero:true,ticks:{color:cs.getPropertyValue('--muted').trim()},grid:{color:cs.getPropertyValue('--line').trim()}}}}});</script>

<?php elseif ($a === 'outstanding'):
    $inv = rows('SELECT * FROM (' . invoice_sql() . ') AS inv WHERE paid < amount - 0.005 ORDER BY due_date'); $tot = 0; foreach ($inv as $i) $tot += $i['amount'] - $i['paid']; ?>
<div class="toolbar"><b>Total outstanding <?= money($tot) ?></b><span class="grow"></span><a class="btn" href="<?= url('reports', ['a' => 'outstanding_csv']) ?>">Export CSV</a></div>
<section class="panel flush"><?php if (!$inv): ?><p class="empty">No outstanding fees.</p><?php else: ?><table class="tbl wide"><thead><tr><th>Student</th><th>Invoice</th><th>Due</th><th class="right">Balance</th><th>Status</th></tr></thead>
<?php foreach ($inv as $i): ?><tr><td><a href="<?= url('students', ['a' => 'view', 'id' => $i['student_id']]) ?>"><?= e($i['sname']) ?></a></td><td><?= e($i['title']) ?></td><td class="nowrap"><?= fdate($i['due_date']) ?></td><td class="right"><?= money($i['amount'] - $i['paid']) ?></td><td><?= badge(invoice_status($i)) ?></td></tr><?php endforeach; ?></table><?php endif; ?></section>

<?php elseif ($a === 'courses'):
    $cs = rows('SELECT c.id, c.title, (SELECT COUNT(*) FROM enrollments e JOIN batches b ON b.id=e.batch_id WHERE b.course_id=c.id) AS n,
        (SELECT COUNT(*) FROM enrollments e JOIN batches b ON b.id=e.batch_id WHERE b.course_id=c.id AND e.status="completed") AS done,
        (SELECT COUNT(*) FROM enrollments e JOIN batches b ON b.id=e.batch_id WHERE b.course_id=c.id AND e.status="dropped") AS dropped FROM courses c ORDER BY n DESC'); ?>
<section class="panel flush"><?php if (!$cs): ?><p class="empty">No courses yet.</p><?php else: ?><table class="tbl wide"><thead><tr><th>Course</th><th>Enrolled</th><th>Completed</th><th>Dropped</th><th>Completion rate</th><th>Avg. result</th></tr></thead>
<?php foreach ($cs as $c): $sum = 0; $k = 0; foreach (rows('SELECT e.id FROM enrollments e JOIN batches b ON b.id=e.batch_id WHERE b.course_id=?', [$c['id']]) as $e) { $g = enrollment_grade($e['id']); if ($g['pct'] !== null) { $sum += $g['pct']; $k++; } } ?>
  <tr><td><a href="<?= url('courses', ['a' => 'view', 'id' => $c['id']]) ?>"><?= e($c['title']) ?></a></td><td><?= (int)$c['n'] ?></td><td><?= (int)$c['done'] ?></td><td><?= (int)$c['dropped'] ?></td><td><?= $c['n'] ? round($c['done'] / $c['n'] * 100) . '%' : '—' ?></td><td><?= $k ? round($sum / $k) . '%' : '—' ?></td></tr><?php endforeach; ?></table><?php endif; ?></section>

<?php elseif ($a === 'attendance'):
    $bs = rows('SELECT b.id, b.name, c.title, (SELECT COUNT(*) FROM att_sessions s WHERE s.batch_id=b.id) AS ns,
        (SELECT COUNT(*) FROM att_marks m JOIN att_sessions s ON s.id=m.session_id WHERE s.batch_id=b.id) AS tot,
        (SELECT COUNT(*) FROM att_marks m JOIN att_sessions s ON s.id=m.session_id WHERE s.batch_id=b.id AND m.status IN ("P","L")) AS pr FROM batches b JOIN courses c ON c.id=b.course_id ORDER BY c.title, b.name'); ?>
<section class="panel flush"><?php if (!$bs): ?><p class="empty">No batches yet.</p><?php else: ?><table class="tbl wide"><thead><tr><th>Batch</th><th>Course</th><th>Sessions</th><th>Attendance rate</th><th></th></tr></thead>
<?php foreach ($bs as $b): ?><tr><td><?= e($b['name']) ?></td><td><?= e($b['title']) ?></td><td><?= (int)$b['ns'] ?></td><td><?= $b['tot'] ? round($b['pr'] / $b['tot'] * 100) . '%' : '—' ?></td><td class="right"><a class="small" href="<?= url('attendance', ['a' => 'summary', 'b' => $b['id']]) ?>">Details</a></td></tr><?php endforeach; ?></table><?php endif; ?></section>

<?php else: ?>
<div class="cols">
  <section class="panel"><h2>Income</h2><p class="muted">Collections by month and payment method, with CSV export.</p><a class="btn" href="<?= url('reports', ['a' => 'income']) ?>">Open</a></section>
  <section class="panel"><h2>Outstanding fees</h2><p class="muted">Every unpaid or overdue invoice with balances.</p><a class="btn" href="<?= url('reports', ['a' => 'outstanding']) ?>">Open</a></section>
  <section class="panel"><h2>Courses</h2><p class="muted">Enrollment, completion rate and average result per course.</p><a class="btn" href="<?= url('reports', ['a' => 'courses']) ?>">Open</a></section>
  <section class="panel"><h2>Attendance</h2><p class="muted">Attendance rate for each batch.</p><a class="btn" href="<?= url('reports', ['a' => 'attendance']) ?>">Open</a></section>
  <section class="panel"><h2>Gradebook</h2><p class="muted">Per-batch results with CSV export.</p><a class="btn" href="<?= url('assessments', ['t' => 'gradebook']) ?>">Open</a></section>
  <section class="panel"><h2>AI data (for the evaluation)</h2><p class="muted">Anonymised early-warning training data, and the review log of AI-drafted quiz questions.</p>
    <a class="btn" href="<?= url('reports', ['a' => 'ml_csv']) ?>">Early-warning CSV</a> <a class="btn" href="<?= url('reports', ['a' => 'ai_csv']) ?>">AI drafts CSV</a></section>
  <section class="panel"><h2>Student transcript</h2><p class="muted">Open any student and choose Transcript to print one.</p><a class="btn" href="<?= url('students') ?>">Find a student</a></section>
</div>
<?php endif;
view_end('Reports');
