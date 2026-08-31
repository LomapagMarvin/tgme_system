<?php
require 'config.php';
require 'includes/auth_check.php';

$id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT p.*, e.last_name, e.first_name, e.emp_no, e.department, e.position
                         FROM payroll p JOIN employees e ON e.id = p.emp_id WHERE p.id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$p = $stmt->get_result()->fetch_assoc();

if (!$p) {
    die('Payroll record not found.');
}

$settings = $conn->query("SELECT company_name, branch_location FROM settings WHERE id=1")->fetch_assoc();

$emp_full_name = $p['last_name'] . ', ' . $p['first_name'];
$period_label = date('M d, Y', strtotime($p['period_start'])) . ' – ' . date('M d, Y', strtotime($p['period_end']));
$pdf_filename = 'Payslip_' . preg_replace('/[^A-Za-z0-9]+/', '_', $emp_full_name) . '_' . $p['period_start'] . '_to_' . $p['period_end'];
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Payslip - <?= htmlspecialchars($emp_full_name) ?> - <?= htmlspecialchars($period_label) ?></title>
<link rel="stylesheet" href="assets/css/style.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<style>
  body{ background:#e9ebf1; }
  .toolbar{ max-width:700px; margin:20px auto 10px; display:flex; justify-content:flex-end; gap:10px; }
  .sheet{ max-width:700px; margin:0 auto 40px; background:#fff; padding:36px; border-radius:6px; box-shadow:0 1px 4px rgba(0,0,0,.08); }
  .sheet .header{ text-align:center; margin-bottom:18px; }
  .sheet .header h2{ margin-bottom:4px; }
  .sheet .info-table{ width:100%; margin-bottom:16px; }
  .sheet .info-table td{ padding:4px 0; }
  .sheet .pay-table td{ padding:4px 0; }
  .sheet .signatures{ display:flex; justify-content:space-between; margin-top:48px; }
  .sheet .signatures > div{ text-align:center; width:220px; }
  .sheet .signatures .line{ border-top:1px solid #333; padding-top:6px; }
  .sheet .generated{ text-align:center; color:#9aa0b0; font-size:11px; margin-top:20px; margin-bottom:0; }

  /* Compact single-page layout (html2pdf adds .compact; print media also applies) */
  .sheet.compact{
    box-shadow:none; margin:0; padding:10px 14px; max-width:100%; width:100%;
    font-size:11px; line-height:1.25;
  }
  .sheet.compact .header{ margin-bottom:8px; }
  .sheet.compact .header h2{ font-size:15px; margin-bottom:2px; }
  .sheet.compact .info-table{ margin-bottom:6px; }
  .sheet.compact .info-table td,
  .sheet.compact .pay-table td{ padding:2px 0; }
  .sheet.compact .pay-table{ margin-bottom:4px; }
  .sheet.compact .signatures{ margin-top:16px; }
  .sheet.compact .signatures > div{ width:150px; }
  .sheet.compact .generated{ margin-top:10px; font-size:9px; }

  @media print{
    @page{ size: 8.5in 5.5in; margin: 0.2in; }
    html, body{ width: 8.5in; height: 5.5in; background:#fff; }
    .toolbar{ display:none; }
    .sheet{
      box-shadow:none; margin:0; padding:10px 14px; max-width:100%; width:100%;
      font-size:11px; line-height:1.25;
    }
    .sheet .header{ margin-bottom:8px !important; }
    .sheet .header h2{ font-size:15px; margin-bottom:2px; }
    .sheet .info-table{ margin-bottom:6px !important; }
    .sheet .info-table td,
    .sheet .pay-table td{ padding:2px 0 !important; }
    .sheet .pay-table{ margin-bottom:4px !important; }
    .sheet .signatures{ margin-top:16px !important; }
    .sheet .signatures > div{ width:150px !important; }
    .sheet .generated{ margin-top:10px !important; font-size:9px !important; }
  }
</style>
</head>
<body>

  <div class="toolbar no-print">
    <button class="btn" onclick="goBack()">&larr; Back</button>
    <button class="btn" onclick="window.print()">&#128438; Print</button>
    <button class="btn primary" onclick="downloadPdf()">&#8681; Download PDF</button>
  </div>

  <div class="sheet" id="payslipSheet">
    <div class="header">
      <h2><?= htmlspecialchars($settings['company_name'] ?? 'TGME Construction and Supply') ?></h2>
      <div style="color:#6b7280;font-size:13px;"><?= htmlspecialchars($settings['branch_location'] ?? '') ?></div>
      <div style="font-weight:700;font-size:16px;margin-top:10px;letter-spacing:.5px;">WEEKLY PAYSLIP</div>
    </div>

    <table class="info-table">
      <tbody>
        <tr>
          <td style="color:#6b7280;width:140px;">Employee Name</td>
          <td style="font-weight:600;"><?= htmlspecialchars($emp_full_name) ?></td>
          <td style="color:#6b7280;width:120px;">Employee No.</td>
          <td style="font-weight:600;"><?= htmlspecialchars($p['emp_no']) ?></td>
        </tr>
        <tr>
          <td style="color:#6b7280;">Department</td>
          <td style="font-weight:600;"><?= htmlspecialchars($p['department']) ?></td>
          <td style="color:#6b7280;">Position</td>
          <td style="font-weight:600;"><?= htmlspecialchars($p['position']) ?></td>
        </tr>
        <tr>
          <td style="color:#6b7280;">Pay Period</td>
          <td style="font-weight:600;" colspan="3"><?= htmlspecialchars($period_label) ?></td>
        </tr>
      </tbody>
    </table>

    <table class="pay-table">
      <tbody>
        <tr><td>Days Present</td><td style="text-align:right;"><?= (int)$p['days_present'] ?></td></tr>
        <tr><td>Days Late</td><td style="text-align:right;"><?= (int)$p['days_late'] ?></td></tr>
        <tr><td>Days Absent</td><td style="text-align:right;"><?= (int)$p['days_absent'] ?></td></tr>
        <tr><td>Total Hours Worked</td><td style="text-align:right;"><?= number_format($p['total_hours'], 2) ?></td></tr>
        <tr><td>Daily Rate</td><td style="text-align:right;">₱<?= number_format($p['daily_rate'], 2) ?></td></tr>
        <tr><td><b>Gross Pay</b></td><td style="text-align:right;"><b>₱<?= number_format($p['gross_pay'], 2) ?></b></td></tr>
        <tr><td>Late Deduction<?= $p['days_late'] > 0 ? ' (' . $p['days_late'] . ' late day(s))' : '' ?></td><td style="text-align:right;">-₱<?= number_format($p['late_deduction'], 2) ?></td></tr>
        <tr><td>SSS Deduction</td><td style="text-align:right;">-₱<?= number_format($p['sss_deduction'], 2) ?></td></tr>
        <tr><td>PhilHealth Deduction</td><td style="text-align:right;">-₱<?= number_format($p['philhealth_deduction'], 2) ?></td></tr>
        <tr><td>Pag-IBIG Deduction</td><td style="text-align:right;">-₱<?= number_format($p['pagibig_deduction'], 2) ?></td></tr>
        <tr><td>Other Deduction</td><td style="text-align:right;">-₱<?= number_format($p['other_deduction'], 2) ?></td></tr>
        <tr>
          <td>Salary Adjustment<?= $p['adjustment_note'] ? ' (' . htmlspecialchars($p['adjustment_note']) . ')' : '' ?></td>
          <td style="text-align:right;color:<?= $p['adjustment'] < 0 ? '#c0293c' : '#1f8a4c' ?>;"><?= $p['adjustment'] >= 0 ? '+' : '' ?>₱<?= number_format($p['adjustment'], 2) ?></td>
        </tr>
        <tr style="border-top:2px solid #1a1f3a;"><td style="padding-top:8px;"><b>NET PAY</b></td><td style="text-align:right;padding-top:8px;"><b style="color:#1f8a4c;font-size:15px;">₱<?= number_format($p['net_pay'], 2) ?></b></td></tr>
      </tbody>
    </table>

    <div class="signatures">
      <div>
        <div class="line">Employee Signature</div>
      </div>
      <div>
        <div class="line">Authorized Signature</div>
      </div>
    </div>

    <p class="generated">Generated <?= date('M d, Y h:i A', strtotime($p['generated_at'])) ?></p>
  </div>

<script>
function goBack(){
  // If this payslip was opened in a new tab (target="_blank"), close it so tabs don't multiply.
  // Otherwise fall back to previous page or payroll list.
  if (window.opener || (window.history.length <= 1)) {
    window.close();
    // If the browser blocked window.close() (some policies), still navigate away
    setTimeout(function(){ window.location.href = 'payroll.php'; }, 150);
  } else {
    window.history.back();
  }
}

function downloadPdf(){
  const el = document.getElementById('payslipSheet');
  el.classList.add('compact');
  html2pdf().set({
    margin: [4, 6, 4, 6],
    filename: '<?= $pdf_filename ?>.pdf',
    image: { type: 'jpeg', quality: 0.98 },
    html2canvas: { scale: 2, useCORS: true, logging: false },
    jsPDF: { unit: 'mm', format: [215.9, 139.7], orientation: 'landscape' },
    pagebreak: { mode: ['avoid-all'] }
  }).from(el).save().then(function(){
    el.classList.remove('compact');
  }).catch(function(){
    el.classList.remove('compact');
  });
}
</script>
</body>
</html>
