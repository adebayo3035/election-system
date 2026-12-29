<?php
declare(strict_types=1);

require_once __DIR__ . '/../logger.php';

class Token
{
    public static function find(int $id): ?array
    {
        return db_one('SELECT * FROM tokens WHERE id = ?', [$id]);
    }

    public static function findByCode(string $code): ?array
    {
        return db_one('SELECT * FROM tokens WHERE code = ?', [normalize_token($code)]);
    }

    public static function allForElection(int $electionId, ?string $status = null): array
    {
        $sql = 'SELECT * FROM tokens WHERE election_id = ?';
        $params = [$electionId];
        if ($status && in_array($status, ['unused', 'used', 'revoked'], true)) {
            $sql .= ' AND status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY id ASC';
        return db_all($sql, $params);
    }

    public static function generateBulk(int $electionId, int $positionId, int $count, int $createdBy, ?string $prefix = null): array
    {
        log_info('token.generate_bulk.begin', [
            'election_id' => $electionId,
            'position_id' => $positionId,
            'count'       => $count,
            'by_admin'    => $createdBy,
        ]);

        $created = [];
        $pdo = db();
        $pdo->beginTransaction();

        try {
            for ($i = 0; $i < $count; $i++) {
                $code = self::generateUniqueCode($prefix);
                $id = db_insert(
                    'INSERT INTO tokens (election_id, position_id, code, created_by) VALUES (?, ?, ?, ?)',
                    [$electionId, $positionId, $code, $createdBy]
                );
                $created[] = ['id' => $id, 'code' => $code];
            }
            $pdo->commit();
            log_info('token.generate_bulk.success', [
                'count'   => count($created),
                'first_id'=> $created[0]['id'] ?? null,
                'last_id' => $created[count($created) - 1]['id'] ?? null,
            ]);
        } catch (Throwable $e) {
            $pdo->rollBack();
            log_error('token.generate_bulk.exception', [
                'message'      => $e->getMessage(),
                'success_so_far' => count($created),
            ]);
            throw $e;
        }
        return $created;
    }

    private static function generateUniqueCode(?string $prefix): string
    {
        for ($i = 0; $i < 20; $i++) {
            $code = generate_token_code($prefix);
            $exists = (int) db_scalar('SELECT COUNT(*) FROM tokens WHERE code = ?', [$code], 0);
            if ($exists === 0) {
                log_debug('token.code_generated', ['attempts' => $i + 1]);
                return $code;
            }
            log_notice('token.code_collision', ['attempt' => $i + 1]);
        }
        log_critical('token.code_generation_failed', ['prefix' => $prefix]);
        throw new RuntimeException('Could not generate a unique token code.');
    }

    public static function revoke(int $id): bool
    {
        $stmt = db_query(
            'UPDATE tokens SET status = "revoked", revoked_at = NOW()
             WHERE id = ? AND status != "revoked"',
            [$id]
        );
        $ok = $stmt->rowCount() === 1;
        log_info('token.revoke', ['token_id' => $id, 'success' => $ok]);
        return $ok;
    }

    public static function regenerate(int $id, int $createdBy, ?string $prefix = null): array
    {
        $old = self::find($id);
        if (!$old) {
            log_warning('token.regenerate.not_found', ['token_id' => $id]);
            throw new RuntimeException('Token not found.');
        }
        if ($old['status'] === 'used') {
            log_warning('token.regenerate.used_token', ['token_id' => $id]);
            throw new RuntimeException('Cannot regenerate a used token.');
        }

        log_info('token.regenerate.begin', ['old_token_id' => $id, 'by_admin' => $createdBy]);

        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_query(
                'UPDATE tokens SET status = "revoked", revoked_at = NOW() WHERE id = ?',
                [$id]
            );
            $code = self::generateUniqueCode($prefix);
            $newId = db_insert(
                'INSERT INTO tokens (election_id, position_id, electorate_id, code, label, created_by)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [$old['election_id'], $old['position_id'], $old['electorate_id'], $code, $old['label'], $createdBy]
            );
            $pdo->commit();
            log_info('token.regenerate.success', [
                'old_token_id' => $id,
                'new_token_id' => $newId,
            ]);
            return ['id' => $newId, 'code' => $code];
        } catch (Throwable $e) {
            $pdo->rollBack();
            log_error('token.regenerate.exception', [
                'old_token_id' => $id,
                'message'      => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    public static function updateLabel(int $id, ?string $label): bool
    {
        $label = $label === null ? null : trim($label);
        if ($label === '') $label = null;
        $stmt = db_query('UPDATE tokens SET label = ? WHERE id = ?', [$label, $id]);
        log_info('token.update_label', [
            'token_id' => $id,
            'has_label'=> $label !== null,
        ]);
        return $stmt->rowCount() >= 0;
    }

    /** Atomically consume a token for voting (legacy helper; Voting uses Vote::cast directly). */
    public static function consumeForVote(string $code): ?array
    {
        $code = normalize_token($code);
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $row = db_one('SELECT * FROM tokens WHERE code = ? FOR UPDATE', [$code]);
            if (!$row) {
                log_notice('token.consume.not_found');
                $pdo->rollBack();
                return null;
            }
            if ($row['status'] !== 'unused') {
                log_notice('token.consume.not_unused', ['token_id' => $row['id'], 'status' => $row['status']]);
                $pdo->rollBack();
                return null;
            }
            if ($row['expires_at'] !== null && strtotime($row['expires_at']) < time()) {
                log_notice('token.consume.expired', ['token_id' => $row['id']]);
                $pdo->rollBack();
                return null;
            }
            $stmt = db_query(
                'UPDATE tokens SET status = "used", used_at = NOW() WHERE id = ? AND status = "unused"',
                [$row['id']]
            );
            if ($stmt->rowCount() !== 1) {
                log_warning('token.consume.race', ['token_id' => $row['id']]);
                $pdo->rollBack();
                return null;
            }
            $pdo->commit();
            log_info('token.consume.success', ['token_id' => $row['id']]);
            return $row;
        } catch (Throwable $e) {
            $pdo->rollBack();
            log_error('token.consume.exception', ['message' => $e->getMessage()]);
            throw $e;
        }
    }

    public static function stats(int $electionId): array
    {
        $total   = (int) db_scalar('SELECT COUNT(*) FROM tokens WHERE election_id = ?', [$electionId], 0);
        $used    = (int) db_scalar('SELECT COUNT(*) FROM tokens WHERE election_id = ? AND status = "used"', [$electionId], 0);
        $revoked = (int) db_scalar('SELECT COUNT(*) FROM tokens WHERE election_id = ? AND status = "revoked"', [$electionId], 0);
        $unused  = $total - $used - $revoked;
        return compact('total', 'used', 'revoked', 'unused');
    }
}