<?php
/**
 * Student Sign Up = activating the account the Social Affairs Office already registered.
 *   1. Student ID
 *   2. a 6-digit code (OTP) is sent by SMS to the Hormuud number the office registered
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
    unset($_SESSION['su_step'], $_SESSION['su_user'], $_SESSION['su_phone'], $_SESSION['su_name'], $_SESSION['su_sid'], $_SESSION['su_vid'], $_SESSION['su_verified']);
}

/** The registered student + login account for this Student ID, or null. */
function findSignupStudent(PDO $pdo, string $studentId): ?array
{
    $s = $pdo->prepare(
        "SELECT s.student_id, s.voter_id, s.student_name, s.status AS student_status,
                u.id AS user_id, u.phone, u.status AS user_status, u.activated_at
         FROM students s JOIN users u ON u.id = s.user_id AND u.role = 'student'
         WHERE s.student_id = ? LIMIT 1"
    );
    $s->execute([$studentId]);
    return $s->fetch() ?: null;
}

function sendSignupCode(PDO $pdo, int $userId, string $phone): bool
{
    $otp = otpCreate($pdo, $userId, SIGNUP);
    return sendSms($pdo, $phone, otpSmsText(SIGNUP, $otp, smsAccountName($pdo, $userId)));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $action = $_POST['action'] ?? '';
    if (OTP_SENDING_CLOSED && in_array($action, ['send', 'resend'], true)) {
        $error = OTP_CLOSED_MESSAGE;   // message only: the account is not looked up and no SMS is sent
        $action = '';
    }

    if ($action === 'restart') {
        clearSignupSession();
        redirect(BASE_URL . '/auth/signup.php');
    }

    // ---- Step 1 -> 2: check the Student ID, then send the code by SMS ----
    if ($action === 'send' && $step === 'details') {
        $sid = strtoupper(trim((string) ($_POST['student_id'] ?? '')));
        $st = null;
        if ($sid === '') {
            $error = 'Geli Student ID-gaaga.';
        } else {
            $st = findSignupStudent($pdo, $sid);
            if (!$st) {
                $error = 'Arday leh Student ID-gan lama diiwaangelin. Hubi, ama la xiriir Guddiga Doorashada NAJUSGM.';
            } elseif (!normalizePhone($st['phone'])) {
                $error = 'Student ID-gan lambar telephone looma diiwaangelin. Fadlan la xiriir Guddiga Doorashada NAJUSGM si laguugu daro lambarkaaga.';
            } elseif ($st['activated_at']) {
                $error = 'Account-kan horey ayaa loo hawlgeliyay. Fadlan gal. Haddii aad password-ka ilowday, isticmaal "Forgot Password?".';
            } elseif ($st['student_status'] !== 'Active' || $st['user_status'] !== 'Active') {
                $error = 'Account-kan ardayga waa la joojiyay. Fadlan la xiriir Guddiga Doorashada NAJUSGM.';
            } elseif (otpLimitReached($pdo, (int) $st['user_id'], SIGNUP)) {
                $error = OTP_LIMIT_MESSAGE;
            } elseif (otpTooSoon($pdo, (int) $st['user_id'], SIGNUP)) {
                $error = 'Code ayaa hadda telephone-kaaga loo diray. ' . otpWaitMessage(otpWaitSeconds($pdo, (int) $st['user_id'], SIGNUP));
            } elseif (!sendSignupCode($pdo, (int) $st['user_id'], $st['phone'])) {
                $error = 'SMS-ka hadda lama diri karo. Fadlan isku day mar dambe ama la xiriir Guddiga Doorashada NAJUSGM.';
            } else {
                logActivity($pdo, (int) $st['user_id'], 'Sign Up Started', 'Activation code sent by SMS');
                $_SESSION['su_step'] = $step = 'otp';
                $_SESSION['su_user'] = (int) $st['user_id'];
                $_SESSION['su_phone'] = $st['phone'];
                $_SESSION['su_name'] = $st['student_name'];
                $_SESSION['su_sid'] = $st['student_id'];
                $_SESSION['su_vid'] = $st['voter_id'];
                $info = 'Code 6 god ah ayaa SMS ahaan loogu diray ' . maskPhone($st['phone']) . '.';
            }
        }
    }

    // ---- Step 2 (again): resend the code ----
    elseif ($action === 'resend' && $step === 'otp') {
        $uid = (int) ($_SESSION['su_user'] ?? 0);
        if (otpLimitReached($pdo, $uid, SIGNUP)) {
            $error = OTP_LIMIT_MESSAGE;
        } elseif (otpTooSoon($pdo, $uid, SIGNUP)) {
            $error = otpWaitMessage(otpWaitSeconds($pdo, $uid, SIGNUP));
        } elseif (!sendSignupCode($pdo, $uid, (string) ($_SESSION['su_phone'] ?? ''))) {
            $error = 'SMS-ka hadda lama diri karo. Fadlan isku day mar dambe.';
        } else {
            $info = 'Code cusub ayaa la diray. Isticmaal code-ka ugu dambeeyay oo keliya.';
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
            $error = 'Waqtiga isdiiwaangelintu wuu dhacay. Fadlan dib u bilow.';
        } elseif ($problem = studentPasswordProblem($new, $confirm)) {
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
                $error = 'Account-kan horey ayaa loo hawlgeliyay. Fadlan gal.';
            } else {
                logActivity($pdo, $uid, 'Account Activated', 'Student signed up and set a password');
                // Log the student straight in and open the dashboard.
                $login = attemptLogin($pdo, $sid, $new);
                if ($login['success']) {
                    flash('success', 'Hambalyo! Account-kaaga waa la hawlgeliyay. Ku soo dhowow.');
                    redirect(roleHomePath('student'));
                }
                redirect(BASE_URL . '/auth/login.php?activated=1&u=' . rawurlencode($sid));
            }
        }
    }
}

