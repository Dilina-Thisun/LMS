<?php
$a = get('a', 'list');
$bstat = ['open' => 'Open for enrollment', 'running' => 'Running', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action');
    if ($act === 'save') {
        $id = (int)post('id'); $back = $id ? ['a' => 'edit', 'id' => $id] : ['a' => 'new'];
        if (post('name') === '' || !post('course_id')) { flash('err', 'Pick a course and name the batch.'); redirect('batches', $back); }
        $v = [(int)post('course_id'), post('name'), post('instructor_id') ?: null, post('start_date') ?: null, post('end_date') ?: null, post('schedule'), (int)post('capacity'), post('status', 'open')];
        if ($id) q('UPDATE batches SET course_id=?,name=?,instructor_id=?,start_date=?,end_date=?,schedule=?,capacity=?,status=? WHERE id=?', [...$v, $id]);
        else { q('INSERT INTO batches(course_id,name,instructor_id,start_date,end_date,schedule,capacity,status) VALUES(?,?,?,?,?,?,?,?)', $v); $id = (int)db()->lastInsertId(); }
        log_activity('batch saved', post('name')); flash('ok', 'Batch saved.'); redirect('batches', ['a' => 'view', 'id' => $id]);
    }
    if ($act === 'delete') {
        $id = (int)post('id');
        if ((int)val('SELECT COUNT(*) FROM enrollments WHERE batch_id=?', [$id]) > 0) { flash('err', 'This batch has enrolled students. Mark it Completed or Cancelled instead.'); redirect('batches', ['a' => 'view', 'id' => $id]); }
        q('DELETE FROM batches WHERE id=?', [$id]); flash('ok', 'Batch deleted.'); redirect('batches');
    }
    if ($act === 'save_instructor') {
        $id = (int)post('id');
        if (post('name') === '') { flash('err', 'Instructor name is required.'); redirect('batches', ['a' => 'instructors']); }
        if ($id) q('UPDATE instructors SET name=?,phone=?,email=?,notes=? WHERE id=?', [post('name'), post('phone'), post('email'), post('notes'), $id]);
        else q('INSERT INTO instructors(name,phone,email,notes) VALUES(?,?,?,?)', [post('name'), post('phone'), post('email'), post('notes')]);
        flash('ok', 'Instructor saved.'); redirect('batches', ['a' => 'instructors']);
    }
    if ($act === 'delete_instructor') { q('DELETE FROM instructors WHERE id=?', [(int)post('id')]); flash('ok', 'Instructor removed.'); redirect('batches', ['a' => 'instructors']); }
}

$courses = rows('SELECT id, title FROM courses ORDER BY title'); $ins = rows('SELECT * FROM instructors ORDER BY name');
view_start();
if ($a === 'new' || $a === 'edit'):
    $b = $a === 'edit' ? row('SELECT * FROM batches WHERE id=?', [(int)get('id')]) : ['status' => 'open', 'course_id' => (int)get('course'), 'capacity' => 0];
    if (!$b) { flash('err', 'Batch not found.'); redirect('batches'); } ?>
<div class="page-head"><h1><?= $a === 'edit' ? 'Edit batch' : 'New batch' ?></h1></div>
<?php if (!$courses): ?><p class="flash warn">Create a course first — every batch belongs to a course.</p><?php endif; ?>
<form method="post" class="panel form"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($b['id'] ?? 0) ?>">
  <div class="grid3">
    <label>Course *<select name="course_id" required><option value="">—</option><?php foreach ($courses as $c): ?><option value="<?= $c['id'] ?>" <?= sel($c['id'], $b['course_id']) ?>><?= e($c['title']) ?></option><?php endforeach; ?></select></label>
    <label>Batch name *<input name="name" value="<?= e($b['name'] ?? '') ?>" placeholder="e.g. 2026 Weekend A" required></label>
    <label>Instructor<select name="instructor_id"><option value="">—</option><?php foreach ($ins as $i): ?><option value="<?= $i['id'] ?>" <?= sel($i['id'], $b['instructor_id'] ?? '') ?>><?= e($i['name']) ?></option><?php endforeach; ?></select></label>
    <label>Start date<input type="date" name="start_date" value="<?= e($b['start_date'] ?? '') ?>"></label>
    <label>End date<input type="date" name="end_date" value="<?= e($b['end_date'] ?? '') ?>"></label>
    <label>Capacity <small class="muted">(0 = no limit)</small><input type="number" min="0" name="capacity" value="<?= (int)$b['capacity'] ?>"></label>
    <label class="span2">Schedule <small class="muted">(e.g. Sat &amp; Sun 9–12)</small><input name="schedule" value="<?= e($b['schedule'] ?? '') ?>"></label>
    <label>Status<select name="status"><?php foreach ($bstat as $k => $l): ?><option value="<?= $k ?>" <?= sel($k, $b['status']) ?>><?= $l ?></option><?php endforeach; ?></select></label>
  </div>
  <div class="row"><button class="btn primary">Save batch</button><a class="btn" href="<?= url('batches') ?>">Cancel</a></div>
