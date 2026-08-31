<?php
require 'config.php';
require 'includes/auth_check.php';
require 'includes/attendance_logic.php';
$page_title = 'QR Code Scanner';
$page_subtitle = 'Scan employees to record time in and time out';

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];
$is_localhost = in_array(strtolower(explode(':', $host)[0]), ['localhost', '127.0.0.1']);
$base_path = dirname(strtok($_SERVER['REQUEST_URI'], '?'));
$base_path = $base_path === '/' || $base_path === '\\' ? '' : $base_path;
$kiosk_token = get_kiosk_token($conn);
$scanner_url = $scheme . '://' . $host . $base_path . '/kiosk.php?k=' . $kiosk_token;
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>QR Scanner - TGME</title>
<link rel="stylesheet" href="assets/css/style.css">
<link rel="manifest" href="manifest.json">
<link rel="apple-touch-icon" href="assets/img/logo.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="TGME Scanner">
<meta name="theme-color" content="#2e8b57">
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
</head>
<body>
<div class="app">
  <?php $active = 'scanner'; include 'includes/sidebar.php'; ?>
  <div class="main">
    <?php include 'includes/topbar.php'; ?>

    <div class="grid-2">
      <div class="card">
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px;align-items:center;">
          <select id="cameraSelect" style="flex:1;min-width:160px;padding:9px 12px;border:1px solid #d7dae2;border-radius:4px;font-size:13px;">
            <option value="">Loading cameras...</option>
          </select>
          <button class="btn primary" id="startBtn" onclick="startScanning()">▶ Start Camera</button>
          <button class="btn" id="stopBtn" onclick="stopScanning()" style="display:none;">⏸ Stop</button>
          <button class="btn" id="switchBtn" onclick="switchCamera()" style="display:none;">🔄 Switch</button>
        </div>
        <div id="qr-reader"></div>
        <div style="margin-top:14px;display:flex;gap:8px;">
          <input type="text" id="manualToken" placeholder="Or paste / type QR token here" style="flex:1;padding:9px 12px;border:1px solid #d7dae2;border-radius:4px;">
          <button class="btn primary" onclick="submitToken(document.getElementById('manualToken').value)">Submit</button>
        </div>
      </div>
      <div class="card">
        <h3>Last Scan Result</h3>
        <div class="scan-result" id="scanResult">No scans yet.</div>
      </div>
    </div>

    <div class="card">
      <h3>Today's Scan Log</h3>
      <table>
        <thead><tr><th>Employee</th><th>Type</th><th>Time</th></tr></thead>
        <tbody id="scanLogBody">
          <tr><td colspan="3" style="text-align:center;color:#9aa0b0;">Loading...</td></tr>
        </tbody>
      </table>
    </div>

    <div class="card">
      <h3>Phone Scanner Link</h3>
      <div style="display:flex;gap:24px;flex-wrap:wrap;align-items:center;">
        <div id="connectQR"></div>
        <div style="flex:1;min-width:220px;">
          <p style="color:#6b7280;font-size:13px;margin-bottom:8px;">
            Scan or copy this link to open the <b>Phone Camera Scanner<b>
          </p>
          <?php if ($is_localhost): ?>
          
          <?php endif; ?>
          <div style="display:flex;gap:8px;">
            <input type="text" id="connectLink" readonly value="<?= htmlspecialchars($scanner_url) ?>"
                   style="flex:1;padding:9px 12px;border:1px solid #d7dae2;border-radius:4px;font-size:12.5px;">
            <button class="btn primary" onclick="copyConnectLink()">Copy Link</button>
          </div>
          <form method="post" action="kiosk_regenerate.php" style="margin-top:8px;" onsubmit="return confirm('This will invalidate the current kiosk link on every device using it. Continue?');">
            <button type="submit" class="btn" style="font-size:12px;">🔄 Regenerate Link (invalidates old one)</button>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="toast" id="scanToast"></div>

<div class="scan-flash-overlay" id="scanFlash">
  <div class="scan-flash-card">
    <div class="scan-flash-icon" id="scanFlashIcon">✓</div>
    <div class="scan-flash-title" id="scanFlashTitle">Success</div>
    <div class="scan-flash-message" id="scanFlashMessage"></div>
  </div>
