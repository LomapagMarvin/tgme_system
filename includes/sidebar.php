<?php
$nav = [
    'dashboard'   => ['dashboard.php', '📊 Dashboard'],
    'scanner'     => ['qr_scanner.php', '📷 QR Scanner'],
    'attendance'  => ['attendance_log.php', '📋 Attendance Log'],
    'employee'    => ['employee.php', '👷 Employee'],
    'qrcodes'     => ['qr_codes.php', '🔲 QR Codes'],
    'dtr'         => ['dtr.php', '🗓️ Daily Time Record'],
    'payroll'     => ['payroll.php', '💵 Payroll'],
    'settings'    => ['settings.php', '⚙️ Settings'],
];
?>
<div class="sidebar">
  <div class="brand">
    <img src="assets/img/logo.png" onerror="this.style.display='none'">
    <div><b>TGME</b><span>Digital Time-Keeping</span></div>
  </div>
  <nav>
    <?php foreach ($nav as $key => $item): ?>
      <a href="<?= $item[0] ?>" class="<?= ($active ?? '') === $key ? 'active' : '' ?>"><?= $item[1] ?></a>
    <?php endforeach; ?>
  </nav>
  <form method="post" action="logout.php" id="logoutForm" onsubmit="return false;">
    <button type="button" class="logout" onclick="document.getElementById('logoutModal').style.display='flex';">&#9211; Log-out</button>
  </form>
</div>

<div class="modal-overlay" id="logoutModal" style="display:none;">
  <div class="modal" style="width:340px;text-align:center;">
    <h3>Log-out?</h3>
    <div class="actions" style="justify-content:center;">
      <button type="button" class="btn" onclick="document.getElementById('logoutModal').style.display='none'">Cancel</button>
      <button type="button" class="btn primary" onclick="document.getElementById('logoutForm').submit();">OK</button>
    </div>
  </div>
</div>