</form>

<?php elseif ($a === 'view'):
    $b = row('SELECT b.*, c.title AS course, i.name AS instructor FROM batches b JOIN courses c ON c.id=b.course_id LEFT JOIN instructors i ON i.id=b.instructor_id WHERE b.id=?', [(int)get('id')]);
    if (!$b) { flash('err', 'Batch not found.'); redirect('batches'); }
    $st = rows('SELECT e.id, e.status, e.student_id, s.code, ' . SNAME . ' AS sname FROM enrollments e JOIN students s ON s.id=e.student_id WHERE e.batch_id=? ORDER BY s.first_name', [$b['id']]); ?>
<div class="page-head"><div><h1><?= e($b['name']) ?></h1><p class="muted"><a href="<?= url('courses', ['a' => 'view', 'id' => $b['course_id']]) ?>"><?= e($b['course']) ?></a> · <?= badge($b['status']) ?> · <?= e($b['instructor'] ?: 'No instructor') ?> · <?= fdate($b['start_date']) ?> – <?= fdate($b['end_date']) ?><?= $b['schedule'] ? ' · ' . e($b['schedule']) : '' ?></p></div>
  <div class="row"><a class="btn primary" href="<?= url('enrollments', ['a' => 'new', 'batch' => $b['id']]) ?>">Enroll student</a><a class="btn" href="<?= url('attendance', ['b' => $b['id']]) ?>">Take attendance</a>
  <a class="btn" href="<?= url('assessments', ['t' => 'gradebook', 'b' => $b['id']]) ?>">Gradebook</a><a class="btn" href="<?= url('batches', ['a' => 'edit', 'id' => $b['id']]) ?>">Edit</a><?= act_btn('delete', ['id' => $b['id']], 'Delete', 'Delete this batch?', 'danger') ?></div></div>
<section class="panel flush"><p class="muted" style="padding:1rem 1.3rem 0"><?= count($st) ?> enrolled<?= $b['capacity'] ? ' of ' . (int)$b['capacity'] : '' ?></p>
<?php if (!$st): ?><p class="empty">No students in this batch yet.</p><?php else: ?>
<table class="tbl wide"><thead><tr><th>Student</th><th>Status</th><th>Progress</th><th>Attendance</th><th>Grade</th></tr></thead>
<?php foreach ($st as $r): $g = enrollment_grade($r['id']); ?><tr><td><a href="<?= url('enrollments', ['a' => 'view', 'id' => $r['id']]) ?>"><?= e($r['sname']) ?></a> <small class="muted"><?= e($r['code']) ?></small></td><td><?= badge($r['status']) ?></td>
  <td><?= pct(enrollment_progress($r['id'], $b['course_id'])) ?></td><td><?= pct(enrollment_attendance($r['id'])) ?></td><td><?= e($g['grade']) ?></td></tr><?php endforeach; ?></table><?php endif; ?>
</section>

<?php elseif ($a === 'instructors'):
    $ed = get('edit') !== '' ? row('SELECT * FROM instructors WHERE id=?', [(int)get('edit')]) : null; ?>
