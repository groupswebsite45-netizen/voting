<?php
/**
 * Attendance Takers API (Social Affairs Officer only).
 * An Attendance Taker is a registered STUDENT (Election Committee) who takes
 * attendance for ONE faculty: all its batches, or only the batches chosen here. They log in with
 * their own student account — no extra account is created.
 *
 * GET  ?action=list
 * GET  ?action=lookup&student_id=   name, faculty, batch, voter id of a student (auto-fill)
 * POST action=create   student_id (Student ID or Voter ID), class_id, batches[] (empty = all batches), status
 * POST action=update   id, class_id, batches[], status
 * POST action=toggle   id
 * POST action=delete   id   (attendance already taken stays in the records)
 */
require_once __DIR__ . '/../config/config.php';
header('Content-Type: application/json');
requireStaff();

$action = $_GET['action'] ?? $_POST['action'] ?? 'list';
$fail = fn(string $m, int $c = 422) => jsonResponse(['success' => false, 'message' => $m], $c);

function findStudent(PDO $pdo, string $code): ?array
{
    $s = $pdo->prepare(
        "SELECT s.id, s.student_id, s.voter_id, s.student_name, s.gender, s.status, s.class_id,
                c.name AS faculty, at.id AS taker_id, u.phone, CONCAT(b.code, ' - ', b.name) AS batch_label
         FROM students s JOIN classes c ON c.id = s.class_id
         LEFT JOIN batches b ON b.id = s.batch_id
         LEFT JOIN attendance_takers at ON at.student_id = s.id
         LEFT JOIN users u ON u.id = s.user_id
         WHERE s.student_id = ? OR s.voter_id = ? LIMIT 1"
    );
    $s->execute([$code, $code]);
    return $s->fetch() ?: null;
}

/** One faculty + its chosen batches from the form -> [class_id, [batch ids] ([] = all batches)]. */
function parseScope(PDO $pdo): array
{
    $classId = (int) ($_POST['class_id'] ?? 0);
    $chk = $pdo->prepare('SELECT COUNT(*) FROM classes WHERE id = ?');
    $chk->execute([$classId]);
    if (!$classId || !(int) $chk->fetchColumn()) jsonResponse(['success' => false, 'message' => 'Choose the faculty this person takes attendance for.'], 422);
    $batches = [];
    foreach (array_unique(array_map('strval', (array) ($_POST['batches'] ?? []))) as $k) {
        if (!ctype_digit($k) || !batchInFaculty($pdo, (int) $k, $classId)) jsonResponse(['success' => false, 'message' => 'One of the selected batches does not belong to this faculty.'], 422);
        $batches[] = (int) $k;
    }
    return [$classId, $batches];
}

