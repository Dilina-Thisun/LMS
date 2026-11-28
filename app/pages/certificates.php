<?php
$a = get('a', 'list');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action');
    if ($act === 'issue') {
        $eid = (int)post('enrollment_id'); $e = enrollment_info($eid);
        if (!$e) { flash('err', 'Enrollment not found.'); redirect('certificates'); }
        if (val('SELECT 1 FROM certificates WHERE enrollment_id=?', [$eid])) { flash('warn', 'A certificate was already issued.'); redirect('certificates'); }
        $g = enrollment_grade($eid);
        q('INSERT INTO certificates(cert_no,enrollment_id,issued_at,grade) VALUES(?,?,?,?)', [next_certificate_no(), $eid, date('Y-m-d'), $g['grade']]);
        $id = (int)db()->lastInsertId(); log_activity('certificate issued', $e['sname'] . ' — ' . $e['course']);
        flash('ok', 'Certificate issued.'); redirect('certificates', ['a' => 'print', 'id' => $id]);
    }
    if ($act === 'revoke') { q('DELETE FROM certificates WHERE id=?', [(int)post('id')]); flash('ok', 'Certificate revoked.'); redirect('certificates'); }
}

if ($a === 'print') {
    $c = row('SELECT ce.*, e.id AS eid FROM certificates ce JOIN enrollments e ON e.id=ce.enrollment_id WHERE ce.id=?', [(int)get('id')]);
    if (!$c) { flash('err', 'Certificate not found.'); redirect('certificates'); }
    $e = enrollment_info($c['eid']);
    $body = strtr(setting('cert_body'), ['{student}' => '<b>' . e($e['sname']) . '</b>', '{course}' => '<b>' . e($e['course']) . '</b>', '{batch}' => e($e['batch']), '{grade}' => e($c['grade']), '{date}' => fdate($c['issued_at'])]);
    $qrText = 'Certificate ' . $c['cert_no'] . ' | ' . $e['sname'] . ' | ' . $e['course'] . ' | ' . setting('institute_name');
    print_start('Certificate ' . $c['cert_no'], '@page{size:A4 landscape;margin:0}body.printpage{background:#fff}');
    echo '<div class="cert"><div class="cert-in">' . (setting('logo') ? '<img class="cert-logo" src="' . e(setting('logo')) . '" alt="">' : '')
       . '<div class="cert-inst">' . e(setting('institute_name')) . '</div><h1>' . e(setting('cert_title')) . '</h1><p class="cert-body">' . $body . '</p>'
       . '<div class="cert-foot"><div><span class="muted small">Issued</span><br>' . fdate($c['issued_at']) . '<br><span class="muted small">No.</span> ' . e($c['cert_no']) . '</div>'
       . '<div id="qr"></div><div class="sign"><span>' . e(setting('cert_signer') ?: 'Authorised signature') . '<br><small>' . e(setting('cert_signer_title')) . '</small></span></div></div></div></div>'
       . '<script src="assets/vendor/qrcode.js"></script><script>var q=qrcode(0,"M");q.addData(' . json_encode($qrText, JSON_UNESCAPED_UNICODE) . ');q.make();document.getElementById("qr").innerHTML=q.createSvgTag(3,0);</script>';
    print_end(); exit;
}

view_start();
$qs = get('q');
if ($a === 'verify'):
    $code = strtoupper(get('code')); $c = $code !== '' ? row('SELECT ce.*, e.id AS eid FROM certificates ce JOIN enrollments e ON e.id=ce.enrollment_id WHERE ce.cert_no=?', [$code]) : null; $e = $c ? enrollment_info($c['eid']) : null; ?>
