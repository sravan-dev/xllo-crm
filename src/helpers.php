<?php
declare(strict_types=1);

function uuid(): string {
    // Simple UUID v4
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

function e($s): string {
    // Safely escape any scalar for HTML output; tolerate nulls
    if ($s === null) return '';
    if (is_bool($s)) $s = $s ? '1' : '0';
    if (is_numeric($s)) $s = (string)$s;
    if (!is_string($s)) $s = json_encode($s);
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_check(): void {
    if (($_POST['csrf'] ?? '') !== ($_SESSION['csrf'] ?? '')) {
        http_response_code(400);
        echo 'Invalid CSRF token';
        exit;
    }
}

function currency_symbol(string $code): string {
    $map = [
        'USD' => '$',
        'EUR' => '€',
        'GBP' => '£',
        'AED' => 'د.إ',
        'SAR' => '﷼',
        'INR' => '₹',
    ];
    return $map[strtoupper($code)] ?? $code;
}

/**
 * Verify Cloudflare Turnstile response token.
 * Uses cURL when available (common hosts disable allow_url_fopen) and falls back to stream contexts.
 */
function verify_turnstile_token(?string $token): array {
    if (!$token) {
        return ['ok' => false, 'message' => 'Please complete the CAPTCHA.'];
    }

    $payload = http_build_query([
        'secret'   => TURNSTILE_SECRET_KEY,
        'response' => $token,
        'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
    ]);
    $url = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    $response = null;
    $curlError = null;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_TIMEOUT        => 8,
        ]);
        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        curl_close($ch);
    }

    // Fallback when cURL is missing or blocked
    if (!$response) {
        $context = stream_context_create([
            'http' => [
                'method'  => 'POST',
                'header'  => "Content-type: application/x-www-form-urlencoded\r\nContent-Length: " . strlen($payload),
                'content' => $payload,
                'timeout' => 8,
            ]
        ]);
        $response = @file_get_contents($url, false, $context);
    }

    if (!$response) {
        $msg = $curlError ? "CAPTCHA verification unreachable ($curlError)" : 'CAPTCHA verification unreachable.';
        return ['ok' => false, 'message' => $msg];
    }

    $decoded = json_decode($response, true);
    if (!is_array($decoded) || !array_key_exists('success', $decoded)) {
        return ['ok' => false, 'message' => 'Unexpected CAPTCHA response from Cloudflare.'];
    }
    if (empty($decoded['success'])) {
        $codes = $decoded['error-codes'] ?? [];
        $msg = 'CAPTCHA verification failed.';
        if ($codes) {
            $msg .= ' (' . implode(', ', (array)$codes) . ')';
        }
        return ['ok' => false, 'message' => $msg];
    }

    return ['ok' => true, 'message' => null];
}

// Return database driver name for either PDO or our mysqli wrapper
function db_driver_name($db): string {
    if (class_exists('PDO') && $db instanceof PDO) {
        try { return (string)$db->getAttribute(PDO::ATTR_DRIVER_NAME); } catch (Throwable $e) {}
    }
    if (is_object($db) && property_exists($db, 'driver')) return (string)$db->driver;
    return 'sqlite';
}
