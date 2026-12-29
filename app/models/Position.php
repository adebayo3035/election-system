<?php
declare(strict_types=1);

class Position
{
    public static function find(int $id): ?array
    {
        return db_one('SELECT * FROM positions WHERE id = ?', [$id]);
    }

    public static function allForElection(int $electionId): array
    {
        return db_all(
            'SELECT * FROM positions WHERE election_id = ? ORDER BY display_order ASC, id ASC',
            [$electionId]
        );
    }

    public static function create(int $electionId, string $name, ?string $description, int $maxWinners = 1): int
    {
        $order = (int) db_scalar(
            'SELECT COALESCE(MAX(display_order), 0) + 1 FROM positions WHERE election_id = ?',
            [$electionId], 1
        );
        return db_insert(
            'INSERT INTO positions (election_id, name, description, max_winners, display_order)
             VALUES (?, ?, ?, ?, ?)',
            [$electionId, $name, $description, $maxWinners, $order]
        );
    }
}