<div class="page-head"><h1>Instructors</h1><a class="btn" href="<?= url('batches') ?>">← Batches</a></div>
<div class="cols">
<section class="panel flush"><table class="tbl wide"><thead><tr><th>Name</th><th>Phone</th><th>Email</th><th>Batches</th><th></th></tr></thead>
<?php foreach ($ins as $i): ?><tr><td><?= e($i['name']) ?></td><td><?= e($i['phone']) ?></td><td><?= e($i['email']) ?></td><td><?= (int)val('SELECT COUNT(*) FROM batches WHERE instructor_id=?', [$i['id']]) ?></td>
  <td class="right"><a class="small" href="<?= url('batches', ['a' => 'instructors', 'edit' => $i['id']]) ?>">Edit</a> <?= act_btn('delete_instructor', ['id' => $i['id']], '✕', 'Remove this instructor?', 'ghost') ?></td></tr><?php endforeach; ?>
<?php if (!$ins): ?><tr><td class="empty" colspan="5">No instructors yet.</td></tr><?php endif; ?></table></section>
<form method="post" class="panel form"><?= csrf_field() ?><input type="hidden" name="action" value="save_instructor"><input type="hidden" name="id" value="<?= (int)($ed['id'] ?? 0) ?>">
  <h2><?= $ed ? 'Edit instructor' : 'Add instructor' ?></h2>
  <label>Name *<input name="name" value="<?= e($ed['name'] ?? '') ?>" required></label>
  <label>Phone<input name="phone" value="<?= e($ed['phone'] ?? '') ?>"></label>
  <label>Email<input type="email" name="email" value="<?= e($ed['email'] ?? '') ?>"></label>
  <label>Notes<textarea name="notes" rows="2"><?= e($ed['notes'] ?? '') ?></textarea></label>
  <div class="row"><button class="btn primary">Save</button><?php if ($ed): ?><a class="btn" href="<?= url('batches', ['a' => 'instructors']) ?>">Cancel</a><?php endif; ?></div></form>
</div>

<?php else:
    $qs = get('q'); $st = get('status'); $w = ['1=1']; $p = [];
    if ($qs !== '') { $w[] = '(b.name LIKE ? OR c.title LIKE ?)'; $p[] = "%$qs%"; $p[] = "%$qs%"; }
    if ($st !== '') { $w[] = 'b.status=?'; $p[] = $st; }
    $pg = paginate("SELECT b.*, c.title AS course, i.name AS instructor, (SELECT COUNT(*) FROM enrollments e WHERE e.batch_id=b.id AND e.status!='dropped') AS n
        FROM batches b JOIN courses c ON c.id=b.course_id LEFT JOIN instructors i ON i.id=b.instructor_id WHERE " . implode(' AND ', $w) . ' ORDER BY b.id DESC', $p); ?>
<div class="page-head"><h1><?= e(t('Batches')) ?> <span class="pill"><?= $pg['total'] ?></span></h1><div class="row"><a class="btn" href="<?= url('batches', ['a' => 'instructors']) ?>">Instructors</a><a class="btn primary" href="<?= url('batches', ['a' => 'new']) ?>">Add batch</a></div></div>
<form class="toolbar" method="get"><input type="hidden" name="r" value="batches"><input name="q" value="<?= e($qs) ?>" type="search" placeholder="Search batch or course">
  <select name="status" onchange="this.form.submit()"><option value="">Any status</option><?php foreach ($bstat as $k => $l): ?><option value="<?= $k ?>" <?= sel($k, $st) ?>><?= $l ?></option><?php endforeach; ?></select><button class="btn">Search</button></form>
<section class="panel flush"><?php if (!$pg['rows']): ?><p class="empty">No batches yet. <a href="<?= url('batches', ['a' => 'new']) ?>">Create one</a>.</p><?php else: ?>
<table class="tbl wide"><thead><tr><th>Batch</th><th>Course</th><th>Instructor</th><th>Dates</th><th>Students</th><th>Status</th></tr></thead>
<?php foreach ($pg['rows'] as $b): ?><tr><td><a href="<?= url('batches', ['a' => 'view', 'id' => $b['id']]) ?>"><?= e($b['name']) ?></a></td><td><?= e($b['course']) ?></td><td><?= e($b['instructor'] ?: '—') ?></td>
  <td class="nowrap"><?= fdate($b['start_date']) ?></td><td><?= (int)$b['n'] ?><?= $b['capacity'] ? ' / ' . (int)$b['capacity'] : '' ?></td><td><?= badge($b['status']) ?></td></tr><?php endforeach; ?></table><?php endif; ?></section><?= pager($pg) ?>
<?php endif;
view_end('Batches');
