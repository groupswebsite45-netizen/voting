<?php
/**
 * POST /api/voting.php  { candidate_ids: [..] }  (one candidate per open position, all-or-nothing)
 *                    or  { candidate_id }          (single position, kept for compatibility)
 * Casts a vote for the CURRENTLY LOGGED-IN student. The student's identity
 * is always taken from the session — candidate_id is the only client input
 * trusted, and even that is re-validated server-side against the election.
 */
require_once __DIR__ . '/../config/config.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

requireRole('student');

$input = json_decode(file_get_contents('php://input'), true) ?? [];
requireCsrf(); // requireCsrf reads $_POST or X-CSRF-Token header

$studentId = getMyStudentId($pdo);
if (!$studentId) {
    jsonResponse(['success' => false, 'message' => 'Your account is not linked to a student record.'], 403);
}

// Preferred: all positions at once  { candidate_ids: [12, 15] }
if (isset($input['candidate_ids']) && is_array($input['candidate_ids'])) {
    $result = castVotes($pdo, $studentId, $input['candidate_ids']);
    jsonResponse($result, $result['success'] ? 200 : 422);
}

$candidateId = (int) ($input['candidate_id'] ?? 0);
if ($candidateId <= 0) {
    jsonResponse(['success' => false, 'message' => 'Please select a candidate.'], 422);
}

$studentId = getMyStudentId($pdo);
if (!$studentId) {
    jsonResponse(['success' => false, 'message' => 'Your account is not linked to a student record.'], 403);
}

$result = castVote($pdo, $studentId, $candidateId);
jsonResponse($result, $result['success'] ? 200 : 422);
