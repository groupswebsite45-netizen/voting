<?php
/**
 * Forgot Password (students and the Social Affairs Officer):
 *   1. Student ID / Username
 *   2. a 6-digit code is sent by SMS to the account's Hormuud number (shown masked: 61*****86)
 *   3. the code is typed, then a new password is chosen
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/otp.php';

if (isLoggedIn()) {
    redirect(roleHomePath(currentRole()));
}

const RESET = 'reset';

$error = null;
$info = null;
$step = $_SESSION['pr_step'] ?? 'account';
if (!in_array($step, ['account', 'otp', 'password'], true)) $step = 'account';

function clearResetSession(): void
{
    unset($_SESSION['pr_step'], $_SESSION['pr_student'], $_SESSION['pr_user'], $_SESSION['pr_phone'], $_SESSION['pr_verified']);
}

function sendResetCode(PDO $pdo, int $userId, string $phone): bool
{
    $otp = otpCreate($pdo, $userId, RESET);
    return sendSms($pdo, $phone, otpSmsText(RESET, $otp, smsAccountName($pdo, $userId)));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $action = $_POST['action'] ?? '';
    if (OTP_SENDING_CLOSED && in_array($action, ['send', 'resend'], true)) {
        $error = OTP_CLOSED_MESSAGE;   // message only: the account is not looked up and no SMS is sent
        $action = '';
    }

    if ($action === 'restart') {
        clearResetSession();
        redirect(BASE_URL . '/auth/forgot_password.php');
    }

    // ---- Step 1 -> 2: find the account, send the code by SMS ----
    if ($action === 'send' && $step === 'account') {
        $login = trim((string) ($_POST['login'] ?? ''));
        if ($login === '') {
            $error = 'Geli Student ID-gaaga ama username-kaaga.';
        } else {
            $stmt = $pdo->prepare("SELECT id, username, role, status, phone, activated_at FROM users WHERE username = ? LIMIT 1");
            $stmt->execute([$login]);
            $user = $stmt->fetch();
            if (!$user) {
                $error = 'Ma jiro account leh Student ID-gan ama username-kan.';
            } elseif ($user['status'] !== 'Active') {
                $error = 'Account-kan waa la joojiyay. Fadlan la xiriir Guddiga Doorashada NAJUSGM.';
            } elseif ($user['role'] === 'student' && empty($user['activated_at'])) {
                $error = 'Account-kan weli lama hawlgelin, sidaas darteed ma jiro password la beddelo. Isticmaal "Sign Up" ee bogga login-ka si aad u hawlgeliso.';
            } elseif (!normalizePhone($user['phone'])) {
                $error = 'Account-kan lambar telephone looma diiwaangelin. Fadlan la xiriir Guddiga Doorashada NAJUSGM.';
            } elseif (otpLimitReached($pdo, (int) $user['id'], RESET)) {
                $error = OTP_LIMIT_MESSAGE;
            } elseif (otpTooSoon($pdo, (int) $user['id'], RESET)) {
                $error = 'Code ayaa hadda la diray. ' . otpWaitMessage(otpWaitSeconds($pdo, (int) $user['id'], RESET));
            } elseif (!sendResetCode($pdo, (int) $user['id'], $user['phone'])) {
                $error = 'SMS-ka hadda lama diri karo. Fadlan isku day mar dambe ama la xiriir Guddiga Doorashada NAJUSGM.';
            } else {
                logActivity($pdo, (int) $user['id'], 'Password Reset Requested', 'OTP sent by SMS');
                $_SESSION['pr_step'] = $step = 'otp';
                $_SESSION['pr_user'] = (int) $user['id'];
                $_SESSION['pr_student'] = $user['role'] === 'student';
                $_SESSION['pr_phone'] = $user['phone'];
                $info = 'Code 6 god ah ayaa SMS ahaan loogu diray ' . maskPhone($user['phone']) . '.';
            }
        }
    } elseif ($action === 'resend' && $step === 'otp') {
        $uid = (int) ($_SESSION['pr_user'] ?? 0);
        if (otpLimitReached($pdo, $uid, RESET)) {
            $error = OTP_LIMIT_MESSAGE;
        } elseif (otpTooSoon($pdo, $uid, RESET)) {
            $error = otpWaitMessage(otpWaitSeconds($pdo, $uid, RESET));
        } elseif (!sendResetCode($pdo, $uid, (string) ($_SESSION['pr_phone'] ?? ''))) {
            $error = 'SMS-ka hadda lama diri karo. Fadlan isku day mar dambe.';
        } else {
            $info = 'Code cusub ayaa la diray. Isticmaal code-ka ugu dambeeyay oo keliya.';
        }
    } elseif ($action === 'verify' && $step === 'otp') {
        $uid = (int) ($_SESSION['pr_user'] ?? 0);
        $error = $uid ? otpVerify($pdo, $uid, RESET, (string) ($_POST['otp'] ?? '')) : 'Code-kan waa khalad ama wuu dhacay. Codso code cusub.';
        if ($error === null) {
            $_SESSION['pr_step'] = $step = 'password';
            $_SESSION['pr_verified'] = time();
        }
    } elseif ($action === 'reset' && $step === 'password') {
        $uid = (int) ($_SESSION['pr_user'] ?? 0);
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        if (!$uid || empty($_SESSION['pr_verified']) || time() - $_SESSION['pr_verified'] > OTP_VERIFIED_SECONDS) {
            clearResetSession();
            $step = 'account';
            $error = 'Waqtiga beddelka password-ku wuu dhacay. Fadlan dib u bilow.';
        } elseif ($problem = studentPasswordProblem($new, $confirm)) {
            $error = $problem;
        } else {
            $pdo->prepare('UPDATE users SET password = ?, must_change_password = 0, failed_attempts = 0, locked_until = NULL WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
            $pdo->prepare('DELETE FROM remember_tokens WHERE user_id = ?')->execute([$uid]);
            logActivity($pdo, $uid, 'Password Reset', 'Password reset with SMS OTP');
            clearResetSession();
            redirect(BASE_URL . '/auth/login.php?reset=1');
        }
    }
}

$schoolName = getSetting($pdo, 'school_name', 'Somali National University Galmudug Branch');
$maskedPhone = isset($_SESSION['pr_phone']) ? maskPhone($_SESSION['pr_phone']) : '';
$titles = ['account' => 'Ma ilowday Password-ka?', 'otp' => 'Geli Code-ka', 'password' => 'Samee Password Cusub'];
$subtitles = [
    'account' => 'Geli Student ID-gaaga (ama username-kaaga), code 6 god ah ayaana SMS laguugu soo diri doonaa.',
    'otp' => 'Code 6 god ah ayaa SMS laguugu diray ' . $maskedPhone . '. Wuxuu dhacayaa ' . OTP_MINUTES . ' daqiiqo kadib.',
    'password' => 'Code-ka waa la xaqiijiyay. Dooro password cusub oo 5 lambar ah (tusaale 48261).',
];
$icons = ['account' => 'lock', 'otp' => 'mobile-screen-button', 'password' => 'key'];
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
<title>Forgot Password | <?= e($schoolName) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/login.css">
</head>
<body>
<div class="lp-standalone-wrapper">
    <div class="lp-card" style="max-width:440px;">
        <div class="lp-icon-badge"><i class="fa-solid fa-<?= $icons[$step] ?>"></i></div>
        <h2><?= e($titles[$step]) ?></h2>
        <p class="lp-subtitle"><?= e($subtitles[$step]) ?></p>
        <div class="lp-divider"></div>

        <?php if ($error): ?><div class="alert alert-danger py-2"><?= e($error) ?></div><?php endif; ?>
        <?php if ($info): ?><div class="alert alert-success py-2"><?= e($info) ?></div><?php endif; ?>

        <?php if ($step === 'account'): ?>
        <form method="post" novalidate>
            <?= csrfField() ?>
            <input type="hidden" name="action" value="send">
            <div class="lp-field">
                <label for="login">Student ID or Username</label>
                <div class="lp-input-group">
                    <i class="fa-solid fa-id-card lp-icon"></i>
                    <input type="text" name="login" id="login" class="form-control" placeholder="Enter Student ID or Username" maxlength="50" required autofocus value="<?= e($_POST['login'] ?? '') ?>">
                </div>
            </div>
            <button type="submit" class="lp-btn-submit">Send Code <i class="fa-solid fa-paper-plane"></i></button>
        </form>

        <?php elseif ($step === 'otp'): ?>
        <form method="post" novalidate>
            <?= csrfField() ?>
            <input type="hidden" name="action" value="verify">
            <div class="lp-field">
                <label for="otp">6-digit Code</label>
                <div class="lp-input-group">
                    <input type="text" name="otp" id="otp" class="form-control code-box" inputmode="numeric" maxlength="6" pattern="\d{6}" autocomplete="one-time-code" placeholder="000000" required autofocus>
                </div>
            </div>
            <button type="submit" class="lp-btn-submit">Verify Code <i class="fa-solid fa-arrow-right"></i></button>
        </form>
        <form method="post" class="d-flex justify-content-between mt-3 small">
            <?= csrfField() ?>
            <button type="submit" name="action" value="restart" class="btn btn-link p-0 text-decoration-none"><i class="fa-solid fa-arrow-left"></i> Start again</button>
            <?= otpResendButton(otpWaitSeconds($pdo, (int) ($_SESSION['pr_user'] ?? 0), RESET), otpLimitReached($pdo, (int) ($_SESSION['pr_user'] ?? 0), RESET)) ?>
        </form>

        <?php else: ?>
        <form method="post" novalidate>
            <?= csrfField() ?>
            <input type="hidden" name="action" value="reset">
            <?php foreach (['new_password' => 'New Password', 'confirm_password' => 'Confirm New Password'] as $name => $label): ?>
            <div class="lp-field">
                <label for="<?= $name ?>"><?= $label ?></label>
                <div class="lp-input-group">
                    <input type="password" name="<?= $name ?>" id="<?= $name ?>" class="form-control code-box pw-digits" inputmode="numeric" pattern="\d{5}" maxlength="5" autocomplete="new-password" placeholder="00000" required <?= $name === 'new_password' ? 'autofocus' : '' ?>>
                    <button type="button" class="lp-toggle-password" tabindex="-1" aria-label="Show or hide password"><i class="fa-solid fa-eye"></i></button>
                </div>
            </div>
            <?php endforeach; ?>
            <button type="submit" class="lp-btn-submit">Reset Password <i class="fa-solid fa-check"></i></button>
        </form>
        <?php endif; ?>

        <div class="text-center mt-4">
            <a href="<?= e(BASE_URL) ?>/auth/login.php" class="small text-decoration-none" style="color:#0B8F4D;font-weight:600;"><i class="fa-solid fa-arrow-left"></i> Back to Login</a>
        </div>
    </div>
</div>
<script>
document.querySelectorAll('.lp-toggle-password').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const input = btn.previousElementSibling;
        const hidden = input.type === 'password';
        input.type = hidden ? 'text' : 'password';
        btn.querySelector('i').className = hidden ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
    });
});
const otp = document.getElementById('otp');
if (otp) otp.addEventListener('input', function () { this.value = this.value.replace(/\D/g, '').slice(0, 6); if (this.value.length === 6) this.form.submit(); });
document.querySelectorAll('.pw-digits').forEach(i => i.addEventListener('input', function () { this.value = this.value.replace(/\D/g, '').slice(0, 5); }));
</script>
</body>
</html>
