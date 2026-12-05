<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'risk_refresh') {
    csrf_check(); $r = risk_scan();
    flash('ok', $r['scored'] ? 'Risk scores updated for ' . $r['scored'] . ' students (' . $r['levels']['high'] . ' high, ' . $r['levels']['medium'] . ' medium).' : 'Nothing to score yet. Record attendance or results first.');
    redirect('dashboard');
}
$today = date('Y-m-d');
$stat = [
    'Active students' => (int)val("SELECT COUNT(*) FROM students WHERE status='active'"),
    'Running batches' => (int)val("SELECT COUNT(*) FROM batches WHERE status IN ('open','running')"),
    'Collected this month' => money(val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE paid_at >= ?', [date('Y-m-01')])),
    'Overdue fees' => money(val('SELECT COALESCE(SUM(amount - paid),0) FROM (' . invoice_sql() . ') AS inv WHERE paid < amount - 0.005 AND due_date < ?', [$today])),
];
$months = []; for ($i = 5; $i >= 0; $i--) $months[date('Y-m', strtotime("first day of -$i month"))] = 0.0;
foreach (rows('SELECT SUBSTR(paid_at, 1, 7) m, SUM(amount) t FROM payments WHERE paid_at >= ? GROUP BY m', [array_key_first($months) . '-01']) as $r) if (isset($months[$r['m']])) $months[$r['m']] = (float)$r['t'];
$byCourse = rows("SELECT c.title, COUNT(e.id) n FROM courses c JOIN batches b ON b.course_id=c.id JOIN enrollments e ON e.batch_id=b.id AND e.status='active' GROUP BY c.id ORDER BY n DESC LIMIT 6");
$over = rows('SELECT * FROM (' . invoice_sql() . ') AS inv WHERE paid < amount - 0.005 AND due_date < ? ORDER BY due_date LIMIT 5', [$today]);
$pinned = rows('SELECT * FROM announcements WHERE pinned=1 ORDER BY id DESC LIMIT 3');
$low = []; $thr = (float)setting('att_threshold', '75');
foreach (rows("SELECT e.id, " . SNAME . " AS sname, b.name AS batch FROM enrollments e JOIN students s ON s.id=e.student_id JOIN batches b ON b.id=e.batch_id WHERE e.status='active' AND b.status IN ('open','running')") as $r) {
    $r['rate'] = enrollment_attendance($r['id']);
    if ($r['rate'] !== null && $r['rate'] < $thr && (int)val('SELECT COUNT(*) FROM att_marks WHERE enrollment_id=?', [$r['id']]) >= 3) $low[] = $r;
}
$checks = [
    ['Name your institute', setting('institute_name') !== 'My Institute', 'settings', ['tab' => 'institute']],
    ['Add your logo', setting('logo') !== '', 'settings', ['tab' => 'institute']],
    ['Change the admin password', !$user['must_change'], 'account', []],
    ['Create your first course', (int)val('SELECT COUNT(*) FROM courses') > 0, 'courses', ['a' => 'new']],
    ['Download your first backup', setting('last_backup') !== '', 'backup', []],
];
$todo = array_filter($checks, fn($c) => !$c[1]);
$activity = rows('SELECT * FROM activity ORDER BY id DESC LIMIT 8');
$riskRows = rows("SELECT r.*, e.id AS eid, " . SNAME . " AS sname, b.name AS batch FROM risk_scores r JOIN enrollments e ON e.id=r.enrollment_id JOIN students s ON s.id=e.student_id JOIN batches b ON b.id=e.batch_id WHERE r.level IN ('high','medium') ORDER BY (r.level='high') DESC, r.score DESC LIMIT 6");
$riskN = row("SELECT COUNT(*) n, SUM(level='high') h, SUM(level='medium') m, MAX(scored_at) at, MAX(source) src FROM risk_scores"); $riskModel = risk_model_info();

view_start(); ?>
<div class="page-head"><div><h1><?= e(setting('institute_name')) ?></h1><p class="muted">Welcome back, <?= e($user['name']) ?>.</p></div>
  <div class="row"><a class="btn primary" href="<?= url('students', ['a' => 'new']) ?>">Add student</a><a class="btn" href="<?= url('enrollments', ['a' => 'new']) ?>">Enroll</a><a class="btn" href="<?= url('attendance') ?>">Attendance</a></div></div>
<div class="stats4"><?php foreach ($stat as $l => $v): ?><div><small><?= e($l) ?></small><b><?= $v ?></b></div><?php endforeach; ?></div>

<?php if ($todo): ?><section class="panel"><h2>Finish setting up <span class="pill"><?= count($checks) - count($todo) ?> / <?= count($checks) ?></span></h2>
  <div class="road"><?php foreach ($todo as [$l, , $r, $q]): ?><a href="<?= url($r, $q) ?>"><span><?= e($l) ?></span></a><?php endforeach; ?></div></section><?php endif; ?>

<div class="cols">
  <section class="panel"><h2>Income, last 6 months</h2><canvas id="c1" height="150"></canvas></section>
  <section class="panel"><h2>Active students per course</h2><?php if (!$byCourse): ?><p class="muted">Enroll students to see this chart.</p><?php else: ?><canvas id="c2" height="150"></canvas><?php endif; ?></section>
</div>
<div class="cols">
  <section class="panel"><h2>Overdue fees <span class="pill"><?= count($over) ?></span></h2><?php if (!$over): ?><p class="muted">Nothing overdue.</p><?php endif; ?>
    <table class="tbl"><?php foreach ($over as $i): ?><tr><td><a href="<?= url('students', ['a' => 'view', 'id' => $i['student_id']]) ?>"><?= e($i['sname']) ?></a><br><small class="muted"><?= e($i['title']) ?></small></td><td class="neg nowrap"><?= fdate($i['due_date']) ?></td><td class="right"><?= money($i['amount'] - $i['paid']) ?></td><td><a class="btn small primary" href="<?= url('fees', ['a' => 'pay', 'invoice' => $i['id']]) ?>">Pay</a></td></tr><?php endforeach; ?></table></section>
  <section class="panel"><h2>At-risk students <span class="pill"><?= (int)$riskN['h'] ?> high</span></h2>
    <?php if (!(int)$riskN['n']): ?><p class="muted">No risk scores yet. Click Update to check active students.</p><?php endif; ?>
    <table class="tbl"><?php foreach ($riskRows as $r): ?><tr><td><a href="<?= url('enrollments', ['a' => 'view', 'id' => $r['eid']]) ?>"><?= e($r['sname']) ?></a><br><small class="muted"><?= e($r['batch']) ?><?= $r['reasons'] ? ' · ' . e($r['reasons']) : '' ?></small></td>
      <td class="right"><?= badge($r['level'] === 'high' ? 'overdue' : 'partial') ?><?= $r['score'] !== null ? '<br><small class="muted">' . round($r['score'] * 100) . '%</small>' : '' ?></td></tr><?php endforeach; ?></table>
    <form method="post" class="row" style="margin-top:.6rem"><?= csrf_field() ?><input type="hidden" name="action" value="risk_refresh"><button class="btn small">Update risk scores</button>
      <small class="muted"><?= (int)$riskN['n'] ? 'Updated ' . e($riskN['at']) . ' · ' : '' ?><?= $riskN['src'] === 'rule' ? 'rule: attendance below ' . round($thr) . '%' : ($riskModel ? 'model: ' . e(str_replace('_', ' ', $riskModel['best_model'])) . ' (' . e($riskModel['source']) . ')' : 'no model installed, using attendance rule') ?></small></form>
    <p class="muted small">Advice for staff only. A teacher decides what to do.</p></section>
  <section class="panel"><h2>Low attendance <span class="pill"><?= count($low) ?></span></h2><?php if (!$low): ?><p class="muted">Everyone is above <?= round($thr) ?>% (after 3+ sessions).</p><?php endif; ?>
    <table class="tbl"><?php foreach (array_slice($low, 0, 6) as $r): ?><tr><td><a href="<?= url('enrollments', ['a' => 'view', 'id' => $r['id']]) ?>"><?= e($r['sname']) ?></a><br><small class="muted"><?= e($r['batch']) ?></small></td><td class="right neg"><?= round($r['rate']) ?>%</td></tr><?php endforeach; ?></table></section>
</div>
<?php if ($pinned): ?><section class="panel"><h2>Pinned announcements</h2><?php foreach ($pinned as $n): ?><p><b><?= e($n['title']) ?></b><br><span class="muted"><?= e(mb_strimwidth($n['body'], 0, 160, '…')) ?></span></p><?php endforeach; ?></section><?php endif; ?>
<section class="panel"><h2><?= e(t('Recent activity')) ?></h2><table class="tbl"><?php foreach ($activity as $a): ?><tr><td class="muted nowrap"><?= e(date('j M, H:i', strtotime($a['logged_at']))) ?></td><td><?= e($a['action']) ?></td><td class="muted"><?= e($a['detail']) ?></td></tr><?php endforeach; ?></table></section>
<script src="assets/vendor/chart.umd.js"></script>
<script>
(function(){var cs=getComputedStyle(document.documentElement),acc=cs.getPropertyValue('--accent').trim(),mu=cs.getPropertyValue('--muted').trim(),ln=cs.getPropertyValue('--line').trim();
function opt(){return{plugins:{legend:{display:false}},scales:{x:{ticks:{color:mu},grid:{display:false}},y:{beginAtZero:true,ticks:{color:mu,precision:0},grid:{color:ln}}}}}
new Chart(document.getElementById('c1'),{type:'bar',data:{labels:<?= json_encode(array_keys($months)) ?>,datasets:[{data:<?= json_encode(array_values($months)) ?>,backgroundColor:acc,borderRadius:4}]},options:opt()});
var c2=document.getElementById('c2');if(c2){var o=opt();o.indexAxis='y';new Chart(c2,{type:'bar',data:{labels:<?= json_encode(array_column($byCourse, 'title'), JSON_UNESCAPED_UNICODE) ?>,datasets:[{data:<?= json_encode(array_map('intval', array_column($byCourse, 'n'))) ?>,backgroundColor:acc,borderRadius:4}]},options:o});}})();
</script>
<?php view_end('Dashboard');
