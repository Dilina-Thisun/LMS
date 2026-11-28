<?php
/* Backup without needing mysqldump: writes every table as plain SQL, one statement per block. */
const DUMP_SEP = "\n-- ;;LMS;;--\n";

function db_dump_to(string $path): void {
    $pdo = db(); $h = fopen($path, 'wb');
    fwrite($h, "-- LMS-DUMP 1 " . date('c') . DUMP_SEP . "SET FOREIGN_KEY_CHECKS=0;" . DUMP_SEP);
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $create = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
        fwrite($h, "DROP TABLE IF EXISTS `$t`;" . DUMP_SEP . $create . ';' . DUMP_SEP);
        $st = $pdo->query("SELECT * FROM `$t`", PDO::FETCH_NUM); $batch = [];
        $flush = function () use (&$batch, $h, $t) { if ($batch) { fwrite($h, "INSERT INTO `$t` VALUES " . implode(',', $batch) . ';' . DUMP_SEP); $batch = []; } };
        foreach ($st as $r) {
            $batch[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $r)) . ')';
            if (count($batch) >= 100) $flush();
        }
        $flush();
    }
    fwrite($h, "SET FOREIGN_KEY_CHECKS=1;" . DUMP_SEP);
    fclose($h);
}

function dump_is_valid(string $path): bool {
    $head = (string)file_get_contents($path, false, null, 0, 20);
    if (strpos($head, '-- LMS-DUMP') !== 0) return false;
    $all = (string)file_get_contents($path);
    foreach (['users', 'settings', 'students', 'payments'] as $t) if (strpos($all, "CREATE TABLE `$t`") === false) return false;
    return true;
}

function db_restore_from(string $path): void {
    $pdo = db();
    foreach (explode(DUMP_SEP, (string)file_get_contents($path)) as $stmt) {
        $stmt = trim($stmt);
        if ($stmt === '' || strpos($stmt, '-- LMS-DUMP') === 0) continue;
        $pdo->exec($stmt);
    }
}

function auto_backup(): void {
    $today = date('Y-m-d');
    if (setting('last_auto_backup') === $today) return;
    try {
        db_dump_to(DATA_DIR . "/backups/auto-$today.sql");
        set_setting('last_auto_backup', $today);
        $files = glob(DATA_DIR . '/backups/auto-*.sql'); sort($files);
        foreach (array_slice($files, 0, max(0, count($files) - 7)) as $old) @unlink($old);
    } catch (Throwable $e) { /* a failed auto-backup must never block the app */ }
}
