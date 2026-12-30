<?php
/**
 * Shared MySQLi connection helper.
 * Reads credentials from `config.php` or environment variables.
 */

$configFile = dirname(__DIR__) . '/config.php';
if (is_file($configFile)) {
    require_once $configFile;
}

$dbHost = defined('DB_HOST') ? DB_HOST : (getenv('DB_HOST') ?: '');
$dbPort = defined('DB_PORT') ? (int)DB_PORT : (int)(getenv('DB_PORT') ?: 3306);
$dbName = defined('DB_NAME') ? DB_NAME : (getenv('DB_NAME') ?: '');
$dbUser = defined('DB_USER') ? DB_USER : (getenv('DB_USER') ?: '');
$dbPass = defined('DB_PASS') ? DB_PASS : (getenv('DB_PASS') ?: '');
$dbCharset = defined('DB_CHARSET') ? DB_CHARSET : (getenv('DB_CHARSET') ?: 'utf8mb4');

$conn = null;

if (
    $dbHost !== '' &&
    $dbName !== '' && $dbName !== 'your_database' &&
    $dbUser !== '' && $dbUser !== 'your_db_user' &&
    $dbPass !== 'your_db_password'
) {
    mysqli_report(MYSQLI_REPORT_OFF);
    $mysqli = @new mysqli($dbHost, $dbUser, $dbPass, $dbName, $dbPort);
    if (!$mysqli->connect_errno) {
        $mysqli->set_charset($dbCharset);
        $conn = $mysqli;
    } else {
        error_log('Database connection failed: ' . $mysqli->connect_error);
    }
}
