<?php
/**
 * Attendance API (Faculty -> Batch; the system has no departments or semesters).
 *
 * GET  ?action=roster&class_id=&batch_id=&date=   students of that faculty (and batch) with their status that day
 * GET  ?action=report&from=&to=&class_id=&batch_id=&status=   attendance history for the reports page
 * POST { class_id, batch_id, date, records:[{student_id,status}] }   save attendance
 *
 * Allowed for the Social Affairs Officer and the Chairperson (every faculty) and for
 * Attendance Takers (only their assigned faculty and batches; never their own attendance).
 */
require_once __DIR__ . '/../config/config.php';
header('Content-Type: application/json');

$validFaculty = function (int $classId) use ($pdo): bool {
    $s = $pdo->prepare('SELECT COUNT(*) FROM classes WHERE id = ?');
    $s->execute([$classId]);
    return (int) $s->fetchColumn() > 0;
};

// ---------------- roster ----------------
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'roster') {
    requireAttendanceAccess();
    $classId = (int) ($_GET['class_id'] ?? 0);
    $batchId = (int) ($_GET['batch_id'] ?? 0);   // 0 = every batch, -1 = students without a batch
    $date = $_GET['date'] ?? '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        jsonResponse(['success' => false, 'message' => 'Invalid date.'], 422);
    }
    if (!$classId || !$validFaculty($classId)) {
        jsonResponse(['success' => false, 'message' => 'Please choose a valid Faculty.'], 422);
    }
    if (!takerHasFaculty($pdo, $classId)) {
        jsonResponse(['success' => false, 'message' => 'You are not assigned to this faculty.'], 403);
    }
    if (!takerHasBatch($pdo, $classId, $batchId)) {
        jsonResponse(['success' => false, 'message' => 'Choose one of the batches assigned to you.'], 403);
    }
    if ($batchId > 0 && !batchInFaculty($pdo, $batchId, $classId)) {
        jsonResponse(['success' => false, 'message' => 'This batch does not belong to the selected Faculty.'], 422);
    }
    $sql = "SELECT s.id, s.student_id, s.voter_id, s.student_name, s.gender, s.photo, c.name AS class_name, s.batch_id,
                COALESCE(CONCAT(b.code, ' - ', b.name), 'No batch') AS batch_label,
                (SELECT a.status FROM attendance a WHERE a.student_id = s.id AND a.attendance_date = ? ORDER BY a.id DESC LIMIT 1) AS status
         FROM students s
         JOIN classes c ON c.id = s.class_id
         LEFT JOIN batches b ON b.id = s.batch_id
         WHERE s.class_id = ? AND s.status = 'Active'";
    $params = [$date, $classId];
    if ($batchId > 0) { $sql .= ' AND s.batch_id = ?'; $params[] = $batchId; }
    elseif ($batchId === -1) { $sql .= ' AND s.batch_id IS NULL'; }
    $stmt = $pdo->prepare($sql . ' ORDER BY b.batch_number, s.student_name');
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    $selfId = currentRole() === 'admin' ? null : getMyStudentRecordId($pdo);
    foreach ($rows as &$row) {
        $row['is_self'] = $selfId !== null && (int) $row['id'] === $selfId;
        $row['photo_url'] = studentPhotoThumbUrl($row['photo'], $row['gender'], 80);
    }
    unset($row);
    jsonResponse(['success' => true, 'data' => $rows]);
}

// ---------------- report ----------------
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'report') {
    requireAttendanceAccess();
    $from = $_GET['from'] ?? '';
    $to = $_GET['to'] ?? '';
    $classId = (int) ($_GET['class_id'] ?? 0);
    $batchId = (int) ($_GET['batch_id'] ?? 0);
    $status = $_GET['status'] ?? '';
    $dateOk = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
    if (!$dateOk($from) || !$dateOk($to) || $from > $to) {
        jsonResponse(['success' => false, 'message' => 'Please choose a valid date range.'], 422);
    }
    // The batch is the one the student had on the day the attendance was taken.
    $sql = "SELECT s.student_id, s.voter_id, s.student_name, s.gender, c.name AS class_name, a.attendance_date, a.status,
                   COALESCE(CONCAT(b.code, ' - ', b.name), 'No batch') AS batch_label
            FROM attendance a
            JOIN students s ON s.id = a.student_id
            JOIN classes c ON c.id = a.class_id
            LEFT JOIN batches b ON b.id = a.batch_id
            WHERE a.attendance_date BETWEEN ? AND ?";
    $params = [$from, $to];
    if (!hasFullScope($pdo)) {
        // Attendance Takers only ever see the faculties assigned to them.
        $ids = getTakerFacultyIds($pdo);
        if ($classId && !in_array($classId, $ids, true)) {
            jsonResponse(['success' => false, 'message' => 'You are not assigned to this faculty.'], 403);
        }
        if (!$ids) jsonResponse(['success' => true, 'data' => []]);
        $sql .= ' AND a.class_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
        array_push($params, ...$ids);
        $only = getTakerBatchIds($pdo);
        if ($batchId !== 0 && $only && !in_array($batchId, $only, true)) {
            jsonResponse(['success' => false, 'message' => 'You are not assigned to this batch.'], 403);
        }
        if ($only) {
            $sql .= ' AND a.batch_id IN (' . implode(',', array_fill(0, count($only), '?')) . ')';
            array_push($params, ...$only);
        }
    }
    if ($classId) { $sql .= ' AND a.class_id = ?'; $params[] = $classId; }
    if ($batchId > 0) { $sql .= ' AND a.batch_id = ?'; $params[] = $batchId; }
    elseif ($batchId === -1) { $sql .= ' AND a.batch_id IS NULL'; }
    if (in_array($status, ['Present', 'Absent'], true)) { $sql .= ' AND a.status = ?'; $params[] = $status; }
    $sql .= ' ORDER BY a.attendance_date DESC, c.name, b.batch_number, s.student_name LIMIT 20000';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
}

