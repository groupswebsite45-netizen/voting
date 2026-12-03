<?php
/**
 * Candidates CRUD API.
 * GET  ?action=list                 -> {data:[...]}
 * GET  ?action=students              -> active students for the "select student" dropdown
 * GET  ?action=elections             -> elections for the dropdown
 * POST action=create|update|toggle
 */
require_once __DIR__ . '/../config/config.php';
header('Content-Type: application/json');
requireStaff();

$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

if ($action === 'list' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = $pdo->query(
        "SELECT cd.id, cd.candidate_id, st.student_id AS student_code, st.voter_id, su.phone, cd.candidate_name, cd.gender, cd.position, cd.platform, cd.candidate_profile, cd.status, cd.photo, cd.student_id, cd.election_id, cd.position_id,
                c.name AS class_name, cd.class_id,
                e.election_name, pos.name AS position_name, COALESCE(CONCAT(b.code, ' - ', b.name), 'No batch') AS batch_label
         FROM candidates cd
         JOIN students st ON st.id = cd.student_id
         LEFT JOIN users su ON su.id = st.user_id
         LEFT JOIN batches b ON b.id = st.batch_id
         JOIN classes c ON c.id = cd.class_id
         JOIN elections e ON e.id = cd.election_id
         JOIN positions pos ON pos.id = cd.position_id
         ORDER BY cd.created_at DESC"
    )->fetchAll();
    jsonResponse(['data' => $rows]);
}

if ($action === 'lookup' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $code = trim($_GET['student_code'] ?? '');
    $stmt = $pdo->prepare(
        "SELECT s.id, s.student_id, s.student_name, s.gender, s.class_id, s.status,
                c.name AS class_name, COALESCE(CONCAT(b.code, ' - ', b.name), 'No batch') AS batch_label, u.phone
         FROM students s JOIN classes c ON c.id = s.class_id
         LEFT JOIN batches b ON b.id = s.batch_id
         LEFT JOIN users u ON u.id = s.user_id
         WHERE s.student_id = ?"
    );
    $stmt->execute([$code]);
    $student = $stmt->fetch();
    if (!$student) {
        jsonResponse(['success' => false, 'message' => 'No student found with this Student ID.']);
    }
    if ($student['status'] !== 'Active') {
        jsonResponse(['success' => false, 'message' => 'This student is inactive and cannot be a candidate.']);
    }
    if (isActiveChairStudent($pdo, (int) $student['id'])) {
        jsonResponse(['success' => false, 'message' => 'This student is a Chairperson of the Election Committee and cannot be a candidate (conflict of interest).']);
    }
    jsonResponse(['success' => true, 'student' => $student]);
}

if ($action === 'positions' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $electionId = (int) ($_GET['election_id'] ?? 0);
    if ($electionId) {
        $stmt = $pdo->prepare(
            "SELECT p.id, p.name FROM positions p JOIN election_positions ep ON ep.position_id = p.id AND ep.election_id = ?
             WHERE p.status = 'Active' ORDER BY p.priority, p.name"
        );
        $stmt->execute([$electionId]);
        jsonResponse(['data' => $stmt->fetchAll()]);
    }
    $rows = $pdo->query("SELECT id, name FROM positions WHERE status='Active' ORDER BY priority, name")->fetchAll();
    jsonResponse(['data' => $rows]);
}

if ($action === 'students' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = $pdo->query(
        "SELECT s.id, s.student_id, s.student_name, s.gender, s.class_id, c.name AS class_name
         FROM students s JOIN classes c ON c.id=s.class_id
         WHERE s.status = 'Active' ORDER BY s.student_name"
    )->fetchAll();
    jsonResponse(['data' => $rows]);
}

if ($action === 'elections' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = $pdo->query("SELECT id, election_name, status FROM elections ORDER BY created_at DESC")->fetchAll();
    jsonResponse(['data' => $rows]);
}


if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}
requireCsrf();

