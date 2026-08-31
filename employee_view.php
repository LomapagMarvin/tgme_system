<?php
require 'config.php';
require 'includes/auth_check.php';
require 'includes/icons.php';

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: employee.php');
    exit;
}

$stmt = $conn->prepare("SELECT * FROM employees WHERE id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$emp = $stmt->get_result()->fetch_assoc();

if (!$emp) {
    die('Employee not found.');
}

// Recent attendance (last 30 days)
$attStmt = $conn->prepare(
    "SELECT att_date, time_in, time_out, hours_worked, status, late_minutes
     FROM attendance
     WHERE emp_id = ?
     ORDER BY att_date DESC
     LIMIT 30"
);
$attStmt->bind_param('i', $id);
$attStmt->execute();
$attendance = $attStmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Payroll history for this employee
$payStmt = $conn->prepare(
    "SELECT * FROM payroll WHERE emp_id = ? ORDER BY period_start DESC LIMIT 20"
);
$payStmt->bind_param('i', $id);
$payStmt->execute();
$payrolls = $payStmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Quick stats
$stats = $conn->query(
    "SELECT
        COUNT(*) AS total_days,
        SUM(CASE WHEN status IN ('Present','Late') THEN 1 ELSE 0 END) AS present_days,
        SUM(CASE WHEN status = 'Late' THEN 1 ELSE 0 END) AS late_days,
        SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) AS absent_days,
        COALESCE(SUM(hours_worked),0) AS total_hours,
        COALESCE(SUM(late_minutes),0) AS total_late_minutes
     FROM attendance WHERE emp_id = $id"
)->fetch_assoc();

