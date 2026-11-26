<?php
/**
 * Student Sign Up = activating the account the Social Affairs Office already registered.
 *   1. Student ID + the email the office registered
 *   2. a 6-digit code (OTP) is emailed
 *   3. the student types the code
 *   4. New Password + Confirm Password -> the account is activated and can log in
 * Only registered, active students whose account is not activated yet can sign up.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/otp.php';

if (isLoggedIn()) {
    redirect(roleHomePath(currentRole()));
}

const SIGNUP = 'signup';

$error = null;
$info = null;
$step = $_SESSION['su_step'] ?? 'details';

function clearSignupSession(): void
{
    unset($_SESSION['su_step'], $_SESSION['su_user'], $_SESSION['su_email'], $_SESSION['su_name'], $_SESSION['su_sid'], $_SESSION['su_vid'], $_SESSION['su_verified']);
}

/** The registered student + login account for this Student ID, or null. */
function findSignupStudent(PDO $pdo, string $studentId): ?array
{
    $s = $pdo->prepare(
        "SELECT s.student_id, s.voter_id, s.student_name, s.status AS student_status,
                u.id AS user_id, u.email, u.status AS user_status, u.activated_at
         FROM students s JOIN users u ON u.id = s.user_id AND u.role = 'student'
         WHERE s.student_id = ? LIMIT 1"
    );
    $s->execute([$studentId]);
    return $s->fetch() ?: null;
}

function sendSignupCode(PDO $pdo, int $userId, string $email, string $name): bool
{
    $otp = otpCreate($pdo, $userId, SIGNUP);
    $html = otpEmailHtml($name, 'Isticmaal code-kan si aad u hawlgeliso account-kaaga Nidaamka Codeynta Ardayda:', $otp,
        'Haddii aadan adigu isku dayin Sign Up, iska dhaaf email-kan. Qofna ma isticmaali karo account-kaaga code-kan la&rsquo;aantiis.');
    return sendMail($email, 'Code-ka hawlgelinta account-kaaga', $html);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'restart') {
        clearSignupSession();
        redirect(BASE_URL . '/auth/signup.php');
    }

    // ---- Step 1 -> 2: check Student ID + registered email, then email the code ----
    if ($action === 'send' && $step === 'details') {
        $sid = strtoupper(trim((string) ($_POST['student_id'] ?? '')));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $st = null;
        if ($sid === '') {
            $error = 'Enter your Student ID.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address.';
        } elseif (!mailConfigured()) {
            $error = 'The email service is not set up yet. Please contact the Social Affairs Office.';
        } else {
            $st = findSignupStudent($pdo, $sid);
            if (!$st || strtolower((string) $st['email']) !== $email) {
                // Same message for "no such student" and "wrong email", so details cannot be guessed one by one.
                $error = 'No registered student matches this Student ID and email. Use the email the Social Affairs Office registered for you, or contact the office.';
            } elseif ($st['activated_at']) {
                $error = 'This account is already activated. Please log in. If you forgot your password, use "Forgot Password?".';
            } elseif ($st['student_status'] !== 'Active' || $st['user_status'] !== 'Active') {
                $error = 'This student account is inactive. Please contact the Social Affairs Office.';
            } elseif (otpTooSoon($pdo, (int) $st['user_id'], SIGNUP)) {
                $error = 'A code was just sent to this email. Please wait a minute before requesting another.';
            } elseif (!sendSignupCode($pdo, (int) $st['user_id'], $email, $st['student_name'])) {
                $error = 'We could not send the email right now. Please try again later or contact the Social Affairs Office.';
            } else {
                logActivity($pdo, (int) $st['user_id'], 'Sign Up Started', 'Activation code emailed');
                $_SESSION['su_step'] = $step = 'otp';
                $_SESSION['su_user'] = (int) $st['user_id'];
                $_SESSION['su_email'] = $email;
                $_SESSION['su_name'] = $st['student_name'];
                $_SESSION['su_sid'] = $st['student_id'];
                $_SESSION['su_vid'] = $st['voter_id'];
                $info = 'A 6-digit code has been sent to your email.';
            }
        }
    }

    // ---- Step 2 (again): resend the code ----
    elseif ($action === 'resend' && $step === 'otp') {
        $uid = (int) ($_SESSION['su_user'] ?? 0);
        if (otpTooSoon($pdo, $uid, SIGNUP)) {
            $error = 'Please wait a minute before requesting another code.';
        } elseif (!sendSignupCode($pdo, $uid, (string) $_SESSION['su_email'], (string) $_SESSION['su_name'])) {
            $error = 'We could not send the email right now. Please try again later.';
        } else {
            $info = 'A new code has been sent. Use the newest code only.';
        }
    }

    // ---- Step 3: verify the code ----
    elseif ($action === 'verify' && $step === 'otp') {
        $error = otpVerify($pdo, (int) ($_SESSION['su_user'] ?? 0), SIGNUP, (string) ($_POST['otp'] ?? ''));
        if ($error === null) {
            $_SESSION['su_step'] = $step = 'password';
            $_SESSION['su_verified'] = time();
        }
    }

    // ---- Step 4: choose the password -> activate ----
    elseif ($action === 'activate' && $step === 'password') {
        $uid = (int) ($_SESSION['su_user'] ?? 0);
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        if (!$uid || empty($_SESSION['su_verified']) || time() - $_SESSION['su_verified'] > OTP_VERIFIED_SECONDS) {
            clearSignupSession();
            $step = 'details';
            $error = 'Your sign up session expired. Please start again.';
        } elseif ($problem = passwordProblem($new, $confirm, [$_SESSION['su_sid'] ?? '', $_SESSION['su_vid'] ?? ''])) {
            $error = $problem;
        } else {
            // "activated_at IS NULL" makes sure an account is never activated twice.
            $upd = $pdo->prepare("UPDATE users SET password = ?, activated_at = NOW(), must_change_password = 0, failed_attempts = 0, locked_until = NULL
                                  WHERE id = ? AND role = 'student' AND activated_at IS NULL");
            $upd->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
            $sid = (string) ($_SESSION['su_sid'] ?? '');
            clearSignupSession();
            if ($upd->rowCount() !== 1) {
                $step = 'details';
                $error = 'This account is already activated. Please log in.';
            } else {
                logActivity($pdo, $uid, 'Account Activated', 'Student signed up and set a password');
                redirect(BASE_URL . '/auth/login.php?activated=1&u=' . rawurlencode($sid));
            }
        }
    }
}

