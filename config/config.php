<?php
/**
 * Application bootstrap: session, error handling, base paths, DB connection.
 */

// Behind a reverse proxy (Traefik / Coolify) the browser talks HTTPS to the proxy and the proxy talks
// HTTP to this container: trust X-Forwarded-Proto so cookies, redirects and links use https.
if (empty($_SERVER['HTTPS']) && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
    $_SERVER['HTTPS'] = 'on';
    $_SERVER['SERVER_PORT'] = 443;
}

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// Somalia time (UTC+3) for PHP; the database session is set to the same offset in config/database.php.
date_default_timezone_set('Africa/Mogadishu');

error_reporting(E_ALL);
ini_set('display_errors', '0'); // never leak errors to the browser
ini_set('log_errors', '1');

define('APP_NAME', 'Somali National University Galmudug Branch - Students Voting Management System');
define('BASE_PATH', dirname(__DIR__));
// BASE_URL is detected automatically: the folder of the project relative to the web root
// ('' when the site is in the root, '/snugm' when it sits in a sub-folder, '/SNUGM' on XAMPP).
$__docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim(str_replace(DIRECTORY_SEPARATOR, '/', (string) realpath($_SERVER['DOCUMENT_ROOT'])), '/') : '';
$__projRoot = rtrim(str_replace(DIRECTORY_SEPARATOR, '/', BASE_PATH), '/');
define('BASE_URL', ($__docRoot !== '' && strpos($__projRoot, $__docRoot) === 0) ? substr($__projRoot, strlen($__docRoot)) : '');
unset($__docRoot, $__projRoot);
define('UPLOAD_PATH_STUDENTS', BASE_PATH . '/uploads/students');
define('UPLOAD_PATH_CANDIDATES', BASE_PATH . '/uploads/candidates');
define('UPLOAD_PATH_SCHOOL', BASE_PATH . '/uploads/school');
define('UPLOAD_PATH_ADMINS', BASE_PATH . '/uploads/admins');
define('UPLOAD_URL_STUDENTS', BASE_URL . '/uploads/students');
define('UPLOAD_URL_CANDIDATES', BASE_URL . '/uploads/candidates');
define('UPLOAD_URL_SCHOOL', BASE_URL . '/uploads/school');
define('UPLOAD_URL_ADMINS', BASE_URL . '/uploads/admins');
define('DEFAULT_ADMIN_PASSWORD', 'Snugm26admin');
define('MAX_UPLOAD_BYTES', 2 * 1024 * 1024); // 2MB

require_once BASE_PATH . '/config/database.php';
// config/mail.php holds the Gmail secrets and is not in git; copy config/mail.example.php to create it.
require_once BASE_PATH . (is_file(BASE_PATH . '/config/mail.php') ? '/config/mail.php' : '/config/mail.example.php');
require_once BASE_PATH . '/includes/functions.php';
require_once BASE_PATH . '/includes/mailer.php';
require_once BASE_PATH . (is_file(BASE_PATH . '/config/sms.php') ? '/config/sms.php' : '/config/sms.example.php');
require_once BASE_PATH . '/includes/sms.php';
require_once BASE_PATH . '/includes/csrf.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/permissions.php';
require_once BASE_PATH . '/includes/voting.php';

syncElectionStatuses($pdo);

// Silent auto-login from a valid "Remember Me" cookie, if no active session.
if (!isLoggedIn()) {
    attemptRememberLogin($pdo);
}
