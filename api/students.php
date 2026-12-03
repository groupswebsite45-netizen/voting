<?php
/**
 * Students CRUD API.
 * GET  ?action=list                -> {data:[...]} for DataTables
 * POST action=create|update|toggle|delete|renumber|mark_checked|set_password -> JSON {success,message}
 * Each listed student carries "issues": data the office still has to check/fix (Data Check filter):
 *   gender   - gender guessed at import, not confirmed yet
 *   phone_missing / phone_length / phone_not_hormuud - no valid 61/77 number (Sign Up cannot send the SMS)
 *   phone_shared - another student has the same number
 * A student is registered with: Student ID, Name, Gender, Faculty, Telephone, Batch.
 * The Voter ID is sequential (VSNUGM260001, ...). The picture is the default male / female image.
 */
require_once __DIR__ . '/../config/config.php';
header('Content-Type: application/json');
requireStaff();

$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

/** [codes[], "readable text"] of the data problems of one listed student. */
function studentIssues(array $r): array
{
    $codes = []; $text = [];
    if (empty($r['gender']) || !(int) $r['gender_checked']) { $codes[] = 'gender'; $text[] = 'Check gender (guessed from the name)'; }
    $p = (string) ($r['phone'] ?? '');
    if ($p === '') { $codes[] = 'phone_missing'; $text[] = 'No phone number'; }
    elseif (!preg_match('/^\d{9}$/', $p)) { $codes[] = 'phone_length'; $text[] = 'Phone has wrong length (' . $p . ')'; }
    elseif (!normalizePhone($p)) { $codes[] = 'phone_not_hormuud'; $text[] = 'Not a valid Hormuud number'; }
    if ($p !== '' && (int) ($r['phone_shared_with'] ?? 0) > 0) { $codes[] = 'phone_shared'; $text[] = 'Same phone as ' . (int) $r['phone_shared_with'] . ' other student(s)'; }
    return [$codes, implode('; ', $text)];
}

/** Digits of a typed phone as they would be stored (9-digit Hormuud form when possible). */
function phoneDigits(string $raw): string
{
    $d = preg_replace('/\D/', '', $raw);
    if (strlen($d) === 12 && str_starts_with($d, '252')) $d = substr($d, 3);
    if (strlen($d) === 10 && $d[0] === '0') $d = substr($d, 1);
    return $d;
}

// Live check while typing in the Register / Edit form: ?action=check&field=student_id|phone&value=&id=
if ($action === 'check' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $field = $_GET['field'] ?? '';
    $value = trim((string) ($_GET['value'] ?? ''));
    $id = (int) ($_GET['id'] ?? 0);
    $own = ['user_id' => 0, 'phone' => null];
    if ($id > 0) {
        $q = $pdo->prepare('SELECT s.user_id, u.phone FROM students s LEFT JOIN users u ON u.id = s.user_id WHERE s.id = ?');
        $q->execute([$id]);
        $own = $q->fetch() ?: $own;
    }
    $ok = fn() => jsonResponse(['ok' => true]);
    $bad = fn(string $m) => jsonResponse(['ok' => false, 'message' => $m]);
    if ($value === '') $ok();
    if ($field === 'student_id') {
        $sid = strtoupper($value);
        if (!preg_match('/^[A-Z0-9\/-]{2,30}$/', $sid)) $bad('Use only letters, numbers, - or / (up to 30 characters).');
        $q = $pdo->prepare('SELECT student_name FROM students WHERE student_id = ? AND id != ? LIMIT 1');
        $q->execute([$sid, $id]);
        if (($name = $q->fetchColumn()) !== false) $bad("This Student ID already exists ({$name}).");
        $q = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ? AND id != ?');
        $q->execute([$sid, (int) $own['user_id']]);
        if ((int) $q->fetchColumn() > 0) $bad('This Student ID is already used as a login name.');
        $ok();
    }
    if ($field === 'phone') {
        $typed = phoneDigits($value);
        $phone = normalizePhone($typed);
        if (!$phone) {
            if ($id > 0 && $typed !== '' && $typed === (string) $own['phone']) $ok();   // imported number kept unchanged
            if (strlen($typed) < 9) $ok();                                                // still typing
            $bad('Enter a valid telephone number.');
        }
        $q = $pdo->prepare("SELECT s.student_id, s.student_name FROM users u JOIN students s ON s.user_id = u.id
                            WHERE u.phone = ? AND u.id <> ? AND u.role = 'student' LIMIT 1");
        $q->execute([$phone, (int) $own['user_id']]);
        if ($o = $q->fetch()) {
            if ($id > 0 && $phone === (string) $own['phone']) $ok();
            $bad("This phone number already exists (student {$o['student_id']} - {$o['student_name']}).");
        }
        $q = $pdo->prepare("SELECT COUNT(*) FROM users WHERE phone = ? AND role = 'admin'");
        $q->execute([$phone]);
        if ((int) $q->fetchColumn() > 0) $bad('This phone number belongs to a Social Affairs Officer account.');
        $ok();
    }
    jsonResponse(['ok' => true]);
}

if ($action === 'list' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $election = getCurrentElection($pdo);
    $eid = $election ? (int) $election['id'] : 0;
    $ballot = $eid ? electionBallotSize($pdo, $eid) : 0;
    $stmt = $pdo->prepare(
        "SELECT s.id, s.voter_id, s.student_id, s.student_name, s.gender, s.gender_checked, s.photo, s.status, u.phone, u.activated_at,
                (SELECT COUNT(*) FROM users u2 WHERE u2.phone = u.phone AND u2.id <> u.id AND u.phone <> '') AS phone_shared_with,
                c.name AS class_name, s.class_id,
                s.batch_id, b.code AS batch_code, b.name AS batch_name,
                (SELECT a.status FROM attendance a WHERE a.student_id = s.id AND a.attendance_date = CURDATE() ORDER BY a.id DESC LIMIT 1) AS attendance,
                (SELECT COUNT(*) FROM votes v WHERE v.student_id = s.id AND v.election_id = ?) AS vote_count,
                (SELECT MAX(v.voted_at) FROM votes v WHERE v.student_id = s.id AND v.election_id = ?) AS voted_at
         FROM students s
         JOIN classes c ON c.id = s.class_id
         LEFT JOIN batches b ON b.id = s.batch_id
         LEFT JOIN users u ON u.id = s.user_id
         ORDER BY s.created_at DESC, s.id DESC"
    );
    $stmt->execute([$eid, $eid]);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) {
        $r['attendance'] = $r['attendance'] ?: 'Not Marked';
        $r['batch_label'] = $r['batch_id'] ? $r['batch_code'] . ' - ' . $r['batch_name'] : 'No batch';
        $r['voting_status'] = studentVotingStatus($r['status'], $r['attendance'], (int) $r['vote_count'], $ballot);
        [$r['issues'], $r['issue_text']] = studentIssues($r);
        $r['photo_url'] = studentPhotoUrl($r['photo'], $r['gender']);
    }
    unset($r);
    jsonResponse(['data' => $rows]);
}


