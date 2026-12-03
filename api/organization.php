<?php
/**
 * Organization API — Faculties and Batches (Social Affairs Officer).
 * Storage: classes = faculties, batches = faculty + batch number/name.
 * (The system has no departments or semesters.)
 *
 * GET  ?entity=faculties|batches|lookups
 * POST entity=faculty|batch, action=save|delete
 */
require_once __DIR__ . '/../config/config.php';
header('Content-Type: application/json');
requireRole('admin');

$fail = fn(string $m, int $c = 422) => jsonResponse(['success' => false, 'message' => $m], $c);
$one = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };

// ======================= GET
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $entity = $_GET['entity'] ?? '';
    if ($entity === 'faculties') {
        jsonResponse(['data' => $pdo->query(
            "SELECT c.id, c.name, c.code, c.status,
                    (SELECT COUNT(*) FROM batches b WHERE b.class_id = c.id) AS batches,
                    (SELECT COUNT(*) FROM students s WHERE s.class_id = c.id) AS students,
                    (SELECT COUNT(*) FROM candidates cd WHERE cd.class_id = c.id) AS candidates
             FROM classes c ORDER BY c.name"
        )->fetchAll()]);
    }
    if ($entity === 'batches') {
        jsonResponse(['data' => $pdo->query(
            "SELECT b.id, b.batch_number, b.name, b.code, b.status, b.class_id AS faculty_id, c.name AS faculty,
                    (SELECT COUNT(*) FROM students st WHERE st.batch_id = b.id) AS students
             FROM batches b JOIN classes c ON c.id = b.class_id
             ORDER BY b.batch_number"
        )->fetchAll()]);
    }
    if ($entity === 'lookups') {
        jsonResponse([
            'faculties' => $pdo->query("SELECT id, name, code, status FROM classes ORDER BY name")->fetchAll(),
            'next_batch_number' => (int) $pdo->query('SELECT COALESCE(MAX(batch_number), 0) + 1 FROM batches')->fetchColumn(),
        ]);
    }
    $fail('Unknown entity.', 400);
}

// ======================= POST
requireCsrf();
$entity = $_POST['entity'] ?? '';
$action = $_POST['action'] ?? '';
$id = (int) ($_POST['id'] ?? 0);
$dup = fn(PDOException $e) => (int) ($e->errorInfo[1] ?? 0) === 1062;

// ---------- Faculties
if ($entity === 'faculty' && $action === 'save') {
    $name = trim(preg_replace('/\s+/', ' ', (string) ($_POST['name'] ?? '')));
    $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
    $status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
    if ($name === '' || $code === '') $fail('Faculty name and code are required.');
    if (!preg_match("/^[\\p{L}][\\p{L} &'.-]{1,99}$/u", $name)) $fail('Faculty name may contain letters, spaces and & only.');
    if (!preg_match('/^[A-Z]{1,10}$/', $code)) $fail('Faculty code must be 1-10 letters only (e.g. FCIT).');
    $errs = [];
    if ($one('SELECT COUNT(*) FROM classes WHERE name = ? AND id != ?', [$name, $id])) $errs['name'] = 'This Faculty name is already in use.';
    if ($one('SELECT COUNT(*) FROM classes WHERE code = ? AND id != ?', [$code, $id])) $errs['code'] = 'This Faculty code is already in use.';
    fieldErrors($errs);
    try {
        if ($id) {
            $old = $one('SELECT code FROM classes WHERE id = ?', [$id]);
            if ($old === false) $fail('Faculty not found.', 404);
            $pdo->prepare('UPDATE classes SET name = ?, code = ?, status = ? WHERE id = ?')->execute([$name, $code, $status, $id]);
            logActivity($pdo, currentUserId(), 'Faculty Updated', "{$name} ({$code})");
            jsonResponse(['success' => true, 'message' => 'Faculty updated.']);
        }
        $pdo->prepare('INSERT INTO classes (name, code, status) VALUES (?, ?, ?)')->execute([$name, $code, $status]);
        logActivity($pdo, currentUserId(), 'Faculty Added', "{$name} ({$code})");
        jsonResponse(['success' => true, 'message' => "Faculty '{$name}' added."]);
    } catch (PDOException $e) {
        if ($dup($e)) $fail('A faculty with this name or code already exists.');
        throw $e;
    }
}
if ($entity === 'faculty' && $action === 'delete') {
    $uses = (int) $one('SELECT (SELECT COUNT(*) FROM batches WHERE class_id = ?) + (SELECT COUNT(*) FROM students WHERE class_id = ?) + (SELECT COUNT(*) FROM candidates WHERE class_id = ?) + (SELECT COUNT(*) FROM attendance WHERE class_id = ?) + (SELECT COUNT(*) FROM attendance_taker_scopes WHERE class_id = ?)', [$id, $id, $id, $id, $id]);
    if ($uses) $fail('This faculty still has batches, students, attendance takers or records. Delete those first, or set it Inactive.');
    $pdo->prepare('DELETE FROM classes WHERE id = ?')->execute([$id]);
    logActivity($pdo, currentUserId(), 'Faculty Deleted', "#{$id}");
    jsonResponse(['success' => true, 'message' => 'Faculty deleted.']);
}

