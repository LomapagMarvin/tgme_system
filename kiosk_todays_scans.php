<?php
require 'config.php';
require 'includes/attendance_logic.php';
header('Content-Type: application/json');

$k = $_GET['k'] ?? '';
$valid_token = get_kiosk_token($conn);

if (!hash_equals($valid_token, $k)) {
    echo json_encode(['ok' => false, 'events' => []]);
    exit;
}

echo json_encode(['ok' => true, 'events' => get_todays_scans($conn)]);