function saveScope(PDO $pdo, int $takerId, array $scope): void
{
    [$classId, $batches] = $scope;
    $pdo->prepare('DELETE FROM attendance_taker_scopes WHERE taker_id = ?')->execute([$takerId]);
    $ins = $pdo->prepare('INSERT INTO attendance_taker_scopes (taker_id, class_id, batch_id) VALUES (?, ?, ?)');
    if (!$batches) $ins->execute([$takerId, $classId, null]);
    foreach ($batches as $b) $ins->execute([$takerId, $classId, $b]);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'list') {
    $rows = $pdo->query(
        "SELECT at.id, at.taker_code, at.status, at.created_at, s.id AS sid, s.student_id, s.voter_id, s.student_name, s.gender,
                s.status AS student_status, c.name AS faculty, u.phone, CONCAT(b.code, ' - ', b.name) AS batch_label
         FROM attendance_takers at
         JOIN students s ON s.id = at.student_id LEFT JOIN users u ON u.id = s.user_id JOIN classes c ON c.id = s.class_id
         LEFT JOIN batches b ON b.id = s.batch_id
         ORDER BY at.created_at DESC, at.id DESC"
    )->fetchAll();
    $scopes = [];
    foreach ($pdo->query("SELECT ats.taker_id, ats.class_id, ats.batch_id, c.name AS faculty, CONCAT(b.code, ' - ', b.name) AS batch
                          FROM attendance_taker_scopes ats JOIN classes c ON c.id = ats.class_id
                          LEFT JOIN batches b ON b.id = ats.batch_id ORDER BY c.name, b.batch_number") as $r) {
        $k = (int) $r['taker_id'];
        $scopes[$k]['class_id'] = (string) $r['class_id'];
        $scopes[$k]['faculty'] = $r['faculty'];
        $scopes[$k]['batches'] ??= [];
        if ($r['batch_id']) $scopes[$k]['batches'][] = ['id' => (string) $r['batch_id'], 'label' => $r['batch']];
    }
    foreach ($rows as &$r) $r['scope'] = $scopes[(int) $r['id']] ?? null;
    unset($r);
    jsonResponse(['data' => $rows]);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'lookup') {
    $code = strtoupper(trim((string) ($_GET['student_id'] ?? '')));
    if ($code === '') $fail('Enter a Student ID.');
    $st = findStudent($pdo, $code);
    if (!$st) $fail('No student found with this Student ID or Voter ID.', 404);
    jsonResponse(['success' => true, 'student' => [
        'student_id' => $st['student_id'], 'voter_id' => $st['voter_id'], 'name' => $st['student_name'], 'phone' => $st['phone'] ? formatPhone($st['phone']) : 'not set',
        'faculty' => $st['faculty'], 'batch' => $st['batch_label'] ?: 'No batch', 'status' => $st['status'],
        'gender' => $st['gender'], 'own_faculty' => (string) $st['class_id'],
        'photo' => studentAvatarUrl($st['gender']),
        'already' => (bool) $st['taker_id'],
    ]]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') $fail('Method not allowed.', 405);
requireCsrf();
$id = (int) ($_POST['id'] ?? 0);
$status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

if ($action === 'create') {
    $code = strtoupper(trim((string) ($_POST['student_id'] ?? '')));
    $st = $code !== '' ? findStudent($pdo, $code) : null;
    if (!$st) $fail('No student found with this Student ID. Register the student first.');
    if ($st['status'] !== 'Active') $fail('This student is inactive and cannot be an Attendance Taker.');
    if ($st['taker_id']) fieldErrors(['student_id' => 'This student is already an Attendance Taker.']);
    $scope = parseScope($pdo);
    try {
        $pdo->beginTransaction();
        $takerCode = generateTakerCode($pdo);
        $pdo->prepare('INSERT INTO attendance_takers (taker_code, student_id, status, created_by) VALUES (?, ?, ?, ?)')
            ->execute([$takerCode, $st['id'], $status, currentUserId()]);
        $takerId = (int) $pdo->lastInsertId();
        saveScope($pdo, $takerId, $scope);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('attendance taker create: ' . $e->getMessage());
        $fail('Could not register the Attendance Taker. Please try again.');
    }
    logActivity($pdo, currentUserId(), 'Attendance Taker Added', "{$st['student_name']} ({$st['student_id']}) - {$takerCode}");
    jsonResponse(['success' => true, 'message' => "{$st['student_name']} is now an Attendance Taker ({$takerCode}). They log in with their own Student ID and password."]);
}

if ($action === 'update') {
    $chk = $pdo->prepare('SELECT id FROM attendance_takers WHERE id = ?');
    $chk->execute([$id]);
    if (!$chk->fetchColumn()) $fail('Attendance Taker not found.', 404);
    $scope = parseScope($pdo);
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE attendance_takers SET status = ? WHERE id = ?')->execute([$status, $id]);
    saveScope($pdo, $id, $scope);
    $pdo->commit();
    logActivity($pdo, currentUserId(), 'Attendance Taker Updated', "#{$id}");
    jsonResponse(['success' => true, 'message' => 'Attendance Taker updated.']);
}

if ($action === 'toggle') {
    $s = $pdo->prepare('SELECT status FROM attendance_takers WHERE id = ?');
    $s->execute([$id]);
    $cur = $s->fetchColumn();
    if ($cur === false) $fail('Attendance Taker not found.', 404);
    $new = $cur === 'Active' ? 'Inactive' : 'Active';
    $pdo->prepare('UPDATE attendance_takers SET status = ? WHERE id = ?')->execute([$new, $id]);
    logActivity($pdo, currentUserId(), 'Attendance Taker Status', "#{$id} -> {$new}");
    jsonResponse(['success' => true, 'message' => "Attendance Taker marked {$new}."]);
}

if ($action === 'delete') {
    $pdo->prepare('DELETE FROM attendance_takers WHERE id = ?')->execute([$id]);
    logActivity($pdo, currentUserId(), 'Attendance Taker Removed', "#{$id}");
    jsonResponse(['success' => true, 'message' => 'Removed. They remain a normal student; attendance they already took is kept.']);
}

$fail('Unknown action.', 400);