// ---------------- save ----------------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

requireAttendanceAccess();

$input = json_decode(file_get_contents('php://input'), true) ?? [];
requireCsrf();

$classId = (int) ($input['class_id'] ?? 0);
$batchId = (int) ($input['batch_id'] ?? 0);
$date = $input['date'] ?? '';
$records = $input['records'] ?? [];

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date > date('Y-m-d')) {
    jsonResponse(['success' => false, 'message' => 'Invalid attendance date.'], 422);
}
if (!$classId || !$validFaculty($classId) || !is_array($records) || empty($records)) {
    jsonResponse(['success' => false, 'message' => 'Invalid attendance data.'], 422);
}
if (!takerHasFaculty($pdo, $classId)) {
    jsonResponse(['success' => false, 'message' => 'You are not assigned to this faculty.'], 403);
}
if (!takerHasBatch($pdo, $classId, $batchId)) {
    jsonResponse(['success' => false, 'message' => 'Choose one of the batches assigned to you.'], 403);
}
if ($batchId > 0 && !batchInFaculty($pdo, $batchId, $classId)) {
    jsonResponse(['success' => false, 'message' => 'This batch does not belong to the selected Faculty.'], 422);
}
// An Attendance Taker never marks their own attendance (attendance decides who may vote).
$selfId = currentRole() === 'admin' ? null : getMyStudentRecordId($pdo);
$validStatuses = ['Present', 'Absent', 'Excused', 'Late'];

// Only students who really belong to this faculty (and batch, when one is chosen). Each record keeps the student's batch of that day.
$memberSql = 'SELECT id, batch_id FROM students WHERE class_id = ? AND status = "Active"';
$memberParams = [$classId];
if ($batchId > 0) { $memberSql .= ' AND batch_id = ?'; $memberParams[] = $batchId; }
elseif ($batchId === -1) { $memberSql .= ' AND batch_id IS NULL'; }
$memberStmt = $pdo->prepare($memberSql);
$memberStmt->execute($memberParams);
$validStudents = [];
foreach ($memberStmt->fetchAll() as $m) $validStudents[(int) $m['id']] = $m['batch_id'];

$markedBy = currentUserId();
$pdo->beginTransaction();
try {
    $upsert = $pdo->prepare(
        'INSERT INTO attendance (student_id, marked_by, class_id, batch_id, attendance_date, status)
         VALUES (?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE status = VALUES(status), marked_by = VALUES(marked_by), class_id = VALUES(class_id), batch_id = VALUES(batch_id)'
    );
    $saved = 0;
    $selfSkipped = false;
    foreach ($records as $r) {
        $studentId = (int) ($r['student_id'] ?? 0);
        $status = $r['status'] ?? '';
        if ($studentId === $selfId) { $selfSkipped = true; continue; }
        if (!array_key_exists($studentId, $validStudents) || !in_array($status, $validStatuses, true)) continue;
        $upsert->execute([$studentId, $markedBy, $classId, $validStudents[$studentId], $date, $status]);
        $saved++;
    }
    $pdo->commit();
    if ($saved === 0 && $selfSkipped) {
        jsonResponse(['success' => false, 'message' => 'You cannot mark your own attendance. Another Attendance Taker or the Social Affairs Officer must do it.'], 403);
    }
    logActivity($pdo, currentUserId(), 'Attendance Submitted', "Faculty #{$classId} on {$date} ({$saved} students)");
    jsonResponse(['success' => true, 'message' => 'Attendance saved successfully.' . ($selfSkipped ? ' (Your own attendance was skipped: someone else must mark it.)' : ''), 'saved' => $saved]);
} catch (Throwable $e) {
    $pdo->rollBack();
    error_log('Attendance save failed: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Could not save attendance. Please try again.'], 500);
}
