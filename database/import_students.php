<?php
/**
 * Import students from a CSV file (command line only):
 *   C:\xampp\php\php.exe database\import_students.php Student_list\import_students.csv
 *
 * CSV columns: Student ID, Student Name, Gender, Gender Checked (0/1), Faculty Code, Faculty Name, Telephone, Batch
 *  - Faculties and batches are created when missing (batch "Batch-7" -> number 7, code "<FACULTY>-B7").
 *  - Students get sequential Voter IDs (VSNUGM26####) in file order and a login that is activated with Sign Up.
 *  - Data problems do NOT stop the import: a phone that is not 61/68/77, has a wrong length or is shared is kept
 *    as it is, and a guessed gender (Gender Checked = 0) is kept "to check". They appear on the Students page
 *    under "Data Check" so the Social Affairs Office can fix them later.
 *  - A Student ID that already exists is skipped (reported at the end).
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SERVER['SERVER_NAME'] = $_SERVER['SERVER_NAME'] ?? 'localhost';
$root = dirname(__DIR__);
require $root . '/config/database.php';
require $root . '/includes/functions.php';

$file = $argv[1] ?? '';
if ($file === '' || !is_file($file)) { fwrite(STDERR, "Usage: php database/import_students.php <file.csv>\n"); exit(1); }
$fh = fopen($file, 'r');
$head = fgetcsv($fh);
if (!$head || count($head) < 8) { fwrite(STDERR, "The CSV must have 8 columns (see the top of this script).\n"); exit(1); }

$digits = function (string $raw): string {
    $d = preg_replace('/\D/', '', $raw);
    if (strlen($d) === 12 && str_starts_with($d, '252')) $d = substr($d, 3);
    if (strlen($d) === 10 && $d[0] === '0') $d = substr($d, 1);
    return $d;
};
$facultyId = function (string $code, string $name) use ($pdo): int {
    static $cache = [];
    if (isset($cache[$code])) return $cache[$code];
    $s = $pdo->prepare('SELECT id FROM classes WHERE code = ?');
    $s->execute([$code]);
    $id = (int) $s->fetchColumn();
    if (!$id) {
        $pdo->prepare("INSERT INTO classes (code, name, status) VALUES (?, ?, 'Active')")->execute([$code, $name]);
        $id = (int) $pdo->lastInsertId();
        echo "  + faculty {$code} - {$name}\n";
    }
    return $cache[$code] = $id;
};
$batchId = function (int $classId, string $code, string $label) use ($pdo): int {
    static $cache = [];
    $n = (int) preg_replace('/\D/', '', $label);
    $key = $classId . '-' . $n;
    if (isset($cache[$key])) return $cache[$key];
    $s = $pdo->prepare('SELECT id FROM batches WHERE class_id = ? AND batch_number = ?');
    $s->execute([$classId, $n]);
    $id = (int) $s->fetchColumn();
    if (!$id) {
        $pdo->prepare("INSERT INTO batches (class_id, batch_number, name, code, status) VALUES (?, ?, ?, ?, 'Active')")
            ->execute([$classId, $n, $label, $code . '-B' . $n]);
        $id = (int) $pdo->lastInsertId();
        echo "  + batch {$code}-B{$n} ({$label})\n";
    }
    return $cache[$key] = $id;
};

$existsSid = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
$insUser = $pdo->prepare("INSERT INTO users (username, phone, password, role, status, must_change_password, activated_at) VALUES (?, ?, ?, 'student', 'Active', 0, NULL)");
$insStu = $pdo->prepare("INSERT INTO students (voter_id, student_id, student_name, gender, gender_checked, class_id, batch_id, status, user_id) VALUES (?, ?, ?, ?, ?, ?, ?, 'Active', ?)");

$added = 0; $skipped = []; $line = 1;
$pdo->beginTransaction();
try {
    while (($r = fgetcsv($fh)) !== false) {
        $line++;
        if (count($r) < 8 || trim(implode('', $r)) === '') continue;
        [$sid, $name, $gender, $checked, $fcode, $fname, $phone, $batch] = array_map('trim', $r);
        $sid = strtoupper($sid);
        $name = preg_replace('/\s+/', ' ', $name);
        if ($sid === '' || $name === '') { $skipped[] = "line {$line}: no Student ID or name"; continue; }
        $existsSid->execute([$sid]);
        if ((int) $existsSid->fetchColumn() > 0) { $skipped[] = "line {$line}: {$sid} ({$name}) - Student ID already exists"; continue; }
        $gender = in_array($gender, ['Male', 'Female'], true) ? $gender : null;
        $cid = $facultyId(strtoupper($fcode), $fname);
        $bid = $batchId($cid, strtoupper($fcode), $batch);
        $insUser->execute([$sid, $digits($phone) ?: null, password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)]);
        $uid = (int) $pdo->lastInsertId();
        $insStu->execute([nextVoterId($pdo), $sid, $name, $gender, ($gender && $checked !== '0') ? 1 : 0, $cid, $bid, $uid]);
        $added++;
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "Import stopped at line {$line}, nothing was saved: " . $e->getMessage() . "\n");
    exit(1);
}
echo "\nImported {$added} students.\n";
if ($skipped) echo count($skipped) . " skipped:\n  - " . implode("\n  - ", $skipped) . "\n";
