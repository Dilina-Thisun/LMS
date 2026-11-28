<?php
$a = get('a', 'list');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action');
    if ($act === 'enroll') {
        $sid = (int)post('student_id'); $bid = (int)post('batch_id');
        $back = ['a' => 'new', 'student' => $sid, 'batch' => $bid];
        $b = row('SELECT b.*, c.title AS course FROM batches b JOIN courses c ON c.id=b.course_id WHERE b.id=?', [$bid]);
        if (!$sid || !$b) { flash('err', 'Choose a student and a batch.'); redirect('enrollments', $back); }
        if ($b['capacity'] > 0 && (int)val("SELECT COUNT(*) FROM enrollments WHERE batch_id=? AND status!='dropped'", [$bid]) >= $b['capacity']) { flash('err', 'This batch is full.'); redirect('enrollments', $back); }
        $net = max(0, (float)post('fee') - max(0, (float)post('discount'))); $n = max(0, min(36, (int)post('installments', '1')));
        $first = post('first_due') ?: date('Y-m-d');
        try {
            db()->beginTransaction();
            q('INSERT INTO enrollments(student_id,batch_id,enrolled_at,status) VALUES(?,?,?,?)', [$sid, $bid, date('Y-m-d H:i:s'), 'active']);
            $eid = (int)db()->lastInsertId();
            if ($n > 0 && $net > 0) {
                $each = round($net / $n, 2); $sum = 0;
                for ($i = 1; $i <= $n; $i++) {
                    $amt = $i === $n ? round($net - $sum, 2) : $each; $sum += $amt;
                    q('INSERT INTO invoices(enrollment_id,student_id,title,amount,due_date,created_at) VALUES(?,?,?,?,?,?)',
                      [$eid, $sid, ($n > 1 ? "Installment $i/$n" : 'Course fee') . ' — ' . $b['course'], $amt, date('Y-m-d', strtotime("$first +" . ($i - 1) . ' month')), date('Y-m-d H:i:s')]);
                }
            }
            db()->commit();
        } catch (PDOException $ex) { if (db()->inTransaction()) db()->rollBack(); flash('err', 'That student is already enrolled in this batch.'); redirect('enrollments', $back); }
        log_activity('enrolled', "student #$sid → " . $b['name']); flash('ok', 'Student enrolled' . ($n > 0 && $net > 0 ? " and $n invoice(s) created." : '.'));
        redirect('enrollments', ['a' => 'view', 'id' => $eid]);
    }
    if ($act === 'progress') {
        $eid = (int)post('id'); $done = array_map('intval', (array)($_POST['lessons'] ?? []));
        q('DELETE FROM lesson_progress WHERE enrollment_id=?', [$eid]);
        foreach ($done as $lid) q('INSERT IGNORE INTO lesson_progress(enrollment_id,lesson_id,done_at) VALUES(?,?,?)', [$eid, $lid, date('Y-m-d H:i:s')]);
        flash('ok', 'Progress saved.'); redirect('enrollments', ['a' => 'view', 'id' => $eid]);
    }
    if ($act === 'status') {
        $eid = (int)post('id'); $s = in_array(post('status'), ['active', 'completed', 'dropped'], true) ? post('status') : 'active';
        q('UPDATE enrollments SET status=?, completed_at=? WHERE id=?', [$s, $s === 'completed' ? date('Y-m-d') : null, $eid]);
        log_activity('enrollment ' . $s, '#' . $eid); flash('ok', 'Status updated.'); redirect('enrollments', ['a' => 'view', 'id' => $eid]);
    }
    if ($act === 'delete') {
        $eid = (int)post('id');
        if ((int)val('SELECT COUNT(*) FROM payments p JOIN invoices i ON i.id=p.invoice_id WHERE i.enrollment_id=?', [$eid]) > 0) { flash('err', 'Payments exist for this enrollment, so it cannot be deleted. Mark it Dropped instead.'); redirect('enrollments', ['a' => 'view', 'id' => $eid]); }
        q('DELETE FROM invoices WHERE enrollment_id=?', [$eid]); q('DELETE FROM enrollments WHERE id=?', [$eid]);
        flash('ok', 'Enrollment deleted.'); redirect('enrollments');
    }
}

view_start();
if ($a === 'new'):
    $students = rows("SELECT s.id, s.code, " . SNAME . " AS sname FROM students s WHERE s.status='active' ORDER BY s.first_name");
    $batches = rows("SELECT b.id, b.name, c.title, c.fee FROM batches b JOIN courses c ON c.id=b.course_id WHERE b.status IN ('open','running') ORDER BY c.title, b.name");
    $fees = []; foreach ($batches as $b) $fees[$b['id']] = (float)$b['fee'];
    $ps = (int)get('student'); $pb = (int)get('batch'); $pfee = $pb && isset($fees[$pb]) ? $fees[$pb] : 0; ?>
