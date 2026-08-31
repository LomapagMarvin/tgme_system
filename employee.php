<?php
require 'config.php';
require 'includes/auth_check.php';
require 'includes/icons.php';

$q = trim($_GET['q'] ?? '');
$sql = "SELECT * FROM employees WHERE 1=1";
$params = []; $types = '';
if ($q !== '') {
    $sql .= " AND (last_name LIKE ? OR first_name LIKE ? OR emp_no LIKE ? OR department LIKE ?)";
    $like = "%$q%"; $params = [$like,$like,$like,$like]; $types = 'ssss';
}
$sql .= " ORDER BY last_name";
$stmt = $conn->prepare($sql);
if ($types) $stmt->bind_param($types, ...$params);
$stmt->execute();
$employees = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$departments = $conn->query("SELECT DISTINCT department FROM employees WHERE department IS NOT NULL AND department != '' ORDER BY department")->fetch_all(MYSQLI_ASSOC);

$page_title = 'Employee Management';
$page_subtitle = 'Register, manage and organize all employee records';
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Employee Management - TGME</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="app">
  <?php $active = 'employee'; include 'includes/sidebar.php'; ?>
  <div class="main">
    <?php include 'includes/topbar.php'; ?>

    <div class="filters">
      <form method="get" style="display:flex;gap:10px;">
        <input type="text" name="q" placeholder="Search Employees" value="<?= htmlspecialchars($q) ?>">
        <button class="btn primary" type="submit">Search</button>
      </form>
      <button class="btn primary" onclick="openAdd()">+ Add Employee</button>
    </div>

    <table>
      <thead><tr><th>ID</th><th>Employee</th><th>Department</th><th>Position</th><th>Contact</th><th>Daily Rate</th><th>Status</th><th>Action</th></tr></thead>
      <tbody>
      <?php foreach ($employees as $e): ?>
        <tr>
          <td><?= htmlspecialchars($e['emp_no']) ?></td>
          <td>
            <a href="employee_view.php?id=<?= $e['id'] ?>" style="color:#3b5bfd;font-weight:500;" title="View employee details">
              <?= htmlspecialchars($e['last_name'].', '.$e['first_name']) ?>
            </a>
          </td>
          <td><?= htmlspecialchars($e['department']) ?></td>
          <td><?= htmlspecialchars($e['position']) ?></td>
          <td><?= htmlspecialchars($e['contact'] ?: '—') ?></td>
          <td>
            <span id="rateLabel-<?= $e['id'] ?>">&#8369;<?= number_format($e['daily_rate'],2) ?></span>
            <a href="#" title="Quick-edit rate" onclick='openRate(<?= $e['id'] ?>, <?= json_encode($e['last_name'].', '.$e['first_name']) ?>, <?= $e['daily_rate'] ?>); return false;'>&#9998;</a>
          </td>
          <td><span class="badge <?= strtolower($e['status']) ?>"><?= $e['status'] ?></span></td>
          <td>
            <span class="icon-actions">
              <?= icon_btn('view', 'employee_view.php?id=' . $e['id'], ['title' => 'View']) ?>
              <?= icon_btn('edit', '#', ['title' => 'Edit', 'onclick' => "openEdit(" . htmlspecialchars(json_encode($e), ENT_QUOTES) . "); return false;"]) ?>
              <?= icon_btn('delete', 'employee_process.php?action=delete&id=' . $e['id'], ['title' => 'Delete', 'onclick' => "return confirm('Delete this employee? This also removes their attendance history.');"]) ?>
            </span>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$employees): ?>
        <tr><td colspan="8" style="text-align:center;color:#9aa0b0;">No employees found.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal-overlay" id="empModal" style="display:none;">
  <div class="modal">
    <h3 id="modalTitle">Add Employee</h3>
    <form method="post" action="employee_process.php" id="empForm">
      <input type="hidden" name="action" id="formAction" value="add">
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
        <div><label>Daily Rate (&#8369;)</label><input type="number" step="0.01" name="daily_rate" id="daily_rate" value="610.00" required></div>
      </div>
      <div class="actions">
        <button type="button" class="btn" onclick="document.getElementById('empModal').style.display='none'">Cancel</button>
        <button type="submit" class="btn primary">Save</button>
      </div>
    </form>
  </div>
</div>

<div class="modal-overlay" id="rateModal" style="display:none;">
  <div class="modal" style="width:340px;">
    <h3>Update Daily Rate</h3>
    <p style="color:#6b7280;font-size:13px;margin-bottom:14px;" id="rateEmpName"></p>
    <div class="form-grid" style="grid-template-columns:1fr;">
      <div>
        <label>New Daily Rate (&#8369;)</label>
        <input type="number" step="0.01" id="rateInput" autofocus>
      </div>
    </div>
    <div id="rateMsg" style="font-size:13px;margin-top:8px;"></div>
    <div class="actions">
      <button type="button" class="btn" onclick="document.getElementById('rateModal').style.display='none'">Cancel</button>
      <button type="button" class="btn primary" onclick="saveRate()">Save</button>
    </div>
  </div>
</div>

<div class="modal-overlay" id="registeredModal" style="display:none;">
  <div class="modal" style="text-align:center;width:300px;">
    <h3 style="color:#1f8a4c;">Registered</h3>
    <p style="color:#6b7280;font-size:13.5px;margin-bottom:16px;">The employee has been added successfully.</p>
    <button class="btn primary" onclick="document.getElementById('registeredModal').style.display='none'">OK</button>
  </div>
</div>

<script>
function openAdd(){
  document.getElementById('modalTitle').textContent = 'Add Employee';
  document.getElementById('formAction').value = 'add';
  document.getElementById('empForm').reset();
  document.getElementById('empId').value = '';
  document.getElementById('empModal').style.display = 'flex';
}
function openEdit(e){
  document.getElementById('modalTitle').textContent = 'Edit Employee';
  document.getElementById('formAction').value = 'edit';
  document.getElementById('empId').value = e.id;
  document.getElementById('emp_no').value = e.emp_no;
  document.getElementById('last_name').value = e.last_name;
  document.getElementById('first_name').value = e.first_name;
  document.getElementById('department').value = e.department;
  document.getElementById('position').value = e.position;
  document.getElementById('contact').value = e.contact;
  document.getElementById('daily_rate').value = e.daily_rate;
  document.getElementById('status').value = e.status;
  document.getElementById('empModal').style.display = 'flex';
}
let currentRateEmpId = null;

function openRate(id, name, currentRate){
  currentRateEmpId = id;
  document.getElementById('rateEmpName').textContent = name;
  document.getElementById('rateInput').value = currentRate;
  document.getElementById('rateMsg').textContent = '';
  document.getElementById('rateModal').style.display = 'flex';
  setTimeout(() => document.getElementById('rateInput').focus(), 50);
}

function saveRate(){
  const newRate = document.getElementById('rateInput').value;
  const msg = document.getElementById('rateMsg');
  if (newRate === '' || isNaN(newRate) || Number(newRate) < 0) {
    msg.style.color = '#c0293c';
    msg.textContent = 'Enter a valid rate.';
    return;
  }
  fetch('employee_process.php', {
    method: 'POST',
    headers: {'Content-Type':'application/x-www-form-urlencoded'},
    body: 'action=update_rate&id=' + encodeURIComponent(currentRateEmpId) + '&daily_rate=' + encodeURIComponent(newRate)
  }).then(r => r.json()).then(data => {
    if (data.ok) {
      document.getElementById('rateLabel-' + currentRateEmpId).textContent = '₱' + Number(newRate).toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2});
      document.getElementById('rateModal').style.display = 'none';
    } else {
      msg.style.color = '#c0293c';
      msg.textContent = data.message || 'Could not update rate.';
    }
  }).catch(() => {
    msg.style.color = '#c0293c';
    msg.textContent = 'Network error while saving.';
  });
}

<?php if (isset($_GET['registered'])): ?>
document.getElementById('registeredModal').style.display = 'flex';
<?php endif; ?>
</script>
</body>
</html>
