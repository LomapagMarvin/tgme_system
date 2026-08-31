<?php
require 'config.php';
require 'includes/auth_check.php';

$settings = $conn->query("SELECT * FROM settings WHERE id=1")->fetch_assoc();

$stmt = $conn->prepare("SELECT username, recovery_pin FROM users WHERE id=?");
$stmt->bind_param('i', $_SESSION['user_id']);
$stmt->execute();
$account = $stmt->get_result()->fetch_assoc();

$msg = $_SESSION['settings_msg'] ?? '';
$msg_type = $_SESSION['settings_msg_type'] ?? 'success';
unset($_SESSION['settings_msg'], $_SESSION['settings_msg_type']);

$page_title = 'System Settings';
$page_subtitle = 'Company information, work schedule, and account security in one place';
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Settings - TGME</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="app">
  <?php $active = 'settings'; include 'includes/sidebar.php'; ?>
  <div class="main">
    <?php include 'includes/topbar.php'; ?>

    <?php if ($msg): ?>
      <div class="card" style="<?= $msg_type === 'error' ? 'background:#ffe1e1;color:#b00020;' : 'background:#e2f6ea;color:#1f8a4c;' ?>">
        <?= htmlspecialchars($msg) ?>
      </div>
    <?php endif; ?>

    <!-- Settings Dashboard: 2x2 grid of cards -->
    <div class="kpis" style="grid-template-columns:repeat(4,1fr); margin-bottom:18px;">
      <div class="kpi"><b>🏢</b><span>Company Info</span></div>
      <div class="kpi green"><b>🕐</b><span>Work Schedule</span></div>
      <div class="kpi orange"><b>👤</b><span>Username</span></div>
      <div class="kpi red"><b>🔒</b><span>Password &amp; Recovery</span></div>
    </div>

    <div class="grid-2">
      <div class="card">
        <h3>🏢 Company Information</h3>
        <form method="post" action="settings_process.php">
          <input type="hidden" name="action" value="company">
          <div class="form-grid" style="grid-template-columns:1fr;">
            <div><label>Company Name</label><input type="text" name="company_name" value="<?= htmlspecialchars($settings['company_name']) ?>"></div>
            <div><label>Branch &amp; Location</label><input type="text" name="branch_location" value="<?= htmlspecialchars($settings['branch_location']) ?>"></div>
          </div>
          <div class="actions"><button class="btn primary" type="submit">Save Company Info</button></div>
        </form>
      </div>

      <div class="card">
        <h3>🕐 Work Schedule</h3>
        <form method="post" action="settings_process.php">
          <input type="hidden" name="action" value="schedule">
          <div class="form-grid" style="grid-template-columns:1fr;">
            <div><label>Work Start Time</label><input type="time" name="work_start_time" value="<?= $settings['work_start_time'] ?>"></div>
            <div><label>Work End Time</label><input type="time" name="work_end_time" value="<?= $settings['work_end_time'] ?>"></div>
            <div><label>Grace Period Before Late (minutes)</label><input type="number" name="grace_minutes" value="<?= $settings['grace_minutes'] ?>"></div>
            <div><label>Break Duration (minutes)</label><input type="number" name="break_minutes" value="<?= $settings['break_minutes'] ?>"></div>
            <div><label>Work Days</label><input type="text" name="work_days" value="<?= htmlspecialchars($settings['work_days']) ?>"></div>
            <div>
              <label>Late Deduction (₱ per minute late)</label>
              <input type="number" step="0.01" name="late_deduction_per_minute" value="<?= $settings['late_deduction_per_minute'] ?? 0 ?>" placeholder="0 = no automatic late deduction">
            </div>
          </div>
          <div class="actions"><button class="btn primary" type="submit">Save Schedule</button></div>
        </form>
      </div>

      <div class="card">
        <h3>👤 Change Username</h3>
        <p style="color:#6b7280;font-size:13px;margin-bottom:12px;">Current username: <b><?= htmlspecialchars($account['username']) ?></b></p>
        <form method="post" action="settings_process.php">
          <input type="hidden" name="action" value="username">
          <div class="form-grid" style="grid-template-columns:1fr;">
            <div><label>New Username</label><input type="text" name="new_username" required></div>
            <div><label>Current Password (to confirm)</label><input type="password" name="current_password" required></div>
          </div>
          <div class="actions"><button class="btn primary" type="submit">Update Username</button></div>
        </form>
      </div>

      <div class="card">
        <h3>🔒 Change Password &amp; Recovery PIN</h3>
        <form method="post" action="settings_process.php">
          <input type="hidden" name="action" value="password">
          <div class="form-grid" style="grid-template-columns:1fr;">
            <div><label>Current Password</label><input type="password" name="current_password" required></div>
            <div><label>New Password (leave blank to keep current)</label><input type="password" name="new_password" minlength="6"></div>
            <div><label>New Recovery PIN (leave blank to keep current)</label><input type="text" name="new_recovery_pin" placeholder="e.g. 1234 digit PIN"></div>
          </div>
          <div class="actions"><button class="btn primary" type="submit">Save Changes</button></div>
        </form>
      </div>
    </div>
  </div>
</div>
</body>
</html>