$schoolName = getSetting($pdo, 'school_name', 'Somali National University Galmudug Branch');
$maskedPhone = isset($_SESSION['su_phone']) ? maskPhone($_SESSION['su_phone']) : '';
$stepNo = ['details' => 1, 'otp' => 3, 'password' => 4][$step];
$titles = ['details' => 'Isdiiwaangelinta Ardayga', 'otp' => 'Xaqiiji Telephone-kaaga', 'password' => 'Samee Password-kaaga'];
$subtitles = [
    'details' => 'Hawlgeli account-ka uu Guddiga Doorashada NAJUSGM kuu diiwaangeliyay. Geli Student ID-gaaga, code ayaana SMS laguugu soo diri doonaa.',
    'otp' => 'Code 6 god ah ayaa SMS laguugu diray ' . $maskedPhone . '. Wuxuu dhacayaa ' . OTP_MINUTES . ' daqiiqo kadib.',
    'password' => 'Soo dhowow ' . ($_SESSION['su_name'] ?? '') . '! Telephone-kaaga waa la xaqiijiyay. Dooro password-kaaga.',
];
$icons = ['details' => 'user-plus', 'otp' => 'mobile-screen-button', 'password' => 'key'];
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
                    <input type="text" name="student_id" id="student_id" class="form-control text-uppercase" placeholder="Enter Student ID" maxlength="30" required autofocus value="<?= e($_POST['student_id'] ?? '') ?>">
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
            <?= otpResendButton(otpWaitSeconds($pdo, (int) ($_SESSION['su_user'] ?? 0), SIGNUP), otpLimitReached($pdo, (int) ($_SESSION['su_user'] ?? 0), SIGNUP)) ?>
        </form>
        <?php if (smsMode() !== 'test'): ?>
        <p class="small text-muted mt-2 mb-0"><i class="fa-solid fa-circle-info"></i> SMS-ku wuxuu qaadan karaa 1–2 daqiiqo. Sug intaadan riixin "Resend Code": maalintii 3 code oo keliya ayaa la diri karaa.</p>
        <?php endif; ?>

        <?php else: ?>
        <form method="post" id="pwForm" novalidate>
            <?= csrfField() ?>
            <input type="hidden" name="action" value="activate">
            <?php foreach (['new_password' => 'Password', 'confirm_password' => 'Mar kale geli (xaqiijin)'] as $name => $label): ?>
            <div class="lp-field" id="<?= $name ?>_field" <?= $name === 'confirm_password' ? 'style="display:none"' : '' ?>>
                <label for="<?= $name ?>" class="text-center"><?= $label ?></label>
                <div class="lp-input-group">
                    <input type="password" name="<?= $name ?>" id="<?= $name ?>" class="form-control code-box" inputmode="numeric" pattern="\d{5}" maxlength="5" autocomplete="new-password" placeholder="00000" required <?= $name === 'new_password' ? 'autofocus' : '' ?>>
                    <button type="button" class="lp-toggle-password" tabindex="-1" aria-label="Show or hide password"><i class="fa-solid fa-eye"></i></button>
                </div>
                <div class="code-hint" id="<?= $name ?>_hint"></div>
            </div>
            <?php endforeach; ?>
            <p class="small text-muted text-center mb-3">Lambarro isku xiga (12345) ama isku mid ah (11111) lama oggola.</p>
            <button type="submit" class="lp-btn-submit" id="pwSubmit" style="display:none">Activate Account <i class="fa-solid fa-check"></i></button>
        </form>
        <?php endif; ?>

        <div class="text-center mt-4 small">
            Horey ma u hawlgelisay? <a href="<?= e(BASE_URL) ?>/auth/login.php" class="text-decoration-none" style="color:#0B8F4D;font-weight:600;">Login</a>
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
if (otp) otp.addEventListener('input', function () { if (this.value.length === 6) this.form.submit(); });
// Password: type 5 digits -> confirm box opens -> type them again -> account is activated automatically.
const np = document.getElementById('new_password'), cp = document.getElementById('confirm_password');
if (np && cp) {
    const nh = document.getElementById('new_password_hint'), ch = document.getElementById('confirm_password_hint');
    const cf = document.getElementById('confirm_password_field');
    const weak = v => '01234567890123'.includes(v) || '32109876543210'.includes(v) || /^(\d)\1{4}$/.test(v);
    const hint = (el, msg, cls) => { el.textContent = msg; el.className = 'code-hint ' + (cls || ''); };
    let sent = false;
    np.addEventListener('input', function () {
        this.value = this.value.replace(/\D/g, '').slice(0, 5);
        cp.value = ''; cp.classList.remove('mismatch'); hint(ch, '');
        if (this.value.length < 5) { cf.style.display = 'none'; hint(nh, ''); return; }
        if (weak(this.value)) { cf.style.display = 'none'; hint(nh, 'Password-kan waa fudud yahay. Dooro lambarro kale.', 'bad'); return; }
        hint(nh, 'Fiican. Hadda mar kale geli.', 'good');
        cf.style.display = ''; cp.focus();
    });
    cp.addEventListener('input', function () {
        this.value = this.value.replace(/\D/g, '').slice(0, 5);
        this.classList.remove('mismatch'); hint(ch, '');
        if (this.value.length < 5) return;
        if (this.value !== np.value) {
            this.classList.add('mismatch'); hint(ch, 'Labada password isma laha. Mar kale isku day.', 'bad');
            setTimeout(() => { cp.value = ''; cp.classList.remove('mismatch'); cp.focus(); }, 900);
            return;
        }
        if (sent) return;
        sent = true;
        hint(ch, 'Account-kaaga waa la hawlgelinayaa…', 'good');
        np.readOnly = cp.readOnly = true;
        document.getElementById('pwForm').submit();
    });
}
</script>
</body>
</html>