if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}
requireCsrf();

// The Chairperson may only correct a student's phone number and gender ("update" + "Gender OK");
// everything else (register, delete, activate, renumber, other fields) is for the Social Affairs Officer.
$isChairEdit = currentRole() !== 'admin';
if ($isChairEdit && !in_array($action, ['update', 'mark_checked'], true)) requireOfficerAction();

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
    $studentId = strtoupper(trim($_POST['student_id'] ?? ''));
    $studentName = preg_replace('/\s+/', ' ', trim($_POST['student_name'] ?? ''));
    $classId = (int) ($_POST['class_id'] ?? 0);
    $batchId = (int) ($_POST['batch_id'] ?? 0);
    $phoneTyped = phoneDigits((string) ($_POST['phone'] ?? ''));
    $phone = normalizePhone($phoneTyped);
    $gender = $_POST['gender'] ?? '';

    // Chairperson: keep Student ID, name, faculty and batch exactly as they are; only phone + gender change.
    if ($isChairEdit) {
        $keep = $pdo->prepare('SELECT student_id, student_name, class_id, batch_id FROM students WHERE id = ?');
        $keep->execute([$id]);
        $k = $keep->fetch();
        if ($action !== 'update' || !$k) jsonResponse(['success' => false, 'message' => 'Student not found.'], 404);
        [$studentId, $studentName, $classId, $batchId] = [$k['student_id'], $k['student_name'], (int) $k['class_id'], (int) $k['batch_id']];
    }

    $errs = [];
    if ($studentId === '' || !preg_match('/^[A-Z0-9\/-]{2,30}$/', $studentId)) $errs['student_id'] = 'Enter the Student ID (letters, numbers, - or /, up to 30 characters).';
    if ($studentName === '' || mb_strlen($studentName) > 100) $errs['student_name'] = 'Enter the student name (max 100 characters).';
    if (!in_array($gender, ['Male', 'Female'], true)) $errs['gender'] = 'Select the gender (Male or Female).';
    if (!$classId) $errs['class_id'] = 'Select the faculty.';
    if (!$batchId) $errs['batch_id'] = 'Select the batch. No batch yet? Create one under Organization > Batches.';
    $ownUserId = 0;
    $current = null;
    if ($id > 0) {
        $cq = $pdo->prepare('SELECT s.user_id, s.batch_id, u.phone FROM students s LEFT JOIN users u ON u.id = s.user_id WHERE s.id = ?');
        $cq->execute([$id]);
        $current = $cq->fetch();
        if (!$current) jsonResponse(['success' => false, 'message' => 'Student not found.'], 404);
        $ownUserId = (int) $current['user_id'];
    }
    // A new number must be a valid 61/77 number. An imported number that is not valid yet may be kept
    // unchanged, so the office can fix other details first (it stays in the Data Check list).
    if (!$phone) {
        if ($current && $phoneTyped !== '' && $phoneTyped === (string) $current['phone']) $phone = $phoneTyped;
        else $errs['phone'] = PHONE_RULE;
    }
    fieldErrors($errs);

    // One Student ID and one phone per student (red messages under the fields).
    $sidq = $pdo->prepare('SELECT COUNT(*) FROM students WHERE student_id = ? AND id != ?');
    $sidq->execute([$studentId, $id]);
    if ((int) $sidq->fetchColumn() > 0) $errs['student_id'] = 'This Student ID is already in use.';
    $uq = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ? AND id != ?');
    $uq->execute([$studentId, $ownUserId]);
    if (!isset($errs['student_id']) && (int) $uq->fetchColumn() > 0) $errs['student_id'] = 'This Student ID is already used as a login name.';
    // One phone per student: the Sign Up / Forgot Password code goes to it, so whoever holds a shared
    // phone could activate every account on it. A new student, or a changed number, must use a number
    // no other student has. (Imported students who already share a number keep it until the office
    // fixes it; they are listed under Data Check -> "Same phone shared".)
    $sharedBy = 0;
    $phoneChanged = !$current || $phone !== (string) $current['phone'];
    $shq = $pdo->prepare("SELECT s.student_id, s.student_name FROM users u JOIN students s ON s.user_id = u.id
                          WHERE u.phone = ? AND u.id <> ? AND u.role = 'student' LIMIT 1");
    $shq->execute([$phone, $ownUserId]);
    if ($other = $shq->fetch()) {
        if ($phoneChanged) $errs['phone'] = "This phone number is already used by student {$other['student_id']} ({$other['student_name']}).";
        else $sharedBy = 1;
    }
    $adminPhone = $pdo->prepare("SELECT COUNT(*) FROM users WHERE phone = ? AND role = 'admin'");
    $adminPhone->execute([$phone]);
    if ((int) $adminPhone->fetchColumn() > 0) $errs['phone'] = 'This phone number belongs to a Social Affairs Officer account.';

    // The batch must belong to the chosen faculty.
    $bq = $pdo->prepare('SELECT class_id, status FROM batches WHERE id = ?');
    $bq->execute([$batchId]);
    $batch = $bq->fetch();
    if (!$batch) {
        $errs['batch_id'] = 'Select a valid batch.';
    } elseif ((int) $batch['class_id'] !== $classId) {
        $errs['batch_id'] = 'This batch does not belong to the selected faculty.';
    } elseif ($batch['status'] !== 'Active' && (!$current || (int) $current['batch_id'] !== $batchId)) {
        $errs['batch_id'] = 'This batch is ' . $batch['status'] . '. Choose an Active batch.';
    }
    fieldErrors($errs);

    try {
        if ($id > 0) {
            $pdo->beginTransaction();
            // Saving the form confirms the gender the office chose.
            $pdo->prepare('UPDATE students SET student_id = ?, student_name = ?, gender = ?, gender_checked = 1, class_id = ?, batch_id = ? WHERE id = ?')
                ->execute([$studentId, $studentName, $gender, $classId, $batchId, $id]);
            if ($ownUserId) $pdo->prepare('UPDATE users SET username = ?, phone = ? WHERE id = ?')->execute([$studentId, $phone, $ownUserId]);
            $pdo->commit();
            logActivity($pdo, currentUserId(), 'Student Updated', "Student ID: {$studentId}");
            jsonResponse(['success' => true, 'message' => 'Student updated successfully.' . ($sharedBy ? " Note: another student still uses the same phone number (Data Check)." : '')]);
        }

        // New student: Active, sequential Voter ID, login account that is activated later with Sign Up.
        $pdo->beginTransaction();
        $defaultHash = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
        $pdo->prepare("INSERT INTO users (username, phone, password, role, status, must_change_password, activated_at) VALUES (?, ?, ?, 'student', 'Active', 0, NULL)")
            ->execute([$studentId, $phone, $defaultHash]);
        $userId = (int) $pdo->lastInsertId();
        $insert = $pdo->prepare("INSERT INTO students (voter_id, student_id, student_name, gender, class_id, batch_id, status, user_id) VALUES (?, ?, ?, ?, ?, ?, 'Active', ?)");
        $voterId = '';
        for ($try = 0; $try < 5; $try++) {          // two officers saving at the same moment -> take the next number
            $voterId = nextVoterId($pdo);
            try { $insert->execute([$voterId, $studentId, $studentName, $gender, $classId, $batchId, $userId]); break; }
            catch (PDOException $e) { if ($try === 4 || stripos($e->getMessage(), 'uq_students_voter_id') === false) throw $e; }
        }
        $pdo->commit();
        logActivity($pdo, currentUserId(), 'Student Created', "Student ID: {$studentId}, Voter ID: {$voterId}");
        jsonResponse(['success' => true, 'message' => "Student registered. Voter ID: {$voterId}. The student activates the account with Sign Up (Student ID; the code goes by SMS to " . formatPhone($phone) . ').' . ($sharedBy ? " Note: another student still uses the same phone number (Data Check)." : ''), 'voter_id' => $voterId]);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Student save failed: ' . $e->getMessage());
        $msg = (int) $e->getCode() === 23000 ? 'This Student ID or phone number already exists.' : 'Could not save the student. Please try again.';
        jsonResponse(['success' => false, 'message' => $msg], 422);
    }
}

