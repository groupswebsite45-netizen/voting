<?php
/**
 * POST /api/attendance.php  { class_id, section_id, date, records:[{student_id,status}] }
 * Saves attendance for a faculty/department. Allowed for the Social Affairs
 * Officer (any faculty) and for Attendance Takers (only their assigned
 * faculties/departments; never their own attendance).
 */
require_once __DIR__ . '/../config/config.php';
header('Content-Type: application/json');

// GET ?action=roster&class_id=&section_id=&date=  -> students of that class/stream with their status on that date
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'roster') {
    requireAttendanceAccess();
    $classId = (int) ($_GET['class_id'] ?? 0);
    $sectionId = (int) ($_GET['section_id'] ?? 0);
    $date = $_GET['date'] ?? '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        jsonResponse(['success' => false, 'message' => 'Invalid date.'], 422);
    }
    if (!$classId || !$sectionId || !classHasStream($pdo, $classId, $sectionId)) {
        jsonResponse(['success' => false, 'message' => 'Please choose a valid Faculty and Department.'], 422);
    }
    if (currentRole() !== 'admin' && !takerHasPair($pdo, $classId, $sectionId)) {
        jsonResponse(['success' => false, 'message' => 'You are not assigned to this faculty and department.'], 403);
    }
    $batchId = (int) ($_GET['batch_id'] ?? 0);   // 0 = every batch, -1 = students without a batch
    if ($batchId > 0 && !batchInPair($pdo, $batchId, $classId, $sectionId)) {
        jsonResponse(['success' => false, 'message' => 'This batch does not belong to the selected Faculty and Department.'], 422);
    }
    $sql = "SELECT s.id, s.student_id, s.student_name, s.gender, s.photo, c.name AS class_name, sec.name AS section_name, s.batch_id,
                COALESCE(CONCAT(b.code, ' - ', b.name), 'No batch') AS batch_label, COALESCE(sm.name, '-') AS semester,
                (SELECT a.status FROM attendance a WHERE a.student_id = s.id AND a.attendance_date = ? ORDER BY a.id DESC LIMIT 1) AS status
         FROM students s
         JOIN classes c ON c.id = s.class_id JOIN sections sec ON sec.id = s.section_id
         LEFT JOIN batches b ON b.id = s.batch_id LEFT JOIN semesters sm ON sm.id = b.semester_id
         WHERE s.class_id = ? AND s.section_id = ? AND s.status = 'Active'";
    $params = [$date, $classId, $sectionId];
    if ($batchId > 0) { $sql .= ' AND s.batch_id = ?'; $params[] = $batchId; }
    elseif ($batchId === -1) { $sql .= ' AND s.batch_id IS NULL'; }
    $stmt = $pdo->prepare($sql . ' ORDER BY b.batch_number, s.student_name');
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    $selfId = currentRole() === 'admin' ? null : getMyStudentRecordId($pdo);
    foreach ($rows as &$row) $row['is_self'] = $selfId !== null && (int) $row['id'] === $selfId;
    unset($row);
    jsonResponse(['success' => true, 'data' => $rows]);
}

