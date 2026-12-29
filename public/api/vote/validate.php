<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../app/bootstrap.php';

log_endpoint_entry('vote.validate', request_input());
require_method('POST');
$in = request_input();
$code = normalize_token((string)($in['token'] ?? ''));

if ($code === '') {
    log_warning('vote.validate.failed', ['reason' => 'missing_token']);
    json_err('missing_token', 'Enter your voting token.');
}

$ip = client_ip();
$recent = (int) db_scalar(
    'SELECT COUNT(*) FROM failed_token_attempts
     WHERE ip_address = ? AND created_at >= DATE_SUB(NOW(), INTERVAL ? MINUTE)',
    [$ip, TOKEN_RATE_WINDOW_MINUTES], 0
);
if ($recent >= TOKEN_RATE_MAX_ATTEMPTS) {
    log_warning('vote.validate.rate_limited', ['ip' => $ip, 'recent' => $recent]);
    json_err('rate_limited', 'Too many invalid attempts. Please wait a few minutes.', 429);
}

$token = Token::findByCode($code);
if (!$token) {
    db_query('INSERT INTO failed_token_attempts (ip_address, attempted_code) VALUES (?, ?)', [$ip, $code]);
    log_notice('vote.validate.invalid_token', ['ip' => $ip]);
    json_err('invalid_token', 'This token is not valid.', 404);
}
if ($token['status'] === 'used') {
    log_notice('vote.validate.token_used', ['token_id' => $token['id'], 'ip' => $ip]);
    json_err('token_used', 'This token has already been used.', 409);
}
if ($token['status'] === 'revoked') {
    log_notice('vote.validate.token_revoked', ['token_id' => $token['id'], 'ip' => $ip]);
    json_err('token_revoked', 'This token has been revoked.', 409);
}
if ($token['expires_at'] !== null && strtotime($token['expires_at']) < time()) {
    log_notice('vote.validate.token_expired', ['token_id' => $token['id'], 'ip' => $ip]);
    json_err('token_expired', 'This token has expired.', 410);
}

$election = Election::find((int)$token['election_id']);
if (!$election || $election['status'] !== 'active') {
    log_warning('vote.validate.election_not_active', [
        'token_id' => $token['id'],
        'election_state' => $election['status'] ?? 'missing',
    ]);
    json_err('election_not_active', 'Voting is not currently open.', 409);
}

$positionId = (int)$token['position_id'];
$position = Position::find($positionId);
$candidates = Candidate::activeForPosition($positionId);

log_info('vote.validate.success', [
    'token_id' => $token['id'],
    'position_id' => $positionId,
    'candidates_count' => count($candidates),
]);

json_ok([
    'token' => ['code' => $token['code']],
    'election' => [
        'title'     => $election['title'],
        'team_name' => $election['team_name'],
        'year'      => (int)$election['year'],
    ],
    'position' => [
        'id'          => (int)$position['id'],
        'name'        => $position['name'],
        'description' => $position['description'],
    ],
    'candidates' => array_map(fn($c) => [
        'id'         => (int)$c['id'],
        'full_name'  => $c['full_name'],
        'nickname'   => $c['nickname'],
        'photo_url'  => rtrim(APP_BASE_PATH, '/') . '/' . ltrim($c['photo_path'], '/'),
        'manifesto'  => $c['manifesto'],
    ], $candidates),
]);