<?php
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function url(string $route, array $q = []): string {
    return 'index.php?' . http_build_query(['r' => $route] + $q);
}
function redirect(string $route, array $q = []): void { header('Location: ' . url($route, $q)); exit; }

/* ---------- settings ---------- */
function setting_defaults(): array {
    return [
        'institute_name' => 'My Institute', 'tagline' => '', 'address' => '', 'phone' => '', 'email' => '',
        'currency' => 'Rs.', 'logo' => '', 'accent' => '#0E7C66', 'sidebar' => '#14261F',
        'theme' => 'light', 'language' => 'en', 'timezone' => 'Asia/Colombo',
        'modules_off' => '[]', 'last_backup' => '', 'last_auto_backup' => '',
        'student_prefix' => 'STU', 'receipt_footer' => 'Thank you for your payment.', 'att_threshold' => '75',
        'cert_title' => 'Certificate of Completion',
        'cert_body' => 'This is to certify that {student} has successfully completed the course {course} ({batch}) with grade {grade}.',
        'cert_signer' => '', 'cert_signer_title' => 'Director',
    ];
}
function setting(string $k, $default = null) {
    if (!isset($GLOBALS['_settings'])) {
        $GLOBALS['_settings'] = setting_defaults();
        foreach (db()->query('SELECT k, v FROM settings') as $r) $GLOBALS['_settings'][$r['k']] = $r['v'];
    }
    return $GLOBALS['_settings'][$k] ?? $default;
}
function set_setting(string $k, string $v): void {
    db()->prepare('INSERT INTO settings(k,v) VALUES(?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)')->execute([$k, $v]);
    unset($GLOBALS['_settings']);
}

/* ---------- modules ---------- */
function module_registry(): array {
    return [
        'dashboard'     => ['label' => 'Dashboard',     'icon' => 'home'],
        'students'      => ['label' => 'Students',      'icon' => 'users'],
        'courses'       => ['label' => 'Courses',       'icon' => 'book'],
        'batches'       => ['label' => 'Batches',       'icon' => 'layers'],
        'enrollments'   => ['label' => 'Enrollment',    'icon' => 'clip'],
        'assessments'   => ['label' => 'Assessments',   'icon' => 'check'],
        'attendance'    => ['label' => 'Attendance',    'icon' => 'calendar'],
        'fees'          => ['label' => 'Fees',          'icon' => 'card'],
        'announcements' => ['label' => 'Announcements', 'icon' => 'bell'],
        'certificates'  => ['label' => 'Certificates',  'icon' => 'award'],
        'reports'       => ['label' => 'Reports',       'icon' => 'chart'],
    ];
}
function admin_registry(): array {
    return [
        'users'    => ['label' => 'Users',            'icon' => 'user'],
        'settings' => ['label' => 'Settings',         'icon' => 'sliders'],
        'backup'   => ['label' => 'Backup & restore', 'icon' => 'db'],
    ];
}
/** Modules the admin can switch off in Settings. Dashboard is always on. */
function enabled_modules(): array {
    $off = (array)json_decode(setting('modules_off', '[]'), true);
    return array_values(array_filter(array_keys(module_registry()), fn($k) => $k === 'dashboard' || !in_array($k, $off, true)));
}

/* ---------- language ---------- */
function t(string $s): string {
    static $dict = null;
    if ($dict === null) {
        $f = APP_ROOT . '/app/lang/' . setting('language', 'en') . '.php';
        $dict = is_file($f) ? require $f : [];
    }
    return $dict[$s] ?? $s;
}

/* ---------- csrf + flash ---------- */
function csrf_token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf_token() . '">'; }
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { http_response_code(419); exit('Session expired. Go back and try again.'); }
}
function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function take_flashes(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

function log_activity(string $action, string $detail = ''): void {
    db()->prepare('INSERT INTO activity(logged_at,action,detail) VALUES(?,?,?)')->execute([date('Y-m-d H:i:s'), $action, $detail]);
}

/* ---------- ui ---------- */
function on_color(string $hex): string {
    [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');
    return (0.299 * $r + 0.587 * $g + 0.114 * $b) > 160 ? '#10201a' : '#ffffff';
}
function icon(string $name): string {
    $p = [
        'home' => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
        'sliders' => '<line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/>',
        'db' => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>',
        'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'book' => '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
        'layers' => '<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>',
        'check' => '<polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'card' => '<rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/>',
        'bell' => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
        'award' => '<circle cx="12" cy="8" r="7"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/>',
        'chart' => '<line x1="12" y1="20" x2="12" y2="10"/><line x1="18" y1="20" x2="18" y2="4"/><line x1="6" y1="20" x2="6" y2="16"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'user' => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'clip' => '<path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><rect x="8" y="2" width="8" height="4" rx="1"/><line x1="9" y1="12" x2="15" y2="12"/><line x1="9" y1="16" x2="13" y2="16"/>',
        'moon' => '<path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>',
    ][$name] ?? '';
    return '<svg class="ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

function render(string $view, array $vars = [], bool $layout = true): void {
    extract($vars);
    $user = current_user();
    ob_start();
    require APP_ROOT . '/app/views/' . $view . '.php';
    $content = ob_get_clean();
    if ($layout) { ob_start(); require APP_ROOT . '/app/views/layout.php'; echo ob_get_clean(); } else echo $content;
}

/** Page files build their HTML between view_start() and view_end('Title'). */
function view_start(): void { ob_start(); }
function view_end(string $title = ''): void {
    $content = ob_get_clean();
    $user = current_user();
    ob_start();                                   // buffered, so an error inside the layout shows a clean error page
    require APP_ROOT . '/app/views/layout.php';
    echo ob_get_clean();
}
