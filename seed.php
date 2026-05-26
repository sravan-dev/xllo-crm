<?php
declare(strict_types=1);
ini_set('display_errors', '1');
error_reporting(E_ALL);

// Read .env from same directory
$envFile = __DIR__ . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k); $v = trim($v, " \t\"'");
        if ($k !== '') { $_ENV[$k] = $v; putenv("$k=$v"); }
    }
}

$host = $_ENV['PROD_MYSQL_HOST'] ?? getenv('PROD_MYSQL_HOST') ?: 'localhost';
$port = (int) ($_ENV['PROD_MYSQL_PORT'] ?? getenv('PROD_MYSQL_PORT') ?: 3306);
$db   = $_ENV['PROD_MYSQL_DATABASE'] ?? getenv('PROD_MYSQL_DATABASE') ?: '';
$user = $_ENV['PROD_MYSQL_USER'] ?? getenv('PROD_MYSQL_USER') ?: 'root';
$pass = $_ENV['PROD_MYSQL_PASSWORD'] ?? getenv('PROD_MYSQL_PASSWORD') ?: '';

try {
    $pdo = new PDO(
        "mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4",
        $user, $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (Throwable $e) {
    header('Content-Type: text/plain');
    exit("DB connect failed: " . $e->getMessage());
}

$migrations = [
    'sales_types.updated_at'   => 'ALTER TABLE `sales_types` ADD COLUMN `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
    'address_types.updated_at' => 'ALTER TABLE `address_types` ADD COLUMN `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
];

$results = [];
foreach ($migrations as $label => $sql) {
    try {
        $pdo->exec($sql);
        $results[] = "OK: $label";
    } catch (Throwable $e) {
        $msg = $e->getMessage();
        if (str_contains($msg, '1060') || str_contains($msg, 'Duplicate column')) {
            $results[] = "SKIP (already exists): $label";
        } else {
            $results[] = "ERROR: $label — $msg";
        }
    }
}

header('Content-Type: text/plain');
echo implode("\n", $results) . "\n\nDone. Delete seed.php from server.\n";
