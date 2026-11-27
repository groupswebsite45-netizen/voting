<?php
/**
 * ===========================================================================
 *  SMS settings (Sign Up + Forgot Password codes are sent by SMS)
 * ===========================================================================
 *  Copy this file to config/sms.php and edit it there (config/sms.php is not
 *  stored in git, so keys never reach GitHub).
 *
 *  SMS_MODE
 *    'test'    -> NO real SMS is sent. Every message is written to the
 *                 "SMS Test Outbox" (Settings page, Social Affairs Officer only)
 *                 so Sign Up / Forgot Password can be tested without a gateway.
 *    'gateway' -> real SMS through an HTTP SMS gateway (Hormuud business SMS API,
 *                 an Android SMS-gateway phone, or another provider).
 *
 *  For 'gateway', fill in the values your provider gives you. The request is
 *  an HTTP POST to SMS_GATEWAY_URL with these fields:
 *      to=252XXXXXXXXX  message=<text>  sender=<SMS_SENDER_ID>
 *  plus "Authorization: Bearer <SMS_GATEWAY_TOKEN>" when a token is set.
 *  If your provider needs other field names, change smsSendGateway() in
 *  includes/sms.php only.
 * ===========================================================================
 */

define('SMS_MODE', 'test');                 // 'test' or 'gateway'
define('SMS_SENDER_ID', 'SNU-GM');          // sender name shown on the phone (if the provider allows it)
define('SMS_GATEWAY_URL', '');              // e.g. https://<provider>/api/send
define('SMS_GATEWAY_TOKEN', '');            // API key / token from the provider
