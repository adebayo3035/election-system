<?php
declare(strict_types=1);

class Result
{
    /**
     * Compute + store immutable result snapshot for an election.
     * Called once when election ends.
     */
    public static function computeAndStore(int $electionId): array
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            db_query('DELETE FROM results WHERE election_id = ?', [$electionId]);

            $positions = Position::allForElection($electionId);
            $summary = [];

            foreach ($positions as $pos) {
                $rows = Vote::countsByCandidate((int)$pos['id']);
                $totalVotes = array_sum(array_map(fn($r) => (int)$r['votes'], $rows));
                $maxWinners = (int)$pos['max_winners'];

                $rank = 0;
                $prevVotes = null;
                $prevRank = 0;
                $topVotes = $totalVotes > 0 ? (int)$rows[0]['votes'] : 0;
                $tiedTopCount = 0;
                foreach ($rows as $r) {
                    if ((int)$r['votes'] === $topVotes && $topVotes > 0) $tiedTopCount++;
                }
                $isTie = $maxWinners === 1 && $tiedTopCount > 1;

                $winnersLeft = $maxWinners;
                $firstPlaceVotes = null;

                foreach ($rows as $r) {
                    $votes = (int)$r['votes'];
                    if ($prevVotes === null || $votes !== $prevVotes) {
                        $rank++;
                        $prevRank = $rank;
                        $prevVotes = $votes;
                    } else {
                        $rank = $prevRank;
                    }

                    $pct = $totalVotes > 0 ? round(($votes / $totalVotes) * 100, 2) : 0.0;

                    // Winner logic: top N by votes; tie at top blocks auto-winner for single-winner
                    $isWinner = false;
                    if (!$isTie && $winnersLeft > 0 && $votes > 0) {
                        $isWinner = true;
                        $winnersLeft--;
                    }

                    db_query(
                        'INSERT INTO results
                         (election_id, position_id, candidate_id, candidate_name, candidate_nickname,
                          photo_path, votes, percentage, rank_no, is_winner)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        [
                            $electionId, $pos['id'], $r['candidate_id'],
                            $r['full_name'], $r['nickname'], $r['photo_path'],
                            $votes, $pct, $rank, $isWinner ? 1 : 0
                        ]
                    );
                }

                $summary[] = [
                    'position_id' => (int)$pos['id'],
                    'position_name' => $pos['name'],
                    'total_votes' => $totalVotes,
                    'is_tie' => $isTie,
                    'tied_candidates' => $isTie
                        ? array_values(array_map(
                            fn($r) => ['id' => (int)$r['candidate_id'], 'name' => $r['full_name'], 'votes' => (int)$r['votes']],
                            array_filter($rows, fn($r) => (int)$r['votes'] === $topVotes && $topVotes > 0)
                        ))
                        : [],
                ];
            }

            $pdo->commit();
            return $summary;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function forElection(int $electionId): array
    {
        return db_all(
            'SELECT * FROM results WHERE election_id = ? ORDER BY position_id ASC, rank_no ASC, votes DESC',
            [$electionId]
        );
    }

    public static function exists(int $electionId): bool
    {
        return (int) db_scalar('SELECT COUNT(*) FROM results WHERE election_id = ?', [$electionId], 0) > 0;
    }
}