<?php
// Unit tests run against their own database (lms_test), created and migrated automatically. Never point this at real data.
define('DB_NAME', getenv('LMS_TEST_DB') ?: 'lms_test');
foreach (['DB_HOST' => 'LMS_TEST_HOST', 'DB_USER' => 'LMS_TEST_USER', 'DB_PASS' => 'LMS_TEST_PASS'] as $c => $env) if (getenv($env) !== false) define($c, getenv($env));
require dirname(__DIR__) . '/app/config.php';
require dirname(__DIR__) . '/app/db.php';
require dirname(__DIR__) . '/app/helpers.php';
require dirname(__DIR__) . '/app/auth.php';
require dirname(__DIR__) . '/app/lib.php';
require dirname(__DIR__) . '/app/ai.php';
require dirname(__DIR__) . '/app/risk.php';
require dirname(__DIR__) . '/app/import.php';
db();
require __DIR__ . '/unit/DbTestCase.php';
