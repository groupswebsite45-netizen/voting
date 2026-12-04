<?php
/**
 * Authentication: login, logout, session identity helpers.
 * NOTE: relies on $pdo from config/database.php being loaded first.
 */

const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_LOCKOUT_MINUTES = 15;
const REMEMBER_COOKIE = 'remember_me';
const REMEMBER_DAYS = 30;

function attemptLogin(PDO $pdo, string $username, string $password): array
{
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user) {
        return ['success' => false, 'message' => 'Username-ka ama password-ka waa khalad.'];
    }

    if (!empty($user['locked_until']) && strtotime($user['locked_until']) > time()) {
        $minutesLeft = (int) ceil((strtotime($user['locked_until']) - time()) / 60);
        return ['success' => false, 'message' => "Isku dayo badan oo khaldan ayaa la sameeyay. Account-kan waa la xiray. Isku day {$minutesLeft} daqiiqo kadib."];
    }

    // A student registered by the office must first activate the account with Sign Up.
    if ($user['role'] === 'student' && empty($user['activated_at'])) {
        return ['success' => false, 'message' => 'Account-kan weli lama hawlgelin. Riix "Sign Up" si aad Student ID-gaaga ugu hawlgeliso (code ayaa SMS laguugu soo dirayaa).'];
    }

    if (!password_verify($password, $user['password'])) {
        $attempts = (int) $user['failed_attempts'] + 1;
        if ($attempts >= LOGIN_MAX_ATTEMPTS) {
            $lockUntil = date('Y-m-d H:i:s', time() + LOGIN_LOCKOUT_MINUTES * 60);
            $pdo->prepare('UPDATE users SET failed_attempts = ?, locked_until = ? WHERE id = ?')->execute([$attempts, $lockUntil, $user['id']]);
            logActivity($pdo, (int) $user['id'], 'Account Locked', 'Locked after ' . $attempts . ' failed login attempts');
            return ['success' => false, 'message' => "Isku dayo badan oo khaldan ayaa la sameeyay. Account-kaaga waa la xiray muddo " . LOGIN_LOCKOUT_MINUTES . " daqiiqo ah."];
        }
        $pdo->prepare('UPDATE users SET failed_attempts = ? WHERE id = ?')->execute([$attempts, $user['id']]);
        return ['success' => false, 'message' => 'Username-ka ama password-ka waa khalad.'];
    }

    if ($user['status'] !== 'Active') {
        return ['success' => false, 'message' => 'Account-kan waa la joojiyay. Fadlan la xiriir Guddiga Doorashada NAJUSGM.'];
    }

    // Prevent session fixation.
    session_regenerate_id(true);

    $_SESSION['user_id']  = (int) $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role']     = $user['role'];

    $update = $pdo->prepare('UPDATE users SET last_login_at = NOW(), failed_attempts = 0, locked_until = NULL WHERE id = ?');
    $update->execute([$user['id']]);

    logActivity($pdo, (int) $user['id'], 'Login', 'User logged in as ' . $user['role']);

    return ['success' => true, 'user' => $user];
}

