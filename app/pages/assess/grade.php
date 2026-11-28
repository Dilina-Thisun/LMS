<?php
$bs = rows('SELECT b.id, b.name, c.title FROM batches b JOIN courses c ON c.id=b.course_id ORDER BY c.title, b.name'); $bid = (int)get('b');
$data = [];
if ($bid) foreach (rows('SELECT e.id, e.status, s.code, ' . SNAME . ' AS sname FROM enrollments e JOIN students s ON s.id=e.student_id WHERE e.batch_id=? AND e.status!="dropped" ORDER BY s.first_name', [$bid]) as $r) $data[] = $r + ['g' => enrollment_grade($r['id'])];
if (get('csv') && $bid) {
    $o = []; foreach ($data as $r) $o[] = [$r['code'], $r['sname'], $r['g']['types']['Quiz'] === null ? '' : round($r['g']['types']['Quiz'], 1), $r['g']['types']['Assignment'] === null ? '' : round($r['g']['types']['Assignment'], 1), $r['g']['types']['Exam'] === null ? '' : round($r['g']['types']['Exam'], 1), $r['g']['pct'] === null ? '' : round($r['g']['pct'], 1), $r['g']['grade']];
    csv_out('gradebook', ['Code', 'Student', 'Quizzes %', 'Assignments %', 'Exams %', 'Overall %', 'Grade'], $o);
}
view_start(); include __DIR__ . '/_head.php'; ?>
<form class="toolbar" method="get"><input type="hidden" name="r" value="assessments"><input type="hidden" name="t" value="gradebook">
  <select name="b" onchange="this.form.submit()"><option value="">Choose a batch…</option><?php foreach ($bs as $b): ?><option value="<?= $b['id'] ?>" <?= sel($b['id'], $bid) ?>><?= e($b['title'] . ' — ' . $b['name']) ?></option><?php endforeach; ?></select>
  <?php if ($bid): ?><a class="btn" href="<?= url('assessments', ['t' => 'gradebook', 'b' => $bid, 'csv' => 1]) ?>">Export CSV</a><?php endif; ?></form>
<?php if (!$bid): ?><p class="empty panel">Choose a batch to see its gradebook.</p><?php else: ?>
<section class="panel flush"><p class="muted" style="padding:1rem 1.3rem 0">Overall % = total marks earned ÷ total marks available across every quiz (best attempt), assignment and exam that has a result. Grade boundaries are set in Settings → Grading.</p>
<table class="tbl wide"><thead><tr><th>Student</th><th>Quizzes</th><th>Assignments</th><th>Exams</th><th>Overall</th><th>Grade</th></tr></thead>
<?php foreach ($data as $r): $g = $r['g']; ?><tr><td><a href="<?= url('enrollments', ['a' => 'view', 'id' => $r['id']]) ?>"><?= e($r['sname']) ?></a> <small class="muted"><?= e($r['code']) ?></small></td>
  <td><?= pct($g['types']['Quiz']) ?></td><td><?= pct($g['types']['Assignment']) ?></td><td><?= pct($g['types']['Exam']) ?></td><td><b><?= pct($g['pct']) ?></b></td><td><span class="grade"><?= e($g['grade']) ?></span></td></tr><?php endforeach; ?>
<?php if (!$data): ?><tr><td class="empty" colspan="6">No students in this batch.</td></tr><?php endif; ?></table></section><?php endif;
view_end('Gradebook');