// "Gender OK": the office confirms the gender guessed at import is correct.
if ($action === 'mark_checked') {
    $id = (int) ($_POST['id'] ?? 0);
    $s = $pdo->prepare('SELECT student_id FROM students WHERE id = ?');
    $s->execute([$id]);
    $sid = $s->fetchColumn();
    if ($sid === false) jsonResponse(['success' => false, 'message' => 'Student not found.'], 404);
    $pdo->prepare('UPDATE students SET gender_checked = 1 WHERE id = ?')->execute([$id]);
    logActivity($pdo, currentUserId(), 'Student Gender Checked', "Student ID: {$sid}");
    jsonResponse(['success' => true, 'message' => 'Gender confirmed.']);
}

// Give every student a new Voter ID so each batch gets one block of consecutive numbers
// (ordered by faculty, batch, then Student ID). Not allowed once any vote exists (votes keep the Voter ID).
if ($action === 'renumber') {
    if ((int) $pdo->query('SELECT COUNT(*) FROM votes')->fetchColumn() > 0) {
        jsonResponse(['success' => false, 'message' => 'Voter IDs cannot be renumbered after voting has started.'], 422);
    }
    $rows = $pdo->query(
        "SELECT s.id FROM students s LEFT JOIN batches b ON b.id = s.batch_id
         LEFT JOIN classes c ON c.id = s.class_id
         ORDER BY c.code, b.batch_number IS NULL, b.batch_number, s.student_name, s.student_id"
    )->fetchAll(PDO::FETCH_COLUMN);
    $prefix = voterIdPrefix($pdo);
    $pdo->beginTransaction();
    try {
        $tmp = $pdo->prepare('UPDATE students SET voter_id = ? WHERE id = ?');
        foreach ($rows as $sid) $tmp->execute(['TMP' . $sid, $sid]);          // free the numbers first (unique key)
        foreach ($rows as $i => $sid) $tmp->execute([$prefix . str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT), $sid]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('Voter ID renumber failed: ' . $e->getMessage());
        jsonResponse(['success' => false, 'message' => 'Could not renumber the Voter IDs.'], 500);
    }
    logActivity($pdo, currentUserId(), 'Voter IDs Renumbered', count($rows) . ' students');
    jsonResponse(['success' => true, 'message' => count($rows) . ' students renumbered: ' . $prefix . '0001 to ' . $prefix . str_pad((string) count($rows), 4, '0', STR_PAD_LEFT) . ', batch by batch.']);
}

