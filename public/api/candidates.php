<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/bootstrap.php';

log_endpoint_entry('candidates', $_POST ?: request_input());
$admin = require_admin();
require_csrf_on_write();

$method = $_SERVER['REQUEST_METHOD'];

// ---- Resolve target election: ?election_id= or current ----
$requestedId = isset($_GET['election_id']) ? (int)$_GET['election_id'] : null;
if ($requestedId === null) {
    $in = request_input();
    if (!empty($in['election_id'])) $requestedId = (int)$in['election_id'];
}

if ($requestedId !== null) {
    $election = Election::find($requestedId);
    if (!$election) {
        log_warning('candidates.failed', ['reason' => 'no_election', 'election_id' => $requestedId]);
        json_err('not_found', 'Election not found.', 404);
    }
} else {
    $election = Election::current();
    if (!$election) {
        log_warning('candidates.failed', ['reason' => 'no_election']);
        json_err('not_found', 'No election configured.', 404);
    }
}

$position = coordinator_position((int)$election['id']);
if (!$position) {
    log_warning('candidates.failed', ['reason' => 'no_position', 'election_id' => $election['id']]);
    json_err('no_position', 'Coordinator position missing.', 404);
}
$pid = (int)$position['id'];
$eid = (int)$election['id'];

if ($method === 'GET') {
    $candidates = Candidate::allForPosition($pid);
    log_info('candidates.list.success', [
        'election_id' => $eid,
        'position_id' => $pid,
        'count'       => count($candidates),
    ]);
    json_ok([
        'election' => [
            'id'     => $eid,
            'title'  => $election['title'],
            'year'   => (int)$election['year'],
            'type'   => $election['type'] ?? 'general',
            'status' => $election['status'],
        ],
        'candidates' => $candidates,
    ]);
}

if ($method === 'POST') {
    if ($election['status'] !== 'draft') {
        log_warning('candidates.create.failed', ['reason' => 'invalid_state', 'state' => $election['status'], 'election_id' => $eid]);
        json_err('invalid_state', 'Candidates can only be changed in draft state.');
    }
    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $nickname = trim((string)($_POST['nickname'] ?? ''));
    $manifesto = trim((string)($_POST['manifesto'] ?? '')) ?: null;

    if ($fullName === '' || strlen($fullName) < 2) {
        log_warning('candidates.create.failed', ['reason' => 'invalid_name']);
        json_err('invalid_name', 'Enter candidate full name.');
    }
    if ($nickname === '') {
        log_warning('candidates.create.failed', ['reason' => 'invalid_nickname']);
        json_err('invalid_nickname', 'Enter candidate nickname.');
    }
    if (empty($_FILES['photo']) || ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        log_warning('candidates.create.failed', ['reason' => 'photo_required']);
        json_err('photo_required', 'Candidate photo is required.');
    }

    log_info('candidates.create.upload_received', [
        'election_id' => $eid,
        'name'        => $_FILES['photo']['name'] ?? null,
        'size_kb'     => round(($_FILES['photo']['size'] ?? 0) / 1024, 1),
        'mime'        => $_FILES['photo']['type'] ?? null,
    ]);

    try {
        $photoPath = store_candidate_photo($_FILES['photo']);
    } catch (Throwable $e) {
        log_warning('candidates.create.failed', ['reason' => 'upload_failed', 'message' => $e->getMessage()]);
        json_err('upload_failed', $e->getMessage(), 422);
    }

    $id = Candidate::create($pid, $fullName, $nickname, $photoPath, $manifesto);
    audit('candidate.create', ['candidate_id' => $id, 'election_id' => $eid, 'name' => $fullName]);
    log_info('candidates.create.success', ['candidate_id' => $id, 'position_id' => $pid, 'election_id' => $eid]);
    json_ok(['candidate' => Candidate::find($id), 'election_id' => $eid]);
}

if ($method === 'PUT' || $method === 'PATCH') {
    if ($election['status'] !== 'draft') {
        log_warning('candidates.update.failed', ['reason' => 'invalid_state', 'state' => $election['status'], 'election_id' => $eid]);
        json_err('invalid_state', 'Candidates can only be changed in draft state.');
    }
    $in = request_input();
    $id = (int)($in['id'] ?? 0);
    $cand = Candidate::find($id);
    if (!$cand || (int)$cand['position_id'] !== $pid) {
        log_warning('candidates.update.failed', ['reason' => 'not_found', 'candidate_id' => $id, 'election_id' => $eid]);
        json_err('not_found', 'Candidate not found.', 404);
    }

    $fields = [];
    if (isset($in['full_name'])) $fields['full_name'] = trim((string)$in['full_name']);
    if (isset($in['nickname']))  $fields['nickname'] = trim((string)$in['nickname']);
    if (array_key_exists('manifesto', $in)) {
        $m = trim((string)$in['manifesto']);
        $fields['manifesto'] = $m === '' ? null : $m;
    }
    if (isset($in['display_order'])) $fields['display_order'] = (int)$in['display_order'];
    if (isset($in['is_active'])) $fields['is_active'] = $in['is_active'] ? 1 : 0;

    if ($fields) Candidate::update($id, $fields);
    audit('candidate.update', ['candidate_id' => $id, 'election_id' => $eid, 'fields' => array_keys($fields)]);
    log_info('candidates.update.success', ['candidate_id' => $id, 'election_id' => $eid, 'fields' => array_keys($fields)]);
    json_ok(['candidate' => Candidate::find($id)]);
}

if ($method === 'DELETE') {
    if ($election['status'] !== 'draft') {
        log_warning('candidates.delete.failed', ['reason' => 'invalid_state', 'state' => $election['status'], 'election_id' => $eid]);
        json_err('invalid_state', 'Candidates can only be deleted in draft state.');
    }
    $in = request_input();
    $id = (int)($in['id'] ?? 0);
    $cand = Candidate::find($id);
    if (!$cand || (int)$cand['position_id'] !== $pid) {
        log_warning('candidates.delete.failed', ['reason' => 'not_found', 'candidate_id' => $id, 'election_id' => $eid]);
        json_err('not_found', 'Candidate not found.', 404);
    }
    if (Candidate::voteCount($id) > 0) {
        log_warning('candidates.delete.failed', ['reason' => 'has_votes', 'candidate_id' => $id]);
        json_err('has_votes', 'Cannot delete a candidate who already has votes.', 409);
    }

    delete_candidate_photo($cand['photo_path']);
    Candidate::delete($id);
    audit('candidate.delete', ['candidate_id' => $id, 'election_id' => $eid, 'name' => $cand['full_name']]);
    log_info('candidates.delete.success', ['candidate_id' => $id, 'election_id' => $eid]);
    json_ok();
}

log_warning('candidates.failed', ['reason' => 'method_not_allowed', 'method' => $method]);
json_err('method_not_allowed', 'Method not allowed.', 405);