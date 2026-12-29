<?php
declare(strict_types=1);

/**
 * CSRF protection: token in session, sent via X-CSRF-Token header on writes.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/response.php';

function csrf_token(): string
{
    session_start_secure();
    if (empty($_SESSION[CSRF_SESSION_KEY])) {
        $_SESSION[CSRF_SESSION_KEY] = bin2hex(random_bytes(32));
    }
    return $_SESSION[CSRF_SESSION_KEY];
}

function csrf_rotate(): string
{
    session_start_secure();
    $_SESSION[CSRF_SESSION_KEY] = bin2hex(random_bytes(32));
    return $_SESSION[CSRF_SESSION_KEY];
}

function csrf_verify(): void
{
    session_start_secure();
    $expected = $_SESSION[CSRF_SESSION_KEY] ?? '';
    $provided = $_SERVER[CSRF_HEADER] ?? '';

    if ($expected === '' || !is_string($provided) || !hash_equals($expected, $provided)) {
        json_err('csrf_invalid', 'Invalid or missing CSRF token. Refresh and try again.', 419);
    }
}

/** Writes (POST/PUT/PATCH/DELETE) must call this after auth. */
function require_csrf_on_write(): void
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
        csrf_verify();
    }
}