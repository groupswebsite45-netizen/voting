<?php
/**
 * General-purpose helper functions shared across the whole app.
 */

/** Active faculties, for the Faculty dropdowns (the system has no departments or semesters). */
function getFaculties(PDO $pdo): array
{
    return $pdo->query("SELECT id, code, name FROM classes WHERE status = 'Active' ORDER BY name")->fetchAll();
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

/** "08:00" / "08:00:00" -> "08:00:00", or null when it is not a valid time of day. */
function normalizeTime(string $t): ?string
{
    if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:([0-5]\d))?$/', trim($t), $m)) return null;
    return $m[1] . ':' . $m[2] . ':' . ($m[4] ?? '00');
}

/** Opening / closing moment of an election as "Y-m-d H:i:s" (server time, Africa/Mogadishu). */
function electionStartAt(array $e): string { return $e['start_date'] . ' ' . ($e['start_time'] ?? '00:00:00'); }
function electionEndAt(array $e): string { return $e['end_date'] . ' ' . ($e['end_time'] ?? '23:59:59'); }

/** "03 Dec 2026, 08:00 – 16:00" (one day) or "03 Dec 2026 08:00 → 05 Dec 2026 16:00". */
function formatElectionWindow(array $e): string
{
    $d = fn($x) => date('d M Y', strtotime($x));
    $t = fn($x) => substr((string) $x, 0, 5);
    $st = $e['start_time'] ?? '00:00:00'; $et = $e['end_time'] ?? '23:59:59';
    return $e['start_date'] === $e['end_date']
        ? $d($e['start_date']) . ', ' . $t($st) . ' – ' . $t($et)
        : $d($e['start_date']) . ' ' . $t($st) . ' → ' . $d($e['end_date']) . ' ' . $t($et);
}

/**
 * Checks an election's opening and closing date + time. One-day elections are allowed (same date, later end time).
 * A value that is already saved may stay in the past (an election that is running).
 */
function validateElectionWindow(string $start, string $startTime, string $end, string $endTime, ?string $currentStartAt = null, ?string $currentEndAt = null): ?string
{
    $ok = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false && date('Y-m-d', strtotime($d)) === $d;
    if (!$ok($start) || !$ok($end)) return 'Please choose a valid start date and end date.';
    $st = normalizeTime($startTime); $et = normalizeTime($endTime);
    if (!$st || !$et) return 'Please choose a valid start time and end time.';
    $startAt = "$start $st"; $endAt = "$end $et";
    $now = date('Y-m-d H:i:00');
    $max = electionMaxDate();
    if (($startAt < $now && $startAt !== $currentStartAt) || ($endAt < $now && $endAt !== $currentEndAt)) {
        return 'Past dates and times are not allowed. Please choose a time from now on.';
    }
    if ($start > $max || $end > $max) return 'Election dates cannot be scheduled too far in the future.';
    if ($endAt <= $startAt) return 'The end (date and time) must be after the start.';
    return null;
}

/** Two-digit start year of an academic year label (2026-2027 -> "26"). */
function academicYearShort(string $academicYear): string
{
    return substr($academicYear, 2, 2);
}

/**
 * Live countdown box for a Scheduled ("Voting opens in ...") or Active ("Voting closes in ...") election.
 * The seconds come from the server clock; at zero the page reloads so the server decides again.
 */
function electionCountdownHtml(array $e): string
{
    $now = time();
    $open = strtotime(electionStartAt($e)); $close = strtotime(electionEndAt($e));
    if ($e['status'] === 'Scheduled' && $now < $open) { $left = $open - $now; $label = 'Voting opens in'; $cls = 'info'; $at = 'Opens ' . date('d M Y, H:i', $open); }
    elseif ($e['status'] === 'Active' && $now < $close) { $left = $close - $now; $label = 'Voting closes in'; $cls = 'success'; $at = 'Closes ' . date('d M Y, H:i', $close); }
    else return '';
    $id = 'cd' . bin2hex(random_bytes(3));
    return '<div class="alert alert-' . $cls . ' d-flex flex-wrap align-items-center gap-2 py-2 mb-3"><i class="bi bi-stopwatch"></i> <span>' . $label
        . ' <strong id="' . $id . '" data-left="' . $left . '" style="font-variant-numeric:tabular-nums">…</strong></span>'
        . '<span class="small text-muted ms-auto">' . e($at) . ' (Somalia time)</span></div>'
        . '<script>(function () { var el = document.getElementById("' . $id . '"), end = Date.now() + (+el.dataset.left) * 1000;'
        . 'function tick() { var s = Math.max(0, Math.round((end - Date.now()) / 1000)), d = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60), x = s % 60;'
        . ' el.textContent = (d ? d + "d " : "") + h + ":" + String(m).padStart(2, "0") + ":" + String(x).padStart(2, "0");'
        . ' if (s <= 0) { clearInterval(t); setTimeout(function () { location.reload(); }, 1500); } }'
        . 'var t = setInterval(tick, 1000); tick(); })();</script>';
}

