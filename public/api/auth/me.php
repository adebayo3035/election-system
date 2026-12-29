<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../app/bootstrap.php';

log_endpoint_entry('auth.me');

$admin = current_admin();
$hasAdmin = admin_exists();

log_debug('me.resolved', [
    'authenticated' => $admin !== null,
    'admin_id'      => $admin['id'] ?? null,
    'bootstrap_needed' => !$hasAdmin,
]);

json_ok([
    'authenticated' => $admin !== null,
    'admin'         => $admin ? [
        'id'    => (int)$admin['id'],
        'name'  => $admin['name'],
        'email' => $admin['email'],
        'role'  => $admin['role'],
    ] : null,
    'csrf_token'    => csrf_token(),
    'bootstrap'     => !$hasAdmin,
]);