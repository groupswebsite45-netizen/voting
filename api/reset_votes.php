<?php
/**
 * Reset ALL voting results (the votes table). Owner only (see canResetVotes()).
 *   GET  ?action=info   -> how many votes / voters / elections would be affected
 *   POST action=reset   -> password + the exact phrase RESET VOTES required; a CSV backup is written first
 * Candidates, elections, students, attendance takers and attendance are NOT touched.
 */
require_once __DIR__ . '/../config/config.php';
header('Content-Type: application/json');
requireRole('admin');

if (!canResetVotes()) {
    jsonResponse(['success' => false, 'message' => 'Only the owner Social Affairs Officer (Najiib) is allowed to reset the voting results.'], 403);
}

$action = $_GET['action'] ?? ($_POST['action'] ?? '');

if ($action === 'info') {
    jsonResponse([
        'success' => true,
        'votes' => (int) $pdo->query('SELECT COUNT(*) FROM votes')->fetchColumn(),
        'voters' => (int) $pdo->query('SELECT COUNT(DISTINCT student_id) FROM votes')->fetchColumn(),
        'elections' => (int) $pdo->query('SELECT COUNT(DISTINCT election_id) FROM votes')->fetchColumn(),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}
requireCsrf();
if ($action !== 'reset') {
    jsonResponse(['success' => false, 'message' => 'Unknown action.'], 400);
}

// Brute-force guard on the password check: 5 wrong tries lock this feature for 10 minutes.
$now = time();
if (($_SESSION['vr_locked_until'] ?? 0) > $now) {
    jsonResponse(['success' => false, 'message' => 'Too many wrong attempts. Try again in ' . ceil(($_SESSION['vr_locked_until'] - $now) / 60) . ' minute(s).'], 429);
}

$password = (string) ($_POST['password'] ?? '');
$phrase = trim((string) ($_POST['confirm_text'] ?? ''));
$stmt = $pdo->prepare('SELECT password FROM users WHERE id = ?');
$stmt->execute([currentUserId()]);
$hash = (string) $stmt->fetchColumn();
if ($password === '' || !password_verify($password, $hash)) {
    $_SESSION['vr_fail'] = ($_SESSION['vr_fail'] ?? 0) + 1;
    if ($_SESSION['vr_fail'] >= 5) { $_SESSION['vr_locked_until'] = $now + 600; $_SESSION['vr_fail'] = 0; }
    jsonResponse(['success' => false, 'message' => 'Your password is incorrect.'], 422);
}
$_SESSION['vr_fail'] = 0;
if ($phrase !== 'RESET VOTES') {
    jsonResponse(['success' => false, 'message' => 'Type the confirmation phrase exactly: RESET VOTES'], 422);
}

$count = (int) $pdo->query('SELECT COUNT(*) FROM votes')->fetchColumn();
if ($count === 0) {
    jsonResponse(['success' => false, 'message' => 'There are no votes to reset.'], 422);
}

// 1) Safety copy of every vote BEFORE anything is deleted. If it cannot be written, nothing is deleted.
$dir = BASE_PATH . '/database/backups';
if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
    jsonResponse(['success' => false, 'message' => 'Could not create the backup folder, so nothing was deleted.'], 500);
}
@file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
$file = 'votes_backup_' . date('Ymd_His') . '.csv';
$fh = @fopen($dir . '/' . $file, 'w');
if (!$fh) {
    jsonResponse(['success' => false, 'message' => 'Could not write the backup file, so nothing was deleted.'], 500);
}
fputcsv($fh, ['id', 'election_id', 'position_id', 'voter_id', 'student_id', 'candidate_id', 'voted_at']);
foreach ($pdo->query('SELECT id, election_id, position_id, voter_id, student_id, candidate_id, voted_at FROM votes ORDER BY id') as $r) {
    fputcsv($fh, $r);
}
fclose($fh);
$written = count(file($dir . '/' . $file)) - 1;
if ($written !== $count) {
    jsonResponse(['success' => false, 'message' => 'The backup could not be verified, so nothing was deleted.'], 500);
}

// 2) Delete all votes.
try {
    $pdo->beginTransaction();
    $pdo->exec('DELETE FROM votes');
    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Vote reset failed: ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'The reset failed and nothing was deleted.'], 500);
}

logActivity($pdo, currentUserId(), 'Votes Reset', "Deleted {$count} votes. Backup: {$file}");
jsonResponse(['success' => true, 'message' => "All voting results were reset ({$count} votes deleted). A backup was saved: database/backups/{$file}", 'deleted' => $count, 'backup' => $file]);
