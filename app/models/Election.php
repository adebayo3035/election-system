<?php
declare(strict_types=1);

require_once __DIR__ . '/../logger.php';

class Election
{
    public static function current(): ?array
    {
        return db_one('SELECT * FROM elections ORDER BY id DESC LIMIT 1');
    }

    public static function find(int $id): ?array
    {
        return db_one('SELECT * FROM elections WHERE id = ?', [$id]);
    }

    /** All elections, newest first — for the archive page. */
    public static function listAll(): array
    {
        return db_all(
            'SELECT id, title, description, notes, year, team_name, status, type,
                    started_at, ended_at, created_at
             FROM elections
             ORDER BY id DESC'
        );
    }

    /**
     * Check whether a new election can be created.
     * Returns null if OK, or a reason string if blocked.
     * Rule: at most one active AND at most one draft election at any time.
     */
    public static function assertCanCreate(): ?string
    {
        $activeCount = (int) db_scalar(
            'SELECT COUNT(*) FROM elections WHERE status = "active"'
        );
        if ($activeCount > 0) {
            log_info('election.create_blocked', ['reason' => 'has_active', 'count' => $activeCount]);
            return 'There is currently an active election. End it before creating a new one.';
        }
        $draftCount = (int) db_scalar(
            'SELECT COUNT(*) FROM elections WHERE status = "draft"'
        );
        if ($draftCount > 0) {
            log_info('election.create_blocked', ['reason' => 'has_draft', 'count' => $draftCount]);
            return 'A draft election already exists. Finish setting it up or delete it first.';
        }
        return null;
    }

    /**
     * Create a new election + its default Coordinator position atomically.
     * Returns the new election row.
     */
    public static function createWithPosition(array $data): array
    {
        $title       = trim((string)$data['title']);
        $year        = (int)$data['year'];
        $teamName    = trim((string)($data['team_name'] ?? setting('team_name', 'Kingrem')));
        $type        = in_array($data['type'] ?? '', ['general', 'by_election'], true)
                       ? $data['type'] : 'general';
        $description = isset($data['description']) && trim((string)$data['description']) !== ''
                       ? trim((string)$data['description']) : null;
        $notes       = isset($data['notes']) && trim((string)$data['notes']) !== ''
                       ? trim((string)$data['notes']) : null;

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $eid = db_insert(
                'INSERT INTO elections (title, description, notes, year, team_name, status, type)
                 VALUES (?, ?, ?, ?, ?, "draft", ?)',
                [$title, $description, $notes, $year, $teamName, $type]
            );

            db_insert(
                'INSERT INTO positions (election_id, name, description, max_winners, display_order)
                 VALUES (?, ?, ?, ?, ?)',
                [
                    $eid,
                    'Coordinator',
                    'Coordinates the affairs of the team for the year.',
                    1,
                    1,
                ]
            );

            $pdo->commit();
            log_info('election.created', [
                'election_id' => $eid,
                'year'        => $year,
                'type'        => $type,
                'title'       => $title,
            ]);
            return self::find($eid);
        } catch (Throwable $e) {
            $pdo->rollBack();
            log_error('election.create_failed', ['message' => $e->getMessage()]);
            throw $e;
        }
    }

    public static function create(string $title, int $year, string $teamName): int
    {
        // Legacy helper (used by seed / older flows). Prefer createWithPosition().
        return db_insert(
            'INSERT INTO elections (title, year, team_name, status) VALUES (?, ?, ?, "draft")',
            [$title, $year, $teamName]
        );
    }

    public static function update(int $id, array $fields): void
    {
        $allowed = ['title', 'year', 'team_name', 'results_public', 'type', 'description', 'notes'];
        $sets = [];
        $params = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $fields)) {
                $sets[] = "$f = ?";
                $params[] = $fields[$f];
            }
        }
        if (!$sets) return;
        $params[] = $id;
        db_query('UPDATE elections SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
    }

    /** DRAFT → ACTIVE */
    public static function start(int $id): bool
    {
        $stmt = db_query(
            'UPDATE elections SET status = "active", started_at = NOW()
             WHERE id = ? AND status = "draft"',
            [$id]
        );
        return $stmt->rowCount() === 1;
    }

    /** ACTIVE → ENDED */
    public static function end(int $id): bool
    {
        $stmt = db_query(
            'UPDATE elections SET status = "ended", ended_at = NOW()
             WHERE id = ? AND status = "active"',
            [$id]
        );
        return $stmt->rowCount() === 1;
    }

    /** Reset ENDED → DRAFT (dangerous; wipes votes/results). */
    public static function reset(int $id): void
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_query('DELETE FROM votes WHERE election_id = ?', [$id]);
            db_query('DELETE FROM results WHERE election_id = ?', [$id]);
            db_query(
                'UPDATE tokens SET status = "unused", used_at = NULL WHERE election_id = ? AND status = "used"',
                [$id]
            );
            db_query(
                'UPDATE elections SET status = "draft", started_at = NULL, ended_at = NULL WHERE id = ?',
                [$id]
            );
            $pdo->commit();
            log_warning('election.reset_done', ['election_id' => $id]);
        } catch (Throwable $e) {
            $pdo->rollBack();
            log_error('election.reset_failed', ['election_id' => $id, 'message' => $e->getMessage()]);
            throw $e;
        }
    }

    /** Delete a draft election (cascades positions, candidates, tokens). */
    public static function deleteDraft(int $id): bool
    {
        $e = self::find($id);
        if (!$e || $e['status'] !== 'draft') {
            log_warning('election.delete_draft_blocked', [
                'election_id' => $id,
                'state'       => $e['status'] ?? 'missing',
            ]);
            return false;
        }
        db_query('DELETE FROM elections WHERE id = ?', [$id]);
        log_info('election.delete_draft', ['election_id' => $id]);
        return true;
    }
}