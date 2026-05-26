<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

// Helpers to improve MySQL connectivity when running under WSL2
function _is_wsl(): bool {
    $f = '/proc/sys/kernel/osrelease';
    if (!is_file($f)) return false;
    $s = @file_get_contents($f) ?: '';
    return stripos($s, 'microsoft') !== false;
}

function _wsl_windows_host_ip(): ?string {
    $f = '/etc/resolv.conf';
    if (!is_file($f)) return null;
    foreach (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if (str_starts_with($line, 'nameserver')) {
            $parts = preg_split('/\s+/', $line);
            if (!empty($parts[1])) return $parts[1];
        }
    }
    return null;
}

if ($dbDriver === 'mysql') {
    $host = $mysqlConfig['host'];
    $port = $mysqlConfig['port'];
    $dbName = $mysqlConfig['db'];
    $user = $mysqlConfig['user'];
    $pass = $mysqlConfig['pass'];

    $attempt = function(string $h) use ($port, $dbName, $user, $pass) {
        $baseDsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $h, $port);
        $dsn = $baseDsn . ';dbname=' . $dbName;
        try {
            return new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            if ((int)$e->getCode() === 1049) {
                // Create DB then reconnect
                $tmp = new PDO($baseDsn, $user, $pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
                $safe = preg_replace('/[^a-zA-Z0-9_]/', '_', (string)$dbName);
                $tmp->exec("CREATE DATABASE IF NOT EXISTS `{$safe}` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $tmp = null;
                return new PDO($dsn, $user, $pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
            }
            throw $e;
        }
    };

    try {
        $pdo = $attempt($host);
    } catch (PDOException $e) {
        // If running under WSL and using localhost, try Windows host IP fallback
        $code = (int)$e->getCode();
        $isLocalHost = in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
        if ($code === 2002 && $isLocalHost && _is_wsl()) {
            $winHost = _wsl_windows_host_ip();
            if ($winHost) {
                $pdo = $attempt($winHost);
                // Update config in-memory so subsequent checks display the real host
                $mysqlConfig['host'] = $winHost;
            } else {
                throw $e;
            }
        } else {
            throw $e;
        }
    }
} else {
    @mkdir(dirname($dbFile), 0777, true);
    $pdo = new PDO('sqlite:' . $dbFile, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    @chmod($dbFile, 0666);
}
