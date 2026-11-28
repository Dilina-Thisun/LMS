<?php
require __DIR__ . '/app/bootstrap.php';

$route = $_GET['r'] ?? 'dashboard';
$pages = ['login', 'logout', 'dashboard', 'account', 'students', 'courses', 'batches', 'enrollments', 'assessments', 'attendance',
          'fees', 'announcements', 'certificates', 'reports', 'users', 'settings', 'backup', 'file'];
if (!in_array($route, $pages, true)) $route = 'dashboard';

try {
    if ($route !== 'login') {
        $user = require_login();
        if ($user['must_change'] && !in_array($route, ['account', 'logout'], true)) {
            flash('warn', 'Set a new password before you continue.');
            redirect('account');
        }
        $off = (array)json_decode(setting('modules_off', '[]'), true);
        if (in_array($route, $off, true)) { flash('warn', 'That module is switched off in Settings.'); redirect('dashboard'); }
        auto_backup();
    }
    require __DIR__ . '/app/pages/' . $route . '.php';
} catch (Throwable $ex) {
    while (ob_get_level() > 0) ob_end_clean();
    $where = basename($ex->getFile()) . ':' . $ex->getLine();
    @file_put_contents(DATA_DIR . '/error.log', date('c') . ' ' . $ex->getMessage() . ' @ ' . $where . "\n", FILE_APPEND);
    if (!headers_sent()) http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><link rel="stylesheet" href="assets/app.css"><body style="padding:2rem"><div class="panel narrow"><h2>Something went wrong</h2>'
       . '<p>' . e($ex->getMessage()) . '</p><p class="muted small">In ' . e($where) . '. Details were saved to data/error.log.</p><a class="btn" href="index.php">Back to dashboard</a></div>';
}
