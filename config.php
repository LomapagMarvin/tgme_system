<?php
// =========================================================
// DATABASE CONFIGURATION
// Generated automatically by install.php
// =========================================================
$DB_HOST = 'localhost';
$DB_USER = 'root';
$DB_PASS = '';
$DB_NAME = 'tgme_timekeeping';

$conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
if ($conn->connect_error) {
    die('Database connection failed: ' . $conn->connect_error .
        '<br>Make sure MySQL is running in XAMPP/Laragon and that install.php has been run.');
}
$conn->set_charset('utf8mb4');

date_default_timezone_set('Asia/Manila');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