// ---------- Batches
if ($entity === 'batch' && $action === 'save') {
    $facultyId = (int) ($_POST['faculty_id'] ?? 0);
    $number = trim((string) ($_POST['batch_number'] ?? ''));
    $name = trim(preg_replace('/\s+/', ' ', (string) ($_POST['name'] ?? '')));
    $status = in_array($_POST['status'] ?? '', ['Active', 'Inactive', 'Closed'], true) ? $_POST['status'] : 'Active';
    $errs = [];
    if (!$facultyId || !$one('SELECT COUNT(*) FROM classes WHERE id = ?', [$facultyId])) $errs['faculty_id'] = 'Please select a faculty.';
    if (!ctype_digit($number) || (int) $number < 1 || (int) $number > 9999) $errs['batch_number'] = 'Batch Number must be a positive whole number (e.g. 1, 2, 3).';
    if ($name === '' || mb_strlen($name) > 30) $errs['name'] = 'Enter the Batch Name (max 30 characters).';
    fieldErrors($errs);
    // Batch numbers repeat in every faculty; the code carries the faculty code (SC-B8, EDO-B8).
    $code = $one('SELECT code FROM classes WHERE id = ?', [$facultyId]) . '-B' . (int) $number;
    if ($one('SELECT COUNT(*) FROM batches WHERE class_id = ? AND batch_number = ? AND id != ?', [$facultyId, (int) $number, $id])) fieldErrors(['batch_number' => "This faculty already has Batch {$number}."]);
    try {
        if ($id) {
            $cur = $one('SELECT class_id FROM batches WHERE id = ?', [$id]);
            if ($cur === false) $fail('Batch not found.', 404);
            // Students take their faculty from registration; a batch with students cannot move to another faculty.
            if ((int) $cur !== $facultyId && (int) $one('SELECT COUNT(*) FROM students WHERE batch_id = ?', [$id])) {
                $fail('This batch already has students, so its faculty cannot change. You can still change its name, number or status.');
            }
            $pdo->prepare('UPDATE batches SET class_id = ?, batch_number = ?, name = ?, code = ?, status = ? WHERE id = ?')
                ->execute([$facultyId, (int) $number, $name, $code, $status, $id]);
            logActivity($pdo, currentUserId(), 'Batch Updated', "{$name} ({$code})");
            jsonResponse(['success' => true, 'message' => 'Batch updated.']);
        }
        $pdo->prepare('INSERT INTO batches (class_id, batch_number, name, code, status) VALUES (?, ?, ?, ?, ?)')
            ->execute([$facultyId, (int) $number, $name, $code, $status]);
        logActivity($pdo, currentUserId(), 'Batch Added', "{$name} ({$code})");
        jsonResponse(['success' => true, 'message' => "Batch '{$name}' added with code {$code}."]);
    } catch (PDOException $e) {
        if ($dup($e)) $fail("This faculty already has Batch {$number}.");
        throw $e;
    }
}
if ($entity === 'batch' && $action === 'delete') {
    if ((int) $one('SELECT COUNT(*) FROM students WHERE batch_id = ?', [$id])) $fail('This batch has students. Move them to another batch first, or set the batch Closed.');
    $pdo->prepare('DELETE FROM batches WHERE id = ?')->execute([$id]);
    logActivity($pdo, currentUserId(), 'Batch Deleted', "#{$id}");
    jsonResponse(['success' => true, 'message' => 'Batch deleted.']);
}

$fail('Unknown action.', 400);
