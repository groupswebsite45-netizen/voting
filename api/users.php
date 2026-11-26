<?php
/** Users API (admin only). */
require_once __DIR__ . '/../config/config.php';
header('Content-Type: application/json');
requireRole('admin');

$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

if ($action === 'list' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = $pdo->query("SELECT id, admin_id, username, full_name, position_title, email, phone, photo, role, status, created_at FROM users WHERE role = 'admin' ORDER BY created_at DESC, id DESC")->fetchAll();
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
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $position = trim($_POST['position_title'] ?? '');
    $status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

    if ($fullName === '' || mb_strlen($fullName) > 100) {
        jsonResponse(['success' => false, 'message' => 'Full name is required (max 100 characters).'], 422);
    }
    if ($id === 0 && !preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
        jsonResponse(['success' => false, 'message' => 'Username must be 3-50 characters (letters, numbers, dot, dash, underscore).'], 422);
    }
    if ($position !== '' && !in_array($position, adminPositions(), true)) {
        jsonResponse(['success' => false, 'message' => 'Please choose a valid position.'], 422);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
        jsonResponse(['success' => false, 'message' => 'Please enter a valid email address.'], 422);
    }
    if (!preg_match('/^\d{9}$/', $phone)) {
        jsonResponse(['success' => false, 'message' => 'Phone must be exactly 9 digits (for example 615837586).'], 422);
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
    $dup = $pdo->prepare('SELECT COUNT(*) FROM users WHERE role = "admin" AND phone = ? AND id != ?');
    $dup->execute([$phone, $id]);
    if ((int) $dup->fetchColumn() > 0) $errs['phone'] = 'Phone number is already in use by another Social Affairs Officer account.';
    if ($by = emailUsedBy($pdo, $email, $id)) $errs['email'] = "Email address is already in use by {$by}.";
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
            $sql = 'UPDATE users SET full_name=?, position_title=?, email=?, phone=?, status=?';
            $params = [$fullName, $position ?: null, $email, $phone, $status];
            if ($photo) { $sql .= ', photo=?'; $params[] = $photo; }
            $pdo->prepare($sql . ' WHERE id=?')->execute(array_merge($params, [$id]));
            logActivity($pdo, currentUserId(), 'Admin Updated', "Admin #{$id}");
            jsonResponse(['success' => true, 'message' => 'Social Affairs Officer updated successfully.']);
        }

        $adminId = generateUniqueCode($pdo, 'users', 'admin_id', 'SNUGM-AD26');
        // A new admin starts with username + last 4 digits of the Admin ID and must change it after first login.
        $pdo->prepare(
            'INSERT INTO users (admin_id, username, full_name, position_title, email, phone, photo, password, role, status, must_change_password)
             VALUES (?,?,?,?,?,?,?,?,"admin",?,1)'
        )->execute([$adminId, $username, $fullName, $position ?: null, $email, $phone, $photo, password_hash(adminDefaultPassword($username, $adminId), PASSWORD_DEFAULT), $status]);
        logActivity($pdo, currentUserId(), 'Admin Created', "Username: {$username}, Admin ID: {$adminId}");
        jsonResponse(['success' => true, 'message' => "Social Affairs Officer created. Officer ID: {$adminId}. Password: username + last 4 digits of the Officer ID ({$username}" . substr($adminId, -4) . ")."]);
    } catch (RuntimeException $e) {
        jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
    } catch (PDOException $e) {
        $msg = (int) $e->getCode() === 23000 ? 'This username or email is already in use.' : 'Could not save admin.';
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

    $temp = adminDefaultPassword($username, (string) $row['admin_id']);
    $pdo->prepare('UPDATE users SET password = ?, must_change_password = 1 WHERE id = ?')
        ->execute([password_hash($temp, PASSWORD_DEFAULT), $id]);
    logActivity($pdo, currentUserId(), 'Password Reset', "User: {$username}");
    jsonResponse(['success' => true, 'message' => "Password reset to username + last 4 digits of the Officer ID: {$temp}"]);
}

jsonResponse(['success' => false, 'message' => 'Unknown action.'], 400);
