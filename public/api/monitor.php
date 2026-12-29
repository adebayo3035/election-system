<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/bootstrap.php';

// Do NOT log endpoint.entry at INFO for polled endpoint — use DEBUG
log_debug('endpoint.entry', ['endpoint' => 'monitor', 'polled' => true]);

$admin = require_admin();

$election = Election::current();
if (!$election) {
    log_warning('monitor.failed', ['reason' => 'no_election']);
    json_err('not_found', 'No election configured.', 404);
}
$eid = (int)$election['id'];
$position = coordinator_position($eid);

$tokenStats = Token::stats($eid);
$votes = Vote::countForElection($eid);

$perCandidate = [];
$latestVoteAt = null;
if ($position) {
    $rows = Vote::countsByCandidate((int)$position['id']);
    foreach ($rows as $r) {
        $perCandidate[] = [
            'candidate_id' => (int)$r['candidate_id'],
            'full_name'    => $r['full_name'],
            'nickname'     => $r['nickname'],
            'photo_path'   => $r['photo_path'],
            'votes'        => (int)$r['votes'],
        ];
    }
    $latestVoteAt = db_scalar('SELECT MAX(cast_at) FROM votes WHERE election_id = ?', [$eid]);
}

$turnout = $tokenStats['total'] > 0
    ? round(($tokenStats['used'] / $tokenStats['total']) * 100, 2)
    : 0.0;

log_debug('monitor.poll', [
    'votes' => $votes,
    'tokens_used' => $tokenStats['used'],
    'turnout' => $turnout,
]);

json_ok([
    'election' => [
        'id'     => (int)$election['id'],
        'title'  => $election['title'],
        'status' => $election['status'],
    ],
    'stats' => [
        'tokens_total'     => $tokenStats['total'],
        'tokens_used'      => $tokenStats['used'],
        'tokens_unused'    => $tokenStats['unused'],
        'tokens_revoked'   => $tokenStats['revoked'],
        'votes_cast'       => $votes,
        'turnout_percent'  => $turnout,
        'recent_votes_60s' => Vote::recentCount($eid, 60),
        'latest_vote_at'   => $latestVoteAt,
    ],
    'candidates'    => $perCandidate,
    'poll_seconds'  => setting_int('monitor_poll_seconds', 4),
    'server_time'   => date('c'),
]);