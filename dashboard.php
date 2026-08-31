<?php
require 'config.php';
require 'includes/auth_check.php';

$today = date('Y-m-d');

$total_employees = $conn->query("SELECT COUNT(*) c FROM employees WHERE status='Active'")->fetch_assoc()['c'];
$present_today = $conn->query("SELECT COUNT(*) c FROM attendance WHERE att_date='$today' AND status='Present'")->fetch_assoc()['c'];
$late_today = $conn->query("SELECT COUNT(*) c FROM attendance WHERE att_date='$today' AND status='Late'")->fetch_assoc()['c'];
$absent_today = max(0, $total_employees - $present_today - $late_today);

$page_title = 'Dashboard';
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Dashboard - TGME</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="app">
  <?php $active = 'dashboard'; include 'includes/sidebar.php'; ?>
  <div class="main">
    <?php include 'includes/topbar.php'; ?>
    <p class="subtitle">Welcome back, <?= htmlspecialchars($_SESSION['full_name']) ?></p>

    <div class="kpis">
      <div class="kpi"><b><?= $present_today ?></b><span>Present Today</span></div>
      <div class="kpi red"><b><?= $late_today ?></b><span>Late Arrivals</span></div>
      <div class="kpi orange"><b><?= $absent_today ?></b><span>Absent Today</span></div>
      <div class="kpi green"><b><?= $total_employees ?></b><span>Total Employees</span></div>
    </div>

    <div class="grid-2">
      <div class="card">
        <h3>Current Time</h3>
        <div style="font-size:28px;font-weight:700;color:#1a1f3a;" id="clock"></div>
        <div style="color:#6b7280;font-size:13px;" id="clockdate"></div>
      </div>
      <div class="card">
        <h3>Management</h3>
        <p style="color:#6b7280;font-size:13px;margin-bottom:14px;">Digital Timekeeping System for TGME Construction and Supply.</p>
        <a href="qr_scanner.php" class="btn primary">Open QR Scanner</a>
        <a href="employee.php" class="btn" style="margin-left:8px;">Manage Employees</a>
      </div>
    </div>
  </div>
</div>
<script>
function tick(){
  const now = new Date();
  document.getElementById('clock').textContent = now.toLocaleTimeString();
  document.getElementById('clockdate').textContent = now.toLocaleDateString(undefined,{weekday:'long', year:'numeric', month:'long', day:'numeric'});
}
tick(); setInterval(tick, 1000);
</script>
</body>
</html>