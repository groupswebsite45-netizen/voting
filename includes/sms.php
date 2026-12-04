<?php
/**
 * SMS sending for Sign Up and Forgot Password codes.
 * Mode and credentials come from config/sms.php (see config/sms.example.php).
 *
 *  - test    : nothing leaves the server; each SMS is stored in sms_outbox and the
 *              Social Affairs Officer reads it on Settings -> SMS Test Outbox.
 *  - hormuud : Hormuud SMS API (smsapi.hormuud.com): POST /token (grant_type=password)
 *              -> Bearer token -> POST /api/SendSMS. Every attempt is also logged in sms_outbox.
 *  - gateway : generic HTTP POST gateway.
 */

if (!defined('HORMUUD_API_USERNAME')) define('HORMUUD_API_USERNAME', '');
if (!defined('HORMUUD_API_PASSWORD')) define('HORMUUD_API_PASSWORD', '');
if (!defined('HORMUUD_API_URL')) define('HORMUUD_API_URL', 'https://smsapi.hormuud.com');
if (!defined('SMS_GATEWAY_URL')) define('SMS_GATEWAY_URL', '');
if (!defined('SMS_GATEWAY_TOKEN')) define('SMS_GATEWAY_TOKEN', '');

/** Hormuud API response codes (from the official SMS API documentation). */
const HORMUUD_CODES = [
    '200' => 'Success',
    '201' => 'Authentication failed (check the API username / API PASSWORD)',
    '203' => 'Invalid Sender ID (it must be approved on business.hormuud.com)',
    '204' => 'Zero balance (prepaid account) - top up the SMS account',
    '205' => 'Insufficient balance (prepaid account) - top up the SMS account',
    '206' => 'The allowed message parts are exceeded (message too long)',
    '207' => 'Wrong mobile number',
    '500' => 'Unknown error at Hormuud',
];

function smsMode(): string
{
    return in_array(SMS_MODE, ['hormuud', 'gateway'], true) ? SMS_MODE : 'test';
}

/** Human label for the Settings page. */
function smsModeLabel(): string
{
    return ['test' => 'Test mode', 'hormuud' => 'Hormuud SMS API', 'gateway' => 'HTTP gateway'][smsMode()];
}

/** Reason the last sendSms() failed ('' when it succeeded). */
function smsLastError(): string
{
    return $GLOBALS['SMS_LAST_ERROR'] ?? '';
}

/** Sends one SMS to a stored 9-digit Hormuud number. Returns true when it was accepted. */
function sendSms(PDO $pdo, string $phone, string $text): bool
{
    $GLOBALS['SMS_LAST_ERROR'] = '';
    $GLOBALS['SMS_LAST_ID'] = null;
    $phone = normalizePhone($phone);
    if (!$phone) {
        $GLOBALS['SMS_LAST_ERROR'] = 'Invalid phone number.';
        return false;
    }
    $mode = smsMode();
    $ok = true; $status = 'Test';
    if ($mode === 'hormuud') {
        $ok = hormuudSend($pdo, $phone, $text);
        $status = $ok ? 'Sent' : 'Failed';
    } elseif ($mode === 'gateway') {
        $ok = smsSendGateway('252' . $phone, $text);
        $status = $ok ? 'Sent' : 'Failed';
    }
    try {
        $pdo->prepare('INSERT INTO sms_outbox (phone, message, mode, status, provider_id, error) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$phone, $text, $mode, $status, $GLOBALS['SMS_LAST_ID'], $ok ? null : mb_substr(smsLastError(), 0, 255)]);
    } catch (Throwable $e) {
        error_log('sms_outbox: ' . $e->getMessage());
    }
    return $ok;
}

/** Small HTTP helper (curl). Returns [httpCode, body] or [0, error text]. */
function smsHttp(string $url, string $body, array $headers): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 20,
    ]);
    $res = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return $res === false ? [0, $err] : [$code, (string) $res];
}

/**
 * Bearer token for the Hormuud API. Cached in system_settings until shortly before it expires,
 * so a new token is not requested for every SMS. $fresh = true forces a new one.
 */
