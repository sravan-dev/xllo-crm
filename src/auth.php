<?php
declare(strict_types=1);

function is_logged_in(): bool
{
    return !empty($_SESSION['user']);
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_superadmin(): void
{
    $user = current_user();
    if (!$user || !in_array($user['role'], ['superadmin', 'it specialist'])) {
        http_response_code(403);
        echo 'Forbidden';
        exit;
    }
}

// Helper function to check if user has admin/full access
function has_admin_access(?array $user = null): bool
{
    if ($user === null) {
        $user = current_user();
    }
    return $user && in_array(($user['role'] ?? 'staff'), ['superadmin', 'it specialist']);
}

function login(PDO $pdo, string $email, string $password): bool
{
    $stmt = $pdo->prepare('SELECT u.id as user_id, u.email, u.password_hash, p.id as profile_id, p.full_name, p.role FROM users u LEFT JOIN profiles p ON p.user_id = u.id WHERE u.email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);
    $row = $stmt->fetch();
    if (!$row)
        return false;
    if (!password_verify($password, $row['password_hash'] ?? ''))
        return false;
    $_SESSION['user'] = [
        'user_id' => $row['user_id'],
        'profile_id' => $row['profile_id'],
        'email' => $row['email'],
        'full_name' => $row['full_name'] ?? '',
        'role' => $row['role'] ?? 'staff',
    ];
    return true;
}

function logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        // Use options-array signature for forward compatibility
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'] ?? '/',
            'domain' => $params['domain'] ?? '',
            'secure' => (bool) ($params['secure'] ?? false),
            'httponly' => (bool) ($params['httponly'] ?? true),
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
}
