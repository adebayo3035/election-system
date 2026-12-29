<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/bootstrap.php';

log_endpoint_entry('election', request_input());
$admin = require_admin();
require_csrf_on_write();

$method = $_SERVER['REQUEST_METHOD'];

// ---- Helper: resolve which election we're acting on ----
function resolve_target_election(): array
{
    $id = null;
    if (!empty($_GET['election_id'])) {
        $id = (int)$_GET['election_id'];
    } else {
        $in = request_input();
        if (!empty($in['election_id'])) {
            $id = (int)$in['election_id'];
        }
    }
    if ($id !== null) {
        $e = Election::find($id);
        if (!$e) {
            log_warning('election.failed', ['reason' => 'not_found', 'election_id' => $id]);
            json_err('not_found', 'Election not found.', 404);
        }
        return $e;
    }
    $e = Election::current();
    if (!$e) {
        log_warning('election.failed', ['reason' => 'no_election']);
        json_err('not_found', 'No election configured.', 404);
    }
    return $e;
}

if ($method === 'GET') {
    $election = resolve_target_election();
    $position = coordinator_position((int)$election['id']);
    $positions = Position::allForElection((int)$election['id']);
    $candidates = $position ? Candidate::allForPosition((int)$position['id']) : [];
    $tokenStats = Token::stats((int)$election['id']);
    $voteCount  = Vote::countForElection((int)$election['id']);
    $hasResults = Result::exists((int)$election['id']);

    log_info('election.get.success', [
        'election_id' => $election['id'],
        'status'      => $election['status'],
        'positions'   => count($positions),
        'candidates'  => count($candidates),
        'votes'       => $voteCount,
    ]);

    json_ok([
        'election'   => $election,
        'positions'  => $positions,
        'candidates' => $candidates,
        'stats'      => ['tokens' => $tokenStats, 'votes' => $voteCount],
        'has_results'=> $hasResults,
    ]);
}

require_method('POST');
$in = request_input();
$action = (string)($in['action'] ?? '');
$election = resolve_target_election();
$eid = (int)$election['id'];

switch ($action) {
    case 'update':
        if ($election['status'] === 'ended') {
            log_warning('election.update.failed', ['reason' => 'ended']);
            json_err('invalid_state', 'Ended elections cannot be modified.');
        }
        $fields = [];
        if (isset($in['title'])) $fields['title'] = trim((string)$in['title']);
        if (isset($in['year'])) $fields['year'] = (int)$in['year'];
        if (isset($in['team_name'])) $fields['team_name'] = trim((string)$in['team_name']);
        if (isset($in['results_public'])) $fields['results_public'] = $in['results_public'] ? 1 : 0;
        if (isset($in['description'])) $fields['description'] = trim((string)$in['description']);
        if (isset($in['notes'])) $fields['notes'] = trim((string)$in['notes']);
        if (!$fields) {
            log_warning('election.update.failed', ['reason' => 'nothing_to_update']);
            json_err('nothing_to_update', 'No fields provided.');
        }
        Election::update($eid, $fields);
        audit('election.update', ['election_id' => $eid] + $fields);
        log_info('election.update.success', ['election_id' => $eid, 'fields' => array_keys($fields)]);
        json_ok(['election' => Election::find($eid)]);

    case 'start':
        if ($election['status'] !== 'draft') {
            log_warning('election.start.failed', ['reason' => 'invalid_state', 'state' => $election['status']]);
            json_err('invalid_state', 'Election is not in draft state.');
        }
        // Extra guard: another election active?
        $activeCount = (int) db_scalar('SELECT COUNT(*) FROM elections WHERE status = "active" AND id <> ?', [$eid]);
        if ($activeCount > 0) {
            log_warning('election.start.failed', ['reason' => 'another_active', 'count' => $activeCount]);
            json_err('another_active', 'Another election is currently active. End it before starting this one.', 409);
        }
        $position = coordinator_position($eid);
        if (!$position) {
            log_warning('election.start.failed', ['reason' => 'no_position']);
            json_err('no_position', 'Create a position first.');
        }
        $candidates = Candidate::activeForPosition((int)$position['id']);
        if (count($candidates) < 2) {
            log_warning('election.start.failed', ['reason' => 'too_few_candidates', 'count' => count($candidates)]);
            json_err('too_few_candidates', 'At least 2 candidates are required.');
        }
        $tokens = Token::stats($eid);
        if ($tokens['total'] === 0) {
            log_warning('election.start.failed', ['reason' => 'no_tokens']);
            json_err('no_tokens', 'Generate at least one token first.');
        }

        Election::start($eid);
        audit('election.start', ['election_id' => $eid]);
        log_info('election.start.success', [
            'election_id' => $eid,
            'candidates'  => count($candidates),
            'tokens'      => $tokens['total'],
        ]);
        json_ok(['election' => Election::find($eid)]);

    case 'end':
        if ($election['status'] !== 'active') {
            log_warning('election.end.failed', ['reason' => 'invalid_state', 'state' => $election['status']]);
            json_err('invalid_state', 'Election is not active.');
        }
        if (!Election::end($eid)) {
            log_warning('election.end.failed', ['reason' => 'update_failed']);
            json_err('invalid_state', 'Could not end election.');
        }
        log_info('election.end.transition', ['election_id' => $eid]);
        $summary = Result::computeAndStore($eid);
        audit('election.end', ['election_id' => $eid, 'summary' => $summary]);
        log_info('election.end.success', [
            'election_id' => $eid,
            'positions_computed' => count($summary),
            'ties_detected' => count(array_filter($summary, fn($s) => $s['is_tie'])),
        ]);
        json_ok(['election' => Election::find($eid), 'summary' => $summary]);

    case 'reset':
        if ($election['status'] !== 'ended') {
            log_warning('election.reset.failed', ['reason' => 'invalid_state', 'state' => $election['status']]);
            json_err('invalid_state', 'Only ended elections can be reset.');
        }
        if (($in['confirm'] ?? '') !== 'RESET') {
            log_warning('election.reset.failed', ['reason' => 'confirm_required']);
            json_err('confirm_required', 'Type RESET to confirm wiping votes and results.', 422);
        }
        Election::reset($eid);
        audit('election.reset', ['election_id' => $eid]);
        log_warning('election.reset.success', ['election_id' => $eid]);
        json_ok(['election' => Election::find($eid)]);

    default:
        log_warning('election.post.failed', ['reason' => 'unknown_action', 'action' => $action]);
        json_err('unknown_action', 'Unknown action.');
}