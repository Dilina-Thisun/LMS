<?php
$a = get('a', 'list');
$cf = rows('SELECT * FROM custom_fields ORDER BY sort, id');

function cf_input(array $f, string $v): string {
    $n = 'cf_' . $f['id']; $req = $f['required'] ? 'required' : '';
    if ($f['type'] === 'select') {
        $o = '<option value="">—</option>';
        foreach (preg_split('/\r?\n/', (string)$f['options'], -1, PREG_SPLIT_NO_EMPTY) as $opt) $o .= '<option ' . sel($opt, $v) . '>' . e(trim($opt)) . '</option>';
        return "<select name=\"$n\" $req>$o</select>";
    }
    $t = in_array($f['type'], ['number', 'date'], true) ? $f['type'] : 'text';
    return "<input type=\"$t\" name=\"$n\" value=\"" . e($v) . "\" $req>";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = post('action');
    if ($act === 'save') {
        $id = (int)post('id'); $back = $id ? ['a' => 'edit', 'id' => $id] : ['a' => 'new'];
        if (post('first_name') === '') { flash('err', 'First name is required.'); redirect('students', $back); }
        $custom = [];
        foreach ($cf as $f) {
            $v = post('cf_' . $f['id']);
            if ($f['required'] && $v === '') { flash('err', $f['label'] . ' is required.'); redirect('students', $back); }
            $custom[$f['id']] = $v;
        }
        $vals = [post('first_name'), post('last_name'), post('gender'), post('dob') ?: null, post('nic'), post('phone'), post('email'), post('address'),
                 post('guardian_name'), post('guardian_phone'), json_encode($custom, JSON_UNESCAPED_UNICODE), post('status', 'active'), post('notes')];
        $photo = image_data_uri('photo');
        if ($id) {
            q('UPDATE students SET first_name=?,last_name=?,gender=?,dob=?,nic=?,phone=?,email=?,address=?,guardian_name=?,guardian_phone=?,custom=?,status=?,notes=? WHERE id=?', [...$vals, $id]);
            if (isset($_POST['remove_photo'])) q('UPDATE students SET photo=NULL WHERE id=?', [$id]);
            elseif ($photo) q('UPDATE students SET photo=? WHERE id=?', [$photo, $id]);
        } else {
            q('INSERT INTO students(first_name,last_name,gender,dob,nic,phone,email,address,guardian_name,guardian_phone,custom,status,notes,photo,created_at,code) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
              [...$vals, $photo, date('Y-m-d H:i:s'), 'T' . uniqid()]);
            $id = (int)db()->lastInsertId();
            q('UPDATE students SET code=? WHERE id=?', [setting('student_prefix', 'STU') . '-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT), $id]);
        }
        log_activity('student saved', post('first_name') . ' ' . post('last_name'));
        flash('ok', 'Student saved.');
        redirect('students', ['a' => 'view', 'id' => $id]);
    }
    if ($act === 'import') {
        $f = $_FILES['csv'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 2 * 1024 * 1024 || strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)) !== 'csv') { flash('err', 'Choose a .csv file smaller than 2 MB.'); redirect('students', ['a' => 'import']); }
        $r = students_import_csv($f['tmp_name']);
        if ($r['fatal']) { flash('err', $r['fatal']); redirect('students', ['a' => 'import']); }
        log_activity('students imported', $r['added'] . ' added, ' . $r['skipped'] . ' skipped');
        flash($r['added'] ? 'ok' : 'err', $r['added'] . ' students imported, ' . $r['skipped'] . ' skipped.');
        foreach ($r['errors'] as $m) flash('err', $m);
        redirect('students');
    }
    if ($act === 'delete') {
        $id = (int)post('id');
        if ((int)val('SELECT COUNT(*) FROM payments WHERE student_id=?', [$id]) > 0) { flash('err', 'This student has payment records, so they cannot be deleted. Mark them inactive instead.'); redirect('students', ['a' => 'view', 'id' => $id]); }
        q('DELETE FROM students WHERE id=?', [$id]);
        log_activity('student deleted', '#' . $id);
        flash('ok', 'Student deleted.');
        redirect('students');
    }
}

$base = "SELECT s.*, " . SNAME . " AS sname, (SELECT COUNT(*) FROM enrollments e WHERE e.student_id=s.id AND e.status='active') AS active_enr FROM students s";