<div class="page-head"><h1>Enroll a student</h1></div>
<?php if (!$students || !$batches): ?><p class="flash warn">You need at least one active student and one open/running batch.</p><?php endif; ?>
<form method="post" class="panel form narrow"><?= csrf_field() ?><input type="hidden" name="action" value="enroll">
  <label>Student *<select name="student_id" required><option value="">Choose…</option><?php foreach ($students as $s): ?><option value="<?= $s['id'] ?>" <?= sel($s['id'], $ps) ?>><?= e($s['sname']) ?> (<?= e($s['code']) ?>)</option><?php endforeach; ?></select></label>
  <label>Batch *<select name="batch_id" id="batchSel" required><option value="">Choose…</option><?php foreach ($batches as $b): ?><option value="<?= $b['id'] ?>" <?= sel($b['id'], $pb) ?>><?= e($b['title']) ?> — <?= e($b['name']) ?></option><?php endforeach; ?></select></label>
  <hr><h2>Fee plan</h2>
  <div class="grid2">
    <label>Course fee<input type="number" step="0.01" min="0" name="fee" id="feeBox" value="<?= e($pfee) ?>"></label>
    <label>Discount<input type="number" step="0.01" min="0" name="discount" value="0"></label>
    <label>Installments <small class="muted">(0 = no invoice)</small><input type="number" min="0" max="36" name="installments" value="1"></label>
    <label>First due date<input type="date" name="first_due" value="<?= date('Y-m-d') ?>"></label>
  </div>
  <p class="muted small">Invoices are created monthly from the first due date. Record payments under Fees.</p>
  <div class="row"><button class="btn primary">Enroll</button><a class="btn" href="<?= url('enrollments') ?>">Cancel</a></div>
</form>
<script>var FEES=<?= json_encode($fees) ?>;document.getElementById('batchSel').addEventListener('change',function(){document.getElementById('feeBox').value=FEES[this.value]||0;});</script>

<?php elseif ($a === 'view'):
    $e = enrollment_info((int)get('id'));
    if (!$e) { flash('err', 'Enrollment not found.'); redirect('enrollments'); }
    $secs = rows('SELECT * FROM sections WHERE course_id=? ORDER BY sort, id', [$e['course_id']]);
    $done = array_column(rows('SELECT lesson_id FROM lesson_progress WHERE enrollment_id=?', [$e['id']]), 'lesson_id');
    $prog = enrollment_progress($e['id'], $e['course_id']); $att = enrollment_attendance($e['id']); $g = enrollment_grade($e['id']);
    $inv = rows(invoice_sql() . ' WHERE i.enrollment_id=? ORDER BY i.due_date', [$e['id']]);
    $cert = row('SELECT * FROM certificates WHERE enrollment_id=?', [$e['id']]); ?>
<div class="page-head"><div><h1><a href="<?= url('students', ['a' => 'view', 'id' => $e['student_id']]) ?>"><?= e($e['sname']) ?></a></h1>
  <p class="muted"><?= e($e['course']) ?> · <a href="<?= url('batches', ['a' => 'view', 'id' => $e['batch_id']]) ?>"><?= e($e['batch']) ?></a> · <?= badge($e['status']) ?> · enrolled <?= fdate($e['enrolled_at']) ?></p></div>
  <div class="row">
    <?php if ($cert): ?><a class="btn primary" href="<?= url('certificates', ['a' => 'print', 'id' => $cert['id']]) ?>">View certificate</a>
    <?php elseif ($e['status'] === 'completed'): ?><?= '<form method="post" action="' . url('certificates', ['a' => 'list']) . '" class="inline">' . csrf_field() . '<input type="hidden" name="action" value="issue"><input type="hidden" name="enrollment_id" value="' . $e['id'] . '"><button class="btn primary">Issue certificate</button></form>' ?><?php endif; ?>
    <?= act_btn('delete', ['id' => $e['id']], 'Delete', 'Delete this enrollment and its unpaid invoices?', 'danger') ?></div></div>
<div class="stats4">
  <div><small>Progress</small><b><?= pct($prog) ?></b></div><div><small>Attendance</small><b><?= pct($att) ?></b></div>
  <div><small>Overall grade</small><b><?= e($g['grade']) ?> <?= $g['pct'] === null ? '' : '<span class="muted">' . round($g['pct']) . '%</span>' ?></b></div>
  <div><small>Status</small>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= $e['id'] ?>">
      <select name="status" onchange="this.form.submit()"><?php foreach (['active', 'completed', 'dropped'] as $s): ?><option value="<?= $s ?>" <?= sel($s, $e['status']) ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select></form></div>
</div>
<div class="cols">
<section class="panel"><h2>Lesson progress</h2>
  <?php if (!$secs): ?><p class="muted">This course has no lessons yet.</p><?php else: ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="progress"><input type="hidden" name="id" value="<?= $e['id'] ?>">
    <?php foreach ($secs as $s): ?><h3><?= e($s['title']) ?></h3>
      <?php foreach (rows('SELECT id, title FROM lessons WHERE section_id=? ORDER BY sort, id', [$s['id']]) as $l): ?>
        <label class="check"><input type="checkbox" name="lessons[]" value="<?= $l['id'] ?>" <?= chk(in_array($l['id'], $done)) ?>> <?= e($l['title']) ?></label><?php endforeach; ?><?php endforeach; ?>
    <p><button class="btn primary">Save progress</button></p></form><?php endif; ?>
