<?php
require 'config.php';
require 'includes/auth_check.php';

$employees = $conn->query("SELECT * FROM employees WHERE status='Active' ORDER BY last_name")->fetch_all(MYSQLI_ASSOC);
$emp_id = $_GET['emp_id'] ?? ($employees[0]['id'] ?? 0);
$month = $_GET['month'] ?? date('Y-m');

$emp = null;
foreach ($employees as $e) if ($e['id'] == $emp_id) $emp = $e;

if (!$emp) {
    die('Employee not found.');
}

$stmt = $conn->prepare("SELECT * FROM attendance WHERE emp_id=? AND DATE_FORMAT(att_date,'%Y-%m')=? ORDER BY att_date");
$stmt->bind_param('is', $emp_id, $month);
$stmt->execute();
$data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$byDate = [];
foreach ($data as $d) $byDate[$d['att_date']] = $d;

$rows = [];
$total_hours = 0; $present = 0; $late = 0; $absent = 0;
$days_in_month = date('t', strtotime($month . '-01'));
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
        if ($rec['status'] === 'Present') $present++;
        if ($rec['status'] === 'Late') { $present++; $late++; }
        if ($rec['status'] === 'Absent') $absent++;
    }
}

$emp_full_name = $emp['last_name'] . ', ' . $emp['first_name'];
$period_label = date('F Y', strtotime($month . '-01'));
$pdf_filename = 'DTR_' . preg_replace('/[^A-Za-z0-9]+/', '_', $emp_full_name) . '_' . $month;
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>DTR - <?= htmlspecialchars($emp_full_name) ?> - <?= htmlspecialchars($period_label) ?></title>
<link rel="stylesheet" href="assets/css/style.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<style>
  body{ background:#e9ebf1; }
  .toolbar{ max-width:800px; margin:20px auto 10px; display:flex; justify-content:flex-end; gap:10px; }
  .sheet{ max-width:800px; margin:0 auto 40px; background:#fff; padding:36px; border-radius:6px; box-shadow:0 1px 4px rgba(0,0,0,.08); }
  @media print{
    body{ background:#fff; }
    .toolbar{ display:none; }
    .sheet{ box-shadow:none; margin:0; max-width:100%; }
  }
</style>
</head>
<body>

  <div class="toolbar no-print">
    <button class="btn" onclick="window.location.href='dtr.php?emp_id=<?= (int)$emp_id ?>&month=<?= urlencode($month) ?>'">&larr; Back</button>
    <a class="btn" href="dtr_csv.php?emp_id=<?= (int)$emp_id ?>&month=<?= urlencode($month) ?>">&#8681; Download CSV</a>
    <button class="btn" onclick="window.print()">&#128438; Print</button>
    <button class="btn primary" onclick="downloadPdf()">&#8681; Download PDF</button>
  </div>

  <div class="sheet" id="dtrSheet">
    <div style="text-align:center;margin-bottom:18px;">
      <h2 style="margin-bottom:4px;">DAILY TIME RECORD</h2>
      <div style="color:#6b7280;font-size:13px;">TGME Construction and Supply</div>
    </div>

    <table style="width:100%;margin-bottom:16px;">
      <tbody>
        <tr>
          <td style="padding:4px 0;color:#6b7280;width:140px;">Employee Name</td>
          <td style="padding:4px 0;font-weight:600;"><?= htmlspecialchars($emp_full_name) ?></td>
          <td style="padding:4px 0;color:#6b7280;width:120px;">Employee No.</td>
          <td style="padding:4px 0;font-weight:600;"><?= htmlspecialchars($emp['emp_no']) ?></td>
        </tr>
        <tr>
          <td style="padding:4px 0;color:#6b7280;">Department</td>
          <td style="padding:4px 0;font-weight:600;"><?= htmlspecialchars($emp['department']) ?></td>
          <td style="padding:4px 0;color:#6b7280;">Position</td>
          <td style="padding:4px 0;font-weight:600;"><?= htmlspecialchars($emp['position']) ?></td>
        </tr>
        <tr>
          <td style="padding:4px 0;color:#6b7280;">Period Covered</td>
          <td style="padding:4px 0;font-weight:600;" colspan="3"><?= htmlspecialchars($period_label) ?></td>
        </tr>
      </tbody>
    </table>

    <table class="dtr-table">
      <thead><tr><th>Day</th><th>Time In</th><th>Time Out</th><th>Hours</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= date('M d (D)', strtotime($r['date'])) ?></td>
          <td><?= $r['time_in'] ? date('h:i A', strtotime($r['time_in'])) : '—' ?></td>
          <td><?= $r['time_out'] ? date('h:i A', strtotime($r['time_out'])) : '—' ?></td>
          <td><?= $r['hours'] ? number_format($r['hours'], 2) : '0.00' ?></td>
          <td><?= $r['status'] ? htmlspecialchars($r['status']) : '—' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>

    <table style="width:100%;margin-top:20px;">
      <tbody>
        <tr>
          <td style="padding:6px 0;">Days Present: <b><?= $present ?></b></td>
          <td style="padding:6px 0;">Days Late: <b><?= $late ?></b></td>
          <td style="padding:6px 0;">Days Absent: <b><?= $absent ?></b></td>
          <td style="padding:6px 0;">Total Hours: <b><?= number_format($total_hours, 2) ?></b></td>
        </tr>
      </tbody>
    </table>

    <div style="display:flex;justify-content:space-between;margin-top:60px;">
      <div style="text-align:center;width:220px;">
        <div style="border-top:1px solid #333;padding-top:6px;">Employee Signature</div>
      </div>
      <div style="text-align:center;width:220px;">
        <div style="border-top:1px solid #333;padding-top:6px;">Authorized Signature</div>
      </div>
    </div>
  </div>

<script>
function downloadPdf(){
  const el = document.getElementById('dtrSheet');
  html2pdf().set({
    margin: 10,
    filename: '<?= $pdf_filename ?>.pdf',
    image: { type: 'jpeg', quality: 0.98 },
    html2canvas: { scale: 2 },
    jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }
  }).from(el).save();
}
</script>
</body>
</html>