// Social Affairs Officer sets (or resets) a student's password: 5 digits, the account is ready to log in at once.
if ($action === 'set_password') {
    $id = (int) ($_POST['id'] ?? 0);
    $pw = trim((string) ($_POST['password'] ?? ''));
    $s = $pdo->prepare('SELECT s.student_id, s.user_id FROM students s WHERE s.id = ?');
    $s->execute([$id]);
    $row = $s->fetch();
    if (!$row || !$row['user_id']) jsonResponse(['success' => false, 'message' => 'Student not found.'], 404);
    if ($problem = studentPasswordProblem($pw)) {
        jsonResponse(['success' => false, 'message' => $problem, 'errors' => ['password' => $problem]], 422);
    }
    $pdo->prepare('UPDATE users SET password = ?, activated_at = COALESCE(activated_at, NOW()), must_change_password = 0,
                   failed_attempts = 0, locked_until = NULL WHERE id = ? AND role = "student"')
        ->execute([password_hash($pw, PASSWORD_DEFAULT), $row['user_id']]);
    $pdo->prepare('DELETE FROM remember_tokens WHERE user_id = ?')->execute([$row['user_id']]);   // log out other devices
    logActivity($pdo, currentUserId(), 'Student Password Set', "Student ID: {$row['student_id']}");
    jsonResponse(['success' => true, 'message' => "Password set for {$row['student_id']}. The student can log in now."]);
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