function logoutUser(PDO $pdo): void
{
    if (!empty($_SESSION['user_id'])) {
        logActivity($pdo, (int) $_SESSION['user_id'], 'Logout', 'User logged out');
    }
    clearRememberToken($pdo);
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie('PHPSESSID', '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

/**
 * Issues a "Remember Me" cookie using the selector/validator pattern (the
 * validator is never stored in plain form — only its SHA-256 hash is).
 */
function issueRememberToken(PDO $pdo, int $userId): void
{
    $selector = bin2hex(random_bytes(9));
    $validator = bin2hex(random_bytes(32));
    $expiresAt = time() + REMEMBER_DAYS * 86400;

    $pdo->prepare('INSERT INTO remember_tokens (user_id, selector, validator_hash, expires_at) VALUES (?,?,?,?)')
        ->execute([$userId, $selector, hash('sha256', $validator), date('Y-m-d H:i:s', $expiresAt)]);

    setcookie(REMEMBER_COOKIE, $selector . ':' . $validator, [
        'expires'  => $expiresAt,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
}

/** Silently logs the user in from a valid remember-me cookie, if any. Returns true on success. */
function attemptRememberLogin(PDO $pdo): bool
{
    if (empty($_COOKIE[REMEMBER_COOKIE]) || !str_contains($_COOKIE[REMEMBER_COOKIE], ':')) {
        return false;
    }
    [$selector, $validator] = explode(':', $_COOKIE[REMEMBER_COOKIE], 2);

    $stmt = $pdo->prepare(
        'SELECT rt.user_id, rt.validator_hash, u.username, u.role, u.status
         FROM remember_tokens rt JOIN users u ON u.id = rt.user_id
         WHERE rt.selector = ? AND rt.expires_at > NOW() LIMIT 1'
    );
    $stmt->execute([$selector]);
    $row = $stmt->fetch();

    if (!$row || !hash_equals($row['validator_hash'], hash('sha256', $validator)) || $row['status'] !== 'Active') {
        setcookie(REMEMBER_COOKIE, '', time() - 3600, '/');
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['user_id']  = (int) $row['user_id'];
    $_SESSION['username'] = $row['username'];
    $_SESSION['role']     = $row['role'];

    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$row['user_id']]);
    logActivity($pdo, (int) $row['user_id'], 'Login', 'Auto-login via Remember Me');

    return true;
}

function clearRememberToken(PDO $pdo): void
{
    if (!empty($_COOKIE[REMEMBER_COOKIE])) {
        $selector = explode(':', $_COOKIE[REMEMBER_COOKIE], 2)[0] ?? null;
        if ($selector) {
            $pdo->prepare('DELETE FROM remember_tokens WHERE selector = ?')->execute([$selector]);
        }
        setcookie(REMEMBER_COOKIE, '', time() - 3600, '/');
    }
}

function isLoggedIn(): bool
{
    if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
        return false;
    }
    if (!in_array($_SESSION['role'], ['admin', 'student'], true)) {
        // Stale session of a role that no longer exists (e.g. the removed Candidate portal): treat as signed out.
        unset($_SESSION['user_id'], $_SESSION['username'], $_SESSION['role']);
        return false;
    }
    return true;
}

function currentUserId(): ?int
{
    return $_SESSION['user_id'] ?? null;
}

function currentRole(): ?string
{
    return $_SESSION['role'] ?? null;
}

function requireLogin(): void
{
    if (!isLoggedIn()) {
        redirect(BASE_URL . '/auth/login.php');
    }
    enforceDirectorScope();
    // Forced password-change-on-first-login is disabled for now (enforcePasswordChange() below).
}

/** Pages a Director may open (view only): the dashboard, the three result pages and their own profile. */
const DIRECTOR_PAGES = ['/admin/dashboard.php', '/admin/results.php', '/admin/result_paper.php', '/admin/result_poster.php',
                        '/admin/profile.php', '/auth/change_password.php', '/auth/logout.php'];

/** A Social Affairs user whose Position is "Director": sees the results only, changes nothing. */
function isDirector(): bool
{
    global $pdo;
    static $cache = [];
    $uid = currentUserId();
    if (currentRole() !== 'admin' || !$uid) return false;
    if (!array_key_exists($uid, $cache)) {
        $q = $pdo->prepare('SELECT position_title FROM users WHERE id = ?');
        $q->execute([$uid]);
        $cache[$uid] = $q->fetchColumn() === 'Director';
    }
    return $cache[$uid];
}

/** Keeps a Director inside DIRECTOR_PAGES: any other page or API answers 403. */
function enforceDirectorScope(): void
{
    if (!isDirector()) return;
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    foreach (DIRECTOR_PAGES as $p) {
        if (str_ends_with($script, $p)) return;
    }
    if (isApiRequest() || str_contains($script, '/api/')) {
        jsonResponse(['success' => false, 'message' => 'The Director can only view the dashboard and the results.'], 403);
    }
    http_response_code(403);
    die('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><div style="font-family:system-ui;max-width:520px;margin:15vh auto;padding:0 16px;text-align:center">'
        . '<h2>Lama ogola</h2><p>Director-ku wuxuu arki karaa oo kaliya Dashboard-ka, Live Results, Result Paper iyo Result Poster.</p>'
        . '<p><a href="' . e(BASE_URL) . '/admin/dashboard.php">&larr; Ku noqo Dashboard-ka</a></p></div>');
}

/**
 * Site-wide gate: a user whose must_change_password flag is still set must
 * land on change_password.php no matter which URL they navigate to next
 * (not just right after the login POST). Called by every requireLogin().
 */
function enforcePasswordChange(): void
{
    global $pdo;

    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if (in_array($script, ['change_password.php', 'logout.php'], true)) {
        return;
    }

    static $mustChange = null;
    if ($mustChange === null) {
        $stmt = $pdo->prepare('SELECT must_change_password FROM users WHERE id = ?');
        $stmt->execute([currentUserId()]);
        $mustChange = (int) $stmt->fetchColumn();
    }

    if ($mustChange === 1) {
        redirect(BASE_URL . '/auth/change_password.php');
    }
}

function requireRole(string ...$roles): void
{
    requireLogin();
    if (!in_array(currentRole(), $roles, true)) {
        http_response_code(403);
        die('You are not authorized to access this page.');
    }
}

function roleHomePath(string $role): string
{
    return match ($role) {
        'admin' => BASE_URL . '/admin/dashboard.php',
        'student' => BASE_URL . '/student/dashboard.php',
        default => BASE_URL . '/auth/login.php',
    };
}

/**
 * Attendance pages: the Social Affairs Officer, or a student who is an ACTIVE
 * Attendance Taker (Election Committee). Everyone else gets 403.
 */
function requireAttendanceAccess(): void
{
    global $pdo;
    requireLogin();
    if (currentRole() === 'admin' || (currentRole() === 'student' && (isAttendanceTaker($pdo) || isChairperson($pdo)))) return;
    if (isApiRequest()) jsonResponse(['success' => false, 'message' => 'Only Attendance Takers can do this.'], 403);
    http_response_code(403);
    die('You are not an Attendance Taker.');
}

/** Pages shared by the Social Affairs Officer and the Chairperson (second level). */
function requireStaff(): void
{
    global $pdo;
    requireLogin();
    if (currentRole() === 'admin' || (currentRole() === 'student' && isChairperson($pdo))) return;
    if (isApiRequest()) jsonResponse(['success' => false, 'message' => 'Only the Social Affairs Officer or the Chairperson can do this.'], 403);
    http_response_code(403);
    die('You are not authorized to access this page.');
}

/** Inside a shared API: stop the Chairperson from an officer-only change. */
function requireOfficerAction(): void
{
    if (currentRole() !== 'admin') {
        jsonResponse(['success' => false, 'message' => 'Only the Social Affairs Officer can do this (not the Chairperson).'], 403);
    }
}
