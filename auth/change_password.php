<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/otp.php';   // passwordProblem(): same rules as Sign Up / Forgot Password
requireLogin();

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    $current = (string) ($_POST['current_password'] ?? '');
    $new     = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    $stmt = $pdo->prepare('SELECT password FROM users WHERE id = ?');
    $stmt->execute([currentUserId()]);
    $hash = $stmt->fetchColumn();

    // Optional recovery phone for accounts that have none yet (Forgot Password sends the code by SMS).
    $rawPhone = trim((string) ($_POST['recovery_phone'] ?? ''));
    $newPhone = $rawPhone === '' ? null : normalizePhone($rawPhone);
    if ($rawPhone !== '' && !$newPhone) {
        $error = PHONE_RULE;
    } elseif ($newPhone && ($by = phoneUsedBy($pdo, $newPhone, currentUserId()))) {
        $error = "This phone number is already used by {$by}.";
    }

    if ($error) {
        // keep the message above
    } elseif (!password_verify($current, $hash)) {
        $error = 'Current password is incorrect.';
    } elseif ($new === $current) {
        $error = 'The new password must be different from the current one.';
    } elseif ($problem = (currentRole() === 'student' ? studentPasswordProblem($new, $confirm) : passwordProblem($new, $confirm))) {
        $error = $problem;
    } else {
        $update = $pdo->prepare('UPDATE users SET password = ?, must_change_password = 0 WHERE id = ?');
        $update->execute([password_hash($new, PASSWORD_DEFAULT), currentUserId()]);
        if ($newPhone) {
            $pdo->prepare('UPDATE users SET phone = ? WHERE id = ? AND (phone IS NULL OR phone = "")')->execute([$newPhone, currentUserId()]);
        }
        logActivity($pdo, currentUserId(), 'Password Changed', 'User changed their password');
        flash('success', 'Password updated successfully.');
        redirect(roleHomePath(currentRole()));
    }
}

$stmt = $pdo->prepare('SELECT phone FROM users WHERE id = ?');
$stmt->execute([currentUserId()]);
$hasPhone = (string) $stmt->fetchColumn() !== '';
$pwAttr = currentRole() === 'student' ? 'inputmode="numeric" pattern="\d{5}" maxlength="5" autocomplete="new-password" placeholder="00000"' : 'minlength="8"';
$schoolName = getSetting($pdo, 'school_name', 'Somali National University Galmudug Branch');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" sizes="32x32" href="<?= BASE_URL ?>/img/logo/favicon-32.png">
    <link rel="icon" type="image/png" sizes="192x192" href="<?= BASE_URL ?>/img/logo/favicon-192.png">
    <link rel="apple-touch-icon" href="<?= BASE_URL ?>/img/logo/apple-touch-icon.png">
<meta charset="UTF-8">
<meta name="robots" content="noindex, nofollow">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Change Password | <?= e($schoolName) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/login.css">
</head>
<body>
<div class="lp-standalone-wrapper">
    <div class="lp-card" style="max-width:440px;">
        <div class="lp-icon-badge"><i class="fa-solid fa-shield-halved"></i></div>
        <h2>Change Your Password</h2>
        <p class="lp-subtitle">Enter your current password, then choose a new one (at least 8 characters, letters and numbers).</p>
        <div class="lp-divider"></div>

        <?php if ($error): ?>
            <div class="alert alert-danger py-2"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" id="cpForm" novalidate>
            <?= csrfField() ?>

            <div class="lp-field">
                <label for="current_password">Current Password</label>
                <div class="lp-input-group">
                    <i class="fa-solid fa-lock lp-icon"></i>
                    <input type="password" name="current_password" id="current_password" class="form-control pw-toggle" style="padding-right:42px;" required>
                    <button type="button" class="lp-toggle-password" tabindex="-1" aria-label="Show or hide password"><i class="fa-solid fa-eye"></i></button>
                </div>
            </div>

            <div class="lp-field">
                <label for="new_password">New Password</label>
                <div class="lp-input-group">
                    <i class="fa-solid fa-key lp-icon"></i>
                    <input type="password" name="new_password" id="new_password" class="form-control pw-toggle" style="padding-right:42px;" <?= $pwAttr ?> required>
                    <button type="button" class="lp-toggle-password" tabindex="-1" aria-label="Show or hide password"><i class="fa-solid fa-eye"></i></button>
                </div>
            </div>

            <div class="lp-field">
                <label for="confirm_password">Confirm New Password</label>
                <div class="lp-input-group">
                    <i class="fa-solid fa-key lp-icon"></i>
                    <input type="password" name="confirm_password" id="confirm_password" class="form-control pw-toggle" style="padding-right:42px;" <?= $pwAttr ?> required>
                    <button type="button" class="lp-toggle-password" tabindex="-1" aria-label="Show or hide password"><i class="fa-solid fa-eye"></i></button>
                </div>
            </div>

            <?php if (!$hasPhone): ?>
            <div class="lp-field">
                <label for="recovery_phone">Recovery Phone <span class="text-muted fw-normal">(optional)</span></label>
                <div class="lp-input-group">
                    <i class="fa-solid fa-mobile-screen-button lp-icon"></i>
                    <input type="tel" name="recovery_phone" id="recovery_phone" class="form-control" placeholder="Telephone number" maxlength="16" inputmode="tel" value="<?= e($_POST['recovery_phone'] ?? '') ?>">
                </div>
                <div class="form-text">Add your telephone number so you can reset your password with an SMS code if you ever forget it.</div>
            </div>
            <?php endif; ?>

            <button type="submit" class="lp-btn-submit" id="submitBtn">Update Password <i class="fa-solid fa-arrow-right"></i></button>
        </form>

        <div class="text-center mt-3">
            <a href="<?= e(roleHomePath(currentRole())) ?>" onclick="if (document.referrer.indexOf(location.host) !== -1) { history.back(); return false; }" class="small text-decoration-none" style="color:#0B8F4D;font-weight:600;"><i class="fa-solid fa-arrow-left"></i> Back</a>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.lp-toggle-password').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const input = btn.previousElementSibling;
        const isHidden = input.type === 'password';
        input.type = isHidden ? 'text' : 'password';
        btn.querySelector('i').className = isHidden ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
    });
});
document.getElementById('cpForm').addEventListener('submit', function () {
    const btn = document.getElementById('submitBtn');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span> Updating...';
});
</script>
</body>
</html>