</section>
<div>
<section class="panel"><h2>Results</h2>
  <?php if (!$g['items']): ?><p class="muted">No quiz, assignment or exam results yet.</p><?php else: ?>
  <table class="tbl"><?php foreach ($g['items'] as [$t, $ti, $ea, $mx]): ?><tr><td class="muted"><?= $t ?></td><td><?= e($ti) ?></td><td class="right"><?= round($ea, 1) ?> / <?= round($mx, 1) ?></td></tr><?php endforeach; ?></table>
  <p class="muted small">Grade is based on results recorded so far.</p><?php endif; ?>
</section>
<section class="panel"><h2>Fees</h2>
  <?php if (!$inv): ?><p class="muted">No invoices for this enrollment.</p><?php else: ?>
  <table class="tbl"><?php foreach ($inv as $i): ?><tr><td><?= e($i['title']) ?><br><small class="muted">due <?= fdate($i['due_date']) ?></small></td><td class="right"><?= money($i['amount']) ?></td><td><?= badge(invoice_status($i)) ?></td>
    <td><?php if (invoice_status($i) !== 'paid'): ?><a class="small" href="<?= url('fees', ['a' => 'pay', 'invoice' => $i['id']]) ?>">Pay</a><?php endif; ?></td></tr><?php endforeach; ?></table><?php endif; ?>
</section></div></div>

<?php else:
    $qs = get('q'); $bf = (int)get('batch'); $st = get('status', 'active'); $w = ['1=1']; $p = [];
    if ($qs !== '') { $w[] = "(s.first_name LIKE ? OR s.last_name LIKE ? OR s.code LIKE ?)"; array_push($p, "%$qs%", "%$qs%", "%$qs%"); }
    if ($bf) { $w[] = 'e.batch_id=?'; $p[] = $bf; }
    if ($st !== 'all') { $w[] = 'e.status=?'; $p[] = $st; }
    $pg = paginate('SELECT e.id, e.status, e.enrolled_at, e.student_id, b.course_id, b.name AS batch, c.title AS course, ' . SNAME . ' AS sname, s.code
        FROM enrollments e JOIN students s ON s.id=e.student_id JOIN batches b ON b.id=e.batch_id JOIN courses c ON c.id=b.course_id WHERE ' . implode(' AND ', $w) . ' ORDER BY e.id DESC', $p);
    $allb = rows('SELECT b.id, b.name, c.title FROM batches b JOIN courses c ON c.id=b.course_id ORDER BY c.title, b.name'); ?>
<div class="page-head"><h1><?= e(t('Enrollment')) ?> <span class="pill"><?= $pg['total'] ?></span></h1><a class="btn primary" href="<?= url('enrollments', ['a' => 'new']) ?>">Enroll a student</a></div>
<form class="toolbar" method="get"><input type="hidden" name="r" value="enrollments"><input name="q" value="<?= e($qs) ?>" type="search" placeholder="Search student">
  <select name="batch" onchange="this.form.submit()"><option value="">All batches</option><?php foreach ($allb as $b): ?><option value="<?= $b['id'] ?>" <?= sel($b['id'], $bf) ?>><?= e($b['title'] . ' — ' . $b['name']) ?></option><?php endforeach; ?></select>
  <select name="status" onchange="this.form.submit()"><?php foreach (['active' => 'Active', 'completed' => 'Completed', 'dropped' => 'Dropped', 'all' => 'All'] as $k => $l): ?><option value="<?= $k ?>" <?= sel($k, $st) ?>><?= $l ?></option><?php endforeach; ?></select><button class="btn">Search</button></form>
<section class="panel flush"><?php if (!$pg['rows']): ?><p class="empty">Nothing here yet.</p><?php else: ?>
<table class="tbl wide"><thead><tr><th>Student</th><th>Course</th><th>Batch</th><th>Enrolled</th><th>Progress</th><th>Status</th></tr></thead>
<?php foreach ($pg['rows'] as $r): ?><tr><td><a href="<?= url('enrollments', ['a' => 'view', 'id' => $r['id']]) ?>"><?= e($r['sname']) ?></a> <small class="muted"><?= e($r['code']) ?></small></td><td><?= e($r['course']) ?></td><td><?= e($r['batch']) ?></td>
  <td class="nowrap"><?= fdate($r['enrolled_at']) ?></td><td><?= pct(enrollment_progress($r['id'], $r['course_id'])) ?></td><td><?= badge($r['status']) ?></td></tr><?php endforeach; ?></table><?php endif; ?></section><?= pager($pg) ?>
<?php endif;
view_end('Enrollment');
