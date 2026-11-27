<?php
/**
 * General-purpose helper functions shared across the whole app.
 */

/** Faculties (with at least one stream) and their streams, for the dependent Faculty/Department dropdowns. */
function getClassStreamData(PDO $pdo): array
{
    $classes = $pdo->query(
        "SELECT c.id, c.name FROM classes c
         WHERE c.status = 'Active' AND EXISTS (SELECT 1 FROM class_sections cs WHERE cs.class_id = c.id)
         ORDER BY c.id"
    )->fetchAll();
    $map = [];
    $rows = $pdo->query(
        "SELECT cs.class_id, s.id, s.name FROM class_sections cs
         JOIN sections s ON s.id = cs.section_id AND s.status = 'Active'
         ORDER BY cs.class_id, s.name"
    )->fetchAll();
    foreach ($rows as $r) {
        $map[(int) $r['class_id']][] = ['id' => (int) $r['id'], 'name' => $r['name']];
    }
    return ['classes' => $classes, 'map' => $map];
}

function classHasStream(PDO $pdo, int $classId, int $sectionId): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM class_sections WHERE class_id = ? AND section_id = ?');
    $stmt->execute([$classId, $sectionId]);
    return (int) $stmt->fetchColumn() > 0;
}

/** Academic year label (e.g. 2026-2027) for a date; the school year starts in August. */
function academicYearFor(?string $date = null): string
{
    $t = $date ? strtotime($date) : time();
    $y = (int) date('Y', $t);
    return ((int) date('n', $t) >= 8) ? $y . '-' . ($y + 1) : ($y - 1) . '-' . $y;
}

/** Latest allowed election date: 31 December of the current academic year's end year (2026-2027 -> 2027-12-31). */
function electionMaxDate(): string
{
    return substr(academicYearFor(), 5, 4) . '-12-31';
}

/**
 * Validates an election's start/end dates. A date that is unchanged on edit
 * ($currentStart / $currentEnd) is not re-checked against "today", so a running
 * election can still be renamed. Returns an error message, or null when valid.
 */
function validateElectionDates(string $start, string $end, ?string $currentStart = null, ?string $currentEnd = null): ?string
{
    $today = date('Y-m-d');
    $max = electionMaxDate();
    $ok = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false && date('Y-m-d', strtotime($d)) === $d;
    if (!$ok($start) || !$ok($end)) {
        return 'Please choose a valid start date and end date.';
    }
    if (($start < $today && $start !== $currentStart) || ($end < $today && $end !== $currentEnd)) {
        return 'Past dates are not allowed. Please select a future date.';
    }
    if ($start > $max || $end > $max) {
        return 'Election dates cannot be scheduled too far in the future.';
    }
    if ($end <= $start) {
        return 'End date must be after the start date.';
    }
    return null;
}

/** Two-digit start year of an academic year label (2026-2027 -> "26"). */
function academicYearShort(string $academicYear): string
{
    return substr($academicYear, 2, 2);
}

/** Status an election should have on a given day, from its dates alone. */
function electionStatusFromDates(string $startDate, string $endDate, ?string $today = null): string
{
    $today = $today ?: date('Y-m-d');
    if ($today < $startDate) return 'Scheduled';
    if ($today <= $endDate) return 'Active';
    return 'Closed';
}

/** Draft, Closed and Cancelled are manual/final; a Scheduled or Active election follows its dates (and closes itself after its end date). */
function syncElectionStatuses(PDO $pdo): void
{
    $pdo->exec(
        "UPDATE elections
         SET status = CASE WHEN CURDATE() < start_date THEN 'Scheduled'
                           WHEN CURDATE() <= end_date THEN 'Active'
                           ELSE 'Closed' END
         WHERE status IN ('Scheduled','Active')
           AND status <> CASE WHEN CURDATE() < start_date THEN 'Scheduled'
                              WHEN CURDATE() <= end_date THEN 'Active'
                              ELSE 'Closed' END"
    );
}

