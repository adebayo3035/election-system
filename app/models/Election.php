<?php
declare(strict_types=1);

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

    public static function create(string $title, int $year, string $teamName): int
    {
        return db_insert(
            'INSERT INTO elections (title, year, team_name, status) VALUES (?, ?, ?, "draft")',
            [$title, $year, $teamName]
        );
    }

    public static function update(int $id, array $fields): void
    {
        $allowed = ['title', 'year', 'team_name', 'results_public'];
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
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}