if ($a === 'csv') {
    $out = [];
    foreach (rows("$base ORDER BY s.id") as $r) $out[] = [$r['code'], $r['sname'], $r['gender'], $r['dob'], $r['nic'], $r['phone'], $r['email'], $r['address'], $r['guardian_name'], $r['guardian_phone'], $r['status']];
    csv_out('students', ['Code', 'Name', 'Gender', 'DOB', 'NIC', 'Phone', 'Email', 'Address', 'Guardian', 'Guardian phone', 'Status'], $out);
}

if ($a === 'template') {
    csv_out('students-import-template', STUDENT_IMPORT_COLUMNS, [['', 'Nimal', 'Perera', 'Male', '2006-04-15', '', '0771234567', '', 'No. 5, Main Street, Gampaha', 'Sunil Perera', '0712345678', 'active']]);
}

view_start();
if ($a === 'import'):
?>
<div class="page-head"><h1>Import students from CSV</h1><div class="row"><a class="btn" href="<?= url('students') ?>">Back</a></div></div>
<section class="panel">
  <p>The first row must be a header. Columns: <code><?= e(implode(', ', STUDENT_IMPORT_COLUMNS)) ?></code>. Only <b>first_name</b> is required (a single <code>name</code> column also works). Leave <code>code</code> empty to number students automatically. Students whose code or NIC already exists are skipped. Dates: 2006-04-15 or 15/04/2006.</p>
  <p><a href="<?= url('students', ['a' => 'template']) ?>">Download a template</a></p>
  <form method="post" enctype="multipart/form-data" class="form narrow"><?= csrf_field() ?><input type="hidden" name="action" value="import">
    <label>CSV file<input type="file" name="csv" accept=".csv,text/csv" required></label><button class="btn primary">Import</button></form>
</section>
<?php elseif ($a === 'new' || $a === 'edit'):
    $s = $a === 'edit' ? row('SELECT * FROM students WHERE id=?', [(int)get('id')]) : ['status' => 'active'];
    if (!$s) { flash('err', 'Student not found.'); redirect('students'); }
    $cv = json_decode($s['custom'] ?? '{}', true) ?: [];
?>
<div class="page-head"><h1><?= $a === 'edit' ? 'Edit student' : 'New student' ?></h1></div>
<form method="post" enctype="multipart/form-data" class="panel form">
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($s['id'] ?? 0) ?>">
  <div class="grid3">
    <label>First name *<input name="first_name" value="<?= e($s['first_name'] ?? '') ?>" required autofocus></label>
    <label>Last name<input name="last_name" value="<?= e($s['last_name'] ?? '') ?>"></label>
    <label>Gender<select name="gender"><option value="">—</option><?php foreach (['Male', 'Female', 'Other'] as $g): ?><option <?= sel($g, $s['gender'] ?? '') ?>><?= $g ?></option><?php endforeach; ?></select></label>
    <label>Date of birth<input type="date" name="dob" value="<?= e($s['dob'] ?? '') ?>"></label>
    <label>NIC / ID number<input name="nic" value="<?= e($s['nic'] ?? '') ?>"></label>
    <label>Status<select name="status"><?php foreach (['active', 'inactive', 'alumni'] as $x): ?><option value="<?= $x ?>" <?= sel($x, $s['status']) ?>><?= ucfirst($x) ?></option><?php endforeach; ?></select></label>
    <label>Phone<input name="phone" value="<?= e($s['phone'] ?? '') ?>"></label>
    <label>Email<input type="email" name="email" value="<?= e($s['email'] ?? '') ?>"></label>
    <label>Photo <small class="muted">(under 256 KB)</small><input type="file" name="photo" accept="image/*"></label>
    <label class="span3">Address<textarea name="address" rows="2"><?= e($s['address'] ?? '') ?></textarea></label>
    <label>Guardian name<input name="guardian_name" value="<?= e($s['guardian_name'] ?? '') ?>"></label>
    <label>Guardian phone<input name="guardian_phone" value="<?= e($s['guardian_phone'] ?? '') ?>"></label>
    <?php foreach ($cf as $f): ?><label><?= e($f['label']) ?><?= $f['required'] ? ' *' : '' ?><?= cf_input($f, (string)($cv[$f['id']] ?? '')) ?></label><?php endforeach; ?>
    <label class="span3">Notes<textarea name="notes" rows="2"><?= e($s['notes'] ?? '') ?></textarea></label>
  </div>
  <?php if (!empty($s['photo'])): ?><div class="logo-now"><img src="<?= e($s['photo']) ?>" alt=""><label class="check"><input type="checkbox" name="remove_photo"> Remove photo</label></div><?php endif; ?>
  <div class="row"><button class="btn primary">Save student</button><a class="btn" href="<?= url('students') ?>">Cancel</a></div>
