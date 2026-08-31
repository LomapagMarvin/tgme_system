<?php
require 'config.php';
require 'includes/auth_check.php';

$new_token = bin2hex(random_bytes(16));
$stmt = $conn->prepare("UPDATE settings SET kiosk_token = ? WHERE id = 1");
$stmt->bind_param('s', $new_token);
$stmt->execute();

header('Location: qr_scanner.php');
exit;