<div class="page-head"><h1>Verify a certificate</h1><a class="btn" href="<?= url('certificates') ?>">← Issued certificates</a></div>
<form class="toolbar" method="get"><input type="hidden" name="r" value="certificates"><input type="hidden" name="a" value="verify"><input name="code" value="<?= e($code) ?>" placeholder="e.g. CERT-<?= date('Y') ?>-0001" autofocus><button class="btn primary">Verify</button></form>
<?php if ($code !== ''): ?><section class="panel <?= $e ? 'right-ans' : 'wrong-ans' ?>"><?php if ($e): ?><h2>✓ Valid certificate</h2><dl class="dl"><dt>Student</dt><dd><?= e($e['sname']) ?></dd><dt>Course</dt><dd><?= e($e['course']) ?> (<?= e($e['batch']) ?>)</dd><dt>Grade</dt><dd><?= e($c['grade']) ?></dd><dt>Issued</dt><dd><?= fdate($c['issued_at']) ?></dd></dl>
  <?php else: ?><h2>✗ No certificate with that number</h2><p class="muted">Check the number printed on the certificate and try again.</p><?php endif; ?></section><?php endif; ?>
<?php else:
    $w = $qs !== '' ? "WHERE ce.cert_no LIKE ? OR s.first_name LIKE ? OR s.last_name LIKE ?" : ''; $p = $qs !== '' ? ["%$qs%", "%$qs%", "%$qs%"] : [];
    $pg = paginate('SELECT ce.*, ' . SNAME . ' AS sname, c.title AS course, b.name AS batch FROM certificates ce JOIN enrollments e ON e.id=ce.enrollment_id JOIN students s ON s.id=e.student_id JOIN batches b ON b.id=e.batch_id JOIN courses c ON c.id=b.course_id ' . $w . ' ORDER BY ce.id DESC', $p);
    $elig = rows("SELECT e.id, " . SNAME . " AS sname, c.title AS course, b.name AS batch FROM enrollments e JOIN students s ON s.id=e.student_id JOIN batches b ON b.id=e.batch_id JOIN courses c ON c.id=b.course_id
        WHERE e.status='completed' AND NOT EXISTS (SELECT 1 FROM certificates x WHERE x.enrollment_id=e.id) ORDER BY e.completed_at DESC"); ?>
<div class="page-head"><h1><?= e(t('Certificates')) ?> <span class="pill"><?= $pg['total'] ?></span></h1><div class="row"><a class="btn" href="<?= url('certificates', ['a' => 'verify']) ?>">Verify a number</a><a class="btn" href="<?= url('settings', ['tab' => 'certificates']) ?>">Edit template</a></div></div>
<?php if ($elig): ?><section class="panel"><h2>Ready to issue <span class="pill"><?= count($elig) ?></span></h2><p class="muted">Students whose enrollment is marked Completed.</p>
  <table class="tbl"><?php foreach ($elig as $r): ?><tr><td><?= e($r['sname']) ?></td><td class="muted"><?= e($r['course']) ?> · <?= e($r['batch']) ?></td><td class="right"><?= act_btn('issue', ['enrollment_id' => $r['id']], 'Issue certificate', '', 'primary') ?></td></tr><?php endforeach; ?></table></section><?php endif; ?>
<form class="toolbar" method="get"><input type="hidden" name="r" value="certificates"><input name="q" value="<?= e($qs) ?>" type="search" placeholder="Search number or name"><button class="btn">Search</button></form>
<section class="panel flush"><?php if (!$pg['rows']): ?><p class="empty">No certificates issued yet. Mark an enrollment as Completed to make it eligible.</p><?php else: ?>
<table class="tbl wide"><thead><tr><th>Number</th><th>Student</th><th>Course</th><th>Grade</th><th>Issued</th><th></th></tr></thead>
<?php foreach ($pg['rows'] as $r): ?><tr><td><a href="<?= url('certificates', ['a' => 'print', 'id' => $r['id']]) ?>"><?= e($r['cert_no']) ?></a></td><td><?= e($r['sname']) ?></td><td><?= e($r['course']) ?></td><td><?= e($r['grade']) ?></td><td><?= fdate($r['issued_at']) ?></td>
  <td class="right"><?= act_btn('revoke', ['id' => $r['id']], 'Revoke', 'Revoke this certificate? The number stops verifying.', 'ghost') ?></td></tr><?php endforeach; ?></table><?php endif; ?></section><?= pager($pg) ?>
<?php endif;
view_end('Certificates');