</form>

<?php elseif ($a === 'view'):
    $s = row('SELECT s.*, ' . SNAME . ' AS sname FROM students s WHERE s.id=?', [(int)get('id')]);
    if (!$s) { flash('err', 'Student not found.'); redirect('students'); }
    $cv = json_decode($s['custom'] ?? '{}', true) ?: [];
    $enr = rows('SELECT e.id, e.status, e.enrolled_at, b.name AS batch, b.course_id, c.title AS course FROM enrollments e JOIN batches b ON b.id=e.batch_id JOIN courses c ON c.id=b.course_id WHERE e.student_id=? ORDER BY e.id DESC', [$s['id']]);
    $bill = (float)val('SELECT COALESCE(SUM(amount),0) FROM invoices WHERE student_id=?', [$s['id']]);
    $paid = (float)val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE student_id=? AND invoice_id IS NOT NULL', [$s['id']]);
    $certs = rows('SELECT ce.*, c.title AS course FROM certificates ce JOIN enrollments e ON e.id=ce.enrollment_id JOIN batches b ON b.id=e.batch_id JOIN courses c ON c.id=b.course_id WHERE e.student_id=?', [$s['id']]);
?>
<div class="page-head">
  <div class="who"><?php if ($s['photo']): ?><img class="avatar" src="<?= e($s['photo']) ?>" alt=""><?php else: ?><span class="avatar ph"><?= e(mb_substr($s['first_name'], 0, 1)) ?></span><?php endif; ?>
    <div><h1><?= e($s['sname']) ?></h1><p class="muted"><?= e($s['code']) ?> · <?= badge($s['status']) ?></p></div></div>
  <div class="row">
    <a class="btn primary" href="<?= url('enrollments', ['a' => 'new', 'student' => $s['id']]) ?>">Enroll in a batch</a>
    <a class="btn" href="<?= url('students', ['a' => 'edit', 'id' => $s['id']]) ?>">Edit</a>
    <a class="btn" href="<?= url('reports', ['a' => 'transcript', 'student' => $s['id']]) ?>">Transcript</a>
    <?= act_btn('delete', ['id' => $s['id']], 'Delete', 'Delete this student and their enrollments?', 'danger') ?>
  </div>
</div>
<div class="cols">
  <section class="panel"><h2>Details</h2>
    <dl class="dl">
      <dt>Phone</dt><dd><?= e($s['phone'] ?: '—') ?></dd><dt>Email</dt><dd><?= e($s['email'] ?: '—') ?></dd>
      <dt>Date of birth</dt><dd><?= fdate($s['dob']) ?></dd><dt>Gender</dt><dd><?= e($s['gender'] ?: '—') ?></dd>
      <dt>NIC / ID</dt><dd><?= e($s['nic'] ?: '—') ?></dd><dt>Address</dt><dd><?= nl2br(e($s['address'] ?: '—')) ?></dd>
      <dt>Guardian</dt><dd><?= e(trim($s['guardian_name'] . ' ' . $s['guardian_phone']) ?: '—') ?></dd>
      <?php foreach ($cf as $f): ?><dt><?= e($f['label']) ?></dt><dd><?= e(($cv[$f['id']] ?? '') !== '' ? $cv[$f['id']] : '—') ?></dd><?php endforeach; ?>
      <?php if ($s['notes']): ?><dt>Notes</dt><dd><?= nl2br(e($s['notes'])) ?></dd><?php endif; ?>
    </dl>
  </section>
  <section class="panel"><h2>Fees</h2>
    <div class="stats3"><div><small>Billed</small><b><?= money($bill) ?></b></div><div><small>Paid</small><b><?= money($paid) ?></b></div><div><small>Balance</small><b class="<?= $bill - $paid > 0.005 ? 'neg' : '' ?>"><?= money($bill - $paid) ?></b></div></div>
    <a href="<?= url('fees', ['a' => 'invoices', 'student' => $s['id']]) ?>">View invoices</a> ·
    <a href="<?= url('fees', ['a' => 'statement', 'student' => $s['id']]) ?>">Fee statement</a>
    <?php if ($certs): ?><h2 style="margin-top:1.2rem">Certificates</h2>
      <?php foreach ($certs as $c): ?><div><a href="<?= url('certificates', ['a' => 'print', 'id' => $c['id']]) ?>"><?= e($c['cert_no']) ?></a> <span class="muted">— <?= e($c['course']) ?></span></div><?php endforeach; ?>
    <?php endif; ?>
  </section>
