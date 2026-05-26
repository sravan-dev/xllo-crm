<?php
declare(strict_types=1);
require_superadmin();

// Export database as SQL file
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'export_db') {
    // Validate CSRF token from GET parameter
    $token = $_GET['csrf'] ?? '';
    if (!hash_equals(csrf_token(), $token)) {
        die('Invalid CSRF token');
    }

    // Get database configuration from global config
    $mysqlConfig = $GLOBALS['mysqlConfig'] ?? [];
    $host = $mysqlConfig['host'] ?? 'localhost';
    $port = $mysqlConfig['port'] ?? 3306;
    $dbName = $mysqlConfig['db'] ?? 'crm-live-v1';
    $user = $mysqlConfig['user'] ?? 'root';
    $pass = $mysqlConfig['pass'] ?? '';

    // Generate filename with timestamp
    $filename = $dbName . '_backup_' . date('Y-m-d_H-i-s') . '.sql';

    // Build mysqldump command
    $passArg = !empty($pass) ? '-p' . escapeshellarg($pass) : '';
    $command = sprintf(
        'mysqldump -h %s -P %d -u %s %s %s 2>&1',
        escapeshellarg($host),
        $port,
        escapeshellarg($user),
        $passArg,
        escapeshellarg($dbName)
    );

    // Execute mysqldump
    $output = [];
    $returnCode = 0;
    exec($command, $output, $returnCode);

    if ($returnCode === 0 && !empty($output)) {
        // Success - send SQL file as download
        $sqlContent = implode("\n", $output);

        header('Content-Type: application/sql');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($sqlContent));
        header('Cache-Control: no-cache, must-revalidate');
        header('Pragma: no-cache');

        echo $sqlContent;
        exit;
    } else {
        // Error - show error message
        http_response_code(500);
        echo '<h1>Database Export Failed</h1>';
        echo '<p>Unable to export database. Error details:</p>';
        echo '<pre>' . htmlspecialchars(implode("\n", $output)) . '</pre>';
        echo '<p><a href="?page=settings">Back to Settings</a></p>';
        exit;
    }
}

// If accessed directly without action, redirect to settings
header('Location: ?page=settings');
exit;
