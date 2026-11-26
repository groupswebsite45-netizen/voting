<?php
/**
 * Organization API — Faculties, Departments, Batches (Social Affairs Officer).
 * Storage: classes = faculties, sections = departments (linked to ONE faculty
 * through class_sections), batches = faculty + department + semester.
 *
 * GET  ?entity=faculties|departments|batches|lookups
 * POST entity=faculty|department|batch, action=save|delete
 */
require_once __DIR__ . '/../config/config.php';
header('Content-Type: application/json');
requireRole('admin');

$fail = fn(string $m, int $c = 422) => jsonResponse(['success' => false, 'message' => $m], $c);
$one = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); };

/** Faculty that a department belongs to (via class_sections). */
function departmentFaculty(PDO $pdo, int $sectionId): ?int
{
    $s = $pdo->prepare('SELECT class_id FROM class_sections WHERE section_id = ? LIMIT 1');
    $s->execute([$sectionId]);
    return ($v = $s->fetchColumn()) ? (int) $v : null;
}

/** Next department code of a faculty: faculty code + running 2-digit number (FCIT01, FCIT02, …). */
function nextDepartmentCode(PDO $pdo, int $facultyId): string
{
    $s = $pdo->prepare('SELECT code FROM classes WHERE id = ?');
    $s->execute([$facultyId]);
    $fc = (string) $s->fetchColumn();
    $s = $pdo->prepare("SELECT MAX(CAST(SUBSTRING(sec.code, ?) AS UNSIGNED)) FROM sections sec JOIN class_sections cs ON cs.section_id = sec.id WHERE cs.class_id = ? AND sec.code LIKE ?");
    $s->execute([strlen($fc) + 1, $facultyId, $fc . '%']);
    $next = (int) $s->fetchColumn() + 1;
    $chk = $pdo->prepare('SELECT COUNT(*) FROM sections WHERE code = ?');
    do { $code = $fc . str_pad((string) $next++, 2, '0', STR_PAD_LEFT); $chk->execute([$code]); } while ((int) $chk->fetchColumn() > 0);
    return $code;
}

