<?php
require_admin();
$tabs = ['institute' => 'Institute', 'appearance' => 'Appearance', 'modules' => 'Modules', 'students' => 'Student fields', 'grading' => 'Grading', 'fees' => 'Fees & attendance', 'certificates' => 'Certificates'];
$tab = array_key_exists(get('tab'), $tabs) ? get('tab') : 'institute';
$hex = fn($v) => preg_match('/^#[0-9a-fA-F]{6}$/', $v ?? '') === 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $sec = post('section'); $act = post('action');
    if ($sec === 'institute') {
        if (post('institute_name') === '') { flash('err', 'Institute name cannot be empty.'); redirect('settings', ['tab' => $sec]); }
        foreach (['institute_name', 'tagline', 'address', 'phone', 'email', 'currency'] as $k) set_setting($k, post($k));
        set_setting('student_prefix', preg_replace('/[^A-Za-z0-9]/', '', post('student_prefix', 'STU')) ?: 'STU');
        if (isset($_POST['remove_logo'])) set_setting('logo', '');
        elseif ($logo = image_data_uri('logo', 524288)) set_setting('logo', $logo);
        log_activity('settings', 'institute details');
    } elseif ($sec === 'appearance') {
        if (!$hex($_POST['accent'] ?? '') || !$hex($_POST['sidebar'] ?? '')) { flash('err', 'Pick valid colours.'); redirect('settings', ['tab' => $sec]); }
        set_setting('accent', $_POST['accent']); set_setting('sidebar', $_POST['sidebar']);
        set_setting('theme', post('theme') === 'dark' ? 'dark' : 'light');
        set_setting('language', in_array(post('language'), ['en', 'si', 'ta'], true) ? post('language') : 'en');
    } elseif ($sec === 'modules') {
        $on = (array)($_POST['modules'] ?? []); $off = [];
        foreach (array_keys(module_registry()) as $k) if ($k !== 'dashboard' && !in_array($k, $on, true)) $off[] = $k;
        set_setting('modules_off', json_encode($off));
    } elseif ($sec === 'students') {
        if ($act === 'add_field') {
            if (post('label') === '') { flash('err', 'Give the field a label.'); redirect('settings', ['tab' => $sec]); }
            q('INSERT INTO custom_fields(label,type,options,required,sort) VALUES(?,?,?,?,?)', [post('label'), in_array(post('type'), ['text', 'number', 'date', 'select'], true) ? post('type') : 'text', post('options'), isset($_POST['required']) ? 1 : 0, 1 + (int)val('SELECT COALESCE(MAX(sort),0) FROM custom_fields')]);
        } elseif ($act === 'delete_field') q('DELETE FROM custom_fields WHERE id=?', [(int)post('id')]);
        flash('ok', 'Student fields updated.'); redirect('settings', ['tab' => $sec]);
    } elseif ($sec === 'grading') {
        $g = array_map('trim', (array)($_POST['grade'] ?? [])); $m = (array)($_POST['min'] ?? []); $r = (array)($_POST['remark'] ?? []); $new = [];
        foreach ($g as $i => $gr) if ($gr !== '' && is_numeric($m[$i] ?? '')) $new[] = [$gr, max(0, min(100, (float)$m[$i])), trim($r[$i] ?? '')];
        if (!$new) { flash('err', 'Keep at least one grade.'); redirect('settings', ['tab' => $sec]); }
        if (!array_filter($new, fn($x) => $x[1] == 0)) { flash('err', 'The lowest grade must start at 0% so every result gets a grade.'); redirect('settings', ['tab' => $sec]); }
        q('DELETE FROM grade_scale'); foreach ($new as $x) q('INSERT INTO grade_scale(grade,min_pct,remark) VALUES(?,?,?)', $x);
    } elseif ($sec === 'fees') {
        set_setting('receipt_footer', post('receipt_footer')); set_setting('att_threshold', (string)max(0, min(100, (int)post('att_threshold', '75'))));
    } elseif ($sec === 'certificates') {
        foreach (['cert_title', 'cert_body', 'cert_signer', 'cert_signer_title'] as $k) set_setting($k, post($k));
    }
    flash('ok', 'Saved.'); redirect('settings', ['tab' => $sec ?: $tab]);
}

