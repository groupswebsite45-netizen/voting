<?php
/**
 * SMS sending for Sign Up and Forgot Password codes.
 * Mode and gateway settings come from config/sms.php (see config/sms.example.php).
 *
 *  - test mode: nothing leaves the server; each SMS is stored in the sms_outbox table and
 *    the Social Affairs Officer reads it on Settings -> SMS Test Outbox.
 *  - gateway mode: HTTP POST to the configured SMS gateway; every attempt is also logged.
 */

function smsMode(): string
{
    return SMS_MODE === 'gateway' ? 'gateway' : 'test';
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
    $phone = normalizePhone($phone);
    if (!$phone) {
        $GLOBALS['SMS_LAST_ERROR'] = 'Invalid phone number.';
        return false;
    }
    $ok = true; $status = 'Test';
    if (smsMode() === 'gateway') {
        $ok = smsSendGateway('252' . $phone, $text);
        $status = $ok ? 'Sent' : 'Failed';
    }
    try {
        $pdo->prepare('INSERT INTO sms_outbox (phone, message, mode, status, error) VALUES (?, ?, ?, ?, ?)')
            ->execute([$phone, $text, smsMode(), $status, $ok ? null : mb_substr(smsLastError(), 0, 255)]);
    } catch (Throwable $e) {
        error_log('sms_outbox: ' . $e->getMessage());
    }
    return $ok;
}

/** HTTP POST to the SMS gateway. Adjust field names here if your provider differs. */
function smsSendGateway(string $intlPhone, string $text): bool
{
    if (SMS_GATEWAY_URL === '') {
        $GLOBALS['SMS_LAST_ERROR'] = 'SMS gateway URL is not set in config/sms.php.';
        return false;
    }
    $headers = "Content-Type: application/x-www-form-urlencoded\r\n";
    if (SMS_GATEWAY_TOKEN !== '') $headers .= 'Authorization: Bearer ' . SMS_GATEWAY_TOKEN . "\r\n";
    $ctx = stream_context_create(['http' => [
        'method' => 'POST', 'header' => $headers, 'timeout' => 15, 'ignore_errors' => true,
        'content' => http_build_query(['to' => $intlPhone, 'message' => $text, 'sender' => SMS_SENDER_ID]),
    ]]);
    $body = @file_get_contents(SMS_GATEWAY_URL, false, $ctx);
    $code = 0;
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) $code = (int) $m[1];
    }
    if ($body === false || $code < 200 || $code >= 300) {
        $GLOBALS['SMS_LAST_ERROR'] = 'SMS gateway error' . ($code ? " (HTTP $code)" : '') . ': ' . mb_substr((string) $body, 0, 150);
        error_log('sendSms: ' . $GLOBALS['SMS_LAST_ERROR']);
        return false;
    }
    return true;
}

/** The Somali SMS text around a 6-digit code. */
function otpSmsText(string $purpose, string $otp): string
{
    $what = $purpose === 'signup' ? 'hawlgelinta account-kaaga' : 'beddelka password-kaaga';
    return "SNU-GM: Code-ka {$what} waa {$otp}. Wuxuu dhacayaa " . OTP_MINUTES . " daqiiqo kadib. Qofna ha la wadaagin.";
}
