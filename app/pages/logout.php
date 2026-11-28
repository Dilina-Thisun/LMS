<?php
log_activity('logout', $user['username']);
$_SESSION = [];
session_destroy();
header('Location: ' . url('login'));
