<?php
require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/lib.php';
require __DIR__ . '/dump.php';
require __DIR__ . '/ai.php';

db(); // creates data folders, creates + migrates the database on first run
session_save_path(DATA_DIR . '/sessions');
session_name('lmssess');
session_start();
date_default_timezone_set(setting('timezone', 'Asia/Colombo'));