function adminImageUrl(?string $photo): string
{
    return $photo ? UPLOAD_URL_ADMINS . '/' . $photo : BASE_URL . '/img/avar.png';
}

/* ---------------- Attendance Takers (Election Committee) ----------------
 * An Attendance Taker is a registered student who takes attendance for the
 * faculties/departments assigned to them. They log in with their own student
 * account; these helpers tell whether the signed-in student is one.
 */

/** attendance_takers.id of the signed-in student, if they are an ACTIVE attendance taker. */
function getMyTakerId(PDO $pdo): ?int
{
    static $cache = null;
    if ($cache !== null) return $cache ?: null;
    $cache = 0;
    if (currentRole() === 'student') {
        $s = $pdo->prepare("SELECT at.id FROM attendance_takers at JOIN students st ON st.id = at.student_id
                            WHERE st.user_id = ? AND at.status = 'Active' AND st.status = 'Active'");
        $s->execute([currentUserId()]);
        $cache = (int) ($s->fetchColumn() ?: 0);
    }
    return $cache ?: null;
}

function isAttendanceTaker(PDO $pdo): bool
{
    return getMyTakerId($pdo) !== null;
}

/** chairpersons.id of the signed-in student when they are an ACTIVE Chairperson, else null. */
function getMyChairId(PDO $pdo): ?int
{
    static $cache = null;
    if ($cache !== null) return $cache ?: null;
    $cache = 0;
    if (currentRole() === 'student') {
        $s = $pdo->prepare("SELECT ch.id FROM chairpersons ch JOIN students st ON st.id = ch.student_id
                            WHERE st.user_id = ? AND ch.status = 'Active' AND st.status = 'Active'");
        $s->execute([currentUserId()]);
        $cache = (int) ($s->fetchColumn() ?: 0);
    }
    return $cache ?: null;
}

/** Chairperson = second level of authority after the Social Affairs Officer. */
function isChairperson(PDO $pdo): bool
{
    return getMyChairId($pdo) !== null;
}

/** Officer or Chairperson: sees every faculty / department / batch. */
function hasFullScope(PDO $pdo): bool
{
    return currentRole() === 'admin' || isChairperson($pdo);
}

/** Is this student (students.id) a candidate in an election that is not Closed / Cancelled? */
function isOpenElectionCandidate(PDO $pdo, int $studentId): bool
{
    $s = $pdo->prepare("SELECT COUNT(*) FROM candidates cd JOIN elections e ON e.id = cd.election_id
                        WHERE cd.student_id = ? AND e.status NOT IN ('Closed', 'Cancelled')");
    $s->execute([$studentId]);
    return (int) $s->fetchColumn() > 0;
}

/** Is this student (students.id) an ACTIVE Chairperson? */
function isActiveChairStudent(PDO $pdo, int $studentId): bool
{
    $s = $pdo->prepare("SELECT COUNT(*) FROM chairpersons WHERE student_id = ? AND status = 'Active'");
    $s->execute([$studentId]);
    return (int) $s->fetchColumn() > 0;
}

/** Only the Social Affairs Officer may change this (the Chairperson sees it read-only). */
function canManage(): bool
{
    return currentRole() === 'admin';
}

/** Chairperson code: SNUCP26 + four random, non-sequential digits; unique. */
function generateChairCode(PDO $pdo): string
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM chairpersons WHERE chair_code = ?');
    for ($i = 0; $i < 100; $i++) {
        $digits = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        if (isSequentialDigits($digits)) continue;
        $code = 'SNUCP26' . $digits;
        $stmt->execute([$code]);
        if ((int) $stmt->fetchColumn() === 0) return $code;
    }
    throw new RuntimeException('Unable to generate a unique Chairperson code, please try again.');
}

/** students.id of the signed-in attendance taker (they may never mark their own attendance). */
function getMyStudentRecordId(PDO $pdo): ?int
{
    $s = $pdo->prepare('SELECT id FROM students WHERE user_id = ?');
    $s->execute([currentUserId()]);
    return ($id = $s->fetchColumn()) ? (int) $id : null;
}

/** [[class_id, section_id], ...] the signed-in attendance taker may take attendance for. */
function getTakerPairs(PDO $pdo): array
{
    $tid = getMyTakerId($pdo);
    if (!$tid) return [];
    $s = $pdo->prepare('SELECT class_id, section_id FROM attendance_taker_scopes WHERE taker_id = ?');
    $s->execute([$tid]);
    return array_map(fn($r) => [(int) $r['class_id'], (int) $r['section_id']], $s->fetchAll());
}

function takerHasPair(PDO $pdo, int $classId, int $sectionId): bool
{
    if (hasFullScope($pdo)) return true;
    foreach (getTakerPairs($pdo) as [$c, $sec]) {
        if ($c === $classId && $sec === $sectionId) return true;
    }
    return false;
}

/** Faculty/department choices for dropdowns: everything for the Social Affairs Officer, only assigned pairs for an attendance taker. */
function getAllowedClassStream(PDO $pdo): array
{
    $all = getClassStreamData($pdo);
    if (hasFullScope($pdo)) return $all;
    $allowed = [];
    foreach (getTakerPairs($pdo) as [$c, $sec]) $allowed[$c][$sec] = true;
    $classes = array_values(array_filter($all['classes'], fn($c) => isset($allowed[$c['id']])));
    $map = [];
    foreach ($allowed as $c => $streams) {
        $map[$c] = array_values(array_filter($all['map'][$c] ?? [], fn($sec) => isset($streams[$sec['id']])));
    }
    return ['classes' => $classes, 'map' => $map];
}

/** Batches (with semester) the current user may take attendance for: all for the officer, assigned pairs for a taker. */
function getAttendanceBatches(PDO $pdo): array
{
    $rows = $pdo->query(
        "SELECT b.id, b.class_id, b.section_id, b.code, b.name, b.status, b.semester_id, sm.name AS semester
         FROM batches b JOIN semesters sm ON sm.id = b.semester_id ORDER BY b.batch_number"
    )->fetchAll();
    if (hasFullScope($pdo)) return $rows;
    $allowed = [];
    foreach (getTakerPairs($pdo) as [$c, $sec]) $allowed[$c . '-' . $sec] = true;
    return array_values(array_filter($rows, fn($b) => isset($allowed[$b['class_id'] . '-' . $b['section_id']])));
}

/** True when the batch belongs to that faculty + department. */
function batchInPair(PDO $pdo, int $batchId, int $classId, int $sectionId): bool
{
    $s = $pdo->prepare('SELECT COUNT(*) FROM batches WHERE id = ? AND class_id = ? AND section_id = ?');
    $s->execute([$batchId, $classId, $sectionId]);
    return (int) $s->fetchColumn() > 0;
}

/** Semesters in order (Foundation 1 ... Semester 8). */
function getSemesters(PDO $pdo): array
{
    return $pdo->query('SELECT id, name FROM semesters ORDER BY sort_order, id')->fetchAll();
}

/** Attendance Taker code: SNUAT26 + four random, non-sequential digits; unique. */
function generateTakerCode(PDO $pdo): string
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM attendance_takers WHERE taker_code = ?');
    for ($i = 0; $i < 100; $i++) {
        $digits = str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        if (isSequentialDigits($digits)) continue;
        $code = 'SNUAT26' . $digits;
        $stmt->execute([$code]);
        if ((int) $stmt->fetchColumn() === 0) return $code;
    }
    throw new RuntimeException('Unable to generate a unique Attendance Taker code, please try again.');
}

/** {"Faculty name": ["Department", ...], ...} - the streams each class really has, for filter dropdowns. */
function getStreamNamesByClassName(PDO $pdo): array
{
    $d = getClassStreamData($pdo);
    $out = [];
    foreach ($d['classes'] as $c) $out[$c['name']] = array_column($d['map'][$c['id']] ?? [], 'name');
    return $out;
}

/** True for 4-digit strings that run up or down (1234, 4567, 9876) or repeat one digit (1111). */
function isSequentialDigits(string $d): bool
{
    $up = $down = true;
    for ($i = 1; $i < strlen($d); $i++) {
        $diff = (int) $d[$i] - (int) $d[$i - 1];
        $up = $up && $diff === 1;
        $down = $down && $diff === -1;
    }
    return $up || $down || count(array_unique(str_split($d))) === 1;
}

/** Positions on the University Elections Commission; shown instead of the plain "Admin" label. */
/** Default admin password: the username followed by the last 4 digits of the Admin ID (e.g. najka6097). */
function adminDefaultPassword(string $username, string $adminId): string
{
    return $username . substr($adminId, -4);
}

function adminPositions(): array
{
    return ['University Elections Commissioner', 'Vice Commissioner', 'Secretary', 'Director General', 'Technical Director'];
}

function defaultAvatarUrl(?string $gender): string
{
    return BASE_URL . '/img/' . ($gender === 'Female' ? 'Female_profile.png' : 'male_profile.jpg');
}

function defaultCandidateProfile(?string $gender): string
{
    return $gender === 'Female' ? 'img/candidate_female_profile.png' : 'img/candidate_male_profile.png';
}

function candidateImageUrl(array $c): string
{
    if (!empty($c['candidate_profile'])) {
        return BASE_URL . '/' . ltrim($c['candidate_profile'], '/');
    }
    if (!empty($c['photo'])) {
        return UPLOAD_URL_CANDIDATES . '/' . $c['photo'];
    }
    return BASE_URL . '/' . defaultCandidateProfile($c['gender'] ?? null);
}

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function jsonResponse(array $data, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

/**
 * Stops with per-field errors, e.g. ['email' => 'This email is already in use...'].
 * The browser shows each message in red under the matching input (see SJS.showFieldErrors).
 */
function fieldErrors(array $errors): void
{
    if (!$errors) return;
    jsonResponse(['success' => false, 'message' => count($errors) > 1 ? 'Please correct the highlighted fields.' : reset($errors), 'errors' => $errors], 422);
}

/** "a Student account" / "a Social Affairs Officer account" for the user that already has this email, or null. */
function emailUsedBy(PDO $pdo, string $email, int $exceptUserId = 0): ?string
{
    if ($email === '') return null;
    $s = $pdo->prepare('SELECT role FROM users WHERE email = ? AND id != ? LIMIT 1');
    $s->execute([$email, $exceptUserId]);
    $role = $s->fetchColumn();
    if ($role === false) return null;
    return $role === 'admin' ? 'a Social Affairs Officer account' : 'a Student account';
}

/**
 * Hormuud mobile number -> stored form "61xxxxxxx" / "77xxxxxxx" (9 digits), or null when invalid.
 * Accepts 615837586, 0615837586, 252615837586, +252 61 583 7586, 061-583-7586 ...
 */
function normalizePhone(?string $raw): ?string
{
    $d = preg_replace('/\D/', '', (string) $raw);
    if (strlen($d) === 12 && str_starts_with($d, '252')) $d = substr($d, 3);
    if (strlen($d) === 10 && $d[0] === '0') $d = substr($d, 1);
    return preg_match('/^(61|77)\d{7}$/', $d) ? $d : null;
}

/** The message shown when a phone number is not a valid Hormuud number. */
const PHONE_RULE = 'Enter a Hormuud number starting with 61 or 77, e.g. 615837586 or 0615837586.';

/** Display form: 061 583 7586 */
function formatPhone(?string $phone): string
{
    $p = (string) $phone;
    return strlen($p) === 9 ? '0' . substr($p, 0, 2) . ' ' . substr($p, 2, 3) . ' ' . substr($p, 5) : $p;
}

/** Masked for "the code was sent to ..." : 61*****86 */
function maskPhone(?string $phone): string
{
    $p = (string) $phone;
    return strlen($p) >= 4 ? substr($p, 0, 2) . str_repeat('*', strlen($p) - 4) . substr($p, -2) : $p;
}

/** "a Student account" / "a Social Affairs Officer account" for the user that already has this phone, or null. */
function phoneUsedBy(PDO $pdo, ?string $phone, int $exceptUserId = 0): ?string
{
    if (!$phone) return null;
    $s = $pdo->prepare('SELECT role FROM users WHERE phone = ? AND id != ? LIMIT 1');
    $s->execute([$phone, $exceptUserId]);
    $role = $s->fetchColumn();
    if ($role === false) return null;
    return $role === 'admin' ? 'a Social Affairs Officer account' : 'a Student account';
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function getFlashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

/**
 * Generate a unique code like SNU26###### / SNUC26#### by trying random
 * suffixes against the database until an unused one is found.
 */
function generateUniqueCode(PDO $pdo, string $table, string $column, string $prefix, int $maxAttempts = 50, int $digits = 4): string
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` = ?");
    for ($i = 0; $i < $maxAttempts; $i++) {
        $candidate = $prefix . str_pad((string) random_int(0, (10 ** $digits) - 1), $digits, '0', STR_PAD_LEFT);
        $stmt->execute([$candidate]);
        if ((int) $stmt->fetchColumn() === 0) {
            return $candidate;
        }
    }
    throw new RuntimeException('Unable to generate a unique code, please try again.');
}

function getSetting(PDO $pdo, string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach ($pdo->query('SELECT setting_key, setting_value FROM system_settings') as $row) {
            $cache[$row['setting_key']] = $row['setting_value'];
        }
    }
    return $cache[$key] ?? $default;
}

/** Activity logging has been removed from the system; kept as a no-op so existing call sites keep working. */
function logActivity(PDO $pdo, ?int $userId, string $action, string $description = ''): void
{
}

/**
 * Validate + move an uploaded photo. Returns the new stored filename, or null
 * if no file was uploaded. Throws RuntimeException on validation failure.
 */
function handlePhotoUpload(array $file, string $destinationDir, ?string $oldFile = null): ?string
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Photo upload failed. Please try again.');
    }
    if ($file['size'] > MAX_UPLOAD_BYTES) {
        throw new RuntimeException('Photo is too large. Maximum size is 2MB.');
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Invalid photo type. Only JPG, PNG and WebP are allowed.');
    }

    if (!is_dir($destinationDir)) {
        mkdir($destinationDir, 0755, true);
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    $destination = rtrim($destinationDir, '/\\') . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new RuntimeException('Could not save uploaded photo.');
    }

    if ($oldFile && is_file(rtrim($destinationDir, '/\\') . DIRECTORY_SEPARATOR . $oldFile)) {
        @unlink(rtrim($destinationDir, '/\\') . DIRECTORY_SEPARATOR . $oldFile);
    }

    return $filename;
}

function formatDateTime(?string $value): string
{
    if (!$value) {
        return '-';
    }
    try {
        return (new DateTime($value))->format('M d, Y h:i A');
    } catch (Exception $e) {
        return $value;
    }
}

function formatDate(?string $value): string
{
    if (!$value) {
        return '-';
    }
    try {
        return (new DateTime($value))->format('M d, Y');
    } catch (Exception $e) {
        return $value;
    }
}

function statusBadge(string $status): string
{
    $map = [
        'Active'    => 'success',
        'Inactive'  => 'secondary',
        'Present'   => 'success',
        'Absent'    => 'danger',
        'Excused'   => 'info',
        'Late'      => 'warning',
        'Draft'     => 'secondary',
        'Scheduled' => 'warning',
        'Closed'    => 'danger',
        'Cancelled' => 'danger',
    ];
    $color = $map[$status] ?? 'secondary';
    return '<span class="badge bg-' . $color . '">' . e($status) . '</span>';
}