if ($action === 'create' || $action === 'update') {
    $id = (int) ($_POST['id'] ?? 0);
    $studentId = (int) ($_POST['student_id'] ?? 0);
    $studentCode = trim($_POST['student_code'] ?? '');
    if ($studentCode !== '') {
        $codeStmt = $pdo->prepare('SELECT id FROM students WHERE student_id = ?');
        $codeStmt->execute([$studentCode]);
        $studentId = (int) $codeStmt->fetchColumn();
        if (!$studentId) {
            jsonResponse(['success' => false, 'message' => 'No student found with this Student ID.'], 422);
        }
    }
    $electionId = (int) ($_POST['election_id'] ?? 0);
    $positionId = (int) ($_POST['position_id'] ?? 0);
    $status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
    $platform = trim($_POST['platform'] ?? '');
    $gender = $_POST['gender'] ?? '';
    $formName = trim($_POST['candidate_name'] ?? '');
    $formClassId = (int) ($_POST['class_id'] ?? 0);

    if (!$studentId || !$electionId || !$positionId) {
        jsonResponse(['success' => false, 'message' => 'Please enter a valid Student ID and choose an election and a position.'], 422);
    }

    if (!in_array($gender, ['Male', 'Female'], true)) {
        jsonResponse(['success' => false, 'message' => 'Please select a gender (Male or Female).'], 422);
    }

    $posStmt = $pdo->prepare("SELECT name FROM positions WHERE id = ? AND status = 'Active'");
    $posStmt->execute([$positionId]);
    $positionName = $posStmt->fetchColumn();
    if ($positionName === false) {
        jsonResponse(['success' => false, 'message' => 'Please choose a valid position.'], 422);
    }

    $assigned = $pdo->prepare('SELECT COUNT(*) FROM election_positions WHERE election_id = ? AND position_id = ?');
    $assigned->execute([$electionId, $positionId]);
    if (!(int) $assigned->fetchColumn()) {
        jsonResponse(['success' => false, 'message' => 'This position is not assigned to the selected election.'], 422);
    }

    $stStmt = $pdo->prepare('SELECT * FROM students WHERE id = ? AND status = "Active"');
    $stStmt->execute([$studentId]);
    $student = $stStmt->fetch();
    if (!$student) {
        jsonResponse(['success' => false, 'message' => 'Selected student was not found or is inactive.'], 422);
    }

    if (isActiveChairStudent($pdo, $studentId)) {
        jsonResponse(['success' => false, 'message' => 'This student is a Chairperson of the Election Committee and cannot be a candidate (conflict of interest).'], 422);
    }

    $dupStmt = $pdo->prepare('SELECT COUNT(*) FROM candidates WHERE student_id = ? AND election_id = ? AND id != ?');
    $dupStmt->execute([$studentId, $electionId, $id]);
    if ((int) $dupStmt->fetchColumn() > 0) {
        fieldErrors(['student_code' => 'This student is already a candidate in this election.']);
    }

    // Candidate details default to the student's record but can be edited.
    $candidateName = $formName !== '' ? $formName : $student['student_name'];
    $candClassId = $formClassId ?: (int) $student['class_id'];
    $fc = $pdo->prepare('SELECT COUNT(*) FROM classes WHERE id = ?');
    $fc->execute([$candClassId]);
    if (!(int) $fc->fetchColumn()) {
        jsonResponse(['success' => false, 'message' => 'Please select a valid Faculty.'], 422);
    }

    try {
        $photoFilename = null;
        $oldProfile = null;
        if ($id > 0) {
            $oldStmt = $pdo->prepare('SELECT photo, candidate_profile FROM candidates WHERE id = ?');
            $oldStmt->execute([$id]);
            $old = $oldStmt->fetch() ?: ['photo' => null, 'candidate_profile' => null];
            $oldProfile = $old['candidate_profile'];
            $photoFilename = handlePhotoUpload($_FILES['photo'] ?? [], UPLOAD_PATH_CANDIDATES, $old['photo'] ?: null);
        } else {
            $photoFilename = handlePhotoUpload($_FILES['photo'] ?? [], UPLOAD_PATH_CANDIDATES);
        }

        // Uploaded image wins; otherwise keep a custom image, or follow the gender default.
        if ($photoFilename && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $profile = 'uploads/candidates/' . $photoFilename;
        } elseif ($id > 0 && $oldProfile && !str_starts_with($oldProfile, 'img/candidate_')) {
            $profile = $oldProfile;
        } else {
            $profile = defaultCandidateProfile($gender);
        }

        if ($id > 0) {
            $sql = 'UPDATE candidates SET candidate_name=?, gender=?, class_id=?, position_id=?, position=?, status=?, platform=?, candidate_profile=?';
            $params = [$candidateName, $gender, $candClassId, $positionId, $positionName, $status, $platform, $profile];
            if ($photoFilename) { $sql .= ', photo=?'; $params[] = $photoFilename; }
            $sql .= ' WHERE id=?';
            $params[] = $id;
            $pdo->prepare($sql)->execute($params);
            logActivity($pdo, currentUserId(), 'Candidate Updated', "Candidate #{$id}");
            jsonResponse(['success' => true, 'message' => 'Candidate updated successfully.']);
        } else {
            $candidateId = generateUniqueCode($pdo, 'candidates', 'candidate_id', getSetting($pdo, 'candidate_id_prefix', 'SNUC26'));

            $pdo->beginTransaction();
            $insert = $pdo->prepare(
                'INSERT INTO candidates (candidate_id, student_id, election_id, position_id, position, candidate_name, gender, class_id, photo, candidate_profile, platform, status)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $insert->execute([
                $candidateId, $studentId, $electionId, $positionId, $positionName, $candidateName, $gender,
                $candClassId, $photoFilename, $profile, $platform, $status,
            ]);

            $pdo->commit();
            logActivity($pdo, currentUserId(), 'Candidate Created', "Candidate ID: {$candidateId}");

            // SMS notice to the new candidate (only when registered, never on Edit; the officer can untick it).
            $sms = 'off'; $smsNote = '';
            if (!empty($_POST['notify_sms'])) {
                $ph = $pdo->prepare('SELECT phone FROM users WHERE id = ?');
                $ph->execute([(int) $student['user_id']]);
                $phone = normalizePhone((string) $ph->fetchColumn());
                if (!$phone) {
                    $sms = 'no_phone'; $smsNote = ' SMS lama dirin: ardaygan lambar telephone sax ah ma laha.';
                } else {
                    $text = smsWithName($candidateName, fn(string $n) => 'Guddiga Doorashada NAJUSGM: ' . ($n !== '' ? $n . ', w' : 'W')
                        . "axaa laguu diiwaangeliyay musharax jagada {$positionName}. Candidate ID: {$candidateId}. Mahadsanid.");
                    if (sendSms($pdo, $phone, $text)) {
                        $sms = smsMode() === 'test' ? 'test' : 'sent';
                        $smsNote = $sms === 'test' ? ' SMS (test mode) waa la kaydiyay.' : ' SMS ogeysiis ah ayaa loo diray ' . formatPhone($phone) . '.';
                        logActivity($pdo, currentUserId(), 'Candidate SMS', "Candidate ID: {$candidateId} -> {$phone}");
                    } else {
                        $sms = 'failed'; $smsNote = ' SMS lama diri karin: ' . smsLastError();
                    }
                }
            }
            jsonResponse(['success' => true, 'sms' => $sms, 'message' => "Candidate added successfully. Candidate ID: {$candidateId}." . $smsNote]);
        }
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Candidate save failed: ' . $e->getMessage());
        $msg = (int) $e->getCode() === 23000 ? 'This candidate already exists.' : 'Could not save candidate. Please try again.';
        jsonResponse(['success' => false, 'message' => $msg], 422);
    }
}

if ($action === 'toggle') {
    $id = (int) ($_POST['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT status, candidate_id FROM candidates WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) {
        jsonResponse(['success' => false, 'message' => 'Candidate not found.'], 404);
    }
    $newStatus = $row['status'] === 'Active' ? 'Inactive' : 'Active';
    $pdo->prepare('UPDATE candidates SET status = ? WHERE id = ?')->execute([$newStatus, $id]);
    logActivity($pdo, currentUserId(), 'Candidate Status Changed', "Candidate ID: {$row['candidate_id']} -> {$newStatus}");
    jsonResponse(['success' => true, 'message' => "Candidate marked as {$newStatus}."]);
}

jsonResponse(['success' => false, 'message' => 'Unknown action.'], 400);
