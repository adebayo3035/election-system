<?php
declare(strict_types=1);
require_once __DIR__ . '/../../../app/bootstrap.php';

log_endpoint_entry('vote.cast', request_input());
require_method('POST');
$in = request_input();

$code = normalize_token((string)($in['token'] ?? ''));
$candidateId = (int)($in['candidate_id'] ?? 0);

if ($code === '') {
    log_warning('vote.cast.failed', ['reason' => 'missing_token']);
    json_err('missing_token', 'Token is required.');
}
if ($candidateId <= 0) {
    log_warning('vote.cast.failed', ['reason' => 'missing_candidate']);
    json_err('missing_candidate', 'Select a candidate.');
}

$ip = client_ip();
$result = Vote::cast($code, $candidateId, $ip);

if (!$result['ok']) {
    $reasons = [
        'invalid_token'       => ['invalid_token', 'This token is not valid.', 404],
        'token_used'          => ['token_used', 'This token has already been used.', 409],
        'token_revoked'       => ['token_revoked', 'This token has been revoked.', 409],
        'token_expired'       => ['token_expired', 'This token has expired.', 410],
        'election_not_active' => ['election_not_active', 'Voting is not currently open.', 409],
        'invalid_candidate'   => ['invalid_candidate', 'Selected candidate is not valid.', 422],
    ];
    $map = $reasons[$result['reason']] ?? ['vote_failed', 'Could not record your vote.', 500];

    if ($result['reason'] === 'invalid_token') {
        db_query('INSERT INTO failed_token_attempts (ip_address, attempted_code) VALUES (?, ?)', [$ip, $code]);
    }

    log_warning('vote.cast.endpoint_failed', ['reason' => $result['reason'], 'ip' => $ip]);
    json_err($map[0], $map[1], $map[2]);
}

audit('vote.cast', ['vote_id' => $result['vote_id']], null);
log_info('vote.cast.endpoint_success', ['vote_id' => $result['vote_id']]);

json_ok(['vote_id' => $result['vote_id']]);