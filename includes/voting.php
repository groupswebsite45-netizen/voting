<?php
/**
 * Central voting eligibility + vote-casting engine.
 *
 * A student votes once PER POSITION per election (e.g. once for President,
 * once for Vice President), not once per election overall. This file is the
 * single source of truth for "can this student vote right now, and why/why
 * not" — used both to render the student UI and to gate the actual vote
 * submission. The UI must never be trusted alone.
 */

/**
 * Picks the election that is currently relevant to show a student:
 * the newest Active election if one exists, otherwise the most recently
 * created election (so we can still explain why voting is unavailable).
 */
function getCurrentElection(PDO $pdo): ?array
{
    $stmt = $pdo->query(
        "SELECT * FROM elections
         ORDER BY (status = 'Active') DESC, (status = 'Scheduled') DESC, created_at DESC
         LIMIT 1"
    );
    $election = $stmt->fetch();
    return $election ?: null;
}

/**
 * Base eligibility for a student: everything EXCEPT the per-position
 * "already voted" check, since that's evaluated separately per position.
 * Returns: ['eligible' => bool, 'reason' => string, 'election' => ?array, 'student' => ?array]
 */
function checkBaseEligibility(PDO $pdo, int $studentId): array
{
    $stmt = $pdo->prepare('SELECT * FROM students WHERE id = ?');
    $stmt->execute([$studentId]);
    $student = $stmt->fetch();

    if (!$student) {
        return ['eligible' => false, 'reason' => 'Student record not found.', 'election' => null, 'student' => null];
    }

    if ($student['status'] !== 'Active') {
        return ['eligible' => false, 'reason' => 'Voting unavailable. Your student account is inactive.', 'election' => null, 'student' => $student];
    }

    $election = getCurrentElection($pdo);
    if (!$election) {
        return ['eligible' => false, 'reason' => 'No active election is currently available.', 'election' => null, 'student' => $student, 'window' => 'none'];
    }

    // Election window: the server date AND time decide (Africa/Mogadishu), never the browser.
    $now = date('Y-m-d H:i:s');
    if ($election['status'] === 'Closed') {
        return ['eligible' => false, 'reason' => 'This election is closed. Voting is not available.', 'election' => $election, 'student' => $student, 'window' => 'closed'];
    }
    if ($election['status'] === 'Cancelled') {
        return ['eligible' => false, 'reason' => 'This election has been cancelled.', 'election' => $election, 'student' => $student, 'window' => 'closed'];
    }
    if ($election['status'] === 'Draft' || $now < electionStartAt($election)) {
        $opens = date('d M Y', strtotime($election['start_date'])) . ' at ' . substr($election['start_time'], 0, 5);
        return ['eligible' => false, 'reason' => 'Voting has not started yet. It opens on ' . $opens . '.', 'election' => $election, 'student' => $student, 'window' => 'before'];
    }
    if ($now >= electionEndAt($election)) {
        return ['eligible' => false, 'reason' => 'Voting time has ended (closed at ' . substr($election['end_time'], 0, 5) . '). Voting is closed.', 'election' => $election, 'student' => $student, 'window' => 'after'];
    }

    $attStmt = $pdo->prepare(
        "SELECT status FROM attendance WHERE student_id = ? AND attendance_date = CURDATE() ORDER BY id DESC LIMIT 1"
    );
    $attStmt->execute([$studentId]);
    $attendanceStatus = $attStmt->fetchColumn();

    if ($attendanceStatus !== 'Present') {
        $why = $attendanceStatus === 'Absent'
            ? 'Absent – Not Eligible to Vote'
            : 'Voting unavailable. Your attendance status is ' . ($attendanceStatus ?: 'not recorded') . ' for today.';
        return ['eligible' => false, 'reason' => $why, 'election' => $election, 'student' => $student, 'window' => 'open'];
    }

    return ['eligible' => true, 'reason' => 'You are eligible to vote.', 'election' => $election, 'student' => $student, 'window' => 'open'];
}

/** Backward-compatible alias used by dashboard/election summary pages. */
function checkVotingEligibility(PDO $pdo, int $studentId): array
{
    return checkBaseEligibility($pdo, $studentId);
}

/**
 * Every position that has at least one Active candidate in the given
 * election, each annotated with this student's candidates + vote status.
 */