$page_title = $emp['last_name'] . ', ' . $emp['first_name'];
$page_subtitle = 'Employee profile, attendance & payroll history';
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title><?= htmlspecialchars($page_title) ?> - TGME</title>
<link rel="stylesheet" href="assets/css/style.css">
<style>
  .profile-header {
    display:flex; gap:20px; align-items:flex-start; margin-bottom:18px;
  }
  .profile-avatar {
    width:72px; height:72px; border-radius:50%; background:#3b5bfd; color:#fff;
    display:flex; align-items:center; justify-content:center; font-size:28px; font-weight:700;
    flex-shrink:0;
  }
  .profile-meta { flex:1; }
  .profile-meta h2 { font-size:22px; margin-bottom:4px; }
  .profile-meta .emp-no { color:#6b7280; font-size:13px; margin-bottom:8px; }
  .info-grid {
    display:grid; grid-template-columns:repeat(auto-fill, minmax(180px, 1fr)); gap:12px;
  }
  .info-item label { display:block; font-size:11px; color:#6b7280; text-transform:uppercase; letter-spacing:.3px; }
  .info-item span { font-size:14px; font-weight:500; }
  .back-link { display:inline-block; margin-bottom:12px; color:#3b5bfd; font-size:13px; }
  .back-link:hover { text-decoration:underline; }
</style>
</head>
<body>
<div class="app">
  <?php $active = 'employee'; include 'includes/sidebar.php'; ?>
  <div class="main">
    <?php include 'includes/topbar.php'; ?>

    <a href="employee.php" class="back-link">&larr; Back to Employee List</a>

    <div class="card">
      <div class="profile-header">
        <div class="profile-avatar">
          <?= strtoupper(mb_substr($emp['first_name'], 0, 1) . mb_substr($emp['last_name'], 0, 1)) ?>
        </div>
        <div class="profile-meta">
          <h2><?= htmlspecialchars($emp['last_name'] . ', ' . $emp['first_name']) ?></h2>
          <div class="emp-no">Employee No. <?= htmlspecialchars($emp['emp_no']) ?></div>
          <span class="badge <?= strtolower($emp['status']) ?>"><?= htmlspecialchars($emp['status']) ?></span>
        </div>
        <div style="margin-left:auto;">
          <a href="#" class="btn" onclick='openEdit(<?= json_encode($emp) ?>); return false;'>Edit</a>
          <a href="qr_codes.php?q=<?= urlencode($emp['emp_no']) ?>" class="btn">QR Code</a>
        </div>
      </div>

      <div class="info-grid">
        <div class="info-item">
          <label>Department</label>
          <span><?= htmlspecialchars($emp['department'] ?: '—') ?></span>
        </div>
        <div class="info-item">
          <label>Position</label>
          <span><?= htmlspecialchars($emp['position'] ?: '—') ?></span>
        </div>
        <div class="info-item">
          <label>Contact</label>
          <span><?= htmlspecialchars($emp['contact'] ?: '—') ?></span>
        </div>
        <div class="info-item">
          <label>Daily Rate</label>
          <span>₱<?= number_format($emp['daily_rate'], 2) ?></span>
        </div>
        <div class="info-item">
          <label>Date Registered</label>
          <span><?= $emp['created_at'] ? date('M d, Y', strtotime($emp['created_at'])) : '—' ?></span>
        </div>
        <div class="info-item">
          <label>QR Token</label>
          <span style="font-family:monospace;font-size:12px;"><?= htmlspecialchars(substr($emp['qr_token'], 0, 12)) ?>…</span>
        </div>
      </div>
    </div>

    <!-- Attendance stats -->
    <div class="kpis" style="grid-template-columns:repeat(5,1fr);">
      <div class="kpi"><b><?= (int)($stats['total_days'] ?? 0) ?></b><span>Total Records</span></div>
      <div class="kpi green"><b><?= (int)($stats['present_days'] ?? 0) ?></b><span>Present / Late</span></div>
      <div class="kpi orange"><b><?= (int)($stats['late_days'] ?? 0) ?></b><span>Late Days</span></div>
      <div class="kpi red"><b><?= (int)($stats['absent_days'] ?? 0) ?></b><span>Absent Days</span></div>
      <div class="kpi"><b><?= number_format($stats['total_hours'] ?? 0, 1) ?></b><span>Total Hours</span></div>
    </div>

    <div class="grid-2">
      <!-- Recent Attendance -->
      <div class="card">
        <h3>Recent Attendance (last 30 records)</h3>
        <table>
          <thead>
            <tr>
              <th>Date</th>
              <th>Time In</th>
              <th>Time Out</th>
              <th>Hours</th>
              <th>Status</th>
              <th>Late (min)</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($attendance as $a): ?>
              <tr>
                <td><?= date('M d, Y', strtotime($a['att_date'])) ?></td>
                <td><?= $a['time_in'] ? date('h:i A', strtotime($a['time_in'])) : '—' ?></td>
                <td><?= $a['time_out'] ? date('h:i A', strtotime($a['time_out'])) : '—' ?></td>
                <td><?= number_format($a['hours_worked'] ?? 0, 2) ?></td>
                <td><span class="badge <?= strtolower(str_replace(' ', '', $a['status'])) ?>"><?= htmlspecialchars($a['status']) ?></span></td>
                <td><?= (int)($a['late_minutes'] ?? 0) ?: '—' ?></td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$attendance): ?>
              <tr><td colspan="6" style="text-align:center;color:#9aa0b0;">No attendance records yet.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <!-- Payroll History for this employee -->
      <div class="card">
        <h3>Payroll History</h3>
        <table>
          <thead>
            <tr>
              <th>Period</th>
              <th>Present</th>
              <th>Gross</th>
              <th>Late Ded.</th>
              <th>Net Pay</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($payrolls as $p): ?>
              <tr>
                <td style="font-size:12.5px;">
                  <?= date('M d', strtotime($p['period_start'])) ?> – <?= date('M d, Y', strtotime($p['period_end'])) ?>
                </td>
                <td><?= (int)$p['days_present'] ?></td>
                <td>₱<?= number_format($p['gross_pay'] ?? 0, 2) ?></td>
                <td style="color:<?= ($p['late_deduction'] ?? 0) > 0 ? '#c0293c' : '#6b7280' ?>;">
                  <?= ($p['late_deduction'] ?? 0) > 0 ? '-₱' . number_format($p['late_deduction'], 2) : '—' ?>
                </td>
                <td><b>₱<?= number_format($p['net_pay'] ?? 0, 2) ?></b></td>
                <td>
                  <?= icon_btn('print', 'payslip_view.php?id=' . $p['id'], ['title' => 'Print Slip', 'target' => '_blank']) ?>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$payrolls): ?>
              <tr><td colspan="6" style="text-align:center;color:#9aa0b0;">No payroll runs yet.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Reuse the same edit modal from employee.php -->
<div class="modal-overlay" id="empModal" style="display:none;">
  <div class="modal">
    <h3>Edit Employee</h3>
    <form method="post" action="employee_process.php">
      <input type="hidden" name="action" value="edit">
      <input type="hidden" name="redirect_to" value="view">
      <input type="hidden" name="id" id="empId">
      <div class="form-grid">
        <div><label>Employee No.</label><input type="text" name="emp_no" id="emp_no" required></div>
        <div><label>Status</label>
          <select name="status" id="status"><option>Active</option><option>Inactive</option></select>
        </div>
        <div><label>Last Name</label><input type="text" name="last_name" id="last_name" required></div>
        <div><label>First Name</label><input type="text" name="first_name" id="first_name" required></div>
        <div><label>Department</label><input type="text" name="department" id="department"></div>
        <div><label>Position</label><input type="text" name="position" id="position"></div>
        <div><label>Contact</label><input type="text" name="contact" id="contact"></div>
        <div><label>Daily Rate (₱)</label><input type="number" step="0.01" name="daily_rate" id="daily_rate" required></div>
      </div>
      <div class="actions">
        <button type="button" class="btn" onclick="document.getElementById('empModal').style.display='none'">Cancel</button>
        <button type="submit" class="btn primary">Save</button>
      </div>
    </form>
  </div>
</div>

<script>
function openEdit(e){
  document.getElementById('empId').value = e.id;
  document.getElementById('emp_no').value = e.emp_no;
  document.getElementById('last_name').value = e.last_name;
  document.getElementById('first_name').value = e.first_name;
  document.getElementById('department').value = e.department || '';
  document.getElementById('position').value = e.position || '';
  document.getElementById('contact').value = e.contact || '';
  document.getElementById('daily_rate').value = e.daily_rate;
  document.getElementById('status').value = e.status;
  document.getElementById('empModal').style.display = 'flex';
}
</script>
</body>
</html>
