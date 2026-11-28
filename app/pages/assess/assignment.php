<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action');
    if ($act === 'save') {
        $id = (int)post('id');
        if (post('title') === '' || !(int)post('course_id')) { flash('err', 'Choose a course and enter a title.'); redirect('assessments', ['t' => 'assignments']); }
        $v = [(int)post('course_id'), post('title'), post('description'), post('due_date') ?: null, max(1, (float)post('max_marks', '100'))];
        if ($id) q('UPDATE assignments SET course_id=?,title=?,description=?,due_date=?,max_marks=? WHERE id=?', [...$v, $id]);
        else { q('INSERT INTO assignments(course_id,title,description,due_date,max_marks) VALUES(?,?,?,?,?)', $v); $id = (int)db()->lastInsertId(); }
        flash('ok', 'Assignment saved.'); redirect('assessments', ['t' => 'assignment', 'id' => $id]);
    }
    if ($act === 'delete') { q('DELETE FROM assignments WHERE id=?', [(int)post('id')]); flash('ok', 'Assignment deleted.'); redirect('assessments', ['t' => 'assignments']); }
    if ($act === 'grade') {
        $aid = (int)post('id'); $as = row('SELECT * FROM assignments WHERE id=?', [$aid]); if (!$as) redirect('assessments', ['t' => 'assignments']);
        foreach ((array)($_POST['sub'] ?? []) as $eid => $d) {
            $eid = (int)$eid; $marks = trim($d['marks'] ?? ''); $sd = trim($d['date'] ?? ''); $note = trim($d['note'] ?? ''); $fb = trim($d['fb'] ?? '');
            $file = upload_at('file', $eid); $old = row('SELECT * FROM submissions WHERE assignment_id=? AND enrollment_id=?', [$aid, $eid]);
            if ($marks === '' && $sd === '' && $note === '' && $fb === '' && !$file && !$old) continue;
            if ($marks !== '' && (float)$marks > $as['max_marks']) { flash('err', 'Marks cannot exceed ' . $as['max_marks'] . '.'); continue; }
            q('INSERT INTO submissions(assignment_id,enrollment_id,submitted_at,file,note,marks,feedback) VALUES(?,?,?,?,?,?,?)
               ON DUPLICATE KEY UPDATE submitted_at=VALUES(submitted_at), note=VALUES(note), marks=VALUES(marks), feedback=VALUES(feedback)' . ($file ? ', file=VALUES(file)' : ''),
              [$aid, $eid, $sd ?: ($marks !== '' || $file ? date('Y-m-d') : null), $file, $note, $marks === '' ? null : (float)$marks, $fb]);
        }
        flash('ok', 'Submissions saved.'); redirect('assessments', ['t' => 'assignment', 'id' => $aid, 'b' => (int)post('b')]);
    }
}
view_start();
if ($t === 'assignment'):
    $as = row('SELECT a.*, c.title AS course FROM assignments a JOIN courses c ON c.id=a.course_id WHERE a.id=?', [(int)get('id')]);
    if (!$as) redirect('assessments', ['t' => 'assignments']);
    $bs = rows('SELECT id, name FROM batches WHERE course_id=? ORDER BY id DESC', [$as['course_id']]); $bid = (int)get('b') ?: ($bs[0]['id'] ?? 0);
    $en = $bid ? rows("SELECT e.id, " . SNAME . " AS sname, s.code, sub.submitted_at, sub.file, sub.note, sub.marks, sub.feedback FROM enrollments e JOIN students s ON s.id=e.student_id
        LEFT JOIN submissions sub ON sub.assignment_id=? AND sub.enrollment_id=e.id WHERE e.batch_id=? AND e.status!='dropped' ORDER BY s.first_name", [$as['id'], $bid]) : []; ?>
<div class="page-head"><div><h1><?= e($as['title']) ?></h1><p class="muted"><?= e($as['course']) ?> · max <?= round($as['max_marks'], 1) ?> marks<?= $as['due_date'] ? ' · due ' . fdate($as['due_date']) : '' ?></p></div>
  <div class="row"><a class="btn" href="<?= url('assessments', ['t' => 'assignments', 'course' => $as['course_id']]) ?>">← All assignments</a><?= act_btn('delete', ['id' => $as['id']], 'Delete', 'Delete this assignment and its marks?', 'danger') ?></div></div>
<?php if ($as['description']): ?><section class="panel"><?= nl2br(e($as['description'])) ?></section><?php endif; ?>
<form class="toolbar" method="get"><input type="hidden" name="r" value="assessments"><input type="hidden" name="t" value="assignment"><input type="hidden" name="id" value="<?= $as['id'] ?>">
  <select name="b" onchange="this.form.submit()"><?php foreach ($bs as $b): ?><option value="<?= $b['id'] ?>" <?= sel($b['id'], $bid) ?>><?= e($b['name']) ?></option><?php endforeach; ?></select></form>
<?php if (!$en): ?><p class="empty panel">No students in this batch.</p><?php else: ?>
<form method="post" enctype="multipart/form-data" class="panel flush"><?= csrf_field() ?><input type="hidden" name="action" value="grade"><input type="hidden" name="id" value="<?= $as['id'] ?>"><input type="hidden" name="b" value="<?= $bid ?>">
<table class="tbl wide sheet"><thead><tr><th>Student</th><th>Submitted</th><th>File</th><th>Marks / <?= round($as['max_marks']) ?></th><th>Feedback</th></tr></thead>
<?php foreach ($en as $r): ?><tr><td><?= e($r['sname']) ?><br><small class="muted"><?= e($r['code']) ?></small></td>
  <td><input type="date" name="sub[<?= $r['id'] ?>][date]" value="<?= e($r['submitted_at']) ?>"></td>
  <td><?php if ($r['file']): ?><a class="small" href="<?= e(file_url($r['file'])) ?>" target="_blank">View</a><br><?php endif; ?><input type="file" name="file[<?= $r['id'] ?>]"><input type="hidden" name="sub[<?= $r['id'] ?>][note]" value="<?= e($r['note']) ?>"></td>
  <td><input type="number" step="0.5" min="0" max="<?= e($as['max_marks']) ?>" name="sub[<?= $r['id'] ?>][marks]" value="<?= e($r['marks']) ?>" class="mark"></td>
  <td><input name="sub[<?= $r['id'] ?>][fb]" value="<?= e($r['feedback']) ?>" placeholder="Optional"></td></tr><?php endforeach; ?></table>
<div class="row" style="padding:1rem 1.3rem"><button class="btn primary">Save marks</button></div></form><?php endif; ?>

<?php else:
    $list = rows('SELECT a.*, c.title AS course, (SELECT COUNT(*) FROM submissions s WHERE s.assignment_id=a.id) AS n, (SELECT COUNT(*) FROM submissions s WHERE s.assignment_id=a.id AND s.marks IS NOT NULL) AS marked FROM assignments a JOIN courses c ON c.id=a.course_id ' . ($cid ? 'WHERE a.course_id=' . $cid : '') . ' ORDER BY a.id DESC');
    include __DIR__ . '/_head.php'; ?>
<form class="toolbar" method="get"><input type="hidden" name="r" value="assessments"><input type="hidden" name="t" value="assignments"><select name="course" onchange="this.form.submit()"><option value="">All courses</option><?php foreach ($courses as $c): ?><option value="<?= $c['id'] ?>" <?= sel($c['id'], $cid) ?>><?= e($c['title']) ?></option><?php endforeach; ?></select></form>
<div class="cols"><section class="panel flush"><?php if (!$list): ?><p class="empty">No assignments yet.</p><?php else: ?>
<table class="tbl wide"><thead><tr><th>Assignment</th><th>Course</th><th>Due</th><th>Marked</th></tr></thead><?php foreach ($list as $z): ?><tr><td><a href="<?= url('assessments', ['t' => 'assignment', 'id' => $z['id']]) ?>"><?= e($z['title']) ?></a></td><td><?= e($z['course']) ?></td><td class="nowrap"><?= fdate($z['due_date']) ?></td><td><?= (int)$z['marked'] ?></td></tr><?php endforeach; ?></table><?php endif; ?></section>
<form method="post" class="panel form"><?= csrf_field() ?><input type="hidden" name="action" value="save"><h2>New assignment</h2>
  <label>Course<select name="course_id" required><option value="">Choose…</option><?php foreach ($courses as $c): ?><option value="<?= $c['id'] ?>" <?= sel($c['id'], $cid) ?>><?= e($c['title']) ?></option><?php endforeach; ?></select></label>
  <label>Title<input name="title" required></label><label>Instructions<textarea name="description" rows="3"></textarea></label>
  <div class="grid2"><label>Due date<input type="date" name="due_date"></label><label>Max marks<input type="number" step="0.5" min="1" name="max_marks" value="100"></label></div><button class="btn primary">Create assignment</button></form></div>
<?php endif;
view_end('Assessments');