function getElectionPositionsForStudent(PDO $pdo, int $electionId, int $studentId): array
{
    $posStmt = $pdo->prepare(
        "SELECT DISTINCT p.id, p.name, p.priority
         FROM positions p
         JOIN candidates cd ON cd.position_id = p.id AND cd.election_id = ? AND cd.status = 'Active'
         WHERE p.status = 'Active'
         ORDER BY p.priority, p.name"
    );
    $posStmt->execute([$electionId]);
    $positions = $posStmt->fetchAll();

    $candStmt = $pdo->prepare(
        "SELECT cd.*, c.name AS class_name, COALESCE(CONCAT(b.code, ' - ', b.name), '') AS batch_label
         FROM candidates cd
         JOIN classes c ON c.id = cd.class_id
         JOIN students st ON st.id = cd.student_id LEFT JOIN batches b ON b.id = st.batch_id
         WHERE cd.election_id = ? AND cd.position_id = ? AND cd.status = 'Active'
         ORDER BY cd.candidate_name"
    );
    $votedStmt = $pdo->prepare('SELECT candidate_id FROM votes WHERE election_id = ? AND student_id = ? AND position_id = ?');

    foreach ($positions as &$position) {
        $candStmt->execute([$electionId, $position['id']]);
        $position['candidates'] = $candStmt->fetchAll();

        $votedStmt->execute([$electionId, $studentId, $position['id']]);
        $votedCandidateId = $votedStmt->fetchColumn();
        $position['has_voted'] = $votedCandidateId !== false;
        $position['voted_candidate_id'] = $votedCandidateId !== false ? (int) $votedCandidateId : null;
    }
    unset($position);

    return $positions;
}

/**
 * Casts a vote after re-validating every eligibility condition (including
 * the per-position "already voted" check), then the chosen candidate,
 * inside a single DB transaction. The student identity is taken from the
 * session (via $studentId), never from client input.
 */
function castVote(PDO $pdo, int $studentId, int $candidateId): array
{
    $eligibility = checkBaseEligibility($pdo, $studentId);
    if (!$eligibility['eligible']) {
        return ['success' => false, 'message' => $eligibility['reason']];
    }
    $election = $eligibility['election'];
    $student = $eligibility['student'];

    $pdo->beginTransaction();
    try {
        // Lock and re-check the candidate belongs to this election and is Active.
        $candStmt = $pdo->prepare(
            'SELECT * FROM candidates WHERE id = ? AND election_id = ? FOR UPDATE'
        );
        $candStmt->execute([$candidateId, $election['id']]);
        $candidate = $candStmt->fetch();

        if (!$candidate) {
            throw new RuntimeException('Selected candidate is not valid for this election.');
        }
        if ($candidate['status'] !== 'Active') {
            throw new RuntimeException('This candidate is no longer active and cannot receive votes.');
        }
        $positionId = (int) $candidate['position_id'];

        // Re-check duplicate vote FOR THIS POSITION under lock (defends against
        // race conditions; the UNIQUE(election_id, student_id, position_id)
        // constraint is the final backstop).
        $dupStmt = $pdo->prepare(
            'SELECT COUNT(*) FROM votes WHERE election_id = ? AND student_id = ? AND position_id = ? FOR UPDATE'
        );
        $dupStmt->execute([$election['id'], $studentId, $positionId]);
        if ((int) $dupStmt->fetchColumn() > 0) {
            throw new RuntimeException('You have already voted for this position in this election.');
        }

        $insert = $pdo->prepare(
            'INSERT INTO votes (election_id, position_id, voter_id, student_id, candidate_id, voted_at) VALUES (?, ?, ?, ?, ?, NOW())'
        );
        $insert->execute([$election['id'], $positionId, $student['voter_id'], $studentId, $candidateId]);

        $pdo->commit();

        logActivity($pdo, currentUserId(), 'Vote Recorded', 'Election: ' . $election['election_name'] . ', Position: ' . $candidate['candidate_name']);

        return [
            'success' => true,
            'message' => 'Your vote has been successfully recorded.',
            'election_name' => $election['election_name'],
            'voted_at' => date('M d, Y h:i A'),
        ];
    } catch (Throwable $e) {
        $pdo->rollBack();
        // Duplicate-key race (UNIQUE constraint) also lands here.
        if ($e instanceof PDOException && (int) $e->getCode() === 23000) {
            return ['success' => false, 'message' => 'You have already voted for this position in this election.'];
        }
        return ['success' => false, 'message' => $e->getMessage() ?: 'Unable to record your vote. Please try again.'];
    }
}


/**
 * Casts the student's votes for ALL still-open positions in one all-or-nothing
 * transaction. Exactly one candidate must be chosen for every position the
 * student has not voted in yet (e.g. President AND Vice President together).
 */
