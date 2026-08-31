<?php
error_reporting(E_ALL & ~E_DEPRECATED);
$step = 'form';
$error = '';
$success_info = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db_host   = trim($_POST['db_host'] ?? 'localhost');
    $db_user   = trim($_POST['db_user'] ?? 'root');
    $db_pass   = $_POST['db_pass'] ?? '';
    $db_name   = trim($_POST['db_name'] ?? 'tgme_timekeeping');
    $company_name     = trim($_POST['company_name'] ?? 'TGME Construction and Supply');
    $branch_location  = trim($_POST['branch_location'] ?? '');
    $admin_username   = trim($_POST['admin_username'] ?? 'admin');
    $admin_password   = $_POST['admin_password'] ?? '';
    $admin_full_name  = trim($_POST['admin_full_name'] ?? 'Administrator');

    if ($db_name === '' || $admin_username === '' || $admin_password === '') {
        $error = 'Please fill in the database name, admin username, and admin password.';
    } elseif (strlen($admin_password) < 6) {
        $error = 'Admin password must be at least 6 characters.';
    } else {
        // To connect to the MySQL server it no specific Databsase yet //
        $mysqli = @new mysqli($db_host, $db_user, $db_pass);

        if ($mysqli->connect_error) {
            $error = 'Could not connect to MySQL: ' . $mysqli->connect_error .
                      '. Make sure MySQL is running in Laragon/XAMPP and the host/username/password above are correct.';
        } else {
            // It load database.sql and adjust the database name if the user/admin change it //
            $sqlPath = __DIR__ . '/database.sql';
            if (!file_exists($sqlPath)) {
                $error = 'database.sql was not found in this folder. Make sure it sits next to install.php.';
            } else {
                $sql = file_get_contents($sqlPath);
                // It Swap the default database name for whatever the user entered, if different //
                $sql = preg_replace('/tgme_timekeeping/', $db_name, $sql);

                // It run the whole schema //
                if ($mysqli->multi_query($sql)) {
                    do {
                        if ($result = $mysqli->store_result()) {
                            $result->free();
                        }
                    } while ($mysqli->more_results() && $mysqli->next_result());
                }

                if ($mysqli->error) {
                    $error = 'Error while creating tables: ' . $mysqli->error;
                } else {
                    // select the new database and create/update the admin account //
                    $mysqli->select_db($db_name);

                    $check = $mysqli->query("SELECT id FROM users WHERE username='" . $mysqli->real_escape_string($admin_username) . "'");
                    if ($check && $check->num_rows > 0) {
                        $error = "An account with username \"$admin_username\" already exists. Choose a different username, or this system may already be installed.";
                    } else {
                        $hash = password_hash($admin_password, PASSWORD_DEFAULT);
                        $stmt = $mysqli->prepare("INSERT INTO users (username, password, full_name, role) VALUES (?, ?, ?, 'TGME Admin - Full Access')");
                        $stmt->bind_param('sss', $admin_username, $hash, $admin_full_name);
                        $stmt->execute();

                        // Step 5: save company info into settings //
                        $stmt2 = $mysqli->prepare("UPDATE settings SET company_name = ?, branch_location = ? WHERE id = 1");
                        $stmt2->bind_param('ss', $company_name, $branch_location);
                        $stmt2->execute();

                        // write config.php automatically //
                        $configContent = "<?php\n"
                            . "// =========================================================\n"
                            . "// DATABASE CONFIGURATION\n"
                            . "// Generated automatically by install.php\n"
                            . "// =========================================================\n"
                            . '$DB_HOST = ' . var_export($db_host, true) . ";\n"
                            . '$DB_USER = ' . var_export($db_user, true) . ";\n"
                            . '$DB_PASS = ' . var_export($db_pass, true) . ";\n"
                            . '$DB_NAME = ' . var_export($db_name, true) . ";\n\n"
                            . "\$conn = new mysqli(\$DB_HOST, \$DB_USER, \$DB_PASS, \$DB_NAME);\n"
                            . "if (\$conn->connect_error) {\n"
                            . "    die('Database connection failed: ' . \$conn->connect_error .\n"
                            . "        '<br>Make sure MySQL is running in XAMPP/Laragon and that install.php has been run.');\n"
                            . "}\n"
                            . "\$conn->set_charset('utf8mb4');\n\n"
                            . "date_default_timezone_set('Asia/Manila');\n\n"
                            . "if (session_status() === PHP_SESSION_NONE) {\n"
                            . "    session_start();\n"
                            . "}\n";

                        if (@file_put_contents(__DIR__ . '/config.php', $configContent) === false) {
                            $error = 'Tables and admin account were created successfully, but I could not write config.php automatically '
                                   . '(check folder write permissions). Please create config.php manually using the values you entered above.';
                        } else {
                            $step = 'done';
                            $success_info = [
                                'admin_username' => $admin_username,
                                'db_name' => $db_name,
                            ];
                        }
                    }
                }
            }
            $mysqli->close();
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>TGME System - Installer</title>
<style>
  * { box-sizing:border-box; font-family: 'Segoe UI', Arial, sans-serif; }
  body{ background:#1a1f3a; margin:0; min-height:100vh; display:flex; align-items:center; justify-content:center; padding:30px 15px; }
  .box{ background:#fff; border-radius:10px; padding:36px 40px; max-width:520px; width:100%; box-shadow:0 10px 40px rgba(0,0,0,.3); }
  h1{ font-size:20px; margin-bottom:6px; color:#1a1f3a; }
  p.sub{ color:#6b7280; font-size:13.5px; margin-bottom:22px; }
  fieldset{ border:1px solid #e5e7eb; border-radius:8px; padding:14px 16px 6px; margin-bottom:16px; }
  legend{ font-weight:600; font-size:13px; color:#3b5bfd; padding:0 6px; }
  label{ display:block; font-size:12.5px; color:#374151; margin-bottom:4px; margin-top:10px; }
  input{ width:100%; padding:9px 12px; border:1px solid #d7dae2; border-radius:5px; font-size:13.5px; }
  button{ width:100%; margin-top:22px; padding:12px; border:none; border-radius:6px; background:#3b5bfd; color:#fff; font-weight:600; font-size:14px; cursor:pointer; }
  button:hover{ background:#2c47d6; }
  .error{ background:#ffe1e1; color:#b00020; padding:10px 14px; border-radius:6px; font-size:13px; margin-bottom:16px; }
  .success{ text-align:center; }
  .success .check{ font-size:44px; color:#1f8a4c; margin-bottom:10px; }
  .success h2{ color:#1f8a4c; margin-bottom:10px; }
  .warn{ background:#fff3d9; color:#8a5a00; padding:10px 14px; border-radius:6px; font-size:13px; margin-top:16px; text-align:left; }
  a.btn-link{ display:inline-block; margin-top:18px; padding:11px 22px; background:#3b5bfd; color:#fff; border-radius:6px; text-decoration:none; font-weight:600; }
</style>
</head>
<body>
<div class="box">

<?php if ($step === 'done'): ?>
  <div class="success">
    <div class="check">&#10003;</div>
    <h2>Installation Complete!</h2>
    <p style="color:#374151;">
      Database <b><?= htmlspecialchars($success_info['db_name']) ?></b> and all tables were created,
      and <code>config.php</code> was written automatically.
    </p>
    <p style="color:#374151;margin-top:10px;">
      <b>Username:</b> <?= htmlspecialchars($success_info['admin_username']) ?><br>
      <b>Password:</b> the one you just entered
    </p>
    <div class="warn">
      <b>Important:</b> delete or rename <code>install.php</code> now, for security, then log in below.
    </div>
    <a class="btn-link" href="index.php">Go to Login &rarr;</a>
  </div>
<?php else: ?>

  <h1>TGME Digital Time Keeping - Installer</h1>
  <p class="sub">Fill this in once to set up the database and admin account automatically. No phpMyAdmin or manual SQL required.</p>

  <?php if ($error): ?><div class="error"><?= htmlspecialchars($error) ?></div><?php endif; ?>

  <form method="post">
    <fieldset>
      <legend>Database Connection</legend>
      <label>Database Host</label>
      <input type="text" name="db_host" value="<?= htmlspecialchars($_POST['db_host'] ?? 'localhost') ?>">
      <label>MySQL Username</label>
      <input type="text" name="db_user" value="<?= htmlspecialchars($_POST['db_user'] ?? 'root') ?>">
      <label>MySQL Password (leave blank if none)</label>
      <input type="password" name="db_pass" value="">
      <label>Database Name (will be created if it doesn't exist)</label>
      <input type="text" name="db_name" value="<?= htmlspecialchars($_POST['db_name'] ?? 'tgme_timekeeping') ?>">
    </fieldset>

    <fieldset>
      <legend>Company Information</legend>
      <label>Company Name</label>
      <input type="text" name="company_name" value="<?= htmlspecialchars($_POST['company_name'] ?? 'TGME Construction and Supply') ?>">
      <label>Branch & Location</label>
      <input type="text" name="branch_location" value="<?= htmlspecialchars($_POST['branch_location'] ?? '') ?>">
    </fieldset>

    <fieldset>
      <legend>Admin Account</legend>
      <label>Admin Full Name</label>
      <input type="text" name="admin_full_name" value="<?= htmlspecialchars($_POST['admin_full_name'] ?? 'Administrator') ?>">
      <label>Admin Username</label>
      <input type="text" name="admin_username" value="<?= htmlspecialchars($_POST['admin_username'] ?? 'admin') ?>">
      <label>Admin Password (min. 6 characters)</label>
      <input type="password" name="admin_password" required minlength="6">
    </fieldset>

    <button type="submit">Install Now</button>
  </form>

<?php endif; ?>

</div>
</body>
</html>