// ======================= GET
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $entity = $_GET['entity'] ?? '';
    if ($entity === 'faculties') {
        jsonResponse(['data' => $pdo->query(
            "SELECT c.id, c.name, c.code, c.status,
                    (SELECT COUNT(*) FROM class_sections cs WHERE cs.class_id = c.id) AS departments,
                    (SELECT COUNT(*) FROM batches b WHERE b.class_id = c.id) AS batches,
                    (SELECT COUNT(*) FROM students s WHERE s.class_id = c.id) AS students,
                    (SELECT COUNT(*) FROM candidates cd WHERE cd.class_id = c.id) AS candidates
             FROM classes c ORDER BY c.name"
        )->fetchAll()]);
    }
    if ($entity === 'departments') {
        jsonResponse(['data' => $pdo->query(
            "SELECT s.id, s.name, s.code, s.status, c.id AS faculty_id, c.name AS faculty, c.code AS faculty_code,
                    (SELECT COUNT(*) FROM batches b WHERE b.section_id = s.id) AS batches,
                    (SELECT COUNT(*) FROM students st WHERE st.section_id = s.id) AS students
             FROM sections s JOIN class_sections cs ON cs.section_id = s.id JOIN classes c ON c.id = cs.class_id
             ORDER BY c.name, s.code"
        )->fetchAll()]);
    }
    if ($entity === 'batches') {
        jsonResponse(['data' => $pdo->query(
            "SELECT b.id, b.batch_number, b.name, b.code, b.status, b.class_id AS faculty_id, b.section_id AS department_id, b.semester_id,
                    c.name AS faculty, s.name AS department, sm.name AS semester,
                    (SELECT COUNT(*) FROM students st WHERE st.batch_id = b.id) AS students
             FROM batches b JOIN classes c ON c.id = b.class_id JOIN sections s ON s.id = b.section_id JOIN semesters sm ON sm.id = b.semester_id
             ORDER BY b.batch_number"
        )->fetchAll()]);
    }
    if ($entity === 'lookups') {
        jsonResponse([
            'faculties' => $pdo->query("SELECT id, name, code, status FROM classes ORDER BY name")->fetchAll(),
            'departments' => $pdo->query("SELECT s.id, s.name, s.code, s.status, cs.class_id AS faculty_id FROM sections s JOIN class_sections cs ON cs.section_id = s.id ORDER BY s.name")->fetchAll(),
            'semesters' => $pdo->query("SELECT id, name FROM semesters WHERE status = 'Active' ORDER BY sort_order")->fetchAll(),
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
            jsonResponse(['success' => true, 'message' => 'Faculty updated.' . ($old !== $code ? ' Existing department codes keep their old prefix.' : '')]);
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
    $uses = (int) $one('SELECT (SELECT COUNT(*) FROM class_sections WHERE class_id = ?) + (SELECT COUNT(*) FROM batches WHERE class_id = ?) + (SELECT COUNT(*) FROM students WHERE class_id = ?) + (SELECT COUNT(*) FROM candidates WHERE class_id = ?) + (SELECT COUNT(*) FROM attendance WHERE class_id = ?)', [$id, $id, $id, $id, $id]);
    if ($uses) $fail('This faculty still has departments, batches, students or records. Delete those first, or set it Inactive.');
    $pdo->prepare('DELETE FROM classes WHERE id = ?')->execute([$id]);
    logActivity($pdo, currentUserId(), 'Faculty Deleted', "#{$id}");
    jsonResponse(['success' => true, 'message' => 'Faculty deleted.']);
}

// ---------- Departments
if ($entity === 'department' && $action === 'save') {
    $name = trim(preg_replace('/\s+/', ' ', (string) ($_POST['name'] ?? '')));
    $facultyId = (int) ($_POST['faculty_id'] ?? 0);
    $status = in_array($_POST['status'] ?? '', ['Active', 'Inactive', 'Closed'], true) ? $_POST['status'] : 'Active';
    if ($name === '' || mb_strlen($name) > 100) $fail('Please enter a department name (max 100 characters).');
    if (!$one('SELECT COUNT(*) FROM classes WHERE id = ?', [$facultyId])) $fail('Please select a faculty.');
    if ($one('SELECT COUNT(*) FROM sections WHERE name = ? AND id != ?', [$name, $id])) fieldErrors(['name' => 'This Department name is already in use.']);
    try {
        if ($id) {
            $current = departmentFaculty($pdo, $id);
            if ($current === null) $fail('Department not found.', 404);
            if ($current !== $facultyId) {
                $busy = (int) $one('SELECT (SELECT COUNT(*) FROM students WHERE section_id = ?) + (SELECT COUNT(*) FROM batches WHERE section_id = ?) + (SELECT COUNT(*) FROM candidates WHERE section_id = ?)', [$id, $id, $id]);
                if ($busy) $fail('This department already has students or batches, so it cannot move to another faculty.');
            }
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE sections SET name = ?, status = ? WHERE id = ?')->execute([$name, $status, $id]);
            if ($current !== $facultyId) {
                $pdo->prepare('UPDATE class_sections SET class_id = ? WHERE section_id = ?')->execute([$facultyId, $id]);
                $pdo->prepare('UPDATE sections SET code = ? WHERE id = ?')->execute([nextDepartmentCode($pdo, $facultyId), $id]);
            }
            $pdo->commit();
            logActivity($pdo, currentUserId(), 'Department Updated', "{$name}");
            jsonResponse(['success' => true, 'message' => 'Department updated.']);
        }
        $pdo->beginTransaction();
        $code = nextDepartmentCode($pdo, $facultyId);
        $pdo->prepare('INSERT INTO sections (name, code, status) VALUES (?, ?, ?)')->execute([$name, $code, $status]);
        $sid = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO class_sections (class_id, section_id) VALUES (?, ?)')->execute([$facultyId, $sid]);
        $pdo->commit();
        logActivity($pdo, currentUserId(), 'Department Added', "{$name} ({$code})");
        jsonResponse(['success' => true, 'message' => "Department '{$name}' added with code {$code}."]);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($dup($e)) $fail('A department with this name already exists.');
        throw $e;
    }
}
if ($entity === 'department' && $action === 'delete') {
    $uses = (int) $one('SELECT (SELECT COUNT(*) FROM batches WHERE section_id = ?) + (SELECT COUNT(*) FROM students WHERE section_id = ?) + (SELECT COUNT(*) FROM candidates WHERE section_id = ?) + (SELECT COUNT(*) FROM attendance WHERE section_id = ?) + (SELECT COUNT(*) FROM attendance_taker_scopes WHERE section_id = ?)', [$id, $id, $id, $id, $id]);
    if ($uses) $fail('This department still has batches, students, attendance or attendance takers. Set it Inactive or Closed instead.');
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM class_sections WHERE section_id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM sections WHERE id = ?')->execute([$id]);
    $pdo->commit();
    logActivity($pdo, currentUserId(), 'Department Deleted', "#{$id}");
    jsonResponse(['success' => true, 'message' => 'Department deleted.']);
}

// ---------- Batches
if ($entity === 'batch' && $action === 'save') {
    $facultyId = (int) ($_POST['faculty_id'] ?? 0);
    $departmentId = (int) ($_POST['department_id'] ?? 0);
    $semesterId = (int) ($_POST['semester_id'] ?? 0);
    $number = trim((string) ($_POST['batch_number'] ?? ''));
    $name = trim((string) ($_POST['name'] ?? ''));
    $status = in_array($_POST['status'] ?? '', ['Active', 'Inactive', 'Closed'], true) ? $_POST['status'] : 'Active';
    if ($number === '' || $name === '' || !$facultyId || !$departmentId || !$semesterId) $fail('Please select a faculty, department and semester, and enter both Batch Number and Batch Name.');
    if (!ctype_digit($number) || (int) $number < 1 || (int) $number > 9999) $fail('Batch Number must be a positive whole number (e.g. 1, 2, 3).');
    if (mb_strlen($name) > 30) $fail('Batch Name is too long (max 30 characters).');
    if (departmentFaculty($pdo, $departmentId) !== $facultyId) $fail('That department does not belong to the selected faculty.');
    if (!$one("SELECT COUNT(*) FROM semesters WHERE id = ? AND status = 'Active'", [$semesterId])) $fail('Please select a semester.');
    $code = 'B' . (int) $number;
    if ($one('SELECT COUNT(*) FROM batches WHERE batch_number = ? AND id != ?', [(int) $number, $id])) fieldErrors(['batch_number' => "Batch Number {$number} is already in use by another batch."]);
    try {
        if ($id) {
            $cur = $pdo->prepare('SELECT class_id, section_id FROM batches WHERE id = ?');
            $cur->execute([$id]);
            $cur = $cur->fetch();
            if (!$cur) $fail('Batch not found.', 404);
            // Students take their faculty/department from registration; a batch with students cannot move away from them.
            if (((int) $cur['class_id'] !== $facultyId || (int) $cur['section_id'] !== $departmentId)
                && (int) $one('SELECT COUNT(*) FROM students WHERE batch_id = ?', [$id])) {
                $fail('This batch already has students, so its faculty and department cannot change. You can still change its semester, name or status.');
            }
            $pdo->prepare('UPDATE batches SET class_id = ?, section_id = ?, semester_id = ?, batch_number = ?, name = ?, code = ?, status = ? WHERE id = ?')
                ->execute([$facultyId, $departmentId, $semesterId, (int) $number, $name, $code, $status, $id]);
            logActivity($pdo, currentUserId(), 'Batch Updated', "{$name} ({$code})");
            jsonResponse(['success' => true, 'message' => 'Batch updated.']);
        }
        $pdo->prepare('INSERT INTO batches (class_id, section_id, semester_id, batch_number, name, code, status) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$facultyId, $departmentId, $semesterId, (int) $number, $name, $code, $status]);
        logActivity($pdo, currentUserId(), 'Batch Added', "{$name} ({$code})");
        jsonResponse(['success' => true, 'message' => "Batch '{$name}' added with code {$code}."]);
    } catch (PDOException $e) {
        if ($dup($e)) $fail("Batch Number {$number} is already used by another batch.");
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