function castVotes(PDO $pdo, int $studentId, array $candidateIds): array
{
    $candidateIds = array_values(array_unique(array_map('intval', $candidateIds)));
    $eligibility = checkBaseEligibility($pdo, $studentId);
    if (!$eligibility['eligible']) {
        return ['success' => false, 'message' => $eligibility['reason']];
    }
    $election = $eligibility['election'];
    $student = $eligibility['student'];

    $open = array_values(array_filter(
        getElectionPositionsForStudent($pdo, (int) $election['id'], $studentId),
        fn($p) => !$p['has_voted']
    ));
    if (!$open) {
        return ['success' => false, 'message' => 'You have already voted in every position of this election.'];
    }

    $pdo->beginTransaction();
    try {
        $chosen = []; // position_id => candidate row
        if ($candidateIds) {
            $in = implode(',', array_fill(0, count($candidateIds), '?'));
            $stmt = $pdo->prepare("SELECT * FROM candidates WHERE election_id = ? AND id IN ($in) FOR UPDATE");
            $stmt->execute(array_merge([$election['id']], $candidateIds));
            foreach ($stmt->fetchAll() as $c) {
                if ($c['status'] !== 'Active') {
                    throw new RuntimeException('A selected candidate is no longer active. Please review your choices.');
                }
                if (isset($chosen[(int) $c['position_id']])) {
                    throw new RuntimeException('Please choose only one candidate per position.');
                }
                $chosen[(int) $c['position_id']] = $c;
            }
            if (count($chosen) !== count($candidateIds)) {
                throw new RuntimeException('A selected candidate is not valid for this election.');
            }
        }

        $missing = [];
        foreach ($open as $p) {
            if (!isset($chosen[(int) $p['id']])) $missing[] = $p['name'];
        }
        if ($missing) {
            throw new RuntimeException('Please select one candidate for every position: ' . implode(', ', $missing) . '.');
        }
        $openIds = array_map(fn($p) => (int) $p['id'], $open);
        foreach (array_keys($chosen) as $posId) {
            if (!in_array($posId, $openIds, true)) {
                throw new RuntimeException('You have already voted for one of the selected positions.');
            }
        }

        $insert = $pdo->prepare(
            'INSERT INTO votes (election_id, position_id, voter_id, student_id, candidate_id, voted_at) VALUES (?, ?, ?, ?, ?, NOW())'
        );
        foreach ($chosen as $posId => $c) {
            $insert->execute([$election['id'], $posId, $student['voter_id'], $studentId, $c['id']]);
        }
        $pdo->commit();

        return [
            'success' => true,
            'message' => 'Your votes have been successfully recorded.',
            'election_name' => $election['election_name'],
            'voted_at' => date('M d, Y h:i A'),
            'positions' => count($chosen),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e instanceof PDOException && (int) $e->getCode() === 23000) {
            return ['success' => false, 'message' => 'You have already voted for one of these positions.'];
        }
        return ['success' => false, 'message' => $e instanceof RuntimeException ? $e->getMessage() : 'Unable to record your votes. Please try again.'];
    }
}


/** Number of positions a ballot covers in this election (positions with at least one Active candidate). */
function electionBallotSize(PDO $pdo, int $electionId): int
{
    $stmt = $pdo->prepare("SELECT COUNT(DISTINCT position_id) FROM candidates WHERE election_id = ? AND status = 'Active'");
    $stmt->execute([$electionId]);
    return (int) $stmt->fetchColumn();
}

/**
 * The system's four voting statuses, from the student's status, today's attendance and
 * how many positions they have voted in so far:
 *   - Not Eligible : inactive student, or not marked Present today.
 *   - Voted        : voted in every open position of the ballot.
 *   - Pending      : voted in at least one position but not all of them yet.
 *   - Not Voted    : eligible, but has not cast any vote yet.
 */
function studentVotingStatus(string $studentStatus, ?string $attendance, int $votes, int $ballotSize): string
{
    if ($studentStatus !== 'Active' || $attendance !== 'Present') return 'Not Eligible';
    if ($ballotSize > 0 && $votes >= $ballotSize) return 'Voted';
    if ($votes > 0) return 'Pending';
    return 'Not Voted';
}

/** students.id values reserved for manual voting tests (admin: Manual Vote Control). */
function getManualVoteGroup(PDO $pdo): array
{
    $raw = $pdo->query("SELECT setting_value FROM system_settings WHERE setting_key = 'manual_vote_group'")->fetchColumn();
    return $raw ? array_values(array_filter(array_map('intval', explode(',', $raw)))) : [];
}
