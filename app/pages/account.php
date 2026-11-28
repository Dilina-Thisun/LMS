<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = post('name'); $username = post('username'); $cur = $_POST['current'] ?? ''; $new = $_POST['new'] ?? ''; $err = null;
    if ($name === '' || $username === '') $err = 'Name and username are required.';
    elseif ($new !== '' && !password_verify($cur, $user['password_hash'])) $err = 'Current password is not correct.';
    elseif ($new !== '' && strlen($new) < 8) $err = 'New password needs at least 8 characters.';
    elseif ($user['must_change'] && $new === '') $err = 'Choose a new password to continue.';
    elseif ($new !== '' && $new === 'admin123') $err = 'Pick something other than the default password.';
    if (!$err) {
        try {
            q('UPDATE users SET name=?, username=? WHERE id=?', [$name, $username, $user['id']]);
            if ($new !== '') q('UPDATE users SET password_hash=?, must_change=0 WHERE id=?', [password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            log_activity('account updated', $username); flash('ok', 'Account saved.'); redirect('dashboard');
        } catch (PDOException $ex) { $err = 'That username is already taken.'; }
    }
    flash('err', $err); redirect('account');
}
view_start(); ?>
<div class="page-head"><h1><?= e(t('My account')) ?></h1></div>
<form method="post" class="panel form narrow"><?= csrf_field() ?>
  <label>Full name<input name="name" value="<?= e($user['name']) ?>" required></label>
  <label><?= e(t('Username')) ?><input name="username" value="<?= e($user['username']) ?>" required></label><hr>
  <p class="muted">Leave the password fields empty to keep your current password.</p>
  <label><?= e(t('Current password')) ?><input name="current" type="password" autocomplete="current-password"></label>
  <label><?= e(t('New password')) ?><input name="new" type="password" autocomplete="new-password" minlength="8"></label>
  <button class="btn primary"><?= e(t('Save changes')) ?></button></form>
<?php view_end('My account');
