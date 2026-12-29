<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../app/bootstrap.php';

log_endpoint_entry('auth.logout');
require_method('POST');

$admin = current_admin();
$adminId = $admin['id'] ?? null;

admin_logout_session();
if ($adminId) audit('admin.logout', [], (int)$adminId);
log_info('logout.success', ['admin_id' => $adminId]);

json_ok();