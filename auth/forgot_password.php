<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/otp.php';

if (isLoggedIn()) {
    redirect(roleHomePath(currentRole()));
}

const RESET = 'reset';

$error = null;
$info = null;
$step = $_SESSION['pr_step'] ?? 'email';

function clearResetSession(): void
{
    unset($_SESSION['pr_step'], $_SESSION['pr_user'], $_SESSION['pr_email'], $_SESSION['pr_verified']);
}

/** Emails a reset code. A student whose account is not activated gets a "use Sign Up" note instead. */
function issueResetOtp(PDO $pdo, array $user): bool
{
    $name = $user['student_name'] ?: ($user['full_name'] ?: $user['username']);
    if ($user['role'] === 'student' && empty($user['activated_at'])) {
        $html = emailFrame($name,
            '<p>Account-kaaga ardayga weli lama hawlgelin, sidaas darteed ma jiro password dib loo dejiyo.</p>'
            . '<p>Fur bogga login-ka oo riix <strong>Sign Up</strong>. Kadib geli Student ID-gaaga (' . e($user['username']) . ') iyo email-kan si aad u hawlgeliso account-kaaga.</p>');
        return sendMail($user['email'], 'Account-kaaga ku hawlgeli Sign Up', $html);
    }
    $otp = otpCreate($pdo, (int) $user['id'], RESET);
    $html = otpEmailHtml($name, 'Isticmaal code-kan si aad dib ugu dejiso password-kaaga Nidaamka Codeynta Ardayda:', $otp,
        'Haddii aadan adigu codsan, iska dhaaf email-kan. Password-kaagu sidiisii ayuu ahaanayaa.');
    return sendMail($user['email'], 'Code-ka dib-u-dejinta password-kaaga', $html);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'restart') {
        clearResetSession();
        redirect(BASE_URL . '/auth/forgot_password.php');
    }

    if ($action === 'send' || ($action === 'resend' && $step === 'otp')) {
        if ($action === 'send') {
            $email = strtolower(trim($_POST['email'] ?? ''));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Please enter a valid email address.';
            }
        } else {
            $email = $_SESSION['pr_email'] ?? '';
        }
        if (!$error && !mailConfigured()) {
            $error = 'The email service is not set up yet. Please contact the Social Affairs Office.';
        }
        if (!$error) {
            $stmt = $pdo->prepare("SELECT u.id, u.username, u.full_name, u.email, u.role, u.activated_at, s.student_name
                                   FROM users u LEFT JOIN students s ON s.user_id = u.id WHERE u.email = ? AND u.status = 'Active' LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            $sent = true;
            if ($user) {
                if (otpTooSoon($pdo, (int) $user['id'], RESET)) {
                    $error = 'A code was just sent. Please wait a minute before requesting another.';
                } else {
                    $sent = issueResetOtp($pdo, $user);
                    logActivity($pdo, (int) $user['id'], 'Password Reset Requested', 'OTP emailed');
                }
            }
            if (!$error && !$sent) {
                $error = 'We could not send the email right now. Please try again later or contact the Social Affairs Office.';
            }
            if (!$error) {
                // Same answer whether or not the email exists, so accounts cannot be probed.
                $_SESSION['pr_step'] = $step = 'otp';
                $_SESSION['pr_email'] = $email;
                $_SESSION['pr_user'] = $user ? (int) $user['id'] : 0;
                $info = 'If this email belongs to an account, a 6-digit code has been sent to it.';
            }
        }
    } elseif ($action === 'verify' && $step === 'otp') {
        $uid = (int) ($_SESSION['pr_user'] ?? 0);
        $error = $uid ? otpVerify($pdo, $uid, RESET, (string) ($_POST['otp'] ?? '')) : 'This code is invalid or has expired. Request a new code.';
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
            $step = 'email';
            $error = 'Your reset session expired. Please start again.';
        } elseif ($problem = passwordProblem($new, $confirm)) {
            $error = $problem;
        } else {
            $pdo->prepare('UPDATE users SET password = ?, must_change_password = 0, failed_attempts = 0, locked_until = NULL WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
            $pdo->prepare('DELETE FROM remember_tokens WHERE user_id = ?')->execute([$uid]);
            logActivity($pdo, $uid, 'Password Reset', 'Password reset with email OTP');
            clearResetSession();
            redirect(BASE_URL . '/auth/login.php?reset=1');
        }
    }
}

$schoolName = getSetting($pdo, 'school_name', 'Somali National University Galmudug Branch');
$maskedEmail = isset($_SESSION['pr_email']) ? maskEmail($_SESSION['pr_email']) : '';
$titles = ['email' => 'Forgot Password?', 'otp' => 'Enter the Code', 'password' => 'Set a New Password'];
$subtitles = [
    'email' => 'Enter the email on your account and we will send you a 6-digit code.',
    'otp' => 'We sent a 6-digit code to ' . $maskedEmail . '. It expires in ' . OTP_MINUTES . ' minutes.',
    'password' => 'Code verified. Choose a new password for your account.',
];
$icons = ['email' => 'envelope', 'otp' => 'envelope-circle-check', 'password' => 'key'];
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

        <?php if ($step === 'email'): ?>
        <form method="post" novalidate>
            <?= csrfField() ?>
            <input type="hidden" name="action" value="send">
            <div class="lp-field">
                <label for="email">Email Address</label>
                <div class="lp-input-group">
                    <i class="fa-solid fa-envelope lp-icon"></i>
                    <input type="email" name="email" id="email" class="form-control" placeholder="you@gmail.com" required autofocus value="<?= e($_POST['email'] ?? '') ?>">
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
                    <i class="fa-solid fa-hashtag lp-icon"></i>
                    <input type="text" name="otp" id="otp" class="form-control" inputmode="numeric" maxlength="6" pattern="\d{6}" autocomplete="one-time-code" placeholder="000000" style="letter-spacing:6px;font-weight:600;" required autofocus>
                </div>
            </div>
            <button type="submit" class="lp-btn-submit">Verify Code <i class="fa-solid fa-arrow-right"></i></button>
        </form>
        <form method="post" class="d-flex justify-content-between mt-3 small">
            <?= csrfField() ?>
            <button type="submit" name="action" value="restart" class="btn btn-link p-0 text-decoration-none"><i class="fa-solid fa-arrow-left"></i> Change email</button>
            <button type="submit" name="action" value="resend" class="btn btn-link p-0 text-decoration-none">Resend code</button>
        </form>

        <?php else: ?>
        <form method="post" novalidate>
            <?= csrfField() ?>
            <input type="hidden" name="action" value="reset">
            <?php foreach (['new_password' => 'New Password', 'confirm_password' => 'Confirm New Password'] as $name => $label): ?>
            <div class="lp-field">
                <label for="<?= $name ?>"><?= $label ?></label>
                <div class="lp-input-group">
                    <i class="fa-solid fa-key lp-icon"></i>
                    <input type="password" name="<?= $name ?>" id="<?= $name ?>" class="form-control" style="padding-right:42px;" minlength="8" required <?= $name === 'new_password' ? 'autofocus' : '' ?>>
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
if (otp) otp.addEventListener('input', function () { this.value = this.value.replace(/\D/g, '').slice(0, 6); });
</script>
</body>
</html>
