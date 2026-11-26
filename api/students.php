<?php
/**
 * Students CRUD API.
 * GET  ?action=list                -> {data:[...]} for DataTables
 * POST action=create|update|toggle -> JSON {success,message}
 */
require_once __DIR__ . '/../config/config.php';
header('Content-Type: application/json');
requireStaff();

$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

if ($action === 'list' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $election = getCurrentElection($pdo);
    $eid = $election ? (int) $election['id'] : 0;
    $ballot = $eid ? electionBallotSize($pdo, $eid) : 0;
    $stmt = $pdo->prepare(
        "SELECT s.id, s.voter_id, s.student_id, s.student_name, s.gender, s.status, s.photo, u.email, u.activated_at,
                c.name AS class_name, sec.name AS section_name, s.class_id, s.section_id,
                s.batch_id, b.code AS batch_code, b.name AS batch_name, sm.name AS semester,
                (SELECT a.status FROM attendance a WHERE a.student_id = s.id AND a.attendance_date = CURDATE() ORDER BY a.id DESC LIMIT 1) AS attendance,
                (SELECT COUNT(*) FROM votes v WHERE v.student_id = s.id AND v.election_id = ?) AS vote_count,
                (SELECT MAX(v.voted_at) FROM votes v WHERE v.student_id = s.id AND v.election_id = ?) AS voted_at
         FROM students s
         JOIN classes c ON c.id = s.class_id
         JOIN sections sec ON sec.id = s.section_id
         LEFT JOIN batches b ON b.id = s.batch_id
         LEFT JOIN semesters sm ON sm.id = b.semester_id
         LEFT JOIN users u ON u.id = s.user_id
         ORDER BY s.created_at DESC, s.id DESC"
    );
    $stmt->execute([$eid, $eid]);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) {
        $r['attendance'] = $r['attendance'] ?: 'Not Marked';
        $r['batch_label'] = $r['batch_id'] ? $r['batch_code'] . ' - ' . $r['batch_name'] : 'No batch';
        $r['semester'] = $r['semester'] ?: '-';
        $r['voting_status'] = studentVotingStatus($r['status'], $r['attendance'], (int) $r['vote_count'], $ballot);
    }
    unset($r);
    jsonResponse(['data' => $rows]);
}


if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}
requireCsrf();

requireOfficerAction(); // the Chairperson only views students

if ($action === 'delete') {
    $id = (int) ($_POST['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT student_id, user_id FROM students WHERE id = ?');
    $stmt->execute([$id]);
    $st = $stmt->fetch();
    if (!$st) jsonResponse(['success' => false, 'message' => 'Student not found.'], 404);
    $blockers = $pdo->prepare('SELECT (SELECT COUNT(*) FROM votes WHERE student_id = ?) + (SELECT COUNT(*) FROM candidates WHERE student_id = ?)');
    $blockers->execute([$id, $id]);
    if ((int) $blockers->fetchColumn() > 0) {
        jsonResponse(['success' => false, 'message' => 'This student has votes or is a candidate, so it cannot be deleted. Deactivate the student instead.'], 422);
    }
    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM students WHERE id = ?')->execute([$id]);
        if ($st['user_id']) $pdo->prepare('DELETE FROM users WHERE id = ? AND role = "student"')->execute([$st['user_id']]);
        $pdo->commit();
    } catch (PDOException $e) {
        $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => 'Could not delete the student.'], 500);
    }
    logActivity($pdo, currentUserId(), 'Student Deleted', "Student ID: {$st['student_id']}");
    jsonResponse(['success' => true, 'message' => 'Student deleted.']);
}

