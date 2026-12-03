<?php
/**
 * Database connection (PDO).
 * On the server (Docker / Coolify) the values come from the environment variables
 * DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS. Without them the local XAMPP defaults are used.
 */

$dbHost = getenv('DB_HOST') ?: 'localhost';
$dbPort = getenv('DB_PORT') ?: '3306';
$dbName = getenv('DB_NAME') ?: (getenv('SJS_DB') ?: 'snugm_voting');
$dbUser = getenv('DB_USER') ?: 'root';
$dbPass = getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : '';
$dbCharset = 'utf8mb4';

$dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset={$dbCharset}";

$pdoOptions = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $dbUser, $dbPass, $pdoOptions);
    // Same clock as PHP (Africa/Mogadishu, UTC+3, no daylight saving) so CURDATE()/NOW() match date().
    $pdo->exec("SET time_zone = '+03:00'");
} catch (PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    die('A system error occurred. Please try again later or contact the Social Affairs Office.');
}
