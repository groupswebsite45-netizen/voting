<?php
/**
 * One-time codes (OTP, sent by SMS) shared by Sign Up (account activation) and Forgot Password.
 * Codes are stored hashed in password_resets, one live code per user + purpose.
 */

const OTP_MINUTES = 10;          // a code is valid this long
const OTP_MAX_ATTEMPTS = 5;      // wrong tries before the code is thrown away
const OTP_RESEND_SECONDS = 60;   // wait between two codes
const OTP_VERIFIED_SECONDS = 900; // after verifying, the new password must be set within 15 minutes

function maskEmail(string $email): string
{
    [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
    return substr($name, 0, 1) . str_repeat('*', max(2, strlen($name) - 1)) . '@' . $domain;
}

/** Seconds still to wait before another code may be sent (0 = may send now). */
function otpWaitSeconds(PDO $pdo, int $userId, string $purpose): int
{
    $s = $pdo->prepare('SELECT ' . OTP_RESEND_SECONDS . ' - TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) FROM password_resets WHERE user_id = ? AND purpose = ?');
    $s->execute([$userId, $purpose]);
    $left = $s->fetchColumn();
    return $left === null ? 0 : max(0, min(OTP_RESEND_SECONDS, (int) $left));
}

/** The resend link with a live countdown ("Resend Code (0:45)") while the wait is not over. */
function otpResendButton(int $wait): string
{
    $label = $wait > 0 ? 'Resend Code (' . sprintf('%d:%02d', intdiv($wait, 60), $wait % 60) . ')' : 'Resend Code';
    return '<button type="submit" name="action" value="resend" id="resendBtn" data-wait="' . $wait . '" class="btn btn-link p-0 text-decoration-none"'
        . ($wait > 0 ? ' disabled' : '') . '>' . $label . '</button>'
        . '<script>(function () {'
        . 'var b = document.getElementById("resendBtn"), s = +b.dataset.wait;'
        . 'if (s <= 0) return;'
        . 'var t = setInterval(function () { s--;'
        . ' if (s <= 0) { clearInterval(t); b.disabled = false; b.textContent = "Resend Code"; return; }'
        . ' b.textContent = "Resend Code (" + Math.floor(s / 60) + ":" + String(s % 60).padStart(2, "0") + ")"; }, 1000);'
        . '})();</script>';
}

/** "Fadlan sug 45 ilbiriqsi ..." */
function otpWaitMessage(int $wait): string
{
    return 'Fadlan sug ' . $wait . ' ilbiriqsi ka hor intaadan code kale codsan.';
}

/** True when a code for this user + purpose was sent less than OTP_RESEND_SECONDS ago. */
function otpTooSoon(PDO $pdo, int $userId, string $purpose): bool
{
    $s = $pdo->prepare('SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND purpose = ? AND created_at > DATE_SUB(NOW(), INTERVAL ' . OTP_RESEND_SECONDS . ' SECOND)');
    $s->execute([$userId, $purpose]);
    return (int) $s->fetchColumn() > 0;
}

/** Creates a new 6-digit code (replacing any older one) and returns it in plain text for the SMS. */
function otpCreate(PDO $pdo, int $userId, string $purpose): string
{
    $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $pdo->prepare('DELETE FROM password_resets WHERE user_id = ? AND purpose = ?')->execute([$userId, $purpose]);
    $pdo->prepare('INSERT INTO password_resets (user_id, purpose, otp_hash, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . OTP_MINUTES . ' MINUTE))')
        ->execute([$userId, $purpose, password_hash($otp, PASSWORD_DEFAULT)]);
    return $otp;
}

/** Checks a typed code. Returns null when correct (the code is then used up), otherwise the error to show. */
function otpVerify(PDO $pdo, int $userId, string $purpose, string $typed): ?string
{
    $code = preg_replace('/\D/', '', $typed);
    if (strlen($code) !== 6) return 'Geli code-ka 6-da god ah ee SMS-ka laguugu soo diray.';
    $s = $pdo->prepare('SELECT id, otp_hash, attempts, (expires_at < NOW()) AS expired FROM password_resets WHERE user_id = ? AND purpose = ? ORDER BY id DESC LIMIT 1');
    $s->execute([$userId, $purpose]);
    $row = $s->fetch();
    if (!$row || $row['expired']) return 'Code-kan waa khalad ama wuu dhacay. Codso code cusub.';
    if ((int) $row['attempts'] >= OTP_MAX_ATTEMPTS) {
        $pdo->prepare('DELETE FROM password_resets WHERE id = ?')->execute([$row['id']]);
        return 'Isku dayo badan oo khaldan ayaa la sameeyay. Codso code cusub.';
    }
    if (!password_verify($code, $row['otp_hash'])) {
        $pdo->prepare('UPDATE password_resets SET attempts = attempts + 1 WHERE id = ?')->execute([$row['id']]);
        $left = OTP_MAX_ATTEMPTS - (int) $row['attempts'] - 1;
        return 'Code-ku waa khalad. ' . ($left > 0 ? "{$left} isku day ayaa kuu haray." : 'Codso code cusub.');
    }
    $pdo->prepare('DELETE FROM password_resets WHERE user_id = ? AND purpose = ?')->execute([$userId, $purpose]);
    return null;
}

/** Password rule for Sign Up and reset. Returns the problem, or null when the password is acceptable. */
function passwordProblem(string $new, string $confirm, array $avoid = []): ?string
{
    if (strlen($new) < 8) return 'Password-ku waa inuu ahaadaa ugu yaraan 8 xaraf.';
    if (strlen($new) > 72) return 'Password-ku waa inuusan ka badnaan 72 xaraf.';
    if (!preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) return 'Password-ku waa inuu ka koobnaadaa xarfo iyo lambarro labadaba.';
    foreach ($avoid as $a) {
        if ($a !== '' && stripos($new, (string) $a) !== false) return 'Password-ku waa inuusan ku jirin Student ID-gaaga ama Voter ID-gaaga.';
    }
    if ($new !== $confirm) return 'Password-ka iyo Ku-celinta Password-ka isku mid ma aha.';
    return null;
}

/** Branded email (Somali): heading, "ASC <name>," greeting, the body and the office signature. */
function emailFrame(string $name, string $body): string
{
    return '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto;border:1px solid #d9e6dd;border-radius:10px;padding:24px">'
        . '<h2 style="color:#0B8F4D;margin-top:0">Jaamacadda Ummadda Soomaaliyeed &ndash; Faraca Galmudug</h2>'
        . '<p>ASC ' . e($name) . ',</p>'
        . $body
        . '<p>Mahadsanid,<br>Guddiga Doorashada NAJUSGM<br>Jaamacadda Ummadda Soomaaliyeed &ndash; Faraca Galmudug</p>' . '</div>';
}

/** The branded email around a 6-digit code. */
function otpEmailHtml(string $name, string $intro, string $otp, string $outro): string
{
    return emailFrame($name,
        '<p>' . $intro . '</p>'
        . '<p style="font-size:34px;font-weight:bold;letter-spacing:8px;background:#f1f8f4;padding:14px;text-align:center;border-radius:8px">' . $otp . '</p>'
        . '<p>Code-ku wuxuu dhacayaa ' . OTP_MINUTES . ' daqiiqo kadib. ' . $outro . '</p>');
}
