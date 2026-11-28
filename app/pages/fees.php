<?php
$a = get('a', 'overview'); $today = date('Y-m-d');
$methods = ['Cash', 'Card', 'Bank transfer', 'Cheque', 'Online', 'Other'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action');
    if ($act === 'invoice') {
        $sid = (int)post('student_id'); $amt = (float)post('amount');
        if (!$sid || post('title') === '' || $amt <= 0) { flash('err', 'Choose a student, a title and an amount above zero.'); redirect('fees', ['a' => 'new_invoice']); }
        q('INSERT INTO invoices(enrollment_id,student_id,title,amount,due_date,created_at) VALUES(?,?,?,?,?,?)', [post('enrollment_id') ?: null, $sid, post('title'), $amt, post('due_date') ?: null, date('Y-m-d H:i:s')]);
        flash('ok', 'Invoice created.'); redirect('fees', ['a' => 'invoices', 'student' => $sid]);
    }
    if ($act === 'pay') {
        $iid = (int)post('invoice_id'); $inv = row(invoice_sql() . ' WHERE i.id=?', [$iid]);
        if (!$inv) { flash('err', 'Invoice not found.'); redirect('fees', ['a' => 'invoices']); }
        $bal = $inv['amount'] - $inv['paid']; $amt = round((float)post('amount'), 2);
        if ($amt <= 0 || $amt > $bal + 0.005) { flash('err', 'Enter an amount between 0 and the balance of ' . number_format($bal, 2) . '.'); redirect('fees', ['a' => 'pay', 'invoice' => $iid]); }
        q('INSERT INTO payments(receipt_no,invoice_id,student_id,amount,method,paid_at,note) VALUES(?,?,?,?,?,?,?)', ['T' . uniqid(), $iid, $inv['student_id'], $amt, post('method', 'Cash'), post('paid_at') ?: $today, post('note')]);
        $pid = (int)db()->lastInsertId(); q('UPDATE payments SET receipt_no=? WHERE id=?', ['RCT-' . str_pad((string)$pid, 5, '0', STR_PAD_LEFT), $pid]);
        log_activity('payment', money_plain($amt) . ' from ' . $inv['sname']); flash('ok', 'Payment recorded.'); redirect('fees', ['a' => 'receipt', 'id' => $pid]);
    }
    if ($act === 'delete_payment') { require_admin(); q('DELETE FROM payments WHERE id=?', [(int)post('id')]); log_activity('payment deleted', '#' . (int)post('id')); flash('ok', 'Payment deleted.'); redirect('fees', ['a' => 'payments']); }
    if ($act === 'delete_invoice') {
        $id = (int)post('id');
        if ((int)val('SELECT COUNT(*) FROM payments WHERE invoice_id=?', [$id]) > 0) { flash('err', 'This invoice has payments. Delete those first (admin only).'); redirect('fees', ['a' => 'invoices']); }
        q('DELETE FROM invoices WHERE id=?', [$id]); flash('ok', 'Invoice deleted.'); redirect('fees', ['a' => 'invoices']);
    }
}
function money_plain($n): string { return setting('currency') . ' ' . number_format((float)$n, 2); }

