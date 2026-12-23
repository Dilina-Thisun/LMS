<?php
require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/dump.php';
require __DIR__ . '/ai.php';
require __DIR__ . '/risk.php';
require __DIR__ . '/import.php';

db(); // creates data folders, creates + migrates the database on first run
session_save_path(DATA_DIR . '/sessions');
session_name('lmssess');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);   // script on a page cannot read the session cookie; blocks most cross-site requests
session_start();
date_default_timezone_set(setting('timezone', 'Asia/Colombo'));

