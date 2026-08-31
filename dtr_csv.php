<?php
require 'config.php';
require 'includes/auth_check.php';

$emp_id = (int)($_GET['emp_id'] ?? 0);
$month = $_GET['month'] ?? date('Y-m');

$stmt = $conn->prepare('SELECT * FROM employees WHERE id = ?');
$stmt->bind_param('i', $emp_id);
$stmt->execute();
$emp = $stmt->get_result()->fetch_assoc();
if (!$emp) {
    die('Employee not found.');
}

$stmt = $conn->prepare("SELECT * FROM attendance WHERE emp_id=? AND DATE_FORMAT(att_date,'%Y-%m')=? ORDER BY att_date");
$stmt->bind_param('is', $emp_id, $month);
$stmt->execute();
$data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$byDate = [];
foreach ($data as $d) $byDate[$d['att_date']] = $d;

$days_in_month = date('t', strtotime($month . '-01'));

$safe_name = preg_replace('/[^A-Za-z0-9]+/', '_', $emp['last_name'] . '_' . $emp['first_name']);
header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="DTR_' . $safe_name . '_' . $month . '.csv"');

$out = fopen('php://output', 'w');
fputcsv($out, ['Daily Time Record']);
fputcsv($out, ['Employee', $emp['last_name'] . ', ' . $emp['first_name']]);
fputcsv($out, ['Employee No.', $emp['emp_no']]);
fputcsv($out, ['Department', $emp['department']]);
fputcsv($out, ['Position', $emp['position']]);
fputcsv($out, ['Period', date('F Y', strtotime($month . '-01'))]);
fputcsv($out, []);
fputcsv($out, ['Day', 'Time In', 'Time Out', 'Hours', 'Status']);

for ($d = 1; $d <= $days_in_month; $d++) {
    $date = $month . '-' . str_pad($d, 2, '0', STR_PAD_LEFT);
    $rec = $byDate[$date] ?? null;
    fputcsv($out, [
        date('M d (D)', strtotime($date)),
        $rec && $rec['time_in'] ? date('h:i A', strtotime($rec['time_in'])) : '',
        $rec && $rec['time_out'] ? date('h:i A', strtotime($rec['time_out'])) : '',
        $rec ? number_format($rec['hours_worked'], 2) : '0.00',
        $rec['status'] ?? '',
    ]);
}
fclose($out);
