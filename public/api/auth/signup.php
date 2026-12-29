<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../app/bootstrap.php';

log_endpoint_entry('auth.signup', request_input());
require_method('POST');
$in = request_input();

$name     = trim((string)($in['name'] ?? ''));
$email    = strtolower(trim((string)($in['email'] ?? '')));
$password = (string)($in['password'] ?? '');
$invite   = trim((string)($in['invite_code'] ?? ''));

if ($name === '' || strlen($name) < 2) {
    log_warning('signup.validation_failed', ['reason' => 'invalid_name']);
    json_err('invalid_name', 'Please enter your full name.');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    log_warning('signup.validation_failed', ['reason' => 'invalid_email']);
    json_err('invalid_email', 'Enter a valid email address.');
}
if (strlen($password) < 8) {
    log_warning('signup.validation_failed', ['reason' => 'weak_password']);
    json_err('weak_password', 'Password must be at least 8 characters.');
}
if (Admin::findByEmail($email)) {
    log_warning('signup.validation_failed', ['reason' => 'email_taken', 'email' => $email]);
    json_err('email_taken', 'An account with that email already exists.');
}

$firstAdmin = !admin_exists();
log_info('signup.mode', ['first_admin' => $firstAdmin, 'invite_provided' => $invite !== '']);

$pdo = db();
$pdo->beginTransaction();

try {
    if (!$firstAdmin) {
        if ($invite === '') {
            $pdo->rollBack();
            log_warning('signup.failed', ['reason' => 'invite_required']);
            json_err('invite_required', 'An invite code is required to create an account.', 403);
        }
        $inv = InviteCode::findValid($invite);
        if (!$inv) {
            $pdo->rollBack();
            log_warning('signup.failed', ['reason' => 'invite_invalid']);
            json_err('invite_invalid', 'Invite code is invalid, used, or expired.', 403);
        }
        log_debug('signup.invite_valid', ['invite_id' => $inv['id'], 'expires_at' => $inv['expires_at']]);
    }

    $adminId = Admin::create($name, $email, $password);
    log_info('signup.admin_created', ['admin_id' => $adminId, 'email' => $email]);

    if (!$firstAdmin) {
        $consumed = InviteCode::consume((int)$inv['id'], $adminId);
        if (!$consumed) {
            $pdo->rollBack();
            log_warning('signup.failed', ['reason' => 'invite_consume_race', 'invite_id' => $inv['id']]);
            json_err('invite_invalid', 'Invite code could not be consumed.', 403);
        }
        log_info('signup.invite_consumed', ['invite_id' => $inv['id'], 'admin_id' => $adminId]);
    }

    $pdo->commit();
    audit($firstAdmin ? 'admin.bootstrap' : 'admin.signup', ['admin_id' => $adminId], $adminId);
    log_info('signup.success', ['admin_id' => $adminId, 'bootstrap' => $firstAdmin]);

    json_ok(['admin_id' => $adminId, 'bootstrap' => $firstAdmin]);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    log_error('signup.exception', ['message' => $e->getMessage(), 'class' => get_class($e)]);
    json_err('server_error', APP_DEBUG ? $e->getMessage() : 'Signup failed.', 500);
}