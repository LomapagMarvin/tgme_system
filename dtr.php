<?php
require 'config.php';
require 'includes/auth_check.php';

$employees = $conn->query("SELECT * FROM employees WHERE status='Active' ORDER BY last_name")->fetch_all(MYSQLI_ASSOC);
$emp_id = $_GET['emp_id'] ?? ($employees[0]['id'] ?? 0);
$month = $_GET['month'] ?? date('Y-m');

$emp = null;
foreach ($employees as $e) if ($e['id'] == $emp_id) $emp = $e;

$rows = [];
$total_hours = 0; $present=0; $late=0; $absent=0; $onleave=0;
if ($emp) {
    $stmt = $conn->prepare("SELECT * FROM attendance WHERE emp_id=? AND DATE_FORMAT(att_date,'%Y-%m')=? ORDER BY att_date");
    $stmt->bind_param('is', $emp_id, $month);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $byDate = [];
    foreach ($data as $d) $byDate[$d['att_date']] = $d;

    $days_in_month = date('t', strtotime($month.'-01'));
    for ($d = 1; $d <= $days_in_month; $d++) {
        $date = $month . '-' . str_pad($d, 2, '0', STR_PAD_LEFT);
        $rec = $byDate[$date] ?? null;
        $rows[] = [
            'date' => $date,
            'time_in' => $rec['time_in'] ?? null,
            'time_out' => $rec['time_out'] ?? null,
            'hours' => $rec['hours_worked'] ?? 0,
            'status' => $rec['status'] ?? null,
        ];
        if ($rec) {
            $total_hours += $rec['hours_worked'];
            if ($rec['status']==='Present') $present++;
            if ($rec['status']==='Late') { $present++; $late++; }
            if ($rec['status']==='Absent') $absent++;
            if ($rec['status']==='On Leave') $onleave++;
        }
    }
}

$page_title = 'Daily Time Record';
$page_subtitle = "View an employee's full monthly time record";
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Daily Time Record - TGME</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="app">
  <?php $active = 'dtr'; include 'includes/sidebar.php'; ?>
  <div class="main">
    <?php include 'includes/topbar.php'; ?>

    <form class="filters no-print" method="get">
      <select name="emp_id" onchange="this.form.submit()">
        <?php foreach ($employees as $e): ?>
          <option value="<?= $e['id'] ?>" <?= $emp_id==$e['id']?'selected':'' ?>><?= htmlspecialchars($e['last_name'].', '.$e['first_name']) ?></option>
        <?php endforeach; ?>
      </select>
      <input type="month" name="month" value="<?= htmlspecialchars($month) ?>" onchange="this.form.submit()">
      <a class="btn primary" target="_blank" href="dtr_view.php?emp_id=<?= (int)$emp_id ?>&month=<?= urlencode($month) ?>">&#128065; View / Download</a>
      <button class="btn" type="button" onclick="window.print()">&#128438; Print</button>
    </form>

    <?php if ($emp): ?>
    <div class="card">
      <h3 style="margin-bottom:2px;">DAILY TIME RECORD</h3>
      <p style="color:#6b7280;font-size:13px;margin-bottom:14px;">
        <?= htmlspecialchars($emp['last_name'].', '.$emp['first_name']) ?> &nbsp;|&nbsp;
        Employee No. <?= htmlspecialchars($emp['emp_no']) ?> &nbsp;|&nbsp;
        <?= htmlspecialchars($emp['department']) ?> - <?= htmlspecialchars($emp['position']) ?> &nbsp;|&nbsp;
        Period: <?= date('F Y', strtotime($month.'-01')) ?>
      </p>

      <div class="kpis" style="margin-bottom:16px;">
        <div class="kpi"><b><?= $present ?></b><span>Days Present</span></div>
        <div class="kpi red"><b><?= $late ?></b><span>Days Late</span></div>
        <div class="kpi"><b><?= $absent ?></b><span>Days Absent</span></div>
        <div class="kpi green"><b><?= number_format($total_hours,2) ?></b><span>Total Hours</span></div>
      </div>

      <button class="btn no-print" type="button" onclick="toggleDailyDetails()" id="toggleDetailsBtn" style="margin-bottom:12px;">📋 Show Day-by-Day Details</button>

      <div id="dailyDetailsWrap" style="display:none;">
        <table class="dtr-table">
          <thead><tr><th>Day</th><th>Time In</th><th>Time Out</th><th>Hours</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><?= date('M d (D)', strtotime($r['date'])) ?></td>
              <td><?= $r['time_in'] ? date('h:i A', strtotime($r['time_in'])) : '—' ?></td>
              <td><?= $r['time_out'] ? date('h:i A', strtotime($r['time_out'])) : '—' ?></td>
              <td><?= $r['hours'] ? number_format($r['hours'],2) : '0.00' ?></td>
              <td><?= $r['status'] ? '<span class="badge '.strtolower(str_replace(' ','',$r['status'])).'">'.$r['status'].'</span>' : '—' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php else: ?>
      <p style="color:#9aa0b0;">No employees yet. Add one in Employee Management first.</p>
    <?php endif; ?>
  </div>
</div>
<script>
function toggleDailyDetails(){
  const wrap = document.getElementById('dailyDetailsWrap');
  const btn = document.getElementById('toggleDetailsBtn');
  const isHidden = wrap.style.display === 'none';
  wrap.style.display = isHidden ? 'block' : 'none';
  btn.textContent = isHidden ? '📋 Hide Day-by-Day Details' : '📋 Show Day-by-Day Details';
}
</script>
</body>
</html>