</div>
<section class="panel"><h2>Enrollments</h2>
  <?php if (!$enr): ?><p class="muted">Not enrolled in any batch yet.</p><?php else: ?>
  <table class="tbl wide"><thead><tr><th>Course</th><th>Batch</th><th>Status</th><th>Progress</th><th>Attendance</th><th>Grade</th></tr></thead>
  <?php foreach ($enr as $r): $g = enrollment_grade($r['id']); ?>
    <tr><td><a href="<?= url('enrollments', ['a' => 'view', 'id' => $r['id']]) ?>"><?= e($r['course']) ?></a></td><td><?= e($r['batch']) ?></td><td><?= badge($r['status']) ?></td>
      <td><?= pct(enrollment_progress($r['id'], $r['course_id'])) ?></td><td><?= pct(enrollment_attendance($r['id'])) ?></td><td><?= e($g['grade']) ?> <span class="muted"><?= $g['pct'] === null ? '' : '(' . round($g['pct']) . '%)' ?></span></td></tr>
  <?php endforeach; ?></table><?php endif; ?>
</section>

<?php else:
    $qs = get('q'); $st = get('status', 'active'); $where = ['1=1']; $par = [];
    if ($qs !== '') { $where[] = "(s.first_name LIKE ? OR s.last_name LIKE ? OR s.code LIKE ? OR s.phone LIKE ? OR s.nic LIKE ?)"; array_push($par, ...array_fill(0, 5, "%$qs%")); }
    if ($st !== 'all') { $where[] = 's.status=?'; $par[] = $st; }
    $pg = paginate("$base WHERE " . implode(' AND ', $where) . " ORDER BY s.id DESC", $par);
?>
<div class="page-head"><h1><?= e(t('Students')) ?> <span class="pill"><?= $pg['total'] ?></span></h1>
  <div class="row"><a class="btn" href="<?= url('students', ['a' => 'import']) ?>">Import CSV</a><a class="btn" href="<?= url('students', ['a' => 'csv']) ?>">Export CSV</a><a class="btn primary" href="<?= url('students', ['a' => 'new']) ?>">Add student</a></div></div>
<form class="toolbar" method="get"><input type="hidden" name="r" value="students">
  <input name="q" value="<?= e($qs) ?>" placeholder="Search name, code, phone, NIC" type="search">
  <select name="status" onchange="this.form.submit()"><?php foreach (['active' => 'Active', 'inactive' => 'Inactive', 'alumni' => 'Alumni', 'all' => 'All'] as $k => $l): ?><option value="<?= $k ?>" <?= sel($k, $st) ?>><?= $l ?></option><?php endforeach; ?></select>
  <button class="btn">Search</button></form>
<section class="panel flush">
<?php if (!$pg['rows']): ?><p class="empty">No students match. <a href="<?= url('students', ['a' => 'new']) ?>">Add the first one</a>.</p><?php else: ?>
<table class="tbl wide"><thead><tr><th>Code</th><th>Name</th><th>Phone</th><th>Active courses</th><th>Status</th></tr></thead>
<?php foreach ($pg['rows'] as $r): ?>
  <tr><td class="nowrap"><?= e($r['code']) ?></td><td><a href="<?= url('students', ['a' => 'view', 'id' => $r['id']]) ?>"><?= e($r['sname']) ?></a></td><td><?= e($r['phone']) ?></td><td><?= (int)$r['active_enr'] ?></td><td><?= badge($r['status']) ?></td></tr>
<?php endforeach; ?></table><?php endif; ?>
</section><?= pager($pg) ?>
<?php endif;
view_end('Students');
