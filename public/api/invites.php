<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/bootstrap.php';

log_endpoint_entry('invites', request_input());
$admin = require_admin();
require_csrf_on_write();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $invites = InviteCode::listAll();
    log_info('invites.listed', ['count' => count($invites)]);
    json_ok(['invites' => $invites]);
}

require_method('POST');
$in = request_input();
$hours = isset($in['expires_in_hours']) ? (int)$in['expires_in_hours'] : null;
if ($hours !== null && $hours <= 0) $hours = null;

$inv = InviteCode::generate((int)$admin['id'], $hours);
audit('invite.generate', ['code' => $inv['code'], 'expires_at' => $inv['expires_at']]);
log_info('invite.generated', ['invite_id' => $inv['id'], 'expires_at' => $inv['expires_at']]);

json_ok(['invite' => $inv]);