/* ---------- printable pages ---------- */
if ($a === 'receipt') {
    $p = row('SELECT p.*, ' . SNAME . ' AS sname, s.code, i.title AS invoice, i.amount AS inv_amount FROM payments p JOIN students s ON s.id=p.student_id LEFT JOIN invoices i ON i.id=p.invoice_id WHERE p.id=?', [(int)get('id')]);
    if (!$p) { flash('err', 'Receipt not found.'); redirect('fees', ['a' => 'payments']); }
    $bal = $p['invoice_id'] ? (float)$p['inv_amount'] - invoice_paid((int)$p['invoice_id']) : 0;
    print_start('Receipt ' . $p['receipt_no'], '.printpage .doc{max-width:560px}');
    echo '<div class="doc receipt">' . letterhead() . '<h2 class="center">PAYMENT RECEIPT</h2><dl class="dl"><dt>Receipt no.</dt><dd><b>' . e($p['receipt_no']) . '</b></dd><dt>Date</dt><dd>' . fdate($p['paid_at']) . '</dd>'
       . '<dt>Received from</dt><dd>' . e($p['sname']) . ' (' . e($p['code']) . ')</dd><dt>For</dt><dd>' . e($p['invoice'] ?: 'Payment') . '</dd><dt>Method</dt><dd>' . e($p['method']) . '</dd>'
       . ($p['note'] ? '<dt>Note</dt><dd>' . e($p['note']) . '</dd>' : '') . '</dl><div class="bigamt">' . money($p['amount']) . '</div>'
       . '<p class="muted center">Balance on this invoice: ' . money(max(0, $bal)) . '</p><p class="center">' . e(setting('receipt_footer')) . '</p><div class="sign"><span>Authorised signature</span></div></div>';
    print_end(); exit;
}
if ($a === 'statement') {
    $s = row('SELECT s.*, ' . SNAME . ' AS sname FROM students s WHERE s.id=?', [(int)get('student')]);
    if (!$s) redirect('fees');
    $inv = rows(invoice_sql() . ' WHERE i.student_id=? ORDER BY i.due_date', [$s['id']]); $tb = $tp = 0;
    print_start('Fee statement — ' . $s['sname']);
    echo '<div class="doc">' . letterhead() . '<h2>Fee statement</h2><p>' . e($s['sname']) . ' (' . e($s['code']) . ') · ' . fdate($today) . '</p><table class="tbl wide"><thead><tr><th>Invoice</th><th>Due</th><th class="right">Amount</th><th class="right">Paid</th><th class="right">Balance</th></tr></thead>';
    foreach ($inv as $i) { $tb += $i['amount']; $tp += $i['paid']; echo '<tr><td>' . e($i['title']) . '</td><td>' . fdate($i['due_date']) . '</td><td class="right">' . number_format($i['amount'], 2) . '</td><td class="right">' . number_format($i['paid'], 2) . '</td><td class="right">' . number_format($i['amount'] - $i['paid'], 2) . '</td></tr>'; }
    echo '<tr><th colspan="2">Total</th><th class="right">' . number_format($tb, 2) . '</th><th class="right">' . number_format($tp, 2) . '</th><th class="right">' . number_format($tb - $tp, 2) . '</th></tr></table></div>';
    print_end(); exit;
}
if ($a === 'csv') {
    $out = [];
    foreach (rows('SELECT p.receipt_no, p.paid_at, s.code, ' . SNAME . ' AS sname, i.title, p.method, p.amount FROM payments p JOIN students s ON s.id=p.student_id LEFT JOIN invoices i ON i.id=p.invoice_id ORDER BY p.paid_at DESC, p.id DESC') as $r) $out[] = array_values($r);
    csv_out('payments', ['Receipt', 'Date', 'Code', 'Student', 'Invoice', 'Method', 'Amount'], $out);
}

view_start(); ?>
<div class="page-head"><h1><?= e(t('Fees')) ?></h1><a class="btn primary" href="<?= url('fees', ['a' => 'new_invoice']) ?>">New invoice</a></div>
<div class="tabs"><?php foreach (['overview' => 'Overview', 'invoices' => 'Invoices', 'payments' => 'Payments'] as $k => $l): ?><a class="<?= $a === $k ? 'on' : '' ?>" href="<?= url('fees', ['a' => $k]) ?>"><?= $l ?></a><?php endforeach; ?></div>

<?php if ($a === 'new_invoice'):
    $students = rows("SELECT s.id, s.code, " . SNAME . " AS sname FROM students s ORDER BY s.first_name"); ?>
<form method="post" class="panel form narrow"><?= csrf_field() ?><input type="hidden" name="action" value="invoice">
  <label>Student *<select name="student_id" required><option value="">Choose…</option><?php foreach ($students as $s): ?><option value="<?= $s['id'] ?>" <?= sel($s['id'], get('student')) ?>><?= e($s['sname']) ?> (<?= e($s['code']) ?>)</option><?php endforeach; ?></select></label>
  <label>Title *<input name="title" placeholder="e.g. Exam fee, Registration" required></label>
  <div class="grid2"><label>Amount *<input type="number" step="0.01" min="0.01" name="amount" required></label><label>Due date<input type="date" name="due_date" value="<?= $today ?>"></label></div>
  <div class="row"><button class="btn primary">Create invoice</button></div></form>

<?php elseif ($a === 'pay'):
    $inv = row(invoice_sql() . ' WHERE i.id=?', [(int)get('invoice')]);
    if (!$inv) { flash('err', 'Invoice not found.'); redirect('fees', ['a' => 'invoices']); } $bal = $inv['amount'] - $inv['paid']; ?>
