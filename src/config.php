<?php
declare(strict_types=1);

require_once __DIR__ . '/env.php';
load_env(__DIR__ . '/../.env');

// Cloudflare Turnstile config (must be defined after .env is loaded)
define('TURNSTILE_ENABLED', ($_ENV['TURNSTILE'] ?? getenv('TURNSTILE')) === 'true');
define('TURNSTILE_SITE_KEY', $_ENV['TURNSTILE_SITE_KEY'] ?? getenv('TURNSTILE_SITE_KEY'));
define('TURNSTILE_SECRET_KEY', $_ENV['TURNSTILE_SECRET_KEY'] ?? getenv('TURNSTILE_SECRET_KEY'));

// Resolve a writable SQLite database path.
// Priority:
// 1) Env PIX_DB_FILE if defined and directory is writable
// 2) Project data dir (../data)
// 3) System temp dir
function resolve_db_file(): string
{
    $candidates = [];
    // Allow either PIX_DB_FILE or SQLITE_PATH for flexibility
    if (!empty($_ENV['PIX_DB_FILE'])) {
        $candidates[] = (string) $_ENV['PIX_DB_FILE'];
    } elseif (!empty(getenv('PIX_DB_FILE'))) {
        $candidates[] = (string) getenv('PIX_DB_FILE');
    }
    if (!empty($_ENV['SQLITE_PATH'])) {
        $candidates[] = (string) $_ENV['SQLITE_PATH'];
    } elseif (!empty(getenv('SQLITE_PATH'))) {
        $candidates[] = (string) getenv('SQLITE_PATH');
    }
    $candidates[] = __DIR__ . '/../data/pixmate.sqlite';
    $candidates[] = sys_get_temp_dir() . '/pixmate.sqlite';

    foreach ($candidates as $file) {
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        if ((is_dir($dir) && is_writable($dir)) || (file_exists($file) && is_writable($file))) {
            return $file;
        }
    }
    return sys_get_temp_dir() . '/pixmate.sqlite';
}

// Global DB selection (reads .env)
$dbDriver = strtolower($_ENV['DB_DRIVER'] ?? getenv('DB_DRIVER') ?: 'sqlite');
$dbFile = resolve_db_file();

// Auto-detect environment: check DB_MODE first, then fall back to hostname detection.
// Set DB_MODE=dev or DB_MODE=production in .env to force a specific mode.
// Leave DB_MODE=auto (or unset) to auto-detect based on server hostname.
$_dbModeEnv = strtolower($_ENV['DB_MODE'] ?? getenv('DB_MODE') ?: 'auto');

if ($_dbModeEnv === 'dev' || $_dbModeEnv === 'production') {
    $dbMode = $_dbModeEnv;
} else {
    // Auto-detect: localhost / 127.0.0.1 / ::1 / CLI = dev, everything else = production
    $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '';
    $addr = $_SERVER['SERVER_ADDR'] ?? '';
    $localPatterns = ['localhost', '127.0.0.1', '::1', ''];
    $isLocal = in_array(strtolower(preg_replace('/:\d+$/', '', $host)), $localPatterns, true)
            || in_array($addr, ['127.0.0.1', '::1'], true)
            || (PHP_SAPI === 'cli');
    $dbMode = $isLocal ? 'dev' : 'production';
}

// Select MySQL configuration based on mode
if ($dbMode === 'production') {
    $mysqlConfig = [
        'host' => $_ENV['PROD_MYSQL_HOST'] ?? getenv('PROD_MYSQL_HOST') ?: 'localhost',
        'port' => (int) ($_ENV['PROD_MYSQL_PORT'] ?? getenv('PROD_MYSQL_PORT') ?: 3306),
        'db' => $_ENV['PROD_MYSQL_DATABASE'] ?? getenv('PROD_MYSQL_DATABASE') ?: 'metahiredb',
        'user' => $_ENV['PROD_MYSQL_USER'] ?? getenv('PROD_MYSQL_USER') ?: 'root',
        'pass' => isset($_ENV['PROD_MYSQL_PASSWORD']) ? $_ENV['PROD_MYSQL_PASSWORD'] : (getenv('PROD_MYSQL_PASSWORD') !== false ? getenv('PROD_MYSQL_PASSWORD') : ''),
    ];
} else {
    // Development mode (default)
    $mysqlConfig = [
        'host' => $_ENV['DEV_MYSQL_HOST'] ?? getenv('DEV_MYSQL_HOST') ?: 'localhost',
        'port' => (int) ($_ENV['DEV_MYSQL_PORT'] ?? getenv('DEV_MYSQL_PORT') ?: 3306),
        'db' => $_ENV['DEV_MYSQL_DATABASE'] ?? getenv('DEV_MYSQL_DATABASE') ?: 'crm-live-v1',
        'user' => $_ENV['DEV_MYSQL_USER'] ?? getenv('DEV_MYSQL_USER') ?: 'root',
        'pass' => isset($_ENV['DEV_MYSQL_PASSWORD']) ? $_ENV['DEV_MYSQL_PASSWORD'] : (getenv('DEV_MYSQL_PASSWORD') !== false ? getenv('DEV_MYSQL_PASSWORD') : ''),
    ];
}