// GET ?action=report&from=&to=&class_id=&section_id=&status=  -> attendance history for the report page
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'report') {
    requireAttendanceAccess();
    $from = $_GET['from'] ?? '';
    $to = $_GET['to'] ?? '';
    $classId = (int) ($_GET['class_id'] ?? 0);
    $sectionId = (int) ($_GET['section_id'] ?? 0);
    $status = $_GET['status'] ?? '';
    $batchId = (int) ($_GET['batch_id'] ?? 0);
    $semesterId = (int) ($_GET['semester_id'] ?? 0);
    $dateOk = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
    if (!$dateOk($from) || !$dateOk($to) || $from > $to) {
        jsonResponse(['success' => false, 'message' => 'Please choose a valid date range.'], 422);
    }
    // Batch + semester are the ones the student had on the day the attendance was taken.
    $sql = "SELECT s.student_id, s.student_name, s.gender, s.photo, c.name AS class_name, sec.name AS section_name, a.attendance_date, a.status,
                   COALESCE(CONCAT(b.code, ' - ', b.name), 'No batch') AS batch_label, COALESCE(sm.name, '-') AS semester
            FROM attendance a
            JOIN students s ON s.id = a.student_id
            JOIN classes c ON c.id = a.class_id
            JOIN sections sec ON sec.id = a.section_id
            LEFT JOIN batches b ON b.id = a.batch_id
            LEFT JOIN semesters sm ON sm.id = a.semester_id
            WHERE a.attendance_date BETWEEN ? AND ?";
    $params = [$from, $to];
    if (!hasFullScope($pdo)) {
        // Attendance Takers only ever see the faculties/departments assigned to them.
        $pairs = getTakerPairs($pdo);
        if ($classId && $sectionId && !takerHasPair($pdo, $classId, $sectionId)) {
            jsonResponse(['success' => false, 'message' => 'You are not assigned to this faculty and department.'], 403);
        }
        if (!$pairs) jsonResponse(['success' => true, 'data' => []]);
        $sql .= ' AND (' . implode(' OR ', array_fill(0, count($pairs), '(a.class_id = ? AND a.section_id = ?)')) . ')';
        foreach ($pairs as [$pc, $ps]) { $params[] = $pc; $params[] = $ps; }
    }
    if ($classId) { $sql .= ' AND a.class_id = ?'; $params[] = $classId; }
    if ($sectionId) { $sql .= ' AND a.section_id = ?'; $params[] = $sectionId; }
    if ($batchId > 0) { $sql .= ' AND a.batch_id = ?'; $params[] = $batchId; }
    elseif ($batchId === -1) { $sql .= ' AND a.batch_id IS NULL'; }
    if ($semesterId > 0) { $sql .= ' AND a.semester_id = ?'; $params[] = $semesterId; }
    if (in_array($status, ['Present', 'Absent'], true)) { $sql .= ' AND a.status = ?'; $params[] = $status; }
    $sql .= ' ORDER BY a.attendance_date DESC, c.name, sec.name, s.student_name LIMIT 20000';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

requireAttendanceAccess();

$input = json_decode(file_get_contents('php://input'), true) ?? [];
requireCsrf();

$classId = (int) ($input['class_id'] ?? 0);
$sectionId = (int) ($input['section_id'] ?? 0);
$date = $input['date'] ?? '';
$records = $input['records'] ?? [];
$batchId = (int) ($input['batch_id'] ?? 0);

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > date('Y-m-d')) {
    jsonResponse(['success' => false, 'message' => 'Invalid attendance date.'], 422);
}
if (!$classId || !$sectionId || !is_array($records) || empty($records)) {
    jsonResponse(['success' => false, 'message' => 'Invalid attendance data.'], 422);
}
if (currentRole() !== 'admin' && !takerHasPair($pdo, $classId, $sectionId)) {
    jsonResponse(['success' => false, 'message' => 'You are not assigned to this faculty and department.'], 403);
}
// An Attendance Taker never marks their own attendance (attendance decides who may vote).
$selfId = currentRole() === 'admin' ? null : getMyStudentRecordId($pdo);

$validStatuses = ['Present', 'Absent', 'Excused', 'Late'];

if ($batchId > 0 && !batchInPair($pdo, $batchId, $classId, $sectionId)) {
    jsonResponse(['success' => false, 'message' => 'This batch does not belong to the selected Faculty and Department.'], 422);
}

// Only allow attendance for students who actually belong to this faculty/department (and batch, when one is chosen).
// Each record keeps the student's batch + semester of that day.
$memberSql = 'SELECT s.id, s.batch_id, b.semester_id FROM students s LEFT JOIN batches b ON b.id = s.batch_id
              WHERE s.class_id = ? AND s.section_id = ? AND s.status = "Active"';
$memberParams = [$classId, $sectionId];
if ($batchId > 0) { $memberSql .= ' AND s.batch_id = ?'; $memberParams[] = $batchId; }
elseif ($batchId === -1) { $memberSql .= ' AND s.batch_id IS NULL'; }
$memberStmt = $pdo->prepare($memberSql);
$memberStmt->execute($memberParams);
$validStudentIds = [];
foreach ($memberStmt->fetchAll() as $m) $validStudentIds[(int) $m['id']] = $m;

$markedBy = currentUserId();

$pdo->beginTransaction();
try {
    $upsert = $pdo->prepare(
        'INSERT INTO attendance (student_id, marked_by, class_id, section_id, batch_id, semester_id, attendance_date, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE status = VALUES(status), marked_by = VALUES(marked_by), batch_id = VALUES(batch_id), semester_id = VALUES(semester_id)'
    );

    $saved = 0;
    $selfSkipped = false;
    foreach ($records as $r) {
        $studentId = (int) ($r['student_id'] ?? 0);
        $status = $r['status'] ?? '';
        if ($studentId === $selfId) { $selfSkipped = true; continue; }
        if (!isset($validStudentIds[$studentId]) || !in_array($status, $validStatuses, true)) {
            continue;
        }
        $m = $validStudentIds[$studentId];
        $upsert->execute([$studentId, $markedBy, $classId, $sectionId, $m['batch_id'], $m['semester_id'], $date, $status]);
        $saved++;
    }

    $pdo->commit();
    if ($saved === 0 && $selfSkipped) {
        jsonResponse(['success' => false, 'message' => 'You cannot mark your own attendance. Another Attendance Taker or the Social Affairs Officer must do it.'], 403);
    }
    logActivity($pdo, currentUserId(), 'Attendance Submitted', "Faculty/Section #{$classId}/{$sectionId} on {$date} ({$saved} students)");

    jsonResponse(['success' => true, 'message' => 'Attendance saved successfully.' . ($selfSkipped ? ' (Your own attendance was skipped: someone else must mark it.)' : ''), 'saved' => $saved]);
} catch (Throwable $e) {
    $pdo->rollBack();
    error_log('Attendance save failed: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Could not save attendance. Please try again.'], 500);
}
