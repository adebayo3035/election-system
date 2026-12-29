<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/bootstrap.php';

log_endpoint_entry('tokens', request_input());
$admin = require_admin();
require_csrf_on_write();

$election = Election::current();
if (!$election) {
    log_warning('tokens.failed', ['reason' => 'no_election']);
    json_err('not_found', 'No election configured.', 404);
}
$eid = (int)$election['id'];
$position = coordinator_position($eid);
if (!$position) {
    log_warning('tokens.failed', ['reason' => 'no_position']);
    json_err('no_position', 'Coordinator position missing.', 404);
}
$pid = (int)$position['id'];

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $status = isset($_GET['status']) ? (string)$_GET['status'] : null;
    $tokens = Token::allForElection($eid, $status);
    $stats = Token::stats($eid);
    log_info('tokens.list.success', [
        'count' => count($tokens),
        'filter_status' => $status,
        'stats' => $stats,
    ]);
    json_ok(['tokens' => $tokens, 'stats' => $stats]);
}

require_method('POST');
$in = request_input();
$action = (string)($in['action'] ?? '');

switch ($action) {
    case 'generate':
        if ($election['status'] === 'ended') {
            log_warning('tokens.generate.failed', ['reason' => 'election_ended']);
            json_err('invalid_state', 'Election has ended.');
        }
        $count = max(1, min(500, (int)($in['count'] ?? 1)));
        $created = Token::generateBulk($eid, $pid, $count, (int)$admin['id']);
        audit('token.generate', ['count' => $count, 'first_code' => $created[0]['code'] ?? null]);
        log_info('tokens.generate.success', ['count' => count($created), 'stats' => Token::stats($eid)]);
        json_ok(['created' => $created, 'stats' => Token::stats($eid)]);

    case 'revoke':
        $id = (int)($in['id'] ?? 0);
        $token = Token::find($id);
        if (!$token || (int)$token['election_id'] !== $eid) {
            log_warning('tokens.revoke.failed', ['reason' => 'not_found', 'token_id' => $id]);
            json_err('not_found', 'Token not found.', 404);
        }
        if ($token['status'] === 'used') {
            log_warning('tokens.revoke.failed', ['reason' => 'already_used', 'token_id' => $id]);
            json_err('invalid_state', 'Cannot revoke a used token.', 409);
        }
        Token::revoke($id);
        audit('token.revoke', ['token_id' => $id, 'code' => $token['code']]);
        log_info('tokens.revoke.success', ['token_id' => $id]);
        json_ok(['stats' => Token::stats($eid)]);

    case 'regenerate':
        $id = (int)($in['id'] ?? 0);
        try {
            $new = Token::regenerate($id, (int)$admin['id']);
        } catch (Throwable $e) {
            log_warning('tokens.regenerate.failed', ['reason' => 'invalid_state', 'message' => $e->getMessage(), 'token_id' => $id]);
            json_err('invalid_state', $e->getMessage(), 422);
        }
        audit('token.regenerate', ['old_id' => $id, 'new_id' => $new['id']]);
        log_info('tokens.regenerate.success', ['old_id' => $id, 'new_id' => $new['id']]);
        json_ok(['token' => $new, 'stats' => Token::stats($eid)]);

    case 'label':
        $id = (int)($in['id'] ?? 0);
        $label = $in['label'] ?? null;
        $token = Token::find($id);
        if (!$token || (int)$token['election_id'] !== $eid) {
            log_warning('tokens.label.failed', ['reason' => 'not_found', 'token_id' => $id]);
            json_err('not_found', 'Token not found.', 404);
        }
        Token::updateLabel($id, $label === null ? null : (string)$label);
        audit('token.label', ['token_id' => $id]);
        log_info('tokens.label.success', ['token_id' => $id, 'has_label' => $label !== null && trim((string)$label) !== '']);
        json_ok(['token' => Token::find($id)]);

    default:
        log_warning('tokens.failed', ['reason' => 'unknown_action', 'action' => $action]);
        json_err('unknown_action', 'Unknown action.');
}