function hormuudToken(PDO $pdo, bool $fresh = false): ?string
{
    if (!$fresh) {
        $s = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'hormuud_token'");
        $s->execute();
        $cached = json_decode((string) $s->fetchColumn(), true);
        if (!empty($cached['token']) && ($cached['expires'] ?? 0) > time() + 60
            && ($cached['user'] ?? '') === HORMUUD_API_USERNAME) {
            return $cached['token'];
        }
    }
    if (HORMUUD_API_USERNAME === '' || HORMUUD_API_PASSWORD === '') {
        $GLOBALS['SMS_LAST_ERROR'] = 'Hormuud API username / API PASSWORD are not set in config/sms.php.';
        return null;
    }
    [$code, $body] = smsHttp(rtrim(HORMUUD_API_URL, '/') . '/token',
        http_build_query(['grant_type' => 'password', 'username' => HORMUUD_API_USERNAME, 'password' => HORMUUD_API_PASSWORD]),
        ['Content-Type: application/x-www-form-urlencoded']);
    $j = json_decode($body, true);
    if ($code !== 200 || empty($j['access_token'])) {
        $GLOBALS['SMS_LAST_ERROR'] = $code === 0
            ? 'Cannot reach smsapi.hormuud.com: ' . $body
            : 'Hormuud login failed (HTTP ' . $code . '): ' . mb_substr((string) ($j['error_description'] ?? $j['error'] ?? $body), 0, 150);
        error_log('hormuudToken: ' . $GLOBALS['SMS_LAST_ERROR']);
        return null;
    }
    $ttl = (int) ($j['expires_in'] ?? 3600);
    $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES ('hormuud_token', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")
        ->execute([json_encode(['token' => $j['access_token'], 'expires' => time() + max(60, $ttl), 'user' => HORMUUD_API_USERNAME])]);
    return $j['access_token'];
}

/**
 * SMS left in the Hormuud package (POST /api/checkbalance, service=smsapi -> {"balance":"1662"}).
 * Checking costs nothing. Returns null when it cannot be read (error in smsLastError()).
 */
function hormuudBalance(PDO $pdo, bool $retried = false): ?int
{
    $token = hormuudToken($pdo, $retried);
    if (!$token) return null;
    [$code, $body] = smsHttp(rtrim(HORMUUD_API_URL, '/') . '/api/checkbalance', json_encode(['service' => 'smsapi']),
        ['Content-Type: application/json', 'Authorization: Bearer ' . $token]);
    if ($code === 401 && !$retried) return hormuudBalance($pdo, true);   // token expired / revoked
    $j = json_decode($body, true);
    if ($code === 200 && isset($j['balance']) && is_numeric($j['balance'])) return (int) $j['balance'];
    $GLOBALS['SMS_LAST_ERROR'] = $code === 0 ? 'Cannot reach smsapi.hormuud.com: ' . $body : 'Hormuud balance (HTTP ' . $code . '): ' . mb_substr($body, 0, 150);
    error_log('hormuudBalance: ' . $GLOBALS['SMS_LAST_ERROR']);
    return null;
}

/** POST /api/SendSMS with the Bearer token (one retry with a new token if it was rejected). */
function hormuudSend(PDO $pdo, string $phone, string $text, bool $retried = false): bool
{
    $token = hormuudToken($pdo, $retried);
    if (!$token) return false;
    $payload = json_encode([
        'refid' => (string) random_int(100000, 999999999),
        'mobile' => $phone,                 // 61xxxxxxx / 77xxxxxxx, as in the Hormuud sample
        'message' => $text,
        'senderid' => SMS_SENDER_ID,
        'mType' => -1,
        'eType' => -1,
        'validity' => 0,
        'delivery' => 0,
        'UDH' => '',
    ]);
    [$code, $body] = smsHttp(rtrim(HORMUUD_API_URL, '/') . '/api/SendSMS', $payload,
        ['Content-Type: application/json', 'Authorization: Bearer ' . $token]);
    if ($code === 0) {
        $GLOBALS['SMS_LAST_ERROR'] = 'Cannot reach smsapi.hormuud.com: ' . $body;
        return false;
    }
    $j = json_decode($body, true) ?: [];
    $rc = (string) ($j['ResponseCode'] ?? '');
    if ($code === 401 || $rc === '201') {
        if (!$retried) return hormuudSend($pdo, $phone, $text, true);   // token expired / revoked
    }
    if ($code === 200 && $rc === '200') {
        $GLOBALS['SMS_LAST_ID'] = mb_substr((string) ($j['Data']['MessageID'] ?? ''), 0, 64) ?: null;
        return true;
    }
    $GLOBALS['SMS_LAST_ERROR'] = 'Hormuud ' . ($rc !== '' ? $rc : 'HTTP ' . $code) . ': '
        . (HORMUUD_CODES[$rc] ?? ($j['ResponseMessage'] ?? mb_substr($body, 0, 150)));
    error_log('hormuudSend: ' . $GLOBALS['SMS_LAST_ERROR']);
    return false;
}

/** Generic HTTP POST gateway. Adjust field names here if your provider differs. */
function smsSendGateway(string $intlPhone, string $text): bool
{
    if (SMS_GATEWAY_URL === '') {
        $GLOBALS['SMS_LAST_ERROR'] = 'SMS gateway URL is not set in config/sms.php.';
        return false;
    }
    $headers = ['Content-Type: application/x-www-form-urlencoded'];
    if (SMS_GATEWAY_TOKEN !== '') $headers[] = 'Authorization: Bearer ' . SMS_GATEWAY_TOKEN;
    [$code, $body] = smsHttp(SMS_GATEWAY_URL, http_build_query(['to' => $intlPhone, 'message' => $text, 'sender' => SMS_SENDER_ID]), $headers);
    if ($code < 200 || $code >= 300) {
        $GLOBALS['SMS_LAST_ERROR'] = 'SMS gateway error' . ($code ? " (HTTP $code)" : '') . ': ' . mb_substr($body, 0, 150);
        error_log('sendSms: ' . $GLOBALS['SMS_LAST_ERROR']);
        return false;
    }
    return true;
}

/** Password asked before a notice goes to ALL students, until the officer sets their own in General Settings. */
const SMS_ALL_PIN_DEFAULT = '7654';

/** True when $pin is the "send to all students" password (stored hashed as sms_all_pin_hash). */
function smsAllPinOk(PDO $pdo, string $pin): bool
{
    $q = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'sms_all_pin_hash'");
    $q->execute();
    $hash = (string) $q->fetchColumn();
    return $hash !== '' ? password_verify($pin, $hash) : hash_equals(SMS_ALL_PIN_DEFAULT, $pin);
}

/** The name of a login account for an SMS greeting: the student's name, else the account's full name. */
function smsAccountName(PDO $pdo, int $userId): string
{
    $q = $pdo->prepare("SELECT COALESCE(NULLIF(s.student_name, ''), NULLIF(u.full_name, ''), '')
                        FROM users u LEFT JOIN students s ON s.user_id = u.id WHERE u.id = ? LIMIT 1");
    $q->execute([$userId]);
    return trim((string) $q->fetchColumn());
}

/**
 * Fits a person's name into a text that must stay one SMS (160 characters): the first two
 * names, else the first name, else none. $build gets the name ('' = none) and returns the text.
 */
function smsWithName(string $fullName, callable $build, int $max = 160): string
{
    $words = preg_split('/\s+/', trim($fullName), -1, PREG_SPLIT_NO_EMPTY);
    foreach ([2, 1] as $n) {
        if (!$words) break;
        $text = $build(implode(' ', array_slice($words, 0, $n)));
        if (mb_strlen($text) <= $max) return $text;
    }
    return $build('');
}

/** The Somali SMS text around a 6-digit code, with the person's name when it fits (one SMS part). */
function otpSmsText(string $purpose, string $otp, string $name = ''): string
{
    $what = $purpose === 'signup' ? 'xaqiijinta account-kaaga' : 'beddelka password-kaaga';
    $tail = " waa {$otp}. Wuxuu dhacayaa " . OTP_MINUTES . " daqiiqo kadib. Ha la wadaagin qofna.";
    return smsWithName($name, fn(string $n) => $n === ''
        ? "Guddiga Doorashada NAJUSGM: Code-ka {$what}{$tail}"
        : "Guddiga Doorashada NAJUSGM: {$n}, code-ka {$what}{$tail}");
}
