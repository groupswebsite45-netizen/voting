<?php
/** Users API (admin only). */
require_once __DIR__ . '/../config/config.php';
header('Content-Type: application/json');
requireRole('admin');

$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

if ($action === 'list' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = $pdo->query("SELECT id, admin_id, username, full_name, position_title, phone, photo, role, status, created_at FROM users WHERE role = 'admin' ORDER BY created_at DESC, id DESC")->fetchAll();
    jsonResponse(['data' => $rows]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}
requireCsrf();

if ($action === 'create' || $action === 'update') {
    $id = (int) ($_POST['id'] ?? 0);
    $username = trim($_POST['username'] ?? '');
    $fullName = trim($_POST['full_name'] ?? '');
    $phone = normalizePhone($_POST['phone'] ?? '');
    $position = trim($_POST['position_title'] ?? '');
    $status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

    if ($fullName === '' || mb_strlen($fullName) > 100) {
        jsonResponse(['success' => false, 'message' => 'Full name is required (max 100 characters).'], 422);
    }
    if ($id === 0 && !preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
        jsonResponse(['success' => false, 'message' => 'Username must be 3-50 characters (letters, numbers, dot, dash, underscore).'], 422);
    }
    if (!in_array($position, adminPositions(), true)) {
        jsonResponse(['success' => false, 'message' => 'Please choose a valid position.'], 422);
    }
    if (!$phone) {
        fieldErrors(['phone' => PHONE_RULE]);
    }
    if ($id > 0 && $id === currentUserId() && $status === 'Inactive') {
        jsonResponse(['success' => false, 'message' => 'You cannot deactivate your own account.'], 422);
    }

    $errs = [];
    if ($id === 0) {
        $uq = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
        $uq->execute([$username]);
        if ((int) $uq->fetchColumn() > 0) $errs['username'] = 'This username is already in use.';
    }
    if ($by = phoneUsedBy($pdo, $phone, $id)) $errs['phone'] = "Phone number is already in use by {$by}.";
    fieldErrors($errs);

    try {
        $oldPhoto = null;
        if ($id > 0) {
            $chk = $pdo->prepare('SELECT photo, role FROM users WHERE id = ?');
            $chk->execute([$id]);
            $cur = $chk->fetch();
            if (!$cur || $cur['role'] !== 'admin') {
                jsonResponse(['success' => false, 'message' => 'Social Affairs Officer account not found.'], 404);
            }
            $oldPhoto = $cur['photo'];
        }
        $photo = handlePhotoUpload($_FILES['photo'] ?? [], UPLOAD_PATH_ADMINS, $oldPhoto ?: null);

        if ($id > 0) {
            $sql = 'UPDATE users SET full_name=?, position_title=?, phone=?, status=?';
            $params = [$fullName, $position ?: null, $phone, $status];
            if ($photo) { $sql .= ', photo=?'; $params[] = $photo; }
            $pdo->prepare($sql . ' WHERE id=?')->execute(array_merge($params, [$id]));
            logActivity($pdo, currentUserId(), 'Admin Updated', "Admin #{$id}");
            jsonResponse(['success' => true, 'message' => 'Social Affairs Officer updated successfully.']);
        }

        $adminId = generateUniqueCode($pdo, 'users', 'admin_id', 'SNUGM-AD26');
        // A new officer starts with a random 5-digit password (same rule as students), shown once to the person who registers them.
        $temp = randomStudentPassword();
        $pdo->prepare(
            'INSERT INTO users (admin_id, username, full_name, position_title, email, phone, photo, password, role, status, must_change_password)
             VALUES (?,?,?,?,?,?,?,?,"admin",?,1)'
        )->execute([$adminId, $username, $fullName, $position ?: null, null, $phone, $photo, password_hash($temp, PASSWORD_DEFAULT), $status]);
        logActivity($pdo, currentUserId(), 'Admin Created', "Username: {$username}, Admin ID: {$adminId}");
        jsonResponse(['success' => true, 'message' => "Social Affairs Officer created. Officer ID: {$adminId}.", 'username' => $username, 'password' => $temp]);
    } catch (RuntimeException $e) {
        jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
    } catch (PDOException $e) {
        $msg = (int) $e->getCode() === 23000 ? 'This username is already in use.' : 'Could not save admin.';
        jsonResponse(['success' => false, 'message' => $msg], 422);
    }
}

if ($action === 'toggle') {
    $id = (int) ($_POST['id'] ?? 0);
    if ($id === currentUserId()) {
        jsonResponse(['success' => false, 'message' => 'You cannot deactivate your own account.'], 422);
    }
    $stmt = $pdo->prepare("SELECT status, username FROM users WHERE id = ? AND role = 'admin'");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) jsonResponse(['success' => false, 'message' => 'User not found.'], 404);
    $newStatus = $row['status'] === 'Active' ? 'Inactive' : 'Active';
    $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$newStatus, $id]);
    logActivity($pdo, currentUserId(), 'User Status Changed', "{$row['username']} -> {$newStatus}");
    jsonResponse(['success' => true, 'message' => "User marked as {$newStatus}."]);
}

