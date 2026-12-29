<?php
declare(strict_types=1);

class Candidate
{
    public static function find(int $id): ?array
    {
        return db_one('SELECT * FROM candidates WHERE id = ?', [$id]);
    }

    public static function activeForPosition(int $positionId): array
    {
        return db_all(
            'SELECT id, position_id, full_name, nickname, photo_path, manifesto, display_order
             FROM candidates
             WHERE position_id = ? AND is_active = 1
             ORDER BY display_order ASC, id ASC',
            [$positionId]
        );
    }

    public static function allForPosition(int $positionId): array
    {
        return db_all(
            'SELECT * FROM candidates WHERE position_id = ? ORDER BY display_order ASC, id ASC',
            [$positionId]
        );
    }

    public static function create(int $positionId, string $fullName, string $nickname, string $photoPath, ?string $manifesto = null): int
    {
        $order = (int) db_scalar(
            'SELECT COALESCE(MAX(display_order), 0) + 1 FROM candidates WHERE position_id = ?',
            [$positionId], 1
        );
        return db_insert(
            'INSERT INTO candidates (position_id, full_name, nickname, photo_path, manifesto, display_order)
             VALUES (?, ?, ?, ?, ?, ?)',
            [$positionId, $fullName, $nickname, $photoPath, $manifesto, $order]
        );
    }

    public static function update(int $id, array $fields): void
    {
        $allowed = ['full_name', 'nickname', 'photo_path', 'manifesto', 'display_order', 'is_active'];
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
        db_query('UPDATE candidates SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
    }

    public static function delete(int $id): void
    {
        db_query('DELETE FROM candidates WHERE id = ?', [$id]);
    }

    public static function voteCount(int $candidateId): int
    {
        return (int) db_scalar('SELECT COUNT(*) FROM votes WHERE candidate_id = ?', [$candidateId], 0);
    }
}