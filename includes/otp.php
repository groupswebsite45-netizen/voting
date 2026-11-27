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
    if (strlen($code) !== 6) return 'Enter the 6-digit code from the SMS.';
    $s = $pdo->prepare('SELECT id, otp_hash, attempts, (expires_at < NOW()) AS expired FROM password_resets WHERE user_id = ? AND purpose = ? ORDER BY id DESC LIMIT 1');
    $s->execute([$userId, $purpose]);
    $row = $s->fetch();
    if (!$row || $row['expired']) return 'This code is invalid or has expired. Request a new code.';
    if ((int) $row['attempts'] >= OTP_MAX_ATTEMPTS) {
        $pdo->prepare('DELETE FROM password_resets WHERE id = ?')->execute([$row['id']]);
        return 'Too many wrong attempts. Request a new code.';
    }
    if (!password_verify($code, $row['otp_hash'])) {
        $pdo->prepare('UPDATE password_resets SET attempts = attempts + 1 WHERE id = ?')->execute([$row['id']]);
        $left = OTP_MAX_ATTEMPTS - (int) $row['attempts'] - 1;
        return 'Wrong code. ' . ($left > 0 ? "{$left} attempt(s) left." : 'Request a new code.');
    }
    $pdo->prepare('DELETE FROM password_resets WHERE user_id = ? AND purpose = ?')->execute([$userId, $purpose]);
    return null;
}

/** Password rule for Sign Up and reset. Returns the problem, or null when the password is acceptable. */
function passwordProblem(string $new, string $confirm, array $avoid = []): ?string
{
    if (strlen($new) < 8) return 'The password must be at least 8 characters.';
    if (strlen($new) > 72) return 'The password must be at most 72 characters.';
    if (!preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) return 'The password must contain both letters and numbers.';
    foreach ($avoid as $a) {
        if ($a !== '' && stripos($new, (string) $a) !== false) return 'The password must not contain your Student ID or Voter ID.';
    }
    if ($new !== $confirm) return 'Password and Confirm Password do not match.';
    return null;
}

/** Branded email (Somali): heading, "ASC <name>," greeting, the body and the office signature. */
function emailFrame(string $name, string $body): string
{
    return '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto;border:1px solid #d9e6dd;border-radius:10px;padding:24px">'
        . '<h2 style="color:#0B8F4D;margin-top:0">Jaamacadda Ummadda Soomaaliyeed &ndash; Faraca Galmudug</h2>'
        . '<p>ASC ' . e($name) . ',</p>'
        . $body
        . '<p>Mahadsanid,<br>Xafiiska Arrimaha Bulshada (Social Affairs Office)<br>Jaamacadda Ummadda Soomaaliyeed &ndash; Faraca Galmudug</p>' . '</div>';
}

/** The branded email around a 6-digit code. */
function otpEmailHtml(string $name, string $intro, string $otp, string $outro): string
{
    return emailFrame($name,
        '<p>' . $intro . '</p>'
        . '<p style="font-size:34px;font-weight:bold;letter-spacing:8px;background:#f1f8f4;padding:14px;text-align:center;border-radius:8px">' . $otp . '</p>'
        . '<p>Code-ku wuxuu dhacayaa ' . OTP_MINUTES . ' daqiiqo kadib. ' . $outro . '</p>');
}
