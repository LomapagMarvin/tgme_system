<?php
require 'config.php';
session_unset();
session_destroy();
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<meta http-equiv="refresh" content="1.2;url=index.php">
<title>Logged out - TGME</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body style="display:flex;align-items:center;justify-content:center;min-height:100vh;background:#1a1f3a;">
  <div style="background:#fff;border-radius:8px;padding:40px 50px;text-align:center;">
    <div style="font-size:40px;color:#1f8a4c;margin-bottom:10px;">&#10003;</div>
    <h2>Successfully Log-out</h2>
    <p style="color:#6b7280;margin-top:8px;">Redirecting to login...</p>
  </div>
</body>
</html>
