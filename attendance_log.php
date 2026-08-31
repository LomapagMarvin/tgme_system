<?php
 error_reporting(E_ALL ^ E_WARNING);
   ini_set('display_errors',1);
require 'config.php';
require 'includes/auth_check.php';

$date = $_GET['date'] ?? date('Y-m-d');
$q = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? 'All';

// It marks the absentees for the selected date //
if (isset($_POST['mark_absentees'])) {
    $mdate = $_POST['mdate'];
    $emps = $conn->query("SELECT id FROM employees WHERE status='Active'");
    while ($e = $emps->fetch_assoc()) {
        $chk = $conn->prepare('SELECT id FROM attendance WHERE emp_id=? AND att_date=?');
        $chk->bind_param('is', $e['id'], $mdate);
        $chk->execute();
        if ($chk->get_result()->num_rows === 0) {
            $ins = $conn->prepare("INSERT INTO attendance (emp_id, att_date, status) VALUES (?, ?, 'Absent')");
            $ins->bind_param('is', $e['id'], $mdate);
            $ins->execute();
        }
    }
    header('Location: attendance_log.php?date=' . urlencode($mdate));
    exit;
}

// Thia build the attendance list //
$sql = "SELECT e.id, e.emp_no, e.last_name, e.first_name,
               a.time_in, a.time_out, a.hours_worked,
               COALESCE(a.status, 'Absent') AS status
        FROM employees e
        LEFT JOIN attendance a ON a.emp_id = e.id AND a.att_date = ?
        WHERE e.status = 'Active'";
$params = [$date];
$types = 's';

if ($q !== '') {
    $sql .= " AND (e.last_name LIKE ? OR e.first_name LIKE ?)";
    $like = "%$q%";
    $params[] = $like; $params[] = $like;
    $types .= 'ss';
}
$sql .= " ORDER BY e.last_name";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

if ($status !== 'All') {
    $rows = array_values(array_filter($rows, fn($r) => $r['status'] === $status));
}

$page_title = 'Attendance Log';
$page_subtitle = 'View all attendance employee records';
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Attendance Log - TGME</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="app">
  <?php $active = 'attendance'; include 'includes/sidebar.php'; ?>
  <div class="main">
    <?php include 'includes/topbar.php'; ?>

    <div class="filters">
      <form method="get" style="display:flex;gap:10px;flex-wrap:wrap;">
        <input type="text" name="q" placeholder="Search employee" value="<?= htmlspecialchars($q) ?>">
        <input type="date" name="date" value="<?= htmlspecialchars($date) ?>">
        <select name="status">
          <?php foreach (['All','Present','Late','Absent'] as $s): ?>
            <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= $s ?></option>
          <?php endforeach; ?>
        </select>
        <button class="btn primary" type="submit">Filter</button>
      </form>
      <a class="btn" href="export_csv.php?date=<?= urlencode($date) ?>&q=<?= urlencode($q) ?>&status=<?= urlencode($status) ?>">&#8681; Export CSV</a>
      <form method="post" onsubmit="return confirm('Mark all employees without a record on <?= htmlspecialchars($date) ?> as Absent?');">
        <input type="hidden" name="mdate" value="<?= htmlspecialchars($date) ?>">
        <button class="btn" type="submit" name="mark_absentees" value="1">Mark Absentees (Selected Date)</button>
      </form>
    </div>

    <table>
      <thead><tr><th>Employee</th><th>Date</th><th>Time In</th><th>Time Out</th><th>Hours</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= htmlspecialchars($r['last_name'] . ', ' . $r['first_name']) ?></td>
          <td><?= htmlspecialchars($date) ?></td>
          <td><?= $r['time_in'] ? date('h:i:s A', strtotime($r['time_in'])) : '—' ?></td>
          <td><?= $r['time_out'] ? date('h:i:s A', strtotime($r['time_out'])) : '—' ?></td>
          <td><?= $r['hours_worked'] ? number_format($r['hours_worked'],2) : '0.00' ?> hrs</td>
          <td><span class="badge <?= strtolower(str_replace(' ', '', $r['status'])) ?>"><?= htmlspecialchars($r['status']) ?></span></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?>
        <tr><td colspan="6" style="text-align:center;color:#9aa0b0;">No records found.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
</body>
</html>
