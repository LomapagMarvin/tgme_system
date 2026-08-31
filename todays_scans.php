<?php
require 'config.php';
require 'includes/auth_check.php';
require 'includes/attendance_logic.php';
header('Content-Type: application/json');

echo json_encode(['ok' => true, 'events' => get_todays_scans($conn)]);