view_start(); ?>
<div class="page-head"><h1><?= e(t('Settings')) ?></h1></div>
<div class="tabs"><?php foreach ($tabs as $k => $l): ?><a href="<?= url('settings', ['tab' => $k]) ?>" class="<?= $tab === $k ? 'on' : '' ?>"><?= e(t($l)) ?></a><?php endforeach; ?></div>

<?php if ($tab === 'institute'): ?>
<form method="post" enctype="multipart/form-data" class="panel form"><?= csrf_field() ?><input type="hidden" name="section" value="institute">
  <div class="grid2">
    <label><?= e(t('Institute name')) ?><input name="institute_name" value="<?= e(setting('institute_name')) ?>" required></label><label>Tagline<input name="tagline" value="<?= e(setting('tagline')) ?>"></label>
    <label><?= e(t('Phone')) ?><input name="phone" value="<?= e(setting('phone')) ?>"></label><label><?= e(t('Email')) ?><input name="email" type="email" value="<?= e(setting('email')) ?>"></label>
    <label class="span2"><?= e(t('Address')) ?><textarea name="address" rows="2"><?= e(setting('address')) ?></textarea></label>
    <label>Currency symbol<input name="currency" value="<?= e(setting('currency')) ?>" maxlength="8"></label>
    <label>Student code prefix <small class="muted">(e.g. STU-0001)</small><input name="student_prefix" value="<?= e(setting('student_prefix')) ?>" maxlength="8"></label>
    <label>Logo <small class="muted">(PNG/JPG, under 512 KB)</small><input type="file" name="logo" accept="image/*"></label></div>
  <?php if (setting('logo')): ?><div class="logo-now"><img src="<?= e(setting('logo')) ?>" alt=""><label class="check"><input type="checkbox" name="remove_logo"> Remove logo</label></div><?php endif; ?>
  <button class="btn primary"><?= e(t('Save changes')) ?></button></form>

<?php elseif ($tab === 'appearance'): ?>
<form method="post" class="panel form"><?= csrf_field() ?><input type="hidden" name="section" value="appearance"><div class="grid2">
  <label>Accent colour<span class="colorrow"><input type="color" name="accent" value="<?= e(setting('accent')) ?>" data-live="--accent"><code><?= e(setting('accent')) ?></code></span></label>
  <label>Sidebar colour<span class="colorrow"><input type="color" name="sidebar" value="<?= e(setting('sidebar')) ?>" data-live="--side"><code><?= e(setting('sidebar')) ?></code></span></label>
  <label>Default theme<select name="theme"><option value="light" <?= sel('light', setting('theme')) ?>>Light</option><option value="dark" <?= sel('dark', setting('theme')) ?>>Dark</option></select></label>
  <label><?= e(t('Language')) ?><select name="language"><option value="en" <?= sel('en', setting('language')) ?>>English</option><option value="si" <?= sel('si', setting('language')) ?>>සිංහල</option><option value="ta" <?= sel('ta', setting('language')) ?>>தமிழ்</option></select></label></div>
  <p class="muted">Colours preview live. Language covers menus and main labels; add more words in <code>app/lang/si.php</code> or <code>ta.php</code>.</p><button class="btn primary"><?= e(t('Save changes')) ?></button></form>

<?php elseif ($tab === 'modules'): $on = enabled_modules(); ?>
<form method="post" class="panel form"><?= csrf_field() ?><input type="hidden" name="section" value="modules"><p class="muted">Switch off anything you don't use. It leaves the sidebar; your data stays safe.</p>
  <ul class="modlist"><?php foreach (module_registry() as $k => $m): ?><li><label class="check"><input type="checkbox" name="modules[]" value="<?= $k ?>" <?= chk(in_array($k, $on, true)) ?> <?= $k === 'dashboard' ? 'disabled' : '' ?>><?= icon($m['icon']) ?> <?= e(t($m['label'])) ?></label><small class="muted"><?= $k === 'dashboard' ? 'Always on' : '' ?></small></li><?php endforeach; ?></ul>
  <button class="btn primary"><?= e(t('Save changes')) ?></button></form>

