<?php
/**
 * ===========================================================================
 *  SMS settings (Sign Up + Forgot Password codes are sent by SMS)
 * ===========================================================================
 *  Copy this file to config/sms.php and edit it there (config/sms.php is not
 *  stored in git, so the API password never reaches GitHub).
 *
 *  SMS_MODE
 *    'test'    -> NO real SMS is sent. Every message is written to the
 *                 "SMS Test Outbox" (Settings page, Social Affairs Officer only).
 *    'hormuud' -> real SMS through the Hormuud SMS API (https://smsapi.hormuud.com).
 *                 1. Log in to https://business.hormuud.com/
 *                 2. Profile -> copy your API username and the "API PASSWORD"
 *                 3. Register a Sender ID (e.g. SNU-GM) and wait until Hormuud approves it
 *                 4. Put the three values below and set SMS_MODE to 'hormuud'
 *                 5. Settings -> "Send Test SMS" to check it
 *    'gateway' -> any other HTTP SMS gateway (see smsSendGateway() in includes/sms.php).
 * ===========================================================================
 */

// On the server (Docker / Coolify) every value below can come from an environment variable
// of the same name (SMS_MODE, SMS_SENDER_ID, HORMUUD_API_USERNAME, HORMUUD_API_PASSWORD, ...),
// so no secret is ever written into a file in git.
$__env = static fn(string $k, string $d = ''): string => getenv($k) !== false ? (string) getenv($k) : $d;

define('SMS_MODE', $__env('SMS_MODE', 'test'));            // 'test', 'hormuud' or 'gateway'
define('SMS_SENDER_ID', $__env('SMS_SENDER_ID', 'SNU-GM')); // the APPROVED Sender ID from business.hormuud.com

// ---- Hormuud SMS API (business.hormuud.com -> Profile) ----
define('HORMUUD_API_USERNAME', $__env('HORMUUD_API_USERNAME'));  // API username
define('HORMUUD_API_PASSWORD', $__env('HORMUUD_API_PASSWORD'));  // the "API PASSWORD" shown in your profile (not your login password)
define('HORMUUD_API_URL', $__env('HORMUUD_API_URL', 'https://smsapi.hormuud.com'));

// ---- Other HTTP gateway (only for SMS_MODE = 'gateway') ----
define('SMS_GATEWAY_URL', $__env('SMS_GATEWAY_URL'));      // e.g. https://<provider>/api/send
define('SMS_GATEWAY_TOKEN', $__env('SMS_GATEWAY_TOKEN'));  // API key / token from the provider
unset($__env);
