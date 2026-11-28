<?php
require_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action'); $id = (int)post('id');
    if ($act === 'save') {
        $role = post('role') === 'admin' ? 'admin' : 'staff'; $pw = $_POST['password'] ?? '';
        if (post('name') === '' || post('username') === '') { flash('err', 'Name and username are required.'); redirect('users'); }
        if (!$id && strlen($pw) < 8) { flash('err', 'A new user needs a password of at least 8 characters.'); redirect('users'); }
        if ($pw !== '' && strlen($pw) < 8) { flash('err', 'Password needs at least 8 characters.'); redirect('users', ['edit' => $id]); }
        if ($id && $role !== 'admin' && (int)val("SELECT COUNT(*) FROM users WHERE role='admin' AND id!=?", [$id]) === 0) { flash('err', 'There must be at least one admin.'); redirect('users'); }
        try {
            if ($id) { q('UPDATE users SET name=?, username=?, role=? WHERE id=?', [post('name'), post('username'), $role, $id]); if ($pw !== '') q('UPDATE users SET password_hash=?, must_change=1 WHERE id=?', [password_hash($pw, PASSWORD_DEFAULT), $id]); }
            else q('INSERT INTO users(username,name,password_hash,role,must_change,created_at) VALUES(?,?,?,?,1,?)', [post('username'), post('name'), password_hash($pw, PASSWORD_DEFAULT), $role, date('Y-m-d H:i:s')]);
            log_activity('user saved', post('username')); flash('ok', 'User saved. They will choose their own password at first sign-in.');
        } catch (PDOException $e) { flash('err', 'That username is already taken.'); }
        redirect('users');
    }
    if ($act === 'delete') {
        if ($id === (int)$user['id']) flash('err', 'You cannot delete your own account.');
        elseif (val('SELECT role FROM users WHERE id=?', [$id]) === 'admin' && (int)val("SELECT COUNT(*) FROM users WHERE role='admin'") < 2) flash('err', 'There must be at least one admin.');
        else { q('DELETE FROM users WHERE id=?', [$id]); flash('ok', 'User removed.'); }
        redirect('users');
    }
}
$list = rows('SELECT * FROM users ORDER BY id'); $ed = get('edit') !== '' ? row('SELECT * FROM users WHERE id=?', [(int)get('edit')]) : null;
view_start(); ?>
<div class="page-head"><h1>Users</h1></div>
<div class="cols"><section class="panel flush"><table class="tbl wide"><thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Last sign-in</th><th></th></tr></thead>
<?php foreach ($list as $u): ?><tr><td><?= e($u['name']) ?></td><td><?= e($u['username']) ?></td><td><?= $u['role'] === 'admin' ? 'Admin' : 'Staff' ?></td><td class="muted"><?= $u['last_login'] ? e(date('j M Y, H:i', strtotime($u['last_login']))) : 'never' ?></td>
  <td class="right nowrap"><a class="small" href="<?= url('users', ['edit' => $u['id']]) ?>">Edit</a> <?php if ($u['id'] != $user['id']) echo act_btn('delete', ['id' => $u['id']], '✕', 'Remove this user?', 'ghost'); ?></td></tr><?php endforeach; ?></table></section>
<form method="post" class="panel form"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($ed['id'] ?? 0) ?>"><h2><?= $ed ? 'Edit user' : 'Add user' ?></h2>
  <label>Full name<input name="name" value="<?= e($ed['name'] ?? '') ?>" required></label><label>Username<input name="username" value="<?= e($ed['username'] ?? '') ?>" required autocomplete="off"></label>
  <label>Role<select name="role"><option value="staff" <?= sel('staff', $ed['role'] ?? 'staff') ?>>Staff — everything except Users, Settings, Backup</option><option value="admin" <?= sel('admin', $ed['role'] ?? '') ?>>Admin — full access</option></select></label>
  <label><?= $ed ? 'Reset password (optional)' : 'Temporary password' ?><input type="password" name="password" autocomplete="new-password" minlength="8" <?= $ed ? '' : 'required' ?>></label>
  <div class="row"><button class="btn primary">Save user</button><?php if ($ed): ?><a class="btn" href="<?= url('users') ?>">Cancel</a><?php endif; ?></div></form></div>
<?php view_end('Users');