<?php elseif ($tab === 'students'): $cf = rows('SELECT * FROM custom_fields ORDER BY sort, id'); ?>
<div class="cols"><section class="panel flush"><p class="muted" style="padding:1rem 1.3rem 0">Extra fields appear on every student form and profile.</p>
  <table class="tbl wide"><thead><tr><th>Label</th><th>Type</th><th>Required</th><th></th></tr></thead><?php foreach ($cf as $f): ?><tr><td><?= e($f['label']) ?></td><td><?= e($f['type']) ?></td><td><?= $f['required'] ? 'Yes' : '' ?></td><td class="right"><form method="post" class="inline" data-confirm="Remove this field? Saved values are kept in the database but hidden."><?= csrf_field() ?><input type="hidden" name="section" value="students"><input type="hidden" name="action" value="delete_field"><input type="hidden" name="id" value="<?= $f['id'] ?>"><button class="btn small ghost">✕</button></form></td></tr><?php endforeach; ?>
  <?php if (!$cf): ?><tr><td class="empty" colspan="4">No custom fields yet.</td></tr><?php endif; ?></table></section>
<form method="post" class="panel form"><?= csrf_field() ?><input type="hidden" name="section" value="students"><input type="hidden" name="action" value="add_field"><h2>Add a field</h2>
  <label>Label<input name="label" placeholder="e.g. School, Blood group, How they heard about us" required></label>
  <label>Type<select name="type"><option value="text">Text</option><option value="number">Number</option><option value="date">Date</option><option value="select">Dropdown</option></select></label>
  <label>Dropdown options <small class="muted">(one per line, for Dropdown only)</small><textarea name="options" rows="3"></textarea></label>
  <label class="check"><input type="checkbox" name="required"> Required</label><button class="btn primary">Add field</button></form></div>

<?php elseif ($tab === 'grading'): $sc = rows('SELECT * FROM grade_scale ORDER BY min_pct DESC'); $sc[] = ['grade' => '', 'min_pct' => '', 'remark' => '']; $sc[] = ['grade' => '', 'min_pct' => '', 'remark' => '']; ?>
<form method="post" class="panel form narrow"><?= csrf_field() ?><input type="hidden" name="section" value="grading"><p class="muted">A result gets the highest grade whose minimum it reaches. Clear a row to remove it. The lowest grade must start at 0.</p>
  <table class="tbl"><thead><tr><th>Grade</th><th>From %</th><th>Remark</th></tr></thead><?php foreach ($sc as $r): ?><tr><td><input name="grade[]" value="<?= e($r['grade']) ?>" maxlength="4"></td><td><input name="min[]" type="number" step="0.5" min="0" max="100" value="<?= e($r['min_pct']) ?>"></td><td><input name="remark[]" value="<?= e($r['remark']) ?>"></td></tr><?php endforeach; ?></table>
  <button class="btn primary"><?= e(t('Save changes')) ?></button></form>

<?php elseif ($tab === 'fees'): ?>
<form method="post" class="panel form narrow"><?= csrf_field() ?><input type="hidden" name="section" value="fees">
  <label>Receipt footer message<textarea name="receipt_footer" rows="2"><?= e(setting('receipt_footer')) ?></textarea></label>
  <label>Low-attendance alert below (%)<input type="number" min="0" max="100" name="att_threshold" value="<?= e(setting('att_threshold')) ?>"></label><button class="btn primary"><?= e(t('Save changes')) ?></button></form>

<?php else: ?>
<form method="post" class="panel form"><?= csrf_field() ?><input type="hidden" name="section" value="certificates">
  <label>Certificate title<input name="cert_title" value="<?= e(setting('cert_title')) ?>"></label>
  <label>Wording <small class="muted">— use {student} {course} {batch} {grade} {date}</small><textarea name="cert_body" rows="4"><?= e(setting('cert_body')) ?></textarea></label>
  <div class="grid2"><label>Signer name<input name="cert_signer" value="<?= e(setting('cert_signer')) ?>"></label><label>Signer title<input name="cert_signer_title" value="<?= e(setting('cert_signer_title')) ?>"></label></div>
  <p class="muted">Your logo, institute name and accent colour are used automatically. Each certificate carries a QR code and a number you can verify under Certificates → Verify.</p><button class="btn primary"><?= e(t('Save changes')) ?></button></form>
<?php endif;
view_end('Settings');
