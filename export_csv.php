<?php
require 'config.php';
require 'includes/auth_check.php';

$date = $_GET['date'] ?? date('Y-m-d');
$q = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? 'All';

$sql = "SELECT e.emp_no, e.last_name, e.first_name, a.time_in, a.time_out, a.hours_worked,
               COALESCE(a.status,'Absent') AS status
        FROM employees e
        LEFT JOIN attendance a ON a.emp_id = e.id AND a.att_date = ?
        WHERE e.status='Active'";
$params = [$date]; $types = 's';
if ($q !== '') {
    $sql .= " AND (e.last_name LIKE ? OR e.first_name LIKE ?)";
    $like = "%$q%"; $params[] = $like; $params[] = $like; $types .= 'ss';
}
$sql .= " ORDER BY e.last_name";
$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
if ($status !== 'All') {
    $rows = array_values(array_filter($rows, fn($r) => $r['status'] === $status));
}

header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="attendance_' . $date . '.csv"');
$out = fopen('php://output', 'w');
fputcsv($out, ['Employee No', 'Last Name', 'First Name', 'Date', 'Time In', 'Time Out', 'Hours', 'Status']);
foreach ($rows as $r) {
    fputcsv($out, [$r['emp_no'], $r['last_name'], $r['first_name'], $date, $r['time_in'] ?: '', $r['time_out'] ?: '', $r['hours_worked'] ?: 0, $r['status']]);
}
fclose($out);