</div>

<script>
const scanCooldown = {};      // { token: timestampOfLastScan }
const COOLDOWN_MS = 5000;     // This is the 5-second interval before the same QR can be scanned again

function showToast(message, ok){
  const toast = document.getElementById('scanToast');
  toast.textContent = (ok ? '✓ ' : '✕ ') + message;
  toast.className = 'toast show ' + (ok ? 'toast-success' : 'toast-error');
  clearTimeout(toast._hideTimer);
  toast._hideTimer = setTimeout(() => { toast.className = 'toast'; }, 3500);
}

function playBeep(ok){
  try {
    const ctx = new (window.AudioContext || window.webkitAudioContext)();
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();
    osc.connect(gain); gain.connect(ctx.destination);
    osc.frequency.value = ok ? 880 : 220;
    osc.type = 'sine';
    gain.gain.setValueAtTime(0.15, ctx.currentTime);
    gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.3);
    osc.start();
    osc.stop(ctx.currentTime + 0.3);
  } catch (e) { /* audio not supported — silently skip */ }
}

function flashScan(message, ok){
  const overlay = document.getElementById('scanFlash');
  document.getElementById('scanFlashIcon').textContent = ok ? '✓' : '✕';
  document.getElementById('scanFlashIcon').className = 'scan-flash-icon ' + (ok ? 'success' : 'error');
  document.getElementById('scanFlashTitle').textContent = ok ? 'Scan Successful' : 'Scan Failed';
  document.getElementById('scanFlashTitle').className = 'scan-flash-title ' + (ok ? 'success' : 'error');
  document.getElementById('scanFlashMessage').textContent = message;

   playBeep(ok);
  overlay.classList.add('show');
  clearTimeout(overlay._hideTimer);
  overlay._hideTimer = setTimeout(() => { overlay.classList.remove('show'); }, ok ? 3000 : 4000);
}

function loadScanLog(){
  fetch('todays_scans.php')
    .then(r => {
      if (!r.ok) throw new Error('HTTP ' + r.status);
      return r.json();
    })
    .then(data => {
      const body = document.getElementById('scanLogBody');
      if (!data || !data.ok || !data.events || !data.events.length) {
        body.innerHTML = '<tr><td colspan="3" style="text-align:center;color:#9aa0b0;">No scans recorded yet today.</td></tr>';
        return;
      }
      body.innerHTML = data.events.map(e =>
        `<tr><td>${e.name}</td><td>${e.type}</td><td>${e.time_label}</td></tr>`
      ).join('');
    })
    .catch(err => {
      const body = document.getElementById('scanLogBody');
      body.innerHTML = '<tr><td colspan="3" style="text-align:center;color:#c0293c;">Could not load scan log. Refresh the page.</td></tr>';
      console.error('loadScanLog failed:', err);
    });
}

function submitToken(token){
  token = (token || '').trim();
  if(!token) return;

  const now = Date.now();
  const lastScan = scanCooldown[token] || 0;
  if (now - lastScan < COOLDOWN_MS) {
    const secondsLeft = Math.ceil((COOLDOWN_MS - (now - lastScan)) / 1000);
    showToast(`Please wait ${secondsLeft}s before scanning this QR code again.`, false);
    return;
  }
  scanCooldown[token] = now;

  fetch('attendance_scan.php', {
    method:'POST',
    headers:{'Content-Type':'application/x-www-form-urlencoded'},
    body:'token=' + encodeURIComponent(token)
  }).then(r => r.json()).then(data => {
    const box = document.getElementById('scanResult');
    box.style.color = data.ok ? '#1f8a4c' : '#c0293c';
    box.textContent = data.message;
    document.getElementById('manualToken').value = '';

    showToast(data.ok ? 'QR code scanned successfully — ' + data.message : data.message, data.ok);
    flashScan(data.message, data.ok);

    loadScanLog();
  }).catch(() => {
    document.getElementById('scanResult').textContent = 'Network / server error while recording scan.';
    showToast('Network / server error while recording scan.', false);
  });
}

loadScanLog();
setInterval(loadScanLog, 15000);

new QRCode(document.getElementById('connectQR'), {
  text: <?= json_encode($scanner_url) ?>,
  width: 130, height: 130
});

