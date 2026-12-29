<?php
declare(strict_types=1);

require_once __DIR__ . '/../logger.php';

class Vote
{
    /**
     * Atomic vote cast: consume token + insert vote in ONE transaction.
     * Returns ['ok'=>true, 'vote_id'=>...] or ['ok'=>false, 'reason'=>...].
     *
     * Logging rules:
     *  - Log token_id and vote_id, never the token code or candidate choice.
     *  - Log every failure reason so troubleshooting is easy.
     */
    public static function cast(string $tokenCode, int $candidateId, string $ip): array
    {
        $tokenCode = normalize_token($tokenCode);
        $pdo = db();

        log_info('vote.cast.begin', ['ip' => $ip]);

        $pdo->beginTransaction();
        log_debug('vote.cast.tx_begin');

        try {
            // 1) Lock token row
            $token = db_one('SELECT * FROM tokens WHERE code = ? FOR UPDATE', [$tokenCode]);
            if (!$token) {
                log_notice('vote.cast.fail', ['reason' => 'invalid_token', 'ip' => $ip]);
                $pdo->rollBack();
                log_debug('vote.cast.tx_rollback', ['reason' => 'invalid_token']);
                return ['ok' => false, 'reason' => 'invalid_token'];
            }

            log_debug('vote.cast.token_locked', [
                'token_id'    => $token['id'],
                'status'      => $token['status'],
                'election_id' => $token['election_id'],
                'position_id' => $token['position_id'],
            ]);

            // 2) Status checks
            if ($token['status'] !== 'unused') {
                log_notice('vote.cast.fail', [
                    'reason'   => 'token_' . $token['status'],
                    'token_id' => $token['id'],
                    'ip'       => $ip,
                ]);
                $pdo->rollBack();
                log_debug('vote.cast.tx_rollback', ['reason' => 'token_not_unused']);
                return ['ok' => false, 'reason' => 'token_' . $token['status']];
            }

            if ($token['expires_at'] !== null && strtotime($token['expires_at']) < time()) {
                log_notice('vote.cast.fail', [
                    'reason'   => 'token_expired',
                    'token_id' => $token['id'],
                    'ip'       => $ip,
                ]);
                $pdo->rollBack();
                log_debug('vote.cast.tx_rollback', ['reason' => 'token_expired']);
                return ['ok' => false, 'reason' => 'token_expired'];
            }

            // 3) Election must be active
            $election = Election::find((int)$token['election_id']);
            if (!$election || $election['status'] !== 'active') {
                log_notice('vote.cast.fail', [
                    'reason'        => 'election_not_active',
                    'token_id'      => $token['id'],
                    'election_state'=> $election['status'] ?? 'missing',
                ]);
                $pdo->rollBack();
                log_debug('vote.cast.tx_rollback', ['reason' => 'election_not_active']);
                return ['ok' => false, 'reason' => 'election_not_active'];
            }

            // 4) Candidate must belong to token's position and be active
            $candidate = Candidate::find($candidateId);
            if (!$candidate || (int)$candidate['position_id'] !== (int)$token['position_id'] || !$candidate['is_active']) {
                log_notice('vote.cast.fail', [
                    'reason'       => 'invalid_candidate',
                    'token_id'     => $token['id'],
                    'candidate_id' => $candidateId,
                    'position_id'  => $token['position_id'],
                ]);
                $pdo->rollBack();
                log_debug('vote.cast.tx_rollback', ['reason' => 'invalid_candidate']);
                return ['ok' => false, 'reason' => 'invalid_candidate'];
            }

            // 5) Mark token used (atomic guard)
            $upd = db_query(
                'UPDATE tokens SET status = "used", used_at = NOW()
                 WHERE id = ? AND status = "unused"',
                [$token['id']]
            );
            if ($upd->rowCount() !== 1) {
                log_warning('vote.cast.fail', [
                    'reason'   => 'token_used_race',
                    'token_id' => $token['id'],
                ]);
                $pdo->rollBack();
                log_debug('vote.cast.tx_rollback', ['reason' => 'token_race']);
                return ['ok' => false, 'reason' => 'token_used'];
            }

            // 6) Insert vote
            $voteId = db_insert(
                'INSERT INTO votes (election_id, position_id, token_id, candidate_id, ip_address)
                 VALUES (?, ?, ?, ?, ?)',
                [$token['election_id'], $token['position_id'], $token['id'], $candidateId, $ip]
            );

            $pdo->commit();
            log_info('vote.cast.success', [
                'vote_id'     => $voteId,
                'token_id'    => $token['id'],
                'election_id' => $token['election_id'],
                'position_id' => $token['position_id'],
                'ip'          => $ip,
                // candidate_id intentionally omitted to preserve ballot secrecy in logs
            ]);
            return ['ok' => true, 'vote_id' => $voteId];

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            log_error('vote.cast.exception', [
                'ip'      => $ip,
                'class'   => get_class($e),
                'message' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    public static function countForElection(int $electionId): int
    {
        return (int) db_scalar('SELECT COUNT(*) FROM votes WHERE election_id = ?', [$electionId], 0);
    }

    public static function countsByCandidate(int $positionId): array
    {
        $rows = db_all(
            'SELECT c.id AS candidate_id, c.full_name, c.nickname, c.photo_path, COUNT(v.id) AS votes
             FROM candidates c
             LEFT JOIN votes v ON v.candidate_id = c.id
             WHERE c.position_id = ? AND c.is_active = 1
             GROUP BY c.id, c.full_name, c.nickname, c.photo_path
             ORDER BY votes DESC, c.display_order ASC, c.id ASC',
            [$positionId]
        );
        log_debug('vote.counts_by_candidate', [
            'position_id' => $positionId,
            'rows'        => count($rows),
        ]);
        return $rows;
    }

    public static function recentCount(int $electionId, int $seconds = 60): int
    {
        return (int) db_scalar(
            'SELECT COUNT(*) FROM votes WHERE election_id = ? AND cast_at >= DATE_SUB(NOW(), INTERVAL ? SECOND)',
            [$electionId, $seconds], 0
        );
    }
}