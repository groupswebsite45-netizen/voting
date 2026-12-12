<?php
require_once __DIR__ . '/../config/config.php';
requireRole('admin');

$stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
$stmt->execute([currentUserId()]);
$user = $stmt->fetch();

// The officer edits their own phone number here ("Forgot Password" sends the code by SMS to it).
$formError = null;
$loginError = null;
$photoError = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'photo') {
    // The officer's own profile picture (JPG / PNG / WebP, max 2MB); the old file is removed.
    requireCsrf();
    try {
        $photo = handlePhotoUpload($_FILES['photo'] ?? [], UPLOAD_PATH_ADMINS, $user['photo'] ?: null);
        if (!$photo) throw new RuntimeException('Choose a photo first.');
        $pdo->prepare('UPDATE users SET photo = ? WHERE id = ?')->execute([$photo, $user['id']]);
        flash('success', 'Your profile picture was updated.');
        redirect(BASE_URL . '/admin/profile.php');
    } catch (RuntimeException $e) {
        $photoError = $e->getMessage();
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'photo_remove') {
    requireCsrf();
    if ($user['photo'] && is_file(UPLOAD_PATH_ADMINS . '/' . $user['photo'])) @unlink(UPLOAD_PATH_ADMINS . '/' . $user['photo']);
    $pdo->prepare('UPDATE users SET photo = NULL WHERE id = ?')->execute([$user['id']]);
    flash('success', 'Your profile picture was removed. The default picture is shown.');
    redirect(BASE_URL . '/admin/profile.php');
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'login') {
    // New login username for the officer, confirmed with the current password.
    requireCsrf();
    $newUsername = trim((string) ($_POST['new_username'] ?? ''));
    $currentPw   = (string) ($_POST['current_password'] ?? '');
    $taken = $pdo->prepare('SELECT COUNT(*) FROM users WHERE username = ? AND id <> ?');
    $taken->execute([$newUsername, $user['id']]);
    $studentId = $pdo->prepare('SELECT COUNT(*) FROM students WHERE student_id = ?');
    $studentId->execute([$newUsername]);
    if (!preg_match('/^[A-Za-z][A-Za-z0-9._-]{3,29}$/', $newUsername)) {
        $loginError = 'Username must be 4–30 characters, start with a letter, and use only letters, numbers, dot, dash or underscore.';
    } elseif (strcasecmp($newUsername, $user['username']) === 0) {
        $loginError = 'This is already your username.';
    } elseif ((int) $taken->fetchColumn() > 0 || (int) $studentId->fetchColumn() > 0) {
        $loginError = 'This username is already used by another account.';
    } elseif (!password_verify($currentPw, $user['password'])) {
        $loginError = 'Current password is incorrect.';
    } else {
        $pdo->prepare('UPDATE users SET username = ? WHERE id = ?')->execute([$newUsername, $user['id']]);
        $_SESSION['username'] = $newUsername;
        flash('success', 'Your login username is now "' . $newUsername . '". Use it next time you sign in.');
        redirect(BASE_URL . '/admin/profile.php');
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $phone = normalizePhone($_POST['phone'] ?? '');
    if (!$phone) {
        $formError = PHONE_RULE;
    } elseif ($by = phoneUsedBy($pdo, $phone, (int) $user['id'])) {
        $formError = "This phone number is already used by {$by}.";
    } else {
        $pdo->prepare('UPDATE users SET phone = ? WHERE id = ?')->execute([$phone, $user['id']]);
        flash('success', 'Your contact details were saved. "Forgot Password?" now sends the code by SMS to ' . formatPhone($phone) . '.');
        redirect(BASE_URL . '/admin/profile.php');
    }
}

$pageTitle = 'My Profile';
$activeMenu = 'profile';
require_once __DIR__ . '/../includes/layout_start.php';
?>

<div class="row g-3 justify-content-center">
    <div class="col-12 col-lg-5">
        <div class="card rounded-4 h-100">
            <div class="card-body text-center">
                <form method="post" enctype="multipart/form-data" id="photoForm" class="avatar-block mb-3">
                    <?= csrfField() ?>
                    <input type="hidden" name="form" value="photo">
                    <label class="avatar-picker" for="pf_photo" title="Click to change your profile picture">
                        <img id="pfPhotoPreview" src="<?= e(adminImageUrl($user['photo'])) ?>" alt="Profile picture">
                        <span class="avatar-cam"><i class="bi bi-camera-fill"></i></span>
                    </label>
                    <input type="file" name="photo" id="pf_photo" accept=".jpg,.jpeg,.png,.webp" hidden>
                    <div class="avatar-hint">Click the picture to change it<br><span>JPG, PNG or WebP &middot; max 2MB</span></div>
                    <div class="d-none mt-2 gap-2 justify-content-center" id="pfPhotoActions">
                        <button class="btn btn-primary btn-sm"><i class="bi bi-upload"></i> Save picture</button>
                        <a href="<?= e(BASE_URL) ?>/admin/profile.php" class="btn btn-outline-secondary btn-sm">Cancel</a>
                    </div>
                </form>
                <?php if ($photoError): ?><div class="alert alert-danger py-2 small"><?= e($photoError) ?></div><?php endif; ?>
                <?php if ($user['photo']): ?>
                    <form method="post" class="mb-3" onsubmit="return confirm('Remove your profile picture?');">
                        <?= csrfField() ?>
                        <input type="hidden" name="form" value="photo_remove">
                        <button class="btn btn-link btn-sm text-danger p-0"><i class="bi bi-trash3"></i> Remove picture</button>
                    </form>
                <?php endif; ?>
                <h5 class="mb-0"><?= e($user['full_name'] ?: $user['username']) ?></h5>
                <div class="text-muted mb-4"><?= e($user['position_title'] ?: 'Social Affairs Officer') ?></div>
                <div class="table-responsive">
                <table class="table table-striped text-start mb-3">
                    <tr><th>Officer ID</th><td><?= e($user['admin_id'] ?: '-') ?></td></tr>
                    <tr><th>Username</th><td><?= e($user['username']) ?></td></tr>
                    <tr><th>Full Name</th><td><?= e($user['full_name'] ?: '-') ?></td></tr>
                    <tr><th>Position</th><td><?= e($user['position_title'] ?: '-') ?></td></tr>
                    <tr><th>Status</th><td><?= statusBadge($user['status']) ?></td></tr>
                    <tr><th>Last Login</th><td><?= e(formatDateTime($user['last_login_at'])) ?></td></tr>
                </table>
                </div>
                <a href="<?= e(BASE_URL) ?>/auth/change_password.php" class="btn btn-outline-primary"><i class="bi bi-key"></i> Change Password</a>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-5 d-flex flex-column gap-3">
        <div class="card rounded-4">
            <div class="card-body">
                <h6 class="fw-bold mb-1"><i class="bi bi-person-lock"></i> Login details</h6>
                <p class="text-muted small">Choose your own login username. To change your password use <a href="<?= e(BASE_URL) ?>/auth/change_password.php">Change Password</a>.</p>
                <?php if ($user['username'] === 'admin'): ?>
                    <div class="alert alert-warning py-2 small"><i class="bi bi-exclamation-triangle"></i> You still use the default username <b>admin</b>. Change it, and change the default password too.</div>
                <?php endif; ?>
                <?php if ($loginError): ?><div class="alert alert-danger py-2"><?= e($loginError) ?></div><?php endif; ?>
                <form method="post" novalidate autocomplete="off">
                    <?= csrfField() ?>
                    <input type="hidden" name="form" value="login">
                    <div class="mb-3">
                        <label class="form-label" for="pf_username">New username</label>
                        <input type="text" name="new_username" id="pf_username" class="form-control" maxlength="30" required placeholder="e.g. social.affairs" value="<?= e($_POST['new_username'] ?? '') ?>">
                        <div class="form-text">4–30 characters: letters, numbers, dot, dash or underscore.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="pf_curpw">Current password</label>
                        <input type="password" name="current_password" id="pf_curpw" class="form-control" required autocomplete="current-password">
                    </div>
                    <button class="btn btn-primary"><i class="bi bi-check2-circle"></i> Change Username</button>
                </form>
            </div>
        </div>
        <div class="card rounded-4 flex-grow-1">
            <div class="card-body">
                <h6 class="fw-bold mb-1"><i class="bi bi-telephone"></i> Telephone number</h6>
                <p class="text-muted small">Your telephone number receives the SMS code when you use "Forgot Password?".</p>
                <?php if (empty($user['phone'])): ?>
                    <div class="alert alert-warning py-2 small"><i class="bi bi-exclamation-triangle"></i> No phone number yet — add your telephone number so you can recover your account.</div>
                <?php endif; ?>
                <?php if ($formError): ?><div class="alert alert-danger py-2"><?= e($formError) ?></div><?php endif; ?>
                <form method="post" novalidate>
                    <?= csrfField() ?>
                    <div class="mb-3">
                        <label class="form-label" for="pf_phone">Telephone Number</label>
                        <input type="tel" name="phone" id="pf_phone" class="form-control" inputmode="tel" maxlength="16" required placeholder="Telephone number" value="<?= e($_POST['phone'] ?? ($user['phone'] ? '0' . $user['phone'] : '')) ?>">
                    </div>
                    <button class="btn btn-primary"><i class="bi bi-save"></i> Save</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = '<script>
document.getElementById("pf_photo").addEventListener("change", function () {
    const f = this.files[0];
    if (!f) return;
    if (f.size > 2 * 1024 * 1024) { SJS.toast("Photo must be 2MB or smaller.", "error"); this.value = ""; return; }
    if (!/^image\/(jpeg|png|webp)$/.test(f.type)) { SJS.toast("Only JPG, PNG or WebP pictures.", "error"); this.value = ""; return; }
    document.getElementById("pfPhotoPreview").src = URL.createObjectURL(f);
    const a = document.getElementById("pfPhotoActions"); a.classList.remove("d-none"); a.classList.add("d-flex");
});
</script>';
require_once __DIR__ . '/../includes/layout_end.php';
?>
