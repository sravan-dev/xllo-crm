<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

function get_setting($pdo, string $key, ?string $default = null): ?string {
    static $cache = [];
    if (array_key_exists($key, $cache)) return $cache[$key];
    $stmt = $pdo->prepare('SELECT value FROM settings WHERE `key` = :k LIMIT 1');
    $stmt->execute([':k' => $key]);
    $val = $stmt->fetchColumn();
    if ($val === false) $val = $default;
    $cache[$key] = $val;
    return $val;
}

function set_setting($pdo, string $key, ?string $value): void {
    static $cache = [];
    $drv = db_driver_name($pdo);
    if ($drv === 'mysql') {
        $sql = 'INSERT INTO settings (`key`,`value`) VALUES (:k,:v)
                ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)';
    } else {
        $sql = 'INSERT INTO settings(key,value) VALUES(:k,:v)
                ON CONFLICT(key) DO UPDATE SET value = excluded.value';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':k' => $key, ':v' => $value]);
    $cache[$key] = $value;
}

function all_settings($pdo): array {
    $rows = $pdo->query('SELECT `key`, `value` FROM settings')->fetchAll();
    $out = [];
    foreach ($rows as $r) { $out[$r['key']] = $r['value']; }
    return $out;
}