if ($action === 'reset_password') {
    $id = (int) ($_POST['id'] ?? 0);
    $stmt = $pdo->prepare("SELECT username, admin_id FROM users WHERE id = ? AND role = 'admin'");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) jsonResponse(['success' => false, 'message' => 'User not found.'], 404);
    $username = $row['username'];

    $temp = randomStudentPassword();
    $pdo->prepare('UPDATE users SET password = ?, must_change_password = 1 WHERE id = ?')
        ->execute([password_hash($temp, PASSWORD_DEFAULT), $id]);
    $pdo->prepare('DELETE FROM remember_tokens WHERE user_id = ?')->execute([$id]);
    logActivity($pdo, currentUserId(), 'Password Reset', "User: {$username}");
    jsonResponse(['success' => true, 'message' => 'Password-ka waa la beddelay.', 'username' => $username, 'password' => $temp]);
}

if ($action === 'delete') {
    // Permanently remove a Social Affairs Officer: the remover confirms with their own password and a reason;
    // a numbered record is kept in user_deletions and printed as the confirmation letter.
    $id = (int) ($_POST['id'] ?? 0);
    $reason = trim((string) ($_POST['reason'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    // Every officer (the owner najka included) can be deleted by another Social Affairs Office user, never by themselves,
    // so the person deleting is always an active admin who stays: the system is never left without one.
    if ($id === currentUserId()) {
        jsonResponse(['success' => false, 'message' => 'You cannot delete your own account. Another Social Affairs Office user must do it.'], 422);
    }
    $stmt = $pdo->prepare("SELECT id, admin_id, username, full_name, position_title, phone, photo, created_at FROM users WHERE id = ? AND role = 'admin'");
    $stmt->execute([$id]);
    $officer = $stmt->fetch();
    if (!$officer) jsonResponse(['success' => false, 'message' => 'Social Affairs Officer account not found.'], 404);
    if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
        fieldErrors(['reason' => 'Write the reason for removal (5-500 characters).']);
    }

    // Password check with a short lockout after 5 wrong tries (per session).
    $lock = $_SESSION['user_delete_lock'] ?? ['n' => 0, 'until' => 0];
    if ($lock['until'] > time()) {
        jsonResponse(['success' => false, 'message' => 'Too many wrong passwords. Try again in ' . ceil(($lock['until'] - time()) / 60) . ' minute(s).'], 429);
    }
    $me = $pdo->prepare('SELECT full_name, username, position_title, password FROM users WHERE id = ?');
    $me->execute([currentUserId()]);
    $me = $me->fetch();
    if (!$me || !password_verify($password, $me['password'])) {
        $lock['n']++;
        if ($lock['n'] >= 5) $lock = ['n' => 0, 'until' => time() + 300];
        $_SESSION['user_delete_lock'] = $lock;
        fieldErrors(['password' => 'Your password is incorrect.']);
    }
    unset($_SESSION['user_delete_lock']);

    try {
        $pdo->beginTransaction();
        $year = date('Y');
        $seq = $pdo->prepare('SELECT COUNT(*) FROM user_deletions WHERE YEAR(deleted_at) = ? FOR UPDATE');
        $seq->execute([$year]);
        $letterNo = sprintf('SNUGM/SAO/DEL/%s/%03d', $year, (int) $seq->fetchColumn() + 1);

        $pdo->prepare(
            'INSERT INTO user_deletions (letter_no, user_ref, admin_id, username, full_name, position_title, phone, photo,
                                         account_created_at, reason, deleted_by, deleted_by_name, deleted_by_position)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $letterNo, $officer['id'], $officer['admin_id'], $officer['username'], $officer['full_name'], $officer['position_title'],
            $officer['phone'], $officer['photo'], $officer['created_at'], $reason, currentUserId(),
            $me['full_name'] ?: $me['username'], $me['position_title'] ?: 'Social Affairs Office',
        ]);
        $recordId = (int) $pdo->lastInsertId();
        // remember_tokens / password_resets cascade; attendance, elections, chairpersons etc. keep their rows (created_by -> NULL).
        $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'admin'")->execute([$id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('users delete: ' . $e->getMessage());
        jsonResponse(['success' => false, 'message' => 'Could not delete the account. Nothing was changed.'], 500);
    }

    logActivity($pdo, currentUserId(), 'Admin Deleted', "{$officer['username']} ({$letterNo})");
    jsonResponse([
        'success' => true,
        'message' => "{$officer['username']} was deleted. Confirmation letter {$letterNo} is ready.",
        'letter_url' => BASE_URL . '/admin/user_deletion_letter.php?id=' . $recordId,
    ]);
}

jsonResponse(['success' => false, 'message' => 'Unknown action.'], 400);
