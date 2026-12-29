<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../app/bootstrap.php';

app_log_prune(14);

log_endpoint_entry('auth.login', request_input());
require_method('POST');
$in = request_input();

$email    = strtolower(trim((string)($in['email'] ?? '')));
$password = (string)($in['password'] ?? '');

if ($email === '' || $password === '') {
    log_warning('login.validation_failed', ['reason' => 'missing_fields']);
    json_err('invalid_credentials', 'Enter email and password.');
}

$admin = Admin::findByEmail($email);
if (!$admin) {
    log_warning('login.failed', ['reason' => 'email_not_found', 'email' => $email]);
    json_err('invalid_credentials', 'Incorrect email or password.', 401);
}
if (!(int)$admin['is_active']) {
    log_warning('login.failed', ['reason' => 'admin_inactive', 'admin_id' => $admin['id']]);
    json_err('invalid_credentials', 'Incorrect email or password.', 401);
}
if (!Admin::verifyPassword($admin, $password)) {
    log_warning('login.failed', ['reason' => 'wrong_password', 'admin_id' => $admin['id'], 'email' => $email]);
    json_err('invalid_credentials', 'Incorrect email or password.', 401);
}

admin_login_session((int)$admin['id']);
Admin::touchLogin((int)$admin['id']);
$csrf = csrf_rotate();
audit('admin.login', ['email' => $email], (int)$admin['id']);

log_info('login.success', ['admin_id' => $admin['id'], 'email' => $email]);

json_ok([
    'admin'      => [
        'id'    => (int)$admin['id'],
        'name'  => $admin['name'],
        'email' => $admin['email'],
        'role'  => $admin['role'],
    ],
    'csrf_token' => $csrf,
]);