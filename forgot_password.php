<?php
require 'config.php';

$username = trim($_POST['username'] ?? '');
$pin = trim($_POST['recovery_pin'] ?? '');
$new_password = $_POST['new_password'] ?? '';
$confirm_password = $_POST['confirm_password'] ?? '';

function back_with_error($msg) {
    $_SESSION['forgot_error'] = $msg;
    header('Location: index.php?forgot=1');
    exit;
}

if ($username === '' || $pin === '' || $new_password === '' || $confirm_password === '') {
    back_with_error('Please fill in all fields.');
}
if ($new_password !== $confirm_password) {
    back_with_error('New password and confirm password do not match.');
}
if (strlen($new_password) < 6) {
    back_with_error('New password must be at least 6 characters.');
}

$stmt = $conn->prepare('SELECT id, recovery_pin FROM users WHERE username = ?');
$stmt->bind_param('s', $username);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user || $user['recovery_pin'] !== $pin) {
    back_with_error('Username or Recovery PIN is incorrect.');
}

$hash = password_hash($new_password, PASSWORD_DEFAULT);
$stmt = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
$stmt->bind_param('si', $hash, $user['id']);
$stmt->execute();

$_SESSION['login_error'] = '';
$_SESSION['login_success'] = 'Password reset successfully. You may now log in.';
header('Location: index.php');
exit;
