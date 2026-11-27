<?php
/**
 * Chairpersons API (Social Affairs Officer only).
 * A Chairperson is a registered STUDENT with the second level of authority after
 * the Social Affairs Officer. They log in with their own student account.
 * At most MAX_ACTIVE_CHAIRS chairpersons can be Active at the same time.
 *
 * GET  ?action=list
 * GET  ?action=lookup&student_id=   (Student ID or Voter ID) -> name, faculty, department, batch
 * POST action=create   student_id, status
 * POST action=toggle   id
 * POST action=delete   id
 */
require_once __DIR__ . '/../config/config.php';
header('Content-Type: application/json');
requireRole('admin');

const MAX_ACTIVE_CHAIRS = 2;

$action = $_GET['action'] ?? $_POST['action'] ?? 'list';
$fail = fn(string $m, int $c = 422) => jsonResponse(['success' => false, 'message' => $m], $c);

function findChairStudent(PDO $pdo, string $code): ?array
{
    $s = $pdo->prepare(
        "SELECT s.id, s.student_id, s.voter_id, s.student_name, s.gender, s.photo, s.status,
                c.name AS faculty, sec.name AS department,
                COALESCE(CONCAT(b.code, ' - ', b.name), 'No batch') AS batch_label, COALESCE(sm.name, '-') AS semester,
                ch.id AS chair_id, u.phone
         FROM students s JOIN classes c ON c.id = s.class_id JOIN sections sec ON sec.id = s.section_id
         LEFT JOIN batches b ON b.id = s.batch_id LEFT JOIN semesters sm ON sm.id = b.semester_id
         LEFT JOIN chairpersons ch ON ch.student_id = s.id
         LEFT JOIN users u ON u.id = s.user_id
         WHERE s.student_id = ? OR s.voter_id = ? LIMIT 1"
    );
    $s->execute([$code, $code]);
    return $s->fetch() ?: null;
}

function activeChairCount(PDO $pdo, int $exceptId = 0): int
{
    $s = $pdo->prepare("SELECT COUNT(*) FROM chairpersons WHERE status = 'Active' AND id != ?");
    $s->execute([$exceptId]);
    return (int) $s->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'list') {
    $rows = $pdo->query(
        "SELECT ch.id, ch.chair_code, ch.status, ch.created_at, s.student_id, s.voter_id, s.student_name, s.gender, s.photo,
                s.status AS student_status, c.name AS faculty, sec.name AS department,
                COALESCE(CONCAT(b.code, ' - ', b.name), 'No batch') AS batch_label, COALESCE(sm.name, '-') AS semester, u.phone
         FROM chairpersons ch
         JOIN students s ON s.id = ch.student_id LEFT JOIN users u ON u.id = s.user_id JOIN classes c ON c.id = s.class_id JOIN sections sec ON sec.id = s.section_id
         LEFT JOIN batches b ON b.id = s.batch_id LEFT JOIN semesters sm ON sm.id = b.semester_id
         ORDER BY ch.status = 'Active' DESC, ch.created_at DESC"
    )->fetchAll();
    jsonResponse(['data' => $rows, 'active' => activeChairCount($pdo), 'max' => MAX_ACTIVE_CHAIRS]);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'lookup') {
    $code = strtoupper(trim((string) ($_GET['student_id'] ?? '')));
    if ($code === '') $fail('Enter a Student ID.');
    $st = findChairStudent($pdo, $code);
    if (!$st) $fail('No student found with this Student ID or Voter ID.', 404);
    jsonResponse(['success' => true, 'student' => [
        'student_id' => $st['student_id'], 'voter_id' => $st['voter_id'], 'name' => $st['student_name'], 'phone' => $st['phone'] ? formatPhone($st['phone']) : 'not set',
        'faculty' => $st['faculty'], 'department' => $st['department'], 'batch' => $st['batch_label'], 'semester' => $st['semester'],
        'status' => $st['status'], 'already' => (bool) $st['chair_id'], 'candidate' => isOpenElectionCandidate($pdo, (int) $st['id']),
        'photo' => $st['photo'] ? UPLOAD_URL_STUDENTS . '/' . $st['photo'] : defaultAvatarUrl($st['gender']),
    ]]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') $fail('Method not allowed.', 405);
requireCsrf();
$id = (int) ($_POST['id'] ?? 0);

if ($action === 'create') {
    $code = strtoupper(trim((string) ($_POST['student_id'] ?? '')));
    $status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
    $st = $code !== '' ? findChairStudent($pdo, $code) : null;
    if (!$st) $fail('No student found with this Student ID. Register the student first.');
    if ($st['status'] !== 'Active') $fail('This student is inactive and cannot be a Chairperson.');
    if ($st['chair_id']) fieldErrors(['student_id' => 'This student is already a Chairperson.']);
    if (isOpenElectionCandidate($pdo, (int) $st['id'])) {
        $fail('This student is a candidate in an election and cannot be a Chairperson (conflict of interest). Remove them as a candidate first.');
    }
    if ($status === 'Active' && activeChairCount($pdo) >= MAX_ACTIVE_CHAIRS) {
        $fail('There are already ' . MAX_ACTIVE_CHAIRS . ' active Chairpersons. Deactivate one first.');
    }
    try {
        $chairCode = generateChairCode($pdo);
        $pdo->prepare('INSERT INTO chairpersons (chair_code, student_id, status, created_by) VALUES (?, ?, ?, ?)')
            ->execute([$chairCode, $st['id'], $status, currentUserId()]);
    } catch (Throwable $e) {
        error_log('chairperson create: ' . $e->getMessage());
        $fail('Could not register the Chairperson. Please try again.');
    }
    logActivity($pdo, currentUserId(), 'Chairperson Added', "{$st['student_name']} ({$st['student_id']}) - {$chairCode}");
    jsonResponse(['success' => true, 'message' => "{$st['student_name']} is now a Chairperson ({$chairCode}). They log in with their own Student ID and password."]);
}

if ($action === 'toggle') {
    $s = $pdo->prepare('SELECT status, student_id FROM chairpersons WHERE id = ?');
    $s->execute([$id]);
    $row = $s->fetch();
    if (!$row) $fail('Chairperson not found.', 404);
    $new = $row['status'] === 'Active' ? 'Inactive' : 'Active';
    if ($new === 'Active' && isOpenElectionCandidate($pdo, (int) $row['student_id'])) {
        $fail('This student is now a candidate in an election and cannot be an active Chairperson (conflict of interest).');
    }
    if ($new === 'Active' && activeChairCount($pdo, $id) >= MAX_ACTIVE_CHAIRS) {
        $fail('There are already ' . MAX_ACTIVE_CHAIRS . ' active Chairpersons. Deactivate one first.');
    }
    $pdo->prepare('UPDATE chairpersons SET status = ? WHERE id = ?')->execute([$new, $id]);
    logActivity($pdo, currentUserId(), 'Chairperson Status', "#{$id} -> {$new}");
    jsonResponse(['success' => true, 'message' => "Chairperson marked {$new}."]);
}

if ($action === 'delete') {
    $pdo->prepare('DELETE FROM chairpersons WHERE id = ?')->execute([$id]);
    logActivity($pdo, currentUserId(), 'Chairperson Removed', "#{$id}");
    jsonResponse(['success' => true, 'message' => 'Removed. They remain a normal student.']);
}

$fail('Unknown action.', 400);
