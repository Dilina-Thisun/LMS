<?php
/** One shared PDO connection to MySQL / MariaDB. Creates the database and all tables on first run. */
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    foreach ([DATA_DIR, DATA_DIR . '/backups', DATA_DIR . '/sessions', DATA_DIR . '/uploads'] as $d) if (!is_dir($d)) @mkdir($d, 0777, true);
    $opt = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
    $base = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4';
    try {
        try {
            $pdo = new PDO($base . ';dbname=' . DB_NAME, DB_USER, DB_PASS, $opt);
        } catch (PDOException $e) {
            if ((int)($e->errorInfo[1] ?? $e->getCode()) !== 1049) throw $e;       // 1049 = unknown database
            $tmp = new PDO($base, DB_USER, DB_PASS, $opt);
            $tmp->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', DB_NAME) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $pdo = new PDO($base . ';dbname=' . DB_NAME, DB_USER, DB_PASS, $opt);
        }
        $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
        migrate($pdo);
    } catch (PDOException $e) {
        db_fail($e);
    }
    return $pdo;
}

function db_fail(PDOException $e): void {
    http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><title>Database problem</title><body style="font-family:Segoe UI,sans-serif;max-width:640px;margin:3rem auto;padding:0 1rem;line-height:1.6">'
       . '<h2>Cannot reach the MySQL database</h2><p>Check these, then reload:</p><ol>'
       . '<li>MySQL / MariaDB is running (start it in XAMPP, Laragon or WAMP).</li>'
       . '<li>The PHP extension <code>pdo_mysql</code> is enabled in <code>php.ini</code>.</li>'
       . '<li>The user and password are right. Copy <code>app/config.local.example.php</code> to <code>app/config.local.php</code> and edit it.</li></ol>'
       . '<p style="background:#fdeceb;padding:.6rem .9rem;border-radius:6px"><b>Server said:</b> ' . htmlspecialchars($e->getMessage()) . '</p>';
    exit;
}

/** Runs database/schema.sql on an empty database, then any later upgrade steps. */
function migrate(PDO $pdo): void {
    $has = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'")->fetchColumn();
    if (!$has) run_sql_file($pdo, APP_ROOT . '/database/schema.sql');
    $v = (int)$pdo->query("SELECT v FROM settings WHERE k = 'schema_version'")->fetchColumn();
    if ($v < 3) {   // v2-v3: AI-supported functions (ai_drafts, risk_scores)
        run_sql_file($pdo, APP_ROOT . '/database/ai_schema.sql');
        $pdo->exec("UPDATE settings SET v='3' WHERE k='schema_version'");
    }
}

function run_sql_file(PDO $pdo, string $file): void {
    $sql = preg_replace('/^\s*--.*$/m', '', (string)file_get_contents($file));
    foreach (preg_split('/;\s*[\r\n]+/', $sql) as $stmt) {
        $stmt = trim($stmt, " \t\r\n;");
        if ($stmt === '' || preg_match('/^(CREATE DATABASE|USE|SET NAMES)\b/i', $stmt)) continue;   // the app already picked its database
        $pdo->exec($stmt);
    }
}