function copyConnectLink(){
  const input = document.getElementById('connectLink');
  input.select();
  input.setSelectionRange(0, 99999);
  navigator.clipboard.writeText(input.value).then(() => {
    showToast('Link copied to clipboard.', true);
  }).catch(() => {
    document.execCommand('copy');
    showToast('Link copied to clipboard.', true);
  });
}

const html5QrCode = new Html5Qrcode("qr-reader");
let cameras = [];
let currentCameraIndex = 0;
let isScanning = false;
let hasListedCameras = false;

const LAST_CAMERA_KEY = 'tgme_last_camera_id';

function populateCameraSelect(){
  const select = document.getElementById('cameraSelect');
  select.innerHTML = cameras.map((c, i) =>
    `<option value="${i}">${c.label || ('Camera ' + (i + 1))}</option>`
  ).join('');

  const rearIndex = cameras.findIndex(c => /back|rear|environment/i.test(c.label));
  const savedId = localStorage.getItem(LAST_CAMERA_KEY);
  const savedIndex = savedId ? cameras.findIndex(c => c.id === savedId) : -1;
  currentCameraIndex = savedIndex !== -1 ? savedIndex : (rearIndex !== -1 ? rearIndex : 0);
  select.value = currentCameraIndex;

  if (cameras.length > 1) {
    document.getElementById('switchBtn').style.display = '';
  }
}

function startCameraByIndex(index){
  const camera = cameras[index];
  if (!camera) return;

  html5QrCode.start(
    camera.id,
    { fps: 10, qrbox: 250, aspectRatio: 1.0 },
    (decodedText) => submitToken(decodedText),
    () => {}
  ).then(() => {
    isScanning = true;
    currentCameraIndex = index;
    localStorage.setItem(LAST_CAMERA_KEY, camera.id);
    document.getElementById('startBtn').style.display = 'none';
    document.getElementById('stopBtn').style.display = '';
  }).catch(() => {
    showToast('Could not start that camera. Try selecting a different one from the list.', false);
  });
}

// This fuction only runs if you tab the button directly.
function startScanning(){
  if (isScanning) return;
  const select = document.getElementById('cameraSelect');

  if (hasListedCameras) {
    startCameraByIndex(parseInt(select.value, 10) || 0);
    return;
  }

  document.getElementById('startBtn').textContent = '⏳ Connecting...';
  document.getElementById('startBtn').disabled = true;

  Html5Qrcode.getCameras().then(list => {
    cameras = list || [];
    document.getElementById('startBtn').textContent = '▶ Start Camera';
    document.getElementById('startBtn').disabled = false;

    if (!cameras.length) {
      document.getElementById('qr-reader').innerHTML = '<p style="padding:20px;color:#6b7280;">No camera found. Use the text box below to type/paste the QR token instead.</p>';
      return;
    }

    hasListedCameras = true;
    populateCameraSelect();
    startCameraByIndex(currentCameraIndex);
  }).catch(() => {
    document.getElementById('startBtn').textContent = '▶ Start Camera';
    document.getElementById('startBtn').disabled = false;
    showToast('Camera access was blocked or unavailable. You can still type/paste the QR token below.', false);
  });
}

function stopScanning(){
  if (!isScanning) return;
  html5QrCode.stop().then(() => {
    isScanning = false;
    document.getElementById('startBtn').style.display = '';
    document.getElementById('stopBtn').style.display = 'none';
  }).catch(() => {});
}

function switchCamera(){
  if (cameras.length < 2) return;
  const nextIndex = (currentCameraIndex + 1) % cameras.length;
  document.getElementById('cameraSelect').value = nextIndex;

  if (isScanning) {
    html5QrCode.stop().then(() => { isScanning = false; startCameraByIndex(nextIndex); }).catch(() => { startCameraByIndex(nextIndex); });
  } else {
    currentCameraIndex = nextIndex;
  }
}

document.getElementById('cameraSelect').innerHTML = '<option value="">Tap "Start Camera" to load available cameras</option>';

if (navigator.permissions && navigator.permissions.query) {
  navigator.permissions.query({ name: 'camera' }).then(status => {
    if (status.state === 'granted') {
      startScanning();
    }
  }).catch(() => {  });
}
</script>
</body>
</html>