<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action');
    if ($act === 'save') {
        if (post('title') === '' || !(int)post('course_id')) { flash('err', 'Choose a course and enter a title.'); redirect('assessments', ['t' => 'exams']); }
        $id = (int)post('id'); $v = [(int)post('course_id'), post('title'), max(1, (float)post('max_marks', '100')), post('exam_date') ?: null];
        if ($id) q('UPDATE exams SET course_id=?,title=?,max_marks=?,exam_date=? WHERE id=?', [...$v, $id]);
        else { q('INSERT INTO exams(course_id,title,max_marks,exam_date) VALUES(?,?,?,?)', $v); $id = (int)db()->lastInsertId(); }
        flash('ok', 'Exam saved.'); redirect('assessments', ['t' => 'exam', 'id' => $id]);
    }
    if ($act === 'delete') { q('DELETE FROM exams WHERE id=?', [(int)post('id')]); flash('ok', 'Exam deleted.'); redirect('assessments', ['t' => 'exams']); }
    if ($act === 'marks') {
        $x = row('SELECT * FROM exams WHERE id=?', [(int)post('id')]); if (!$x) redirect('assessments', ['t' => 'exams']);
        foreach ((array)($_POST['m'] ?? []) as $eid => $m) {
            $m = trim($m);
            if ($m === '') { q('DELETE FROM exam_marks WHERE exam_id=? AND enrollment_id=?', [$x['id'], (int)$eid]); continue; }
            if ((float)$m > $x['max_marks'] || (float)$m < 0) { flash('err', 'Marks must be between 0 and ' . $x['max_marks'] . '.'); continue; }
            q('INSERT INTO exam_marks(exam_id,enrollment_id,marks) VALUES(?,?,?) ON DUPLICATE KEY UPDATE marks=VALUES(marks)', [$x['id'], (int)$eid, (float)$m]);
        }
        flash('ok', 'Marks saved.'); redirect('assessments', ['t' => 'exam', 'id' => $x['id'], 'b' => (int)post('b')]);
    }
}
view_start();
if ($t === 'exam'):
    $x = row('SELECT x.*, c.title AS course FROM exams x JOIN courses c ON c.id=x.course_id WHERE x.id=?', [(int)get('id')]);
    if (!$x) redirect('assessments', ['t' => 'exams']);
    $bs = rows('SELECT id, name FROM batches WHERE course_id=? ORDER BY id DESC', [$x['course_id']]); $bid = (int)get('b') ?: ($bs[0]['id'] ?? 0);
    $en = $bid ? rows("SELECT e.id, " . SNAME . " AS sname, s.code, m.marks FROM enrollments e JOIN students s ON s.id=e.student_id LEFT JOIN exam_marks m ON m.exam_id=? AND m.enrollment_id=e.id WHERE e.batch_id=? AND e.status!='dropped' ORDER BY s.first_name", [$x['id'], $bid]) : []; ?>
<div class="page-head"><div><h1><?= e($x['title']) ?></h1><p class="muted"><?= e($x['course']) ?> · out of <?= round($x['max_marks'], 1) ?><?= $x['exam_date'] ? ' · ' . fdate($x['exam_date']) : '' ?></p></div>
  <div class="row"><a class="btn" href="<?= url('assessments', ['t' => 'exams', 'course' => $x['course_id']]) ?>">← All exams</a><?= act_btn('delete', ['id' => $x['id']], 'Delete', 'Delete this exam and its marks?', 'danger') ?></div></div>
<form class="toolbar" method="get"><input type="hidden" name="r" value="assessments"><input type="hidden" name="t" value="exam"><input type="hidden" name="id" value="<?= $x['id'] ?>"><select name="b" onchange="this.form.submit()"><?php foreach ($bs as $b): ?><option value="<?= $b['id'] ?>" <?= sel($b['id'], $bid) ?>><?= e($b['name']) ?></option><?php endforeach; ?></select></form>
<?php if (!$en): ?><p class="empty panel">No students in this batch.</p><?php else: ?>
<form method="post" class="panel flush"><?= csrf_field() ?><input type="hidden" name="action" value="marks"><input type="hidden" name="id" value="<?= $x['id'] ?>"><input type="hidden" name="b" value="<?= $bid ?>">
<table class="tbl wide sheet"><thead><tr><th>Student</th><th>Marks / <?= round($x['max_marks']) ?></th><th>Percent</th></tr></thead>
<?php foreach ($en as $r): ?><tr><td><?= e($r['sname']) ?> <small class="muted"><?= e($r['code']) ?></small></td><td><input class="mark" type="number" step="0.5" min="0" max="<?= e($x['max_marks']) ?>" name="m[<?= $r['id'] ?>]" value="<?= e($r['marks']) ?>"></td><td><?= $r['marks'] === null ? '—' : round($r['marks'] / $x['max_marks'] * 100) . '%' ?></td></tr><?php endforeach; ?></table>
<div class="row" style="padding:1rem 1.3rem"><button class="btn primary">Save marks</button></div></form><?php endif; ?>

<?php else:
    $list = rows('SELECT x.*, c.title AS course, (SELECT COUNT(*) FROM exam_marks m WHERE m.exam_id=x.id) AS n FROM exams x JOIN courses c ON c.id=x.course_id ' . ($cid ? 'WHERE x.course_id=' . $cid : '') . ' ORDER BY x.id DESC');
    include __DIR__ . '/_head.php'; ?>
<form class="toolbar" method="get"><input type="hidden" name="r" value="assessments"><input type="hidden" name="t" value="exams"><select name="course" onchange="this.form.submit()"><option value="">All courses</option><?php foreach ($courses as $c): ?><option value="<?= $c['id'] ?>" <?= sel($c['id'], $cid) ?>><?= e($c['title']) ?></option><?php endforeach; ?></select></form>
<div class="cols"><section class="panel flush"><?php if (!$list): ?><p class="empty">No exams yet. Use exams for paper tests, practicals and finals — you type in the marks.</p><?php else: ?>
<table class="tbl wide"><thead><tr><th>Exam</th><th>Course</th><th>Date</th><th>Marks entered</th></tr></thead><?php foreach ($list as $z): ?><tr><td><a href="<?= url('assessments', ['t' => 'exam', 'id' => $z['id']]) ?>"><?= e($z['title']) ?></a></td><td><?= e($z['course']) ?></td><td class="nowrap"><?= fdate($z['exam_date']) ?></td><td><?= (int)$z['n'] ?></td></tr><?php endforeach; ?></table><?php endif; ?></section>
<form method="post" class="panel form"><?= csrf_field() ?><input type="hidden" name="action" value="save"><h2>New exam</h2>
  <label>Course<select name="course_id" required><option value="">Choose…</option><?php foreach ($courses as $c): ?><option value="<?= $c['id'] ?>" <?= sel($c['id'], $cid) ?>><?= e($c['title']) ?></option><?php endforeach; ?></select></label>
  <label>Title<input name="title" placeholder="e.g. Mid-term" required></label><div class="grid2"><label>Date<input type="date" name="exam_date"></label><label>Out of<input type="number" step="0.5" min="1" name="max_marks" value="100"></label></div><button class="btn primary">Create exam</button></form></div>
<?php endif;
view_end('Assessments');
