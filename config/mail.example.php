<?php
/**
 * Outgoing mail (Gmail SMTP) — used to send the "Forgot Password" OTP codes.
 *
 * ============================== HOW TO SET UP ==============================
 *  1. Use a SEPARATE Gmail account for the system (e.g. snugm.voting@gmail.com),
 *     not a personal one.
 *  2. In that Google account: Security > turn ON "2-Step Verification".
 *  3. Then open https://myaccount.google.com/apppasswords , type a name
 *     (e.g. "SNUGM") and press Create. Google shows a 16-letter App Password.
 *  4. Put the Gmail address and that App Password in the two lines below
 *     ($GMAIL_ADDRESS and $GMAIL_APP_PASSWORD) and save the file.
 *  5. Log in as the Social Affairs Officer > Settings > General Settings >
 *     "Email Service" > Send Test Email.
 *
 *  - Your NORMAL Gmail password does NOT work here; only the App Password.
 *  - Spaces in the App Password are fine (they are removed automatically).
 *  - Free Gmail sends about 500 emails per 24 hours.
 *  - Keep this file private: anyone with the App Password can send email as you.
 * ===========================================================================
 */

$GMAIL_ADDRESS      = '';  
$GMAIL_APP_PASSWORD = '';     // e.g. 'abcd efgh ijkl mnop'

// ---------------------------------------------------------------------------
// Normally nothing below needs to change. (Environment variables MAIL_* or SJS_MAIL_*
// override the values above, for servers such as Docker / Coolify.)
// ---------------------------------------------------------------------------
define('MAIL_HOST',      getenv('MAIL_HOST') ?: (getenv('SJS_MAIL_HOST') ?: 'smtp.gmail.com'));
define('MAIL_PORT',      (int) (getenv('MAIL_PORT') ?: (getenv('SJS_MAIL_PORT') ?: 465)));
define('MAIL_SECURE',    getenv('MAIL_SECURE') ?: (getenv('SJS_MAIL_SECURE') ?: 'ssl'));   // ssl (465) | tls (587, STARTTLS) | none
define('MAIL_USERNAME',  trim(getenv('MAIL_USERNAME') ?: (getenv('SJS_MAIL_USER') ?: $GMAIL_ADDRESS)));
define('MAIL_PASSWORD',  str_replace(' ', '', getenv('MAIL_PASSWORD') ?: (getenv('SJS_MAIL_PASS') ?: $GMAIL_APP_PASSWORD)));
define('MAIL_FROM_NAME', 'SNU-GM Voting System');
unset($GMAIL_ADDRESS, $GMAIL_APP_PASSWORD);
