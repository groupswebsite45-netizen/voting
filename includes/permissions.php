<?php
/**
 * Identity-resolution helpers layered on top of requireRole().
 * There are 2 roles (admin = Social Affairs Officer, student). An Attendance Taker is a student on the Election Committee (attendance_takers). A candidate is just a student who stands in an
 * election (no separate login), and an Admin has
 * full access to everything, so no capability/permission matrix is needed.
 */

/** Resolve the students.id row for the logged-in student (voter) user. */
function getMyStudentId(PDO $pdo): ?int
{
    static $id = null;
    if ($id !== null) {
        return $id;
    }
    $stmt = $pdo->prepare('SELECT id FROM students WHERE user_id = ? LIMIT 1');
    $stmt->execute([currentUserId()]);
    $row = $stmt->fetch();
    $id = $row ? (int) $row['id'] : 0;
    return $id ?: null;
}

/** The candidacy (candidates.id) of the logged-in student, if they stand in an election (latest one); null otherwise. */
function getMyCandidateId(PDO $pdo): ?int
{
    static $id = null;
    if ($id !== null) {
        return $id ?: null;
    }
    $id = 0;
    $studentId = currentRole() === 'student' ? getMyStudentId($pdo) : null;
    if ($studentId) {
        $stmt = $pdo->prepare('SELECT id FROM candidates WHERE student_id = ? ORDER BY election_id DESC, id DESC LIMIT 1');
        $stmt->execute([$studentId]);
        $id = (int) ($stmt->fetchColumn() ?: 0);
    }
    return $id ?: null;
}

/**
 * Only the owner admin (username "najka", Najiib) may reset ALL voting results.
 * Every other admin or student is refused, both in the UI and in the API.
 */
const VOTE_RESET_OWNER_USERNAME = 'najka';

function canResetVotes(): bool
{
    return currentRole() === 'admin'
        && strtolower((string) ($_SESSION['username'] ?? '')) === VOTE_RESET_OWNER_USERNAME;
}
