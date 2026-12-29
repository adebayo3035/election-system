<?php
declare(strict_types=1);

class InviteCode
{
    public static function generate(int $createdBy, ?int $expiresInHours = null): array
    {
        $code = strtoupper(bin2hex(random_bytes(5))); // 10 hex chars
        $expiresAt = $expiresInHours !== null
            ? date('Y-m-d H:i:s', time() + $expiresInHours * 3600)
            : null;

        $id = db_insert(
            'INSERT INTO invite_codes (code, created_by, expires_at) VALUES (?, ?, ?)',
            [$code, $createdBy, $expiresAt]
        );
        return ['id' => $id, 'code' => $code, 'expires_at' => $expiresAt];
    }

    /** Find a valid (unused, unexpired) invite code. */
    public static function findValid(string $code): ?array
    {
        $code = strtoupper(trim($code));
        return db_one(
            'SELECT * FROM invite_codes
             WHERE code = ? AND used_at IS NULL
               AND (expires_at IS NULL OR expires_at > NOW())
             LIMIT 1',
            [$code]
        );
    }

    /** Atomically consume a code; returns true if consumed. */
    public static function consume(int $inviteId, int $usedByAdminId): bool
    {
        $stmt = db_query(
            'UPDATE invite_codes SET used_by = ?, used_at = NOW()
             WHERE id = ? AND used_at IS NULL',
            [$usedByAdminId, $inviteId]
        );
        return $stmt->rowCount() === 1;
    }

    public static function listAll(): array
    {
        return db_all(
            'SELECT ic.*, a.name AS created_by_name, u.name AS used_by_name
             FROM invite_codes ic
             LEFT JOIN admins a ON a.id = ic.created_by
             LEFT JOIN admins u ON u.id = ic.used_by
             ORDER BY ic.id DESC LIMIT 100'
        );
    }
}