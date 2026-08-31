<?php
require 'config.php';
require 'includes/auth_check.php';
require 'includes/attendance_logic.php';
header('Content-Type: application/json');

echo json_encode(record_scan($conn, $_POST['token'] ?? ''));
if ($token === '') {
    echo json_encode(['ok' => false, 'message' => 'No QR token received.']);
    exit;
}

$stmt = $conn->prepare('SELECT id, emp_no, first_name, last_name FROM employees WHERE qr_token = ? AND status = "Active"');
$stmt->bind_param('s', $token);
$stmt->execute();
$emp = $stmt->get_result()->fetch_assoc();

if (!$emp) {
    echo json_encode(['ok' => false, 'message' => 'QR code not recognized or employee is inactive.']);
    exit;
}

$today = date('Y-m-d');
$now_time = date('H:i:s');
$now_label = date('h:i:s A');

// settings for lateness / breaks //
$settings = $conn->query('SELECT * FROM settings WHERE id = 1')->fetch_assoc();
$grace = (int)($settings['grace_minutes'] ?? 10);
$break_minutes = (int)($settings['break_minutes'] ?? 60);
$work_start = $settings['work_start_time'] ?? '08:00:00';

$stmt = $conn->prepare('SELECT * FROM attendance WHERE emp_id = ? AND att_date = ?');
$stmt->bind_param('is', $emp['id'], $today);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();

$name = $emp['last_name'] . ', ' . $emp['first_name'];

    // For TIME IN //
if (!$row) {
    $late_cutoff = date('H:i:s', strtotime($work_start) + $grace * 60);
    $status = ($now_time > $late_cutoff) ? 'Late' : 'Present';

    $stmt = $conn->prepare('INSERT INTO attendance (emp_id, att_date, time_in, status) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('isss', $emp['id'], $today, $now_time, $status);
    $stmt->execute();

    echo json_encode([
        'ok' => true,
        'action' => 'time_in',
        'message' => "$name timed IN at $now_label" . ($status === 'Late' ? ' (LATE)' : ''),
        'name' => $name, 'status' => $status
    ]);
    // For TIME OUT //
} elseif (!$row['time_out']) {
    $seconds = strtotime($today . ' ' . $now_time) - strtotime($today . ' ' . $row['time_in']);
    $hours = max(0, ($seconds / 3600) - ($break_minutes / 60));
    $hours = round($hours, 2);

    $stmt = $conn->prepare('UPDATE attendance SET time_out = ?, hours_worked = ? WHERE id = ?');
    $stmt->bind_param('sdi', $now_time, $hours, $row['id']);
    $stmt->execute();

    echo json_encode([
        'ok' => true,
        'action' => 'time_out',
        'message' => "$name timed OUT at $now_label ($hours hrs worked)",
        'name' => $name
    ]);
} else {
    echo json_encode([
        'ok' => false,
        'message' => "$name has already timed in and out for today."
    ]);
}
