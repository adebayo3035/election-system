<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/bootstrap.php';

log_endpoint_entry('results');

// ---- Resolve election: ?election_id= or current ----
$requestedId = isset($_GET['election_id']) ? (int)$_GET['election_id'] : null;
if ($requestedId !== null) {
    $election = Election::find($requestedId);
    if (!$election) {
        log_warning('results.failed', ['reason' => 'not_found', 'election_id' => $requestedId]);
        json_err('not_found', 'Election not found.', 404);
    }
} else {
    $election = Election::current();
    if (!$election) {
        log_warning('results.failed', ['reason' => 'no_election']);
        json_err('not_found', 'No election configured.', 404);
    }
}
$eid = (int)$election['id'];

$isAdmin = current_admin() !== null;
$publicVisible = (int)$election['results_public'] === 1
    && strtolower((string)setting('results_visibility', 'public')) === 'public';

if (!$isAdmin && !$publicVisible) {
    log_warning('results.denied', ['reason' => 'not_public', 'is_admin' => $isAdmin, 'election_id' => $eid]);
    json_err('forbidden', 'Results are not public yet.', 403);
}
if ($election['status'] !== 'ended') {
    log_warning('results.failed', ['reason' => 'not_ended', 'state' => $election['status'], 'election_id' => $eid]);
    json_err('not_ready', 'Election has not ended.', 409);
}

$rows = Result::forElection($eid);
$tokenStats = Token::stats($eid);

$grouped = [];
foreach ($rows as $r) {
    $pid = (int)$r['position_id'];
    if (!isset($grouped[$pid])) {
        $grouped[$pid] = ['position_id' => $pid, 'position_name' => null, 'candidates' => []];
    }
    $grouped[$pid]['candidates'][] = [
        'candidate_id'   => (int)$r['candidate_id'],
        'candidate_name' => $r['candidate_name'],
        'nickname'       => $r['candidate_nickname'],
        'photo_path'     => $r['photo_path'],
        'votes'          => (int)$r['votes'],
        'percentage'     => (float)$r['percentage'],
        'rank_no'        => (int)$r['rank_no'],
        'is_winner'      => (int)$r['is_winner'] === 1,
    ];
}
foreach (Position::allForElection($eid) as $p) {
    if (isset($grouped[(int)$p['id']])) {
        $grouped[(int)$p['id']]['position_name'] = $p['name'];
    }
}

$tieInfo = [];
foreach ($grouped as $pid => $grp) {
    $top = null; $tied = [];
    foreach ($grp['candidates'] as $c) {
        if ($top === null || $c['votes'] > $top) { $top = $c['votes']; $tied = [$c]; }
        elseif ($c['votes'] === $top) { $tied[] = $c; }
    }
    if ($top !== null && count($tied) > 1) {
        $tieInfo[$pid] = array_map(fn($c) => $c['candidate_name'], $tied);
    }
}

log_info('results.served', [
    'election_id'    => $eid,
    'is_admin'       => $isAdmin,
    'positions'      => count($grouped),
    'ties_detected'  => count($tieInfo),
]);

json_ok([
    'election' => [
        'id'          => (int)$election['id'],
        'title'       => $election['title'],
        'description' => $election['description'] ?? null,
        'notes'       => $election['notes'] ?? null,
        'year'        => (int)$election['year'],
        'team_name'   => $election['team_name'],
        'type'        => $election['type'] ?? 'general',
        'status'      => $election['status'],
        'started_at'  => $election['started_at'],
        'ended_at'    => $election['ended_at'],
    ],
    'stats' => [
        'tokens_total'    => $tokenStats['total'],
        'tokens_used'     => $tokenStats['used'],
        'tokens_unused'   => $tokenStats['unused'],
        'tokens_revoked'  => $tokenStats['revoked'],
        'votes_cast'      => Vote::countForElection($eid),
        'turnout_percent' => $tokenStats['total'] > 0
            ? round(($tokenStats['used'] / $tokenStats['total']) * 100, 2) : 0.0,
    ],
    'positions' => array_values($grouped),
    'ties'      => (object)$tieInfo,
    'is_admin'  => $isAdmin,
]);