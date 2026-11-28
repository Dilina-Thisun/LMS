<?php
require_admin();
$upDir = DATA_DIR . '/uploads'; $hasZip = class_exists('ZipArchive');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check(); $action = post('action');
    if ($action === 'download') {
        set_setting('last_backup', date('Y-m-d H:i')); log_activity('backup', 'downloaded');
        $stamp = date('Ymd-His'); $sql = tempnam(sys_get_temp_dir(), 'lms'); db_dump_to($sql);
        if (post('kind') === 'full' && $hasZip) {
            $tmp = tempnam(sys_get_temp_dir(), 'lmz'); $z = new ZipArchive(); $z->open($tmp, ZipArchive::OVERWRITE);
            $z->addFile($sql, 'lms.sql');
            foreach (glob("$upDir/*") ?: [] as $f) if (is_file($f)) $z->addFile($f, 'uploads/' . basename($f));
            $z->close();
            header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="lms-full-backup-' . $stamp . '.zip"'); header('Content-Length: ' . filesize($tmp));
            readfile($tmp); @unlink($tmp); @unlink($sql); exit;
        }
        header('Content-Type: application/octet-stream'); header('Content-Disposition: attachment; filename="lms-backup-' . $stamp . '.sql"'); header('Content-Length: ' . filesize($sql));
        readfile($sql); @unlink($sql); exit;
    }
    if ($action === 'restore') {
        $f = $_FILES['file'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) { flash('err', 'Choose a backup file first (it may be larger than the PHP upload limit — see README).'); redirect('backup'); }
        if (post('confirm') !== 'RESTORE') { flash('err', 'Type RESTORE to confirm.'); redirect('backup'); }
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION)); $newSql = $f['tmp_name']; $files = [];
        if ($ext === 'zip') {
            if (!$hasZip) { flash('err', 'This PHP has no zip support. Restore a .sql file instead.'); redirect('backup'); }
            $z = new ZipArchive();
            if ($z->open($f['tmp_name']) !== true || $z->locateName('lms.sql') === false) { flash('err', 'That zip is not an LMS backup.'); redirect('backup'); }
            $newSql = tempnam(sys_get_temp_dir(), 'lmr'); file_put_contents($newSql, $z->getFromName('lms.sql'));
            for ($i = 0; $i < $z->numFiles; $i++) { $n = $z->getNameIndex($i); if (preg_match('#^uploads/[a-f0-9]{16}\.[a-z0-9]{2,5}$#', $n)) $files[$n] = $z->getFromIndex($i); }
            $z->close();
        }
        if (!dump_is_valid($newSql)) { flash('err', 'That file is not a valid LMS backup.'); redirect('backup'); }
        $safety = DATA_DIR . '/backups/before-restore-' . date('Ymd-His') . '.sql'; db_dump_to($safety);
        try { db_restore_from($newSql); }
        catch (Throwable $e) { db_restore_from($safety); flash('err', 'Restore failed, so nothing was changed: ' . $e->getMessage()); redirect('backup'); }
        foreach ($files as $n => $data) file_put_contents(DATA_DIR . '/' . $n, $data);
        $_SESSION = []; session_destroy(); header('Location: ' . url('login')); exit;
    }
}
$saved = glob(DATA_DIR . '/backups/*.sql') ?: []; rsort($saved);
$nfiles = count(glob("$upDir/*") ?: []);
$dbSize = (int)val('SELECT COALESCE(SUM(data_length + index_length),0) FROM information_schema.tables WHERE table_schema = DATABASE()');
view_start(); ?>
<div class="page-head"><h1><?= e(t('Backup & restore')) ?></h1></div>
<div class="cols">
  <section class="panel"><h2>Back up</h2>
    <p>Database: <?= round($dbSize / 1024) ?> KB · uploaded files: <?= $nfiles ?>.</p>
    <p class="muted">Last download: <?= setting('last_backup') ? e(setting('last_backup')) : 'never' ?>. A database copy is also saved automatically once a day in <code>data/backups</code> (last 7 kept).</p>
    <div class="row">
      <?php if ($hasZip): ?><?= act_btn('download', ['kind' => 'full'], 'Download full backup (.zip)', '', 'primary') ?><?php endif; ?>
      <?= act_btn('download', ['kind' => 'db'], 'Database only (.sql)') ?></div>
    <?php if (!$hasZip): ?><p class="muted small">This PHP has no zip support, so only the database can be downloaded. Copy the <code>data/uploads</code> folder separately to keep lesson files.</p><?php endif; ?>
    <p class="muted small">Keep a copy on a USB drive, not only on this PC.</p></section>
  <section class="panel"><h2><?= e(t('Restore')) ?></h2><p>Replaces all current data with the backup. Your current data is saved to <code>data/backups</code> first, and put back automatically if the restore fails.</p>
    <form method="post" enctype="multipart/form-data" class="form" data-confirm="Replace all current data with this backup?"><?= csrf_field() ?><input type="hidden" name="action" value="restore">
      <label>Backup file (.zip or .sql made by this system)<input type="file" name="file" accept=".zip,.sql" required></label><label>Type RESTORE to confirm<input name="confirm" autocomplete="off" required></label><button class="btn danger"><?= e(t('Restore')) ?></button></form></section>
</div>
<?php if ($saved): ?><section class="panel"><h2>Copies on this PC</h2><table class="tbl"><?php foreach (array_slice($saved, 0, 10) as $f): ?><tr><td><?= e(basename($f)) ?></td><td class="muted"><?= round(filesize($f) / 1024) ?> KB</td></tr><?php endforeach; ?></table></section><?php endif; ?>
<?php view_end('Backup & restore');
