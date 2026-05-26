<?php
declare(strict_types=1);

/**
 * Load simple KEY=VALUE pairs from a .env file into $_ENV and getenv().
 */
function load_env(string $path): void {
    if (!is_file($path)) return;
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        if (!str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key);
        $val = trim($val);
        if ($val !== '' && ($val[0] === '"' || $val[0] === "'")) {
            $val = trim($val, "\"'");
        }
        if ($key === '') continue;
        $_ENV[$key] = $val;
        putenv($key . '=' . $val);
    }
}
