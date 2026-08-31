<?php
require 'config.php';
require 'includes/auth_check.php';
$employees = $conn->query("SELECT * FROM employees WHERE status='Active' ORDER BY last_name")->fetch_all(MYSQLI_ASSOC);
$page_title = 'Employee QR Codes';
$page_subtitle = "View each employee's personal QR code";
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>QR Codes - TGME</title>
<link rel="stylesheet" href="assets/css/style.css">
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
</head>
<body>
<div class="app">
  <?php $active = 'qrcodes'; include 'includes/sidebar.php'; ?>
  <div class="main">
    <?php include 'includes/topbar.php'; ?>
    <div class="grid-2" style="grid-template-columns:280px 1fr;">
      <div class="card" style="padding:0;">
        <input type="text" placeholder="Search employee" style="width:100%;padding:12px 14px;border:none;border-bottom:1px solid #eceef3;outline:none;" onkeyup="filterList(this.value)">
        <div id="empList">
          <?php foreach ($employees as $i => $e): ?>
            <div class="emp-item" data-name="<?= strtolower($e['last_name'].' '.$e['first_name']) ?>"
                 style="padding:11px 16px;cursor:pointer;font-size:13.5px;<?= $i===0 ? 'background:#3b5bfd;color:#fff;' : '' ?>"
                 onclick="selectEmp(this, '<?= $e['qr_token'] ?>', '<?= htmlspecialchars($e['last_name'].', '.$e['first_name'], ENT_QUOTES) ?>', '<?= $e['emp_no'] ?>')">
              <?= htmlspecialchars($e['last_name'].', '.$e['first_name']) ?>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="card" style="text-align:center;">
        <div id="qrcode" style="display:inline-block;margin-bottom:14px;"></div>
        <div style="font-weight:700;" id="qrName"><?= $employees ? htmlspecialchars($employees[0]['last_name'].', '.$employees[0]['first_name']) : '' ?></div>
        <div style="color:#6b7280;font-size:13px;margin-bottom:14px;" id="qrEmpNo"><?= $employees ? 'Employee No. '.htmlspecialchars($employees[0]['emp_no']) : '' ?></div>
        <button class="btn primary" onclick="downloadQR()">Download QR Code</button>
      </div>
    </div>
  </div>
</div>
<script>
let qrInstance = null;
function renderQR(token){
  document.getElementById('qrcode').innerHTML = '';
  qrInstance = new QRCode(document.getElementById('qrcode'), { text: token, width: 220, height: 220 });
}
function selectEmp(el, token, name, empNo){
  document.querySelectorAll('.emp-item').forEach(x => { x.style.background=''; x.style.color=''; });
  el.style.background = '#3b5bfd'; el.style.color = '#fff';
  document.getElementById('qrName').textContent = name;
  document.getElementById('qrEmpNo').textContent = 'Employee No. ' + empNo;
  renderQR(token);
}
function filterList(v){
  v = v.toLowerCase();
  document.querySelectorAll('.emp-item').forEach(x => {
    x.style.display = x.dataset.name.includes(v) ? '' : 'none';
  });
}
function downloadQR(){
  const canvas = document.querySelector('#qrcode canvas');
  if (!canvas) return;
  const link = document.createElement('a');
  link.download = (document.getElementById('qrName').textContent || 'qr') + '.png';
  link.href = canvas.toDataURL('image/png');
  link.click();
}
<?php if ($employees): ?>
renderQR('<?= $employees[0]['qr_token'] ?>');
<?php endif; ?>
</script>
</body>
</html>