<form method="post" class="panel form narrow"><?= csrf_field() ?><input type="hidden" name="action" value="pay"><input type="hidden" name="invoice_id" value="<?= $inv['id'] ?>">
  <h2>Record payment</h2><p><?= e($inv['sname']) ?> — <?= e($inv['title']) ?><br><span class="muted">Amount <?= money($inv['amount']) ?> · paid <?= money($inv['paid']) ?> · <b>balance <?= money($bal) ?></b></span></p>
  <div class="grid2"><label>Amount *<input type="number" step="0.01" min="0.01" max="<?= round($bal, 2) ?>" name="amount" value="<?= round($bal, 2) ?>" required autofocus></label>
    <label>Date<input type="date" name="paid_at" value="<?= $today ?>"></label>
    <label>Method<select name="method"><?php foreach ($methods as $m): ?><option><?= $m ?></option><?php endforeach; ?></select></label><label>Note<input name="note"></label></div>
  <div class="row"><button class="btn primary">Save &amp; print receipt</button><a class="btn" href="javascript:history.back()">Cancel</a></div></form>

<?php elseif ($a === 'invoices'):
    $st = get('status'); $qs = get('q'); $sid = (int)get('student'); $w = ['1=1']; $p = [];
    if ($qs !== '') { $w[] = "(sname LIKE ? OR scode LIKE ? OR title LIKE ?)"; array_push($p, "%$qs%", "%$qs%", "%$qs%"); }
    if ($sid) { $w[] = 'student_id=?'; $p[] = $sid; }
    if ($st === 'paid') $w[] = 'paid >= amount - 0.005';
    elseif ($st === 'overdue') { $w[] = "paid < amount - 0.005 AND due_date < ?"; $p[] = $today; }
    elseif ($st === 'unpaid') $w[] = 'paid < amount - 0.005';
    $pg = paginate('SELECT * FROM (' . invoice_sql() . ') AS inv WHERE ' . implode(' AND ', $w) . ' ORDER BY due_date DESC, id DESC', $p); ?>
<form class="toolbar" method="get"><input type="hidden" name="r" value="fees"><input type="hidden" name="a" value="invoices"><?php if ($sid): ?><input type="hidden" name="student" value="<?= $sid ?>"><?php endif; ?>
  <input name="q" value="<?= e($qs) ?>" type="search" placeholder="Search student or invoice"><select name="status" onchange="this.form.submit()"><option value="">All</option><option value="unpaid" <?= sel('unpaid', $st) ?>>Unpaid</option><option value="overdue" <?= sel('overdue', $st) ?>>Overdue</option><option value="paid" <?= sel('paid', $st) ?>>Paid</option></select><button class="btn">Search</button></form>
<section class="panel flush"><?php if (!$pg['rows']): ?><p class="empty">No invoices found.</p><?php else: ?>
<table class="tbl wide"><thead><tr><th>Student</th><th>Invoice</th><th>Due</th><th class="right">Amount</th><th class="right">Balance</th><th>Status</th><th></th></tr></thead>
<?php foreach ($pg['rows'] as $i): $s = invoice_status($i); ?><tr><td><a href="<?= url('students', ['a' => 'view', 'id' => $i['student_id']]) ?>"><?= e($i['sname']) ?></a></td><td><?= e($i['title']) ?></td><td class="nowrap"><?= fdate($i['due_date']) ?></td>
  <td class="right"><?= money($i['amount']) ?></td><td class="right"><?= money($i['amount'] - $i['paid']) ?></td><td><?= badge($s) ?></td>
  <td class="right nowrap"><?php if ($s !== 'paid'): ?><a class="btn small primary" href="<?= url('fees', ['a' => 'pay', 'invoice' => $i['id']]) ?>">Pay</a><?php endif; ?>
    <?php if ($i['paid'] == 0): ?><?= act_btn('delete_invoice', ['id' => $i['id']], '✕', 'Delete this invoice?', 'ghost') ?><?php endif; ?></td></tr><?php endforeach; ?></table><?php endif; ?></section><?= pager($pg) ?>

<?php elseif ($a === 'payments'):
    $from = get('from', date('Y-m-01')); $to = get('to', $today);
    $pg = paginate('SELECT p.*, s.code, ' . SNAME . ' AS sname, i.title FROM payments p JOIN students s ON s.id=p.student_id LEFT JOIN invoices i ON i.id=p.invoice_id WHERE p.paid_at BETWEEN ? AND ? ORDER BY p.paid_at DESC, p.id DESC', [$from, $to]);
    $sum = (float)val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE paid_at BETWEEN ? AND ?', [$from, $to]); ?>
