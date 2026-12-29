<?php
declare(strict_types=1);
require_once __DIR__ . '/../../app/bootstrap.php';

log_endpoint_entry('elections', request_input());
$admin = require_admin();
require_csrf_on_write();

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $elections = Election::listAll();

    // Add a small summary per election
    foreach ($elections as &$e) {
        $stats = Token::stats((int)$e['id']);
        $e['votes_cast'] = Vote::countForElection((int)$e['id']);
        $e['tokens_total'] = $stats['total'];
        $e['tokens_used'] = $stats['used'];
        $e['is_current'] = true; // handled on the frontend; last row = current
    }
    unset($e);

    log_info('elections.list.success', ['count' => count($elections)]);
    json_ok(['elections' => $elections]);
}

require_method('POST');
$in = request_input();
$action = (string)($in['action'] ?? '');

switch ($action) {
    case 'create':
        // Guard: one active AND one draft at a time
        $blocker = Election::assertCanCreate();
        if ($blocker !== null) {
            log_warning('elections.create.failed', ['reason' => 'blocked', 'message' => $blocker]);
            json_err('cannot_create', $blocker, 409);
        }

        $title = trim((string)($in['title'] ?? ''));
        $year  = (int)($in['year'] ?? 0);
        $type  = (string)($in['type'] ?? 'general');
        $description = trim((string)($in['description'] ?? ''));
        $notes = trim((string)($in['notes'] ?? ''));

        if ($title === '' || strlen($title) < 3) {
            log_warning('elections.create.failed', ['reason' => 'invalid_title']);
            json_err('invalid_title', 'Please enter an election title (min 3 characters).');
        }
        if ($year < 2020 || $year > 2100) {
            log_warning('elections.create.failed', ['reason' => 'invalid_year', 'year' => $year]);
            json_err('invalid_year', 'Please enter a valid year (2020–2100).');
        }
        if (!in_array($type, ['general', 'by_election'], true)) {
            log_warning('elections.create.failed', ['reason' => 'invalid_type', 'type' => $type]);
            json_err('invalid_type', 'Election type must be general or by_election.');
        }

        try {
            $new = Election::createWithPosition([
                'title'       => $title,
                'year'        => $year,
                'type'        => $type,
                'description' => $description,
                'notes'       => $notes,
            ]);
        } catch (Throwable $e) {
            log_error('elections.create.exception', ['message' => $e->getMessage()]);
            json_err('server_error', APP_DEBUG ? $e->getMessage() : 'Could not create election.', 500);
        }

        audit('election.create', [
            'election_id' => $new['id'],
            'title'       => $new['title'],
            'year'        => (int)$new['year'],
            'type'        => $new['type'],
        ]);
        log_info('elections.create.success', [
            'election_id' => $new['id'],
            'type'        => $new['type'],
            'year'        => (int)$new['year'],
        ]);

        json_ok(['election' => $new]);

    case 'delete_draft':
        $id = (int)($in['id'] ?? 0);
        if ($id <= 0) {
            log_warning('elections.delete_draft.failed', ['reason' => 'missing_id']);
            json_err('missing_id', 'Election id is required.');
        }
        $ok = Election::deleteDraft($id);
        if (!$ok) {
            log_warning('elections.delete_draft.failed', ['reason' => 'not_draft_or_missing', 'id' => $id]);
            json_err('invalid_state', 'Only draft elections can be deleted.', 409);
        }
        audit('election.delete_draft', ['election_id' => $id]);
        log_info('elections.delete_draft.success', ['election_id' => $id]);
        json_ok();

    default:
        log_warning('elections.post.failed', ['reason' => 'unknown_action', 'action' => $action]);
        json_err('unknown_action', 'Unknown action.');
}