<?php
declare(strict_types=1);

/**
 * Session + admin auth helpers.
 */

require_once __DIR__ . '/config.php';

function session_start_secure(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;

    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

function current_admin(): ?array
{
    session_start_secure();
    if (empty($_SESSION['admin_id'])) return null;

    // Lightweight cache per request
    static $admin = null;
    static $loaded = false;
    if ($loaded) return $admin;

    $row = db_one(
        'SELECT id, name, email, role, is_active, last_login_at, created_at
         FROM admins WHERE id = ? AND is_active = 1',
        [$_SESSION['admin_id']]
    );
    $loaded = true;
    $admin = $row ?: null;
    if (!$admin) {
        $_SESSION = [];
        session_destroy();
    }
    return $admin;
}

function require_admin(): array
{
    $admin = current_admin();
    if (!$admin) {
        json_err('unauthorized', 'Please log in.', 401);
    }
    return $admin;
}

function admin_login_session(int $adminId): void
{
    session_start_secure();
    session_regenerate_id(true);
    $_SESSION['admin_id'] = $adminId;
    $_SESSION['logged_in_at'] = time();
}

function admin_logout_session(): void
{
    session_start_secure();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function admin_exists(): bool
{
    return (int) db_scalar('SELECT COUNT(*) FROM admins') > 0;
}