/** Status an election should have now, from its opening and closing moment ("Y-m-d H:i:s"). */
function electionStatusAt(string $startAt, string $endAt, ?string $now = null): string
{
    $now = $now ?: date('Y-m-d H:i:s');
    if ($now < $startAt) return 'Scheduled';
    if ($now < $endAt) return 'Active';
    return 'Closed';
}

/** Draft, Closed and Cancelled are manual/final; a Scheduled or Active election follows its date + time (and closes itself at its end time). */
function syncElectionStatuses(PDO $pdo): void
{
    $case = "CASE WHEN NOW() < TIMESTAMP(start_date, start_time) THEN 'Scheduled'
                  WHEN NOW() < TIMESTAMP(end_date, end_time) THEN 'Active'
                  ELSE 'Closed' END";
    $pdo->exec("UPDATE elections SET status = $case WHERE status IN ('Scheduled','Active') AND status <> $case");
}

/** Default student picture: the male / female profile image from img/. */
function studentAvatarUrl(?string $gender): string
{
    return BASE_URL . ($gender === 'Female' ? '/img/Female_profile.png' : '/img/male_profile.jpg');
}

/** The student's own uploaded picture (My Profile), or the default male / female picture. */
function studentPhotoUrl(?string $photo, ?string $gender): string
{
    if ($photo && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $photo) && is_file(UPLOAD_PATH_STUDENTS . '/' . $photo)) {
        return UPLOAD_URL_STUDENTS . '/' . $photo;
    }
    return studentAvatarUrl($gender);
}

/** Small cached thumbnail of a student's photo, for lists that show many at once (e.g. the attendance roster). */
function studentPhotoThumbUrl(?string $photo, ?string $gender, int $w = 80): string
{
    if ($photo && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $photo) && is_file(UPLOAD_PATH_STUDENTS . '/' . $photo)) {
        return BASE_URL . '/img/thumb.php?f=' . $photo . '&w=' . $w;
    }
    return studentAvatarUrl($gender);
}

function adminImageUrl(?string $photo): string
{
    return $photo ? UPLOAD_URL_ADMINS . '/' . $photo : BASE_URL . '/img/avar.png';
}

/* ---------------- Attendance Takers (Election Committee) ----------------
 * An Attendance Taker is a registered student who takes attendance for the
 * faculties assigned to them. They log in with their own student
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

/** Officer or Chairperson: sees every faculty / batch. */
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

/** Faculty ids (classes.id) the signed-in attendance taker may take attendance for. */
function getTakerFacultyIds(PDO $pdo): array
{
    $tid = getMyTakerId($pdo);
    if (!$tid) return [];
    $s = $pdo->prepare('SELECT DISTINCT class_id FROM attendance_taker_scopes WHERE taker_id = ?');
    $s->execute([$tid]);
    return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
}

