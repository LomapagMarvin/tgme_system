<?php //echo password_hash('admin123', PASSWORD_BCRYPT);
require 'config.php';
if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}
$error = $_SESSION['login_error'] ?? '';
unset($_SESSION['login_error']);
$success = $_SESSION['login_success'] ?? '';
unset($_SESSION['login_success']);
$forgot_error = $_SESSION['forgot_error'] ?? '';
unset($_SESSION['forgot_error']);
$open_forgot = isset($_GET['forgot']) || $forgot_error;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>TGME Digital Time Keeping System</title>
<link rel="icon" type="image/x-icon" href="assets/img/logo.png">
<link rel="stylesheet" href="assets/css/style.css">

    <!-- para sa manifest.json -->
    <link rel="manifest" href="manifest.json">
    <link rel="icon" href="assets/img/icon-192.png">
    <meta name="theme-color" content="#007bff">

</head>
<body>
  <div class="login-header">
    <img src="assets/img/logo.png" onerror="this.style.display='none'">
    <h1>DIGITAL TIME KEEPING SYSTEM FOR EMPLOYEES OF TGME CONSTRUCTION AND SUPPLY</h1>
  </div>
  <div class="login-bg">
    <form class="login-box" method="post" action="login_process.php">
      <?php if ($error): ?><div class="login-error"><?= htmlspecialchars($error) ?></div><?php endif; ?>
      <?php if ($success): ?><div class="login-error" style="background:#e2f6ea;color:#1f8a4c;"><?= htmlspecialchars($success) ?></div><?php endif; ?>
      <input type="text" name="username" placeholder="USERNAME" required autofocus>
      <input type="password" name="password" placeholder="PASSWORD" required>
      <button type="submit">LOG IN</button>
      <a href="#" onclick="document.getElementById('forgotModal').style.display='flex'; return false;"
         style="text-align:center;color:#fff;font-size:13px;text-decoration:underline;">Forgot Password?</a>
    </form>
  </div>

  <div class="modal-overlay" id="forgotModal" style="display:<?= $open_forgot ? 'flex' : 'none' ?>;">
    <div class="modal">
      <h3>Reset Password</h3>
      <p style="color:#6b7280;font-size:13px;margin-bottom:14px;">
        Enter your username and Recovery PIN (set in Settings) to create a new password.
      </p>
      <?php if ($forgot_error): ?><div class="login-error" style="color:#b00020;"><?= htmlspecialchars($forgot_error) ?></div><?php endif; ?>
      <form method="post" action="forgot_password.php">
        <div class="form-grid" style="grid-template-columns:1fr;">
          <div><label>Username</label><input type="text" name="username" required></div>
          <div><label>Recovery PIN</label><input type="text" name="recovery_pin" required></div>
          <div><label>New Password</label><input type="password" name="new_password" required minlength="6"></div>
          <div><label>Confirm New Password</label><input type="password" name="confirm_password" required minlength="6"></div>
        </div>
        <div class="actions">
          <button type="button" class="btn" onclick="document.getElementById('forgotModal').style.display='none'">Cancel</button>
          <button type="submit" class="btn primary">Reset Password</button>
        </div>
      </form>
    </div>
  </div>
</body>

<script>
  if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('sw.js')
            .then(reg => console.log('Service Worker registered:', reg.scope))
            .catch(err => console.error('Service Worker registration failed:', err));
    });
}
</script>

</html>
