<?php
/**
 * Attendance Takers API (Social Affairs Officer only).
 * An Attendance Taker is a registered STUDENT (Election Committee) who takes
 * attendance for the faculties/departments assigned here. They log in with
 * their own student account — no extra account is created.
 *
 * GET  ?action=list
 * GET  ?action=lookup&student_id=   name, faculty, department, voter id of a student (auto-fill)
 * POST action=create   student_id (Student ID or Voter ID), classes[] = "classId-sectionId", status
 * POST action=update   id, classes[], status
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
        "SELECT s.id, s.student_id, s.voter_id, s.student_name, s.gender, s.photo, s.status, s.class_id, s.section_id,
                c.name AS faculty, sec.name AS department, at.id AS taker_id, u.phone
         FROM students s JOIN classes c ON c.id = s.class_id JOIN sections sec ON sec.id = s.section_id
         LEFT JOIN attendance_takers at ON at.student_id = s.id
         LEFT JOIN users u ON u.id = s.user_id
         WHERE s.student_id = ? OR s.voter_id = ? LIMIT 1"
    );
    $s->execute([$code, $code]);
    return $s->fetch() ?: null;
}

/** "classId-sectionId" strings -> validated [[classId, sectionId], ...] */
function parsePairs(PDO $pdo, array $keys): array
{
    $pairs = [];
    foreach (array_unique(array_map('strval', $keys)) as $k) {
        if (!preg_match('/^(\d+)-(\d+)$/', $k, $m) || !classHasStream($pdo, (int) $m[1], (int) $m[2])) {
            jsonResponse(['success' => false, 'message' => 'One of the selected faculties/departments is not valid.'], 422);
        }
        $pairs[] = [(int) $m[1], (int) $m[2]];
    }
    if (!$pairs) jsonResponse(['success' => false, 'message' => 'Choose at least one faculty and department this person takes attendance for.'], 422);
    return $pairs;
}

function savePairs(PDO $pdo, int $takerId, array $pairs): void
{
    $pdo->prepare('DELETE FROM attendance_taker_scopes WHERE taker_id = ?')->execute([$takerId]);
    $ins = $pdo->prepare('INSERT INTO attendance_taker_scopes (taker_id, class_id, section_id) VALUES (?, ?, ?)');
    foreach ($pairs as [$c, $s]) $ins->execute([$takerId, $c, $s]);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'list') {
    $rows = $pdo->query(
        "SELECT at.id, at.taker_code, at.status, at.created_at, s.id AS sid, s.student_id, s.voter_id, s.student_name, s.gender, s.photo,
                s.status AS student_status, c.name AS faculty, sec.name AS department, u.phone
         FROM attendance_takers at
         JOIN students s ON s.id = at.student_id LEFT JOIN users u ON u.id = s.user_id JOIN classes c ON c.id = s.class_id JOIN sections sec ON sec.id = s.section_id
         ORDER BY at.created_at DESC, at.id DESC"
    )->fetchAll();
    $scopes = [];
    foreach ($pdo->query('SELECT ats.taker_id, ats.class_id, ats.section_id, c.name AS faculty, sec.name AS department
                          FROM attendance_taker_scopes ats JOIN classes c ON c.id = ats.class_id JOIN sections sec ON sec.id = ats.section_id
                          ORDER BY c.id, sec.name') as $r) {
        $scopes[(int) $r['taker_id']][] = ['key' => $r['class_id'] . '-' . $r['section_id'], 'faculty' => $r['faculty'], 'department' => $r['department']];
    }
    foreach ($rows as &$r) $r['scopes'] = $scopes[(int) $r['id']] ?? [];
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
        'faculty' => $st['faculty'], 'department' => $st['department'], 'status' => $st['status'],
        'own_pair' => $st['class_id'] . '-' . $st['section_id'],
        'photo' => $st['photo'] ? UPLOAD_URL_STUDENTS . '/' . $st['photo'] : defaultAvatarUrl($st['gender']),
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
    $pairs = parsePairs($pdo, (array) ($_POST['classes'] ?? []));
    try {
        $pdo->beginTransaction();
        $takerCode = generateTakerCode($pdo);
        $pdo->prepare('INSERT INTO attendance_takers (taker_code, student_id, status, created_by) VALUES (?, ?, ?, ?)')
            ->execute([$takerCode, $st['id'], $status, currentUserId()]);
        $takerId = (int) $pdo->lastInsertId();
        savePairs($pdo, $takerId, $pairs);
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
    $pairs = parsePairs($pdo, (array) ($_POST['classes'] ?? []));
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE attendance_takers SET status = ? WHERE id = ?')->execute([$status, $id]);
    savePairs($pdo, $id, $pairs);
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