/** Batch ids an Attendance Taker is limited to ([] = every batch of their faculty, or full scope). */
function getTakerBatchIds(PDO $pdo): array
{
    if (hasFullScope($pdo)) return [];
    $tid = getMyTakerId($pdo);
    if (!$tid) return [];
    $s = $pdo->prepare('SELECT batch_id FROM attendance_taker_scopes WHERE taker_id = ? AND batch_id IS NOT NULL');
    $s->execute([$tid]);
    return array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * May the current user take/see attendance for this faculty + batch?
 * $batchId: a batch id, 0 = all batches, -1 = students without a batch.
 * A taker limited to some batches must choose one of them.
 */
function takerHasBatch(PDO $pdo, int $classId, int $batchId): bool
{
    if (!takerHasFaculty($pdo, $classId)) return false;
    $only = getTakerBatchIds($pdo);
    return !$only || in_array($batchId, $only, true);
}

/** May the current user take attendance for this faculty? (Officer / Chairperson: every faculty.) */
function takerHasFaculty(PDO $pdo, int $classId): bool
{
    return hasFullScope($pdo) || in_array($classId, getTakerFacultyIds($pdo), true);
}

/** Faculty choices for attendance dropdowns: all for the officer/chairperson, only assigned ones for a taker. */
function getAllowedFaculties(PDO $pdo): array
{
    $all = getFaculties($pdo);
    if (hasFullScope($pdo)) return $all;
    $ids = getTakerFacultyIds($pdo);
    return array_values(array_filter($all, fn($c) => in_array((int) $c['id'], $ids, true)));
}

/** Batches the current user may take attendance for: all for the officer, the assigned faculties' batches for a taker. */
function getAttendanceBatches(PDO $pdo): array
{
    $rows = $pdo->query("SELECT id, class_id, code, name, status FROM batches ORDER BY batch_number")->fetchAll();
    if (hasFullScope($pdo)) return $rows;
    $ids = getTakerFacultyIds($pdo);
    $only = getTakerBatchIds($pdo);
    return array_values(array_filter($rows, fn($b) => in_array((int) $b['class_id'], $ids, true)
        && (!$only || in_array((int) $b['id'], $only, true))));
}

/** True when the batch belongs to that faculty. */
function batchInFaculty(PDO $pdo, int $batchId, int $classId): bool
{
    $s = $pdo->prepare('SELECT COUNT(*) FROM batches WHERE id = ? AND class_id = ?');
    $s->execute([$batchId, $classId]);
    return (int) $s->fetchColumn() > 0;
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
function adminPositions(): array
{
    return ['Social Affairs Office', 'Director'];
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
 * Mobile number (Hormuud 61/77, Somnet 68) -> stored form "61xxxxxxx" / "68xxxxxxx" / "77xxxxxxx" (9 digits), or null when invalid.
 * Accepts 615837586, 0615837586, 252615837586, +252 61 583 7586, 061-583-7586 ...
 */
function normalizePhone(?string $raw): ?string
{
    $d = preg_replace('/\D/', '', (string) $raw);
    if (strlen($d) === 12 && str_starts_with($d, '252')) $d = substr($d, 3);
    if (strlen($d) === 10 && $d[0] === '0') $d = substr($d, 1);
    return preg_match('/^(61|68|77)\d{7}$/', $d) ? $d : null;
}

/** The message shown when a phone number is not a valid 61/68/77 number. */
const PHONE_RULE = 'Enter a valid telephone number.';

/** Display form: 061 583 7586 */
function formatPhone(?string $phone): string
{
    $p = (string) $phone;
    return strlen($p) === 9 ? '0' . substr($p, 0, 2) . ' ' . substr($p, 2, 3) . ' ' . substr($p, 5) : $p;
}

/** Masked for "the code was sent to ..." : only the last two digits are shown (*******86). */
function maskPhone(?string $phone): string
{
    $p = (string) $phone;
    return strlen($p) >= 4 ? str_repeat('*', strlen($p) - 2) . substr($p, -2) : $p;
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

/** Voter ID prefix: VSNUGM26 -> VSNUGM260001, VSNUGM260002, ... */
function voterIdPrefix(PDO $pdo): string
{
    $p = trim(getSetting($pdo, 'voter_id_prefix', 'VSNUGM26'));
    return $p !== '' ? $p : 'VSNUGM26';
}

/** The next sequential Voter ID (highest existing number + 1, at least 4 digits). */
function nextVoterId(PDO $pdo): string
{
    $prefix = voterIdPrefix($pdo);
    $s = $pdo->prepare('SELECT MAX(CAST(SUBSTRING(voter_id, ?) AS UNSIGNED)) FROM students WHERE voter_id LIKE ? AND SUBSTRING(voter_id, ?) REGEXP \'^[0-9]+$\'');
    $start = strlen($prefix) + 1;
    $s->execute([$start, str_replace(['%', '_'], ['\%', '\_'], $prefix) . '%', $start]);
    return $prefix . str_pad((string) ((int) $s->fetchColumn() + 1), 4, '0', STR_PAD_LEFT);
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

/** Passwords for every account (students and staff): exactly 5 digits (e.g. 48261), not a run like 12345 / 67890 / 54321, not one digit repeated. */
const STUDENT_PASSWORD_RULE = 'Password-ku waa inuu ahaadaa 5 lambar oo keliya (tusaale 48261). Lambarro isku xiga (12345, 67890, 54321) ama isku mid ah (11111) lama oggola.';

/** The problem with a student password, or null when it is acceptable. */
function studentPasswordProblem(string $new, ?string $confirm = null): ?string
{
    if (!preg_match('/^\d{5}$/', $new)) return 'Password-ku waa inuu ahaadaa 5 lambar oo keliya (0-9), tusaale 48261.';
    if (str_contains('01234567890123', $new) || str_contains('32109876543210', $new)) return 'Password-ka lambarradiisu yaanay isku xigin (sida 12345, 67890 ama 54321).';
    if (count_chars($new, 3) === $new[0]) return 'Password-ku yaanu ahaan hal lambar oo soo noqnoqda (sida 11111).';
    if ($confirm !== null && $new !== $confirm) return 'Password-ka iyo Ku-celinta Password-ka isku mid ma aha.';
    return null;
}

/** A random acceptable 5-digit password (office "Set Password" for students, new / reset staff accounts). */
function randomStudentPassword(): string
{
    do { $p = str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT); } while (studentPasswordProblem($p) !== null);
    return $p;
}