$schoolName = getSetting($pdo, 'school_name', 'Somali National University Galmudug Branch');
$maskedEmail = isset($_SESSION['su_email']) ? maskEmail($_SESSION['su_email']) : '';
$stepNo = ['details' => 1, 'otp' => 3, 'password' => 4][$step];
$titles = ['details' => 'Student Sign Up', 'otp' => 'Verify Your Email', 'password' => 'Create Your Password'];
$subtitles = [
    'details' => 'Activate the account the Social Affairs Office registered for you. Enter your Student ID and the email you gave the office.',
    'otp' => 'We sent a 6-digit code to ' . $maskedEmail . '. It expires in ' . OTP_MINUTES . ' minutes.',
    'password' => 'Hello ' . ($_SESSION['su_name'] ?? '') . '! Your email is verified. Choose your password.',
];
$icons = ['details' => 'user-plus', 'otp' => 'envelope-circle-check', 'password' => 'key'];
$stepLabels = [1 => 'Details', 2 => 'Code sent', 3 => 'Verify', 4 => 'Password'];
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
<title>Sign Up | <?= e($schoolName) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/login.css">
<style>
.su-steps { display: flex; justify-content: space-between; gap: 4px; margin: 0 0 18px; counter-reset: s; }
.su-step { flex: 1; text-align: center; font-size: 11px; color: #8a9a90; position: relative; }
.su-step .dot { width: 28px; height: 28px; border-radius: 50%; margin: 0 auto 4px; display: grid; place-items: center; font-weight: 700; font-size: 12px; background: #eef3ef; color: #8a9a90; border: 2px solid #dfe8e2; }
.su-step.done .dot { background: #0B8F4D; border-color: #0B8F4D; color: #fff; }
.su-step.now .dot { background: #fff; border-color: #0B8F4D; color: #0B8F4D; }
.su-step.done, .su-step.now { color: #14532d; font-weight: 600; }
.su-step:not(:last-child)::after { content: ""; position: absolute; top: 14px; left: calc(50% + 18px); right: calc(-50% + 18px); height: 2px; background: #dfe8e2; }
.su-step.done:not(:last-child)::after { background: #0B8F4D; }
.su-rules { font-size: 12px; color: #6b7c72; margin: -6px 0 14px; padding-left: 18px; }
.su-rules li.ok { color: #0B8F4D; }
</style>
</head>
<body>
<div class="lp-standalone-wrapper">
    <div class="lp-card" style="max-width:460px;">
        <div class="lp-icon-badge"><i class="fa-solid fa-<?= $icons[$step] ?>"></i></div>
        <h2><?= e($titles[$step]) ?></h2>
        <p class="lp-subtitle"><?= e($subtitles[$step]) ?></p>

        <div class="su-steps" aria-label="Sign up progress">
            <?php foreach ($stepLabels as $n => $label): ?>
                <div class="su-step <?= $n < $stepNo ? 'done' : ($n === $stepNo ? 'now' : '') ?>">
                    <div class="dot"><?= $n < $stepNo ? '<i class="fa-solid fa-check"></i>' : $n ?></div><?= $label ?>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($error): ?><div class="alert alert-danger py-2"><?= e($error) ?></div><?php endif; ?>
        <?php if ($info): ?><div class="alert alert-success py-2"><?= e($info) ?></div><?php endif; ?>

        <?php if ($step === 'details'): ?>
        <form method="post" novalidate>
            <?= csrfField() ?>
            <input type="hidden" name="action" value="send">
            <div class="lp-field">
                <label for="student_id">Student ID</label>
                <div class="lp-input-group">
                    <i class="fa-solid fa-id-card lp-icon"></i>
                    <input type="text" name="student_id" id="student_id" class="form-control text-uppercase" placeholder="e.g. SNU2026006" maxlength="30" required autofocus value="<?= e($_POST['student_id'] ?? '') ?>">
                </div>
            </div>
            <div class="lp-field">
                <label for="email">Registered Email</label>
                <div class="lp-input-group">
                    <i class="fa-solid fa-envelope lp-icon"></i>
                    <input type="email" name="email" id="email" class="form-control" placeholder="The email you gave the office" maxlength="100" required value="<?= e($_POST['email'] ?? '') ?>">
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
            <button type="submit" name="action" value="restart" class="btn btn-link p-0 text-decoration-none"><i class="fa-solid fa-arrow-left"></i> Start again</button>
            <button type="submit" name="action" value="resend" class="btn btn-link p-0 text-decoration-none">Resend code</button>
        </form>
        <p class="small text-muted mt-2 mb-0"><i class="fa-solid fa-circle-info"></i> Not in your Inbox? Check the Spam folder.</p>

        <?php else: ?>
        <form method="post" novalidate>
            <?= csrfField() ?>
            <input type="hidden" name="action" value="activate">
            <?php foreach (['new_password' => 'New Password', 'confirm_password' => 'Confirm Password'] as $name => $label): ?>
            <div class="lp-field">
                <label for="<?= $name ?>"><?= $label ?></label>
                <div class="lp-input-group">
                    <i class="fa-solid fa-key lp-icon"></i>
                    <input type="password" name="<?= $name ?>" id="<?= $name ?>" class="form-control" style="padding-right:42px;" minlength="8" maxlength="72" autocomplete="new-password" required <?= $name === 'new_password' ? 'autofocus' : '' ?>>
                    <button type="button" class="lp-toggle-password" tabindex="-1" aria-label="Show or hide password"><i class="fa-solid fa-eye"></i></button>
                </div>
            </div>
            <?php endforeach; ?>
            <ul class="su-rules" id="rules">
                <li data-rule="len">At least 8 characters</li>
                <li data-rule="mix">Letters and numbers</li>
                <li data-rule="same">Both passwords match</li>
            </ul>
            <button type="submit" class="lp-btn-submit">Activate Account <i class="fa-solid fa-check"></i></button>
        </form>
        <?php endif; ?>

        <div class="text-center mt-4 small">
            Already activated? <a href="<?= e(BASE_URL) ?>/auth/login.php" class="text-decoration-none" style="color:#0B8F4D;font-weight:600;">Log in</a>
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
const np = document.getElementById('new_password'), cp = document.getElementById('confirm_password');
if (np && cp) {
    const check = () => {
        const v = np.value, ok = { len: v.length >= 8, mix: /[A-Za-z]/.test(v) && /\d/.test(v), same: v !== '' && v === cp.value };
        document.querySelectorAll('#rules li').forEach(li => li.classList.toggle('ok', ok[li.dataset.rule]));
    };
    np.addEventListener('input', check); cp.addEventListener('input', check);
}
</script>
</body>
</html>