if ($action === 'create' || $action === 'update') {
    $id = (int) ($_POST['id'] ?? 0);
    $studentId = trim($_POST['student_id'] ?? '');
    $studentName = trim($_POST['student_name'] ?? '');
    $gender = $_POST['gender'] ?? '';
    $classId = (int) ($_POST['class_id'] ?? 0);
    $sectionId = (int) ($_POST['section_id'] ?? 0);
    $batchId = (int) ($_POST['batch_id'] ?? 0);
    $status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
    $email = strtolower(trim($_POST['email'] ?? ''));

    $errs = [];
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100) {
        fieldErrors(['email' => 'Please enter a valid email address.']);
    }
    // One email per account (it is also used for "Forgot Password").
    $ownUserId = 0;
    if ($id > 0) { $uq = $pdo->prepare('SELECT user_id FROM students WHERE id = ?'); $uq->execute([$id]); $ownUserId = (int) $uq->fetchColumn(); }
    if ($by = emailUsedBy($pdo, $email, $ownUserId)) $errs['email'] = "Email address is already in use by {$by}.";
    $sidq = $pdo->prepare('SELECT COUNT(*) FROM students WHERE student_id = ? AND id != ?');
    $sidq->execute([$studentId, $id]);
    if ($studentId !== '' && (int) $sidq->fetchColumn() > 0) $errs['student_id'] = 'This Student ID is already in use.';
    fieldErrors($errs);

    if (!in_array($gender, ['Male', 'Female'], true)) {
        jsonResponse(['success' => false, 'message' => 'Please select a gender (Male or Female).'], 422);
    }

    if ($studentId === '' || $studentName === '' || !$classId || !$sectionId) {
        jsonResponse(['success' => false, 'message' => 'Please fill in all required fields.'], 422);
    }

    if (!classHasStream($pdo, $classId, $sectionId)) {
        jsonResponse(['success' => false, 'message' => 'The selected Department does not belong to the selected Faculty.'], 422);
    }

    // Batch: must belong to the same faculty + department. New students need an Active batch;
    // an existing student may keep the batch they already have even if it is no longer Active.
    if (!$batchId) {
        jsonResponse(['success' => false, 'message' => 'Please select a Batch. Create batches under Organization > Batches.'], 422);
    }
    $bq = $pdo->prepare('SELECT class_id, section_id, status FROM batches WHERE id = ?');
    $bq->execute([$batchId]);
    $batch = $bq->fetch();
    if (!$batch || (int) $batch['class_id'] !== $classId || (int) $batch['section_id'] !== $sectionId) {
        jsonResponse(['success' => false, 'message' => 'The selected Batch does not belong to the selected Faculty and Department.'], 422);
    }
    if ($batch['status'] !== 'Active') {
        $cur = 0;
        if ($id > 0) { $cq = $pdo->prepare('SELECT batch_id FROM students WHERE id = ?'); $cq->execute([$id]); $cur = (int) $cq->fetchColumn(); }
        if ($cur !== $batchId) jsonResponse(['success' => false, 'message' => 'This Batch is ' . $batch['status'] . '. Choose an Active batch.'], 422);
    }

    $dupStmt = $pdo->prepare('SELECT COUNT(*) FROM students WHERE student_id = ? AND id != ?');
    $dupStmt->execute([$studentId, $id]);
    if ((int) $dupStmt->fetchColumn() > 0) {
        fieldErrors(['student_id' => 'This Student ID is already in use.']);
    }

    try {
        $photoFilename = null;
        if ($id > 0) {
            $oldStmt = $pdo->prepare('SELECT photo FROM students WHERE id = ?');
            $oldStmt->execute([$id]);
            $oldPhoto = $oldStmt->fetchColumn();
            $photoFilename = handlePhotoUpload($_FILES['photo'] ?? [], UPLOAD_PATH_STUDENTS, $oldPhoto ?: null);
        } else {
            $photoFilename = handlePhotoUpload($_FILES['photo'] ?? [], UPLOAD_PATH_STUDENTS);
        }

        if ($id > 0) {
            $sql = 'UPDATE students SET student_id=?, student_name=?, gender=?, class_id=?, section_id=?, batch_id=?, status=?';
            $params = [$studentId, $studentName, $gender, $classId, $sectionId, $batchId, $status];
            if ($photoFilename) { $sql .= ', photo=?'; $params[] = $photoFilename; }
            $sql .= ' WHERE id=?';
            $params[] = $id;
            $pdo->prepare($sql)->execute($params);
            if ($ownUserId) $pdo->prepare('UPDATE users SET email = ? WHERE id = ?')->execute([$email, $ownUserId]);
            logActivity($pdo, currentUserId(), 'Student Updated', "Student ID: {$studentId}");
            jsonResponse(['success' => true, 'message' => 'Student updated successfully.']);
        } else {
            $voterPrefix = getSetting($pdo, 'voter_id_prefix', 'SNU26');
            $voterId = generateUniqueCode($pdo, 'students', 'voter_id', $voterPrefix, 50, 6);

            $pdo->beginTransaction();
            $insert = $pdo->prepare(
                'INSERT INTO students (voter_id, student_id, student_name, gender, class_id, section_id, batch_id, status, photo)
                 VALUES (?,?,?,?,?,?,?,?,?)'
            );
            $insert->execute([$voterId, $studentId, $studentName, $gender, $classId, $sectionId, $batchId, $status, $photoFilename]);
            $newId = (int) $pdo->lastInsertId();

            // Login account for the student (username = Student ID). It is NOT activated: the student
            // activates it with Sign Up (Student ID + this email -> email code -> own password).
            // Until then the password is a random value nobody knows.
            $defaultHash = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
            $userStmt = $pdo->prepare(
                'INSERT INTO users (username, email, password, role, status, must_change_password, activated_at) VALUES (?,?,?,?,?,0,NULL)'
            );
            $userStmt->execute([$studentId, $email, $defaultHash, 'student', $status]);
            $userId = (int) $pdo->lastInsertId();
            $pdo->prepare('UPDATE students SET user_id = ? WHERE id = ?')->execute([$userId, $newId]);

            $pdo->commit();
            logActivity($pdo, currentUserId(), 'Student Created', "Student ID: {$studentId}, Voter ID: {$voterId}");
            jsonResponse(['success' => true, 'message' => "Student added successfully. Voter ID: {$voterId}. The student activates the account with Sign Up on the login page (Student ID + {$email})."]);
        }
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Student save failed: ' . $e->getMessage());
        $msg = (int) $e->getCode() === 23000 ? 'This Student ID or email already exists.' : 'Could not save student. Please try again.';
        jsonResponse(['success' => false, 'message' => $msg], 422);
    }
}

if ($action === 'toggle') {
    $id = (int) ($_POST['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT status, student_id FROM students WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        jsonResponse(['success' => false, 'message' => 'Student not found.'], 404);
    }
    $newStatus = $row['status'] === 'Active' ? 'Inactive' : 'Active';
    $pdo->prepare('UPDATE students SET status = ? WHERE id = ?')->execute([$newStatus, $id]);
    $pdo->prepare('UPDATE users SET status = ? WHERE id = (SELECT user_id FROM students WHERE id = ?)')->execute([$newStatus, $id]);
    logActivity($pdo, currentUserId(), 'Student Status Changed', "Student ID: {$row['student_id']} -> {$newStatus}");
    jsonResponse(['success' => true, 'message' => "Student marked as {$newStatus}."]);
}

jsonResponse(['success' => false, 'message' => 'Unknown action.'], 400);
