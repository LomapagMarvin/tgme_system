<?php
$initials = strtoupper(substr($_SESSION['full_name'] ?? 'A', 0, 1) . 'D');
?>
<div class="topbar">
  <h2><?= htmlspecialchars($page_title ?? '') ?></h2>
  <div class="who">
    <div class="avatar"><?= $initials ?></div>
    <div>
      <b><?= htmlspecialchars($_SESSION['full_name'] ?? 'Administrator') ?></b>
      <small><?= htmlspecialchars($_SESSION['role'] ?? 'TGME Adminn') ?></small>
    </div>
  </div>
</div>
<?php if (!empty($page_subtitle)): ?>
  <p class="subtitle"><?= htmlspecialchars($page_subtitle) ?></p>
<?php endif; ?>
