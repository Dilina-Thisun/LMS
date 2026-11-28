<?php
$a = get('a', 'list');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $act = post('action');
    if ($act === 'save') {
        $id = (int)post('id'); if (post('title') === '') { flash('err', 'Give the announcement a title.'); redirect('announcements', $id ? ['a' => 'edit', 'id' => $id] : ['a' => 'new']); }
        $v = [post('title'), post('body'), post('batch_id') ?: null, isset($_POST['pinned']) ? 1 : 0];
        if ($id) q('UPDATE announcements SET title=?,body=?,batch_id=?,pinned=? WHERE id=?', [...$v, $id]);
        else q('INSERT INTO announcements(title,body,batch_id,pinned,created_at) VALUES(?,?,?,?,?)', [...$v, date('Y-m-d H:i:s')]);
        flash('ok', 'Announcement saved.'); redirect('announcements');
    }
    if ($act === 'delete') { q('DELETE FROM announcements WHERE id=?', [(int)post('id')]); flash('ok', 'Deleted.'); redirect('announcements'); }
    if ($act === 'pin') { q('UPDATE announcements SET pinned = 1 - pinned WHERE id=?', [(int)post('id')]); redirect('announcements'); }
}
$batches = rows('SELECT b.id, b.name, c.title FROM batches b JOIN courses c ON c.id=b.course_id ORDER BY c.title, b.name');

if ($a === 'print') {
    $n = row('SELECT a.*, b.name AS batch FROM announcements a LEFT JOIN batches b ON b.id=a.batch_id WHERE a.id=?', [(int)get('id')]); if (!$n) redirect('announcements');
    print_start($n['title']);
    echo '<div class="doc">' . letterhead() . '<h1>' . e($n['title']) . '</h1><p class="muted">' . fdate($n['created_at']) . ($n['batch'] ? ' · ' . e($n['batch']) : '') . '</p><div class="prose">' . nl2br(e($n['body'])) . '</div></div>';
    print_end(); exit;
}
view_start();
if ($a === 'new' || $a === 'edit'):
    $n = $a === 'edit' ? row('SELECT * FROM announcements WHERE id=?', [(int)get('id')]) : ['pinned' => 0];
    if (!$n) redirect('announcements'); ?>
<div class="page-head"><h1><?= $a === 'edit' ? 'Edit announcement' : 'New announcement' ?></h1></div>
<form method="post" class="panel form narrow"><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($n['id'] ?? 0) ?>">
  <label>Title *<input name="title" value="<?= e($n['title'] ?? '') ?>" required autofocus></label>
  <label>Message<textarea name="body" rows="8"><?= e($n['body'] ?? '') ?></textarea></label>
  <label>For batch <small class="muted">(optional)</small><select name="batch_id"><option value="">Everyone</option><?php foreach ($batches as $b): ?><option value="<?= $b['id'] ?>" <?= sel($b['id'], $n['batch_id'] ?? '') ?>><?= e($b['title'] . ' — ' . $b['name']) ?></option><?php endforeach; ?></select></label>
  <label class="check"><input type="checkbox" name="pinned" <?= chk($n['pinned']) ?>> Pin to the dashboard</label>
  <div class="row"><button class="btn primary">Save</button><a class="btn" href="<?= url('announcements') ?>">Cancel</a></div></form>
<?php else:
    $list = rows('SELECT a.*, b.name AS batch FROM announcements a LEFT JOIN batches b ON b.id=a.batch_id ORDER BY a.pinned DESC, a.id DESC LIMIT 100'); ?>
<div class="page-head"><h1><?= e(t('Announcements')) ?></h1><a class="btn primary" href="<?= url('announcements', ['a' => 'new']) ?>">New announcement</a></div>
<?php if (!$list): ?><p class="empty panel">No announcements yet. Write one, then copy it into WhatsApp or print it for the notice board.</p><?php endif; ?>
<?php foreach ($list as $n): ?><section class="panel"><div class="row"><h2 class="grow"><?= $n['pinned'] ? '📌 ' : '' ?><?= e($n['title']) ?></h2><small class="muted"><?= fdate($n['created_at']) ?><?= $n['batch'] ? ' · ' . e($n['batch']) : '' ?></small></div>
  <div class="prose" id="n<?= $n['id'] ?>"><?= nl2br(e($n['body'])) ?></div>
  <div class="row"><button class="btn small" type="button" data-copy="<?= e($n['title'] . "\n\n" . $n['body']) ?>">Copy text</button><a class="btn small" href="<?= url('announcements', ['a' => 'print', 'id' => $n['id']]) ?>">Print</a><a class="btn small" href="<?= url('announcements', ['a' => 'edit', 'id' => $n['id']]) ?>">Edit</a>
    <?= act_btn('pin', ['id' => $n['id']], $n['pinned'] ? 'Unpin' : 'Pin') ?><?= act_btn('delete', ['id' => $n['id']], 'Delete', 'Delete this announcement?', 'danger') ?></div></section><?php endforeach; ?>
<?php endif;
view_end('Announcements');
