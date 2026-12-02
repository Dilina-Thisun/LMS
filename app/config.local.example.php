<?php
// Copy this file to config.local.php and change the values to match your MySQL server.
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'lms');     // created automatically if it does not exist
define('DB_USER', 'root');
define('DB_PASS', '');

// --- Optional: AI quiz drafting (needs internet only when the instructor clicks "Draft with AI") ---
// define('AI_API_KEY', 'sk-ant-...');          // leave undefined to switch the feature off
// define('AI_MODEL', 'claude-sonnet-5-5');
