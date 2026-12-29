<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/bootstrap.php';

log_endpoint_entry('candidates.photo', ['post' => $_POST]);
$admin = require_admin();
require_csrf_on_write();
require_method('POST');

// Resolve target election
$requestedId = isset($_POST['election_id']) ? (int)$_POST['election_id'] : null;
$election = $requestedId !== null ? Election::find($requestedId) : Election::current();

if (!$election) {
    log_warning('candidates.photo.failed', ['reason' => 'no_election']);
    json_err('not_found', 'Election not found.', 404);
}
if ($election['status'] !== 'draft') {
    log_warning('candidates.photo.failed', ['reason' => 'invalid_state', 'state' => $election['status']]);
    json_err('invalid_state', 'Photos can only be changed in draft state.');
}

$position = coordinator_position((int)$election['id']);
if (!$position) {
    log_warning('candidates.photo.failed', ['reason' => 'no_position']);
    json_err('no_position', 'Coordinator position missing.', 404);
}
$pid = (int)$position['id'];

$id = (int)($_POST['id'] ?? 0);
$cand = Candidate::find($id);
if (!$cand || (int)$cand['position_id'] !== $pid) {
    log_warning('candidates.photo.failed', ['reason' => 'not_found', 'candidate_id' => $id]);
    json_err('not_found', 'Candidate not found.', 404);
}
if (empty($_FILES['photo']) || ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    log_warning('candidates.photo.failed', ['reason' => 'photo_required', 'candidate_id' => $id]);
    json_err('photo_required', 'Photo file is required.');
}

try {
    $newPath = store_candidate_photo($_FILES['photo']);
} catch (Throwable $e) {
    log_warning('candidates.photo.failed', ['reason' => 'upload_failed', 'message' => $e->getMessage()]);
    json_err('upload_failed', $e->getMessage(), 422);
}

$old = $cand['photo_path'];
Candidate::update($id, ['photo_path' => $newPath]);
delete_candidate_photo($old);
audit('candidate.photo', ['candidate_id' => $id, 'election_id' => (int)$election['id']]);
log_info('candidates.photo.success', ['candidate_id' => $id, 'new_path' => $newPath]);
json_ok(['candidate' => Candidate::find($id)]);