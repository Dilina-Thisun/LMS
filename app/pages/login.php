<?php
if (current_user()) redirect('dashboard');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $_SESSION['fails'] = $_SESSION['fails'] ?? 0;
    if ($_SESSION['fails'] >= 5) sleep(2);
    if (attempt_login($_POST['username'] ?? '', $_POST['password'] ?? '')) { $_SESSION['fails'] = 0; redirect('dashboard'); }
    $_SESSION['fails']++;
    $error = 'Wrong username or password.';
}
render('login', ['error' => $error], false);
