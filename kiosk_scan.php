<?php
require 'config.php';
require 'includes/attendance_logic.php';
header('Content-Type: application/json');

$k = $_POST['k'] ?? '';
$valid_token = get_kiosk_token($conn);

if (!hash_equals($valid_token, $k)) {
    echo json_encode(['ok' => false, 'message' => 'Invalid kiosk link.']);
    exit;
}

echo json_encode(record_scan($conn, $_POST['token'] ?? ''));
