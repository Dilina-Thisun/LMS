<?php
function current_user(): ?array {
    if (empty($_SESSION['uid'])) return null;
    static $u = null;
    if ($u === null) {
        $s = db()->prepare('SELECT * FROM users WHERE id = ?'); $s->execute([$_SESSION['uid']]);
        $u = $s->fetch() ?: false;
    }
    return $u ?: null;
}
function require_login(): array {
    $u = current_user();
    if (!$u) redirect('login');
    return $u;
}
function attempt_login(string $username, string $password): bool {
    $s = db()->prepare('SELECT * FROM users WHERE username = ?'); $s->execute([trim($username)]);
    $u = $s->fetch();
    if (!$u || !password_verify($password, $u['password_hash'])) return false;
    session_regenerate_id(true);
    $_SESSION['uid'] = $u['id'];
    db()->prepare('UPDATE users SET last_login = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $u['id']]);
    log_activity('login', $u['username']);
    return true;
}
