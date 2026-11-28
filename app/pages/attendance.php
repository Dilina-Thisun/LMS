<?php
$a = get('a', 'sheet');
$bid = (int)get('b'); $date = get('d', date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = date('Y-m-d');
$batches = rows("SELECT b.id, b.name, b.status, c.title FROM batches b JOIN courses c ON c.id=b.course_id WHERE b.status IN ('open','running') OR b.id=? ORDER BY c.title, b.name", [$bid]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action');
    if ($act === 'save') {
        $bid = (int)post('b'); $date = post('d');
        if (!$bid || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) { flash('err', 'Pick a batch and date.'); redirect('attendance'); }
        db()->beginTransaction();
        q('INSERT INTO att_sessions(batch_id,date,topic) VALUES(?,?,?) ON DUPLICATE KEY UPDATE topic=VALUES(topic)', [$bid, $date, post('topic')]);
        $sid = (int)val('SELECT id FROM att_sessions WHERE batch_id=? AND date=?', [$bid, $date]);
        foreach ((array)($_POST['st'] ?? []) as $eid => $s) {
            if (!in_array($s, ['P', 'A', 'L'], true)) continue;
            q('INSERT INTO att_marks(session_id,enrollment_id,status) VALUES(?,?,?) ON DUPLICATE KEY UPDATE status=VALUES(status)', [$sid, (int)$eid, $s]);
        }
        db()->commit(); log_activity('attendance', "batch #$bid $date"); flash('ok', 'Attendance saved.'); redirect('attendance', ['b' => $bid, 'd' => $date]);
    }
    if ($act === 'delete_session') { q('DELETE FROM att_sessions WHERE id=?', [(int)post('id')]); flash('ok', 'Session deleted.'); redirect('attendance', ['a' => 'history', 'b' => (int)post('b')]); }
}

$thr = (float)setting('att_threshold', '75');
if ($a === 'csv' && $bid) {
    $out = [];
    foreach (rows('SELECT e.id, ' . SNAME . ' AS sname, s.code FROM enrollments e JOIN students s ON s.id=e.student_id WHERE e.batch_id=? ORDER BY s.first_name', [$bid]) as $r) {
        $t = (int)val('SELECT COUNT(*) FROM att_marks WHERE enrollment_id=?', [$r['id']]); $pr = (int)val("SELECT COUNT(*) FROM att_marks WHERE enrollment_id=? AND status IN ('P','L')", [$r['id']]);
        $out[] = [$r['code'], $r['sname'], $t, $pr, $t ? round($pr / $t * 100, 1) : ''];
    }
    csv_out('attendance', ['Code', 'Student', 'Sessions', 'Present', 'Percent'], $out);
}

view_start(); ?>
<div class="page-head"><h1><?= e(t('Attendance')) ?></h1></div>
<div class="tabs"><a class="<?= $a === 'sheet' ? 'on' : '' ?>" href="<?= url('attendance', ['b' => $bid, 'd' => $date]) ?>">Mark attendance</a>
  <a class="<?= $a === 'summary' ? 'on' : '' ?>" href="<?= url('attendance', ['a' => 'summary', 'b' => $bid]) ?>">Summary</a>
  <a class="<?= $a === 'history' ? 'on' : '' ?>" href="<?= url('attendance', ['a' => 'history', 'b' => $bid]) ?>">Sessions</a></div>
<form class="toolbar" method="get"><input type="hidden" name="r" value="attendance"><input type="hidden" name="a" value="<?= e($a) ?>">
  <select name="b" onchange="this.form.submit()"><option value="">Choose a batch…</option><?php foreach ($batches as $b): ?><option value="<?= $b['id'] ?>" <?= sel($b['id'], $bid) ?>><?= e($b['title'] . ' — ' . $b['name']) ?></option><?php endforeach; ?></select>
  <?php if ($a === 'sheet'): ?><input type="date" name="d" value="<?= e($date) ?>" onchange="this.form.submit()"><?php endif; ?></form>

<?php if (!$bid): ?><p class="empty panel">Choose a batch to continue.</p>
<?php elseif ($a === 'summary'):
    $en = rows('SELECT e.id, e.status, s.code, ' . SNAME . ' AS sname FROM enrollments e JOIN students s ON s.id=e.student_id WHERE e.batch_id=? AND e.status!="dropped" ORDER BY s.first_name', [$bid]);
    $ns = (int)val('SELECT COUNT(*) FROM att_sessions WHERE batch_id=?', [$bid]); ?>
<section class="panel flush"><p class="muted" style="padding:1rem 1.3rem 0"><?= $ns ?> sessions held. Late counts as present. Highlighted below <?= round($thr) ?>%.
  <a href="<?= url('attendance', ['a' => 'csv', 'b' => $bid]) ?>">Export CSV</a></p>
<table class="tbl wide"><thead><tr><th>Student</th><th>Present</th><th>Absent</th><th>Late</th><th>Rate</th></tr></thead>
<?php foreach ($en as $r): $c = ['P' => 0, 'A' => 0, 'L' => 0]; foreach (rows('SELECT status, COUNT(*) n FROM att_marks WHERE enrollment_id=? GROUP BY status', [$r['id']]) as $x) $c[$x['status']] = (int)$x['n'];
  $tot = array_sum($c); $rate = $tot ? ($c['P'] + $c['L']) / $tot * 100 : null; ?>
  <tr class="<?= $rate !== null && $rate < $thr ? 'flag' : '' ?>"><td><a href="<?= url('enrollments', ['a' => 'view', 'id' => $r['id']]) ?>"><?= e($r['sname']) ?></a></td><td><?= $c['P'] ?></td><td><?= $c['A'] ?></td><td><?= $c['L'] ?></td><td><b><?= pct($rate) ?></b></td></tr>
<?php endforeach; ?></table></section>

<?php elseif ($a === 'history'):
    $ss = rows('SELECT s.*, (SELECT COUNT(*) FROM att_marks m WHERE m.session_id=s.id AND m.status IN ("P","L")) AS pr, (SELECT COUNT(*) FROM att_marks m WHERE m.session_id=s.id) AS tot FROM att_sessions s WHERE batch_id=? ORDER BY date DESC', [$bid]); ?>
<section class="panel flush"><?php if (!$ss): ?><p class="empty">No sessions recorded for this batch.</p><?php else: ?>
<table class="tbl wide"><thead><tr><th>Date</th><th>Topic</th><th>Present</th><th></th></tr></thead>
<?php foreach ($ss as $s): ?><tr><td><a href="<?= url('attendance', ['b' => $bid, 'd' => $s['date']]) ?>"><?= fdate($s['date']) ?></a></td><td><?= e($s['topic']) ?></td><td><?= (int)$s['pr'] ?> / <?= (int)$s['tot'] ?></td>
  <td class="right"><?= act_btn('delete_session', ['id' => $s['id'], 'b' => $bid], '✕', 'Delete this session and its marks?', 'ghost') ?></td></tr><?php endforeach; ?></table><?php endif; ?></section>

<?php else:
    $en = rows('SELECT e.id, s.code, ' . SNAME . ' AS sname FROM enrollments e JOIN students s ON s.id=e.student_id WHERE e.batch_id=? AND e.status="active" ORDER BY s.first_name', [$bid]);
    $sess = row('SELECT * FROM att_sessions WHERE batch_id=? AND date=?', [$bid, $date]);
    $marks = $sess ? array_column(rows('SELECT enrollment_id, status FROM att_marks WHERE session_id=?', [$sess['id']]), 'status', 'enrollment_id') : []; ?>
<?php if (!$en): ?><p class="empty panel">No active students in this batch.</p><?php else: ?>
<form method="post" class="panel form"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="b" value="<?= $bid ?>"><input type="hidden" name="d" value="<?= e($date) ?>">
  <div class="row"><h2 class="grow"><?= fdate($date) ?><?= $sess ? ' <span class="pill">saved</span>' : '' ?></h2>
    <input name="topic" placeholder="Topic covered (optional)" value="<?= e($sess['topic'] ?? '') ?>"><button type="button" class="btn" id="allP">Mark all present</button></div>
  <table class="tbl sheet"><thead><tr><th>Student</th><th>Present</th><th>Absent</th><th>Late</th></tr></thead>
  <?php foreach ($en as $r): $cur = $marks[$r['id']] ?? 'P'; ?><tr><td><?= e($r['sname']) ?> <small class="muted"><?= e($r['code']) ?></small></td>
    <?php foreach (['P', 'A', 'L'] as $s): ?><td><label class="radio <?= strtolower($s) ?>"><input type="radio" name="st[<?= $r['id'] ?>]" value="<?= $s ?>" <?= chk($cur === $s) ?>><span></span></label></td><?php endforeach; ?></tr><?php endforeach; ?></table>
  <div class="row"><button class="btn primary">Save attendance</button></div>
</form>
<script>document.getElementById('allP').addEventListener('click',function(){document.querySelectorAll('input[type=radio][value=P]').forEach(function(r){r.checked=true})});</script>
<?php endif; endif;
view_end('Attendance');
