<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/settings.php';
// Composer autoload (for PHPMailer, etc.) if present
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/init_db.php';

// Initialize database and ensure schema exists
init_db($pdo);

// Helper to fetch app settings anywhere
function app_setting(string $key, ?string $default = null): ?string {
    global $pdo;
    return get_setting($pdo, $key, $default);
}
