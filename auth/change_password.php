<?php
/**
 * Change Password (students, Social Affairs Office and Director).
 * Every account uses the same rule: exactly 5 digits, not a run (12345) and not one digit repeated (11111).
 * Staff who still have an older, longer password type it as the current password; the new one must be 5 digits.
 */
require_once __DIR__ . '/../config/config.php';
requireLogin();

const CP_MAX_FAILS = 5;          // wrong current passwords before a pause
const CP_LOCK_SECONDS = 900;     // 15 minutes

$error = null;
$uid = currentUserId();
$isStudent = currentRole() === 'student';

$lockLeft = 0;
if (!empty($_SESSION['cp_lock_until']) && $_SESSION['cp_lock_until'] > time()) {
    $lockLeft = (int) ceil(($_SESSION['cp_lock_until'] - time()) / 60);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    $current = (string) ($_POST['current_password'] ?? '');
    $new     = (string) ($_POST['new_password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    $stmt = $pdo->prepare('SELECT password FROM users WHERE id = ?');
    $stmt->execute([$uid]);
    $hash = (string) $stmt->fetchColumn();

    // Optional recovery phone for accounts that have none yet (Forgot Password sends the code by SMS).
    $rawPhone = trim((string) ($_POST['recovery_phone'] ?? ''));
    $newPhone = $rawPhone === '' ? null : normalizePhone($rawPhone);

    if ($lockLeft > 0) {
        $error = "Password-ka hadda ayaa marar badan la khaldey. Sug {$lockLeft} daqiiqo kadibna isku day.";
    } elseif ($current === '') {
        $error = 'Geli password-ka aad hadda ku gasho.';
    } elseif (!password_verify($current, $hash)) {
        $_SESSION['cp_fails'] = ($_SESSION['cp_fails'] ?? 0) + 1;
        if ($_SESSION['cp_fails'] >= CP_MAX_FAILS) {
            $_SESSION['cp_lock_until'] = time() + CP_LOCK_SECONDS;
            $_SESSION['cp_fails'] = 0;
            logActivity($pdo, $uid, 'Change Password Locked', 'Too many wrong current passwords');
            $error = 'Password-ka hadda ayaa ' . CP_MAX_FAILS . ' jeer la khaldey. Sug 15 daqiiqo kadibna isku day.';
        } else {
            $left = CP_MAX_FAILS - $_SESSION['cp_fails'];
            $error = "Password-ka hadda waa khalad. Waxaa kuu harsan {$left} isku day.";
        }
    } elseif ($problem = studentPasswordProblem($new, $confirm)) {
        $error = $problem;
    } elseif ($new === $current) {
        $error = 'Password-ka cusub waa inuu ka duwanaadaa kan hadda.';
    } elseif ($rawPhone !== '' && !$newPhone) {
        $error = PHONE_RULE;
    } elseif ($newPhone && ($by = phoneUsedBy($pdo, $newPhone, $uid))) {
        $error = "Lambarkan waxaa isticmaala {$by}.";
    } else {
        $pdo->prepare('UPDATE users SET password = ?, must_change_password = 0, failed_attempts = 0, locked_until = NULL WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
        // "Remember Me" on other phones / computers stops working: they must log in with the new password.
        $pdo->prepare('DELETE FROM remember_tokens WHERE user_id = ?')->execute([$uid]);
        if ($newPhone) {
            $pdo->prepare('UPDATE users SET phone = ? WHERE id = ? AND (phone IS NULL OR phone = "")')->execute([$newPhone, $uid]);
        }
        unset($_SESSION['cp_fails'], $_SESSION['cp_lock_until']);
        logActivity($pdo, $uid, 'Password Changed', 'User changed their password');
        flash('success', 'Password-kaaga waa la beddelay. Marka xigta ku gal password-ka cusub (5 lambar).');
        redirect(roleHomePath(currentRole()));
    }
}

$stmt = $pdo->prepare('SELECT phone FROM users WHERE id = ?');
$stmt->execute([$uid]);
$hasPhone = (string) $stmt->fetchColumn() !== '';
$schoolName = getSetting($pdo, 'school_name', 'Somali National University Galmudug Branch');
// Students already have a 5-digit password; staff may still have an older, longer one.
$curAttr = $isStudent
    ? 'class="form-control code-box" inputmode="numeric" maxlength="5" placeholder="00000"'
    : 'class="form-control" style="padding-right:42px;" maxlength="72" placeholder="Password-ka hadda"';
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
<style>
.cp-rules { list-style: none; padding: 0; margin: 4px 0 18px; font-size: 13.5px; }
.cp-rules li { display: flex; align-items: center; gap: 8px; padding: 3px 0; color: #7b8a81; }
.cp-rules li i { width: 16px; text-align: center; color: #b9c4bd; }
.cp-rules li.ok { color: #0B8F4D; font-weight: 500; }
.cp-rules li.ok i { color: #0B8F4D; }
.cp-rules li.bad { color: #dc3545; }
.cp-rules li.bad i { color: #dc3545; }
.cp-who { font-size: 13px; background: #eef7f1; color: #2f5b43; border-radius: 10px; padding: 8px 12px; margin-bottom: 16px; }
.lp-btn-submit:disabled { opacity: .55; cursor: not-allowed; }
</style>
</head>
<body>
<div class="lp-standalone-wrapper">
    <div class="lp-card" style="max-width:440px;">
        <div class="lp-icon-badge"><i class="fa-solid fa-key"></i></div>
        <h2>Beddel Password-ka</h2>
        <p class="lp-subtitle">Password-ka cusub waa <strong>5 lambar</strong> (tusaale 48261), sida ardayda iyo shaqaalahaba.</p>
        <div class="lp-divider"></div>

        <?php if ($error): ?>
            <div class="alert alert-danger py-2"><i class="fa-solid fa-circle-exclamation"></i> <?= e($error) ?></div>
        <?php elseif ($lockLeft > 0): ?>
            <div class="alert alert-warning py-2"><i class="fa-solid fa-clock"></i> Sug <?= $lockLeft ?> daqiiqo kadibna isku day.</div>
        <?php endif; ?>

        <?php if (!$isStudent): ?>
            <div class="cp-who"><i class="fa-solid fa-circle-info"></i> Haddii password-kaagu hadda ka dheer yahay 5 lambar, ku qor sidiisa. Kan cusub ayaa noqonaya 5 lambar.</div>
        <?php endif; ?>

        <form method="post" id="cpForm" novalidate autocomplete="off">
            <?= csrfField() ?>

            <div class="lp-field">
                <label for="current_password" class="text-center">1. Password-ka hadda</label>
                <div class="lp-input-group">
                    <?php if (!$isStudent): ?><i class="fa-solid fa-lock lp-icon"></i><?php endif; ?>
                    <input type="password" name="current_password" id="current_password" <?= $curAttr ?> autocomplete="current-password" required autofocus>
                    <button type="button" class="lp-toggle-password" tabindex="-1" aria-label="Show or hide password"><i class="fa-solid fa-eye"></i></button>
                </div>
            </div>

            <div class="lp-field">
                <label for="new_password" class="text-center">2. Password cusub (5 lambar)</label>
                <div class="lp-input-group">
                    <input type="password" name="new_password" id="new_password" class="form-control code-box" inputmode="numeric" pattern="\d{5}" maxlength="5" autocomplete="new-password" placeholder="00000" required>
                    <button type="button" class="lp-toggle-password" tabindex="-1" aria-label="Show or hide password"><i class="fa-solid fa-eye"></i></button>
                </div>
            </div>

            <div class="lp-field">
                <label for="confirm_password" class="text-center">3. Mar kale geli password-ka cusub</label>
                <div class="lp-input-group">
                    <input type="password" name="confirm_password" id="confirm_password" class="form-control code-box" inputmode="numeric" pattern="\d{5}" maxlength="5" autocomplete="new-password" placeholder="00000" required>
                    <button type="button" class="lp-toggle-password" tabindex="-1" aria-label="Show or hide password"><i class="fa-solid fa-eye"></i></button>
                </div>
            </div>

            <ul class="cp-rules" id="cpRules">
                <li data-r="len"><i class="fa-regular fa-circle"></i> 5 lambar oo keliya</li>
                <li data-r="weak"><i class="fa-regular fa-circle"></i> Aan isku xigin (12345) ama isku mid ahayn (11111)</li>
                <li data-r="diff"><i class="fa-regular fa-circle"></i> Ka duwan password-ka hadda</li>
                <li data-r="same"><i class="fa-regular fa-circle"></i> Labada password cusub isku mid</li>
            </ul>

            <?php if (!$hasPhone): ?>
            <div class="lp-field">
                <label for="recovery_phone">Telephone-ka soo celinta <span class="text-muted fw-normal">(ikhtiyaari)</span></label>
                <div class="lp-input-group">
                    <i class="fa-solid fa-mobile-screen-button lp-icon"></i>
                    <input type="tel" name="recovery_phone" id="recovery_phone" class="form-control" placeholder="06x xxx xxxx" maxlength="16" inputmode="tel" value="<?= e($_POST['recovery_phone'] ?? '') ?>">
                </div>
                <div class="form-text">Haddii aad password-ka illowdo, "Forgot Password?" code-ka wuxuu SMS ugu soo diraa lambarkan.</div>
            </div>
            <?php endif; ?>

            <button type="submit" class="lp-btn-submit" id="submitBtn" disabled <?= $lockLeft > 0 ? 'data-locked="1"' : '' ?>>Kaydi Password-ka <i class="fa-solid fa-check"></i></button>
        </form>

        <div class="text-center mt-3">
            <a href="<?= e(roleHomePath(currentRole())) ?>" onclick="if (document.referrer.indexOf(location.host) !== -1) { history.back(); return false; }" class="small text-decoration-none" style="color:#0B8F4D;font-weight:600;"><i class="fa-solid fa-arrow-left"></i> Dib u noqo</a>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
{
    document.querySelectorAll('.lp-toggle-password').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const input = btn.previousElementSibling;
            const hidden = input.type === 'password';
            input.type = hidden ? 'text' : 'password';
            btn.querySelector('i').className = hidden ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
        });
    });
    const cur = document.getElementById('current_password');
    const np = document.getElementById('new_password');
    const cp = document.getElementById('confirm_password');
    const btn = document.getElementById('submitBtn');
    const isStudent = <?= $isStudent ? 'true' : 'false' ?>;
    const weak = v => '01234567890123'.includes(v) || '32109876543210'.includes(v) || /^(\d)\1{4}$/.test(v);
    const set = (r, state) => {
        const li = document.querySelector('#cpRules [data-r="' + r + '"]');
        li.className = state || '';
        li.querySelector('i').className = state === 'ok' ? 'fa-solid fa-circle-check' : state === 'bad' ? 'fa-solid fa-circle-xmark' : 'fa-regular fa-circle';
    };
    const check = () => {
        const n = np.value, c = cp.value, full = n.length === 5;
        set('len', full ? 'ok' : (n ? '' : ''));
        set('weak', full ? (weak(n) ? 'bad' : 'ok') : '');
        set('diff', full && cur.value ? (n === cur.value ? 'bad' : 'ok') : '');
        set('same', c.length === 5 ? (c === n ? 'ok' : 'bad') : '');
        cp.classList.toggle('mismatch', c.length === 5 && c !== n);
        btn.disabled = !(cur.value && full && !weak(n) && n !== cur.value && c === n) || btn.dataset.locked === '1';
    };
    [np, cp].forEach(i => i.addEventListener('input', function () {
        this.value = this.value.replace(/\D/g, '').slice(0, 5);
        if (this === np && this.value.length === 5 && !weak(this.value)) cp.focus();
        check();
    }));
    cur.addEventListener('input', function () {
        if (isStudent) {
            this.value = this.value.replace(/\D/g, '').slice(0, 5);
            if (this.value.length === 5) np.focus();
        }
        check();
    });
    document.getElementById('cpForm').addEventListener('submit', function (ev) {
        if (btn.disabled) { ev.preventDefault(); return; }
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span> Waa la kaydinayaa...';
    });
    check();
}
</script>
</body>
</html>