<form class="toolbar" method="get"><input type="hidden" name="r" value="fees"><input type="hidden" name="a" value="payments">From <input type="date" name="from" value="<?= e($from) ?>"> to <input type="date" name="to" value="<?= e($to) ?>"><button class="btn">Show</button>
  <span class="grow"></span><b>Total <?= money($sum) ?></b><a class="btn" href="<?= url('fees', ['a' => 'csv']) ?>">Export all CSV</a></form>
<section class="panel flush"><?php if (!$pg['rows']): ?><p class="empty">No payments in this period.</p><?php else: ?>
<table class="tbl wide"><thead><tr><th>Receipt</th><th>Date</th><th>Student</th><th>For</th><th>Method</th><th class="right">Amount</th><th></th></tr></thead>
<?php foreach ($pg['rows'] as $r): ?><tr><td><a href="<?= url('fees', ['a' => 'receipt', 'id' => $r['id']]) ?>"><?= e($r['receipt_no']) ?></a></td><td class="nowrap"><?= fdate($r['paid_at']) ?></td><td><?= e($r['sname']) ?></td><td><?= e($r['title']) ?></td><td><?= e($r['method']) ?></td><td class="right"><?= money($r['amount']) ?></td>
  <td class="right"><?php if (current_user()['role'] === 'admin') echo act_btn('delete_payment', ['id' => $r['id']], '✕', 'Delete this payment? The invoice balance will go back up.', 'ghost'); ?></td></tr><?php endforeach; ?></table><?php endif; ?></section><?= pager($pg) ?>

<?php else:
    $billed = (float)val('SELECT COALESCE(SUM(amount),0) FROM invoices'); $coll = (float)val('SELECT COALESCE(SUM(amount),0) FROM payments');
    $month = (float)val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE paid_at >= ?', [date('Y-m-01')]);
    $over = rows('SELECT * FROM (' . invoice_sql() . ') AS inv WHERE paid < amount - 0.005 AND due_date < ? ORDER BY due_date LIMIT 15', [$today]);
    $overTotal = (float)val('SELECT COALESCE(SUM(amount - paid),0) FROM (' . invoice_sql() . ') AS inv WHERE paid < amount - 0.005 AND due_date < ?', [$today]);
    $soon = rows('SELECT * FROM (' . invoice_sql() . ') AS inv WHERE paid < amount - 0.005 AND due_date BETWEEN ? AND ? ORDER BY due_date LIMIT 10', [$today, date('Y-m-d', strtotime('+7 days'))]); ?>
<div class="stats4"><div><small>Billed</small><b><?= money($billed) ?></b></div><div><small>Collected</small><b><?= money($coll) ?></b></div><div><small>Collected this month</small><b><?= money($month) ?></b></div><div><small>Overdue</small><b class="neg"><?= money($overTotal) ?></b></div></div>
<div class="cols">
<section class="panel"><h2>Overdue <span class="pill"><?= count($over) ?></span></h2>
  <?php if (!$over): ?><p class="muted">Nothing overdue. 🎉</p><?php endif; ?>
  <table class="tbl"><?php foreach ($over as $i): ?><tr><td><a href="<?= url('students', ['a' => 'view', 'id' => $i['student_id']]) ?>"><?= e($i['sname']) ?></a><br><small class="muted"><?= e($i['title']) ?></small></td><td class="nowrap neg"><?= fdate($i['due_date']) ?></td><td class="right"><?= money($i['amount'] - $i['paid']) ?></td><td><a class="btn small primary" href="<?= url('fees', ['a' => 'pay', 'invoice' => $i['id']]) ?>">Pay</a></td></tr><?php endforeach; ?></table></section>
<section class="panel"><h2>Due in the next 7 days <span class="pill"><?= count($soon) ?></span></h2>
  <?php if (!$soon): ?><p class="muted">Nothing due this week.</p><?php endif; ?>
  <table class="tbl"><?php foreach ($soon as $i): ?><tr><td><a href="<?= url('students', ['a' => 'view', 'id' => $i['student_id']]) ?>"><?= e($i['sname']) ?></a><br><small class="muted"><?= e($i['title']) ?></small></td><td class="nowrap"><?= fdate($i['due_date']) ?></td><td class="right"><?= money($i['amount'] - $i['paid']) ?></td><td><a class="btn small" href="<?= url('fees', ['a' => 'pay', 'invoice' => $i['id']]) ?>">Pay</a></td></tr><?php endforeach; ?></table></section>
</div>
<?php endif;
view_end('Fees');
