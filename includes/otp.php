<?php
/**
 * One-time codes (OTP, sent by SMS) shared by Sign Up (account activation) and Forgot Password.
 * Codes are stored hashed in password_resets, one live code per user + purpose.
 */

// Sign Up and Forgot Password are closed: pressing "Send Code" / "Resend Code" only shows this message and
// no SMS is sent. Set to false to open them again.
const OTP_SENDING_CLOSED = true;
const OTP_CLOSED_MESSAGE = 'Adeeggan hadda waa xiran yahay, code lama dirayo. Fadlan la xiriir Guddiga Doorashada NAJUSGM.';

const OTP_MINUTES = 10;          // a code is valid this long
const OTP_MAX_ATTEMPTS = 5;      // wrong tries before the code is thrown away
const OTP_DAILY_MAX = 3;         // codes per account per purpose per day (the day starts at 00:00)
const OTP_WAITS = [120, 360];    // wait before the 2nd code (2 minutes) and the 3rd code (6 minutes)
const OTP_LIMIT_MESSAGE = 'Xadka maalinta waad gaartay. Berri isku day ama la xiriir Guddiga Doorashada NAJUS.';
const OTP_VERIFIED_SECONDS = 900; // after verifying, the new password must be set within 15 minutes

function maskEmail(string $email): string
{
    [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
    return substr($name, 0, 1) . str_repeat('*', max(2, strlen($name) - 1)) . '@' . $domain;
}

/** [codes sent today, seconds since the last one today (null if none)] for this account + purpose. */
function otpSentToday(PDO $pdo, int $userId, string $purpose): array
{
    $s = $pdo->prepare('SELECT COUNT(*), TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) FROM otp_send_log WHERE user_id = ? AND purpose = ? AND created_at >= CURDATE()');
    $s->execute([$userId, $purpose]);
    [$n, $ago] = $s->fetch(PDO::FETCH_NUM);
    return [(int) $n, $ago === null ? null : (int) $ago];
}

/** True when the account already had OTP_DAILY_MAX codes today for this purpose. */
function otpLimitReached(PDO $pdo, int $userId, string $purpose): bool
{
    return otpSentToday($pdo, $userId, $purpose)[0] >= OTP_DAILY_MAX;
}

/** Seconds still to wait before another code may be sent: 0 before the 1st, 2 minutes before the 2nd, 6 before the 3rd. */
function otpWaitSeconds(PDO $pdo, int $userId, string $purpose): int
{
    [$n, $ago] = otpSentToday($pdo, $userId, $purpose);
    if ($n === 0 || $n >= OTP_DAILY_MAX || $ago === null) return 0;
    $wait = OTP_WAITS[min($n, count(OTP_WAITS)) - 1];
    return max(0, min($wait, $wait - $ago));
}

/** The resend link with a live countdown ("Resend Code (1:45)") while the wait is not over; disabled once the daily limit is reached. */
function otpResendButton(int $wait, bool $limitReached = false): string
{
    if ($limitReached) {
        return '<button type="button" class="btn btn-link p-0 text-decoration-none text-muted" disabled title="' . e(OTP_LIMIT_MESSAGE) . '">Xadka maalinta waa la gaaray</button>';
    }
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

/** "Fadlan sug 5:40 daqiiqo ..." / "Fadlan sug 45 ilbiriqsi ..." */
function otpWaitMessage(int $wait): string
{
    $t = $wait >= 60 ? sprintf('%d:%02d daqiiqo', intdiv($wait, 60), $wait % 60) : $wait . ' ilbiriqsi';
    return 'Fadlan sug ' . $t . ' ka hor intaadan code kale codsan.';
}

/** True when the growing wait (2 / 6 minutes) after the last code is not over yet. */
function otpTooSoon(PDO $pdo, int $userId, string $purpose): bool
{
    return otpWaitSeconds($pdo, $userId, $purpose) > 0;
}

/** Creates a new 6-digit code (replacing any older one) and returns it in plain text for the SMS. */
function otpCreate(PDO $pdo, int $userId, string $purpose): string
{
    $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $pdo->prepare('DELETE FROM password_resets WHERE user_id = ? AND purpose = ?')->execute([$userId, $purpose]);
    $pdo->prepare('INSERT INTO password_resets (user_id, purpose, otp_hash, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ' . OTP_MINUTES . ' MINUTE))')
        ->execute([$userId, $purpose, password_hash($otp, PASSWORD_DEFAULT)]);
    $pdo->prepare('INSERT INTO otp_send_log (user_id, purpose) VALUES (?, ?)')->execute([$userId, $purpose]);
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
