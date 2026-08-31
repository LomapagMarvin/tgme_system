<?php
/**
 * View / download all payroll records for one week (Mon–Sat).
 * ?start=YYYY-MM-DD&end=YYYY-MM-DD
 * &export=csv  → download CSV
 */
require 'config.php';
require 'includes/auth_check.php';
require 'includes/icons.php';

$start = $_GET['start'] ?? '';
$end   = $_GET['end'] ?? '';

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
    die('Invalid week dates.');
}

// Load all payroll rows that belong to this calendar week (Monday = $start)
$stmt = $conn->prepare("
    SELECT p.*, e.last_name, e.first_name, e.emp_no, e.department, e.position
    FROM payroll p
    JOIN employees e ON e.id = p.emp_id
    WHERE DATE_SUB(p.period_start, INTERVAL WEEKDAY(p.period_start) DAY) = ?
    ORDER BY e.last_name, e.first_name
");
$stmt->bind_param('s', $start);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ---- CSV download ----
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $filename = 'payroll_' . $start . '_to_' . $end . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM for Excel
    fputcsv($out, [
        'Emp No', 'Last Name', 'First Name', 'Department', 'Position',
        'Period Start', 'Period End',
        'Days Present', 'Days Late', 'Days Absent', 'Total Hours',
        'Daily Rate', 'Gross Pay', 'Late Deduction',
        'SSS', 'PhilHealth', 'Pag-IBIG', 'Other Deduction',
        'Adjustment', 'Adjustment Note', 'Net Pay', 'Stored At'
    ]);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['emp_no'], $r['last_name'], $r['first_name'],
            $r['department'], $r['position'],
            $r['period_start'], $r['period_end'],
            $r['days_present'], $r['days_late'], $r['days_absent'], $r['total_hours'],
            $r['daily_rate'], $r['gross_pay'], $r['late_deduction'] ?? 0,
            $r['sss_deduction'], $r['philhealth_deduction'], $r['pagibig_deduction'], $r['other_deduction'],
            $r['adjustment'], $r['adjustment_note'], $r['net_pay'], $r['generated_at']
        ]);
    }
    fclose($out);
    exit;
}

// Totals
$tot = [
    'present' => 0, 'late' => 0, 'absent' => 0,
    'gross' => 0, 'late_ded' => 0, 'other_ded' => 0, 'adj' => 0, 'net' => 0,
];
foreach ($rows as $r) {
    $tot['present'] += (int)$r['days_present'];
    $tot['late']    += (int)$r['days_late'];
    $tot['absent']  += (int)$r['days_absent'];
    $tot['gross']   += (float)$r['gross_pay'];
    $tot['late_ded']+= (float)($r['late_deduction'] ?? 0);
    $tot['other_ded'] += (float)$r['sss_deduction'] + (float)$r['philhealth_deduction']
                       + (float)$r['pagibig_deduction'] + (float)$r['other_deduction'];
    $tot['adj']     += (float)$r['adjustment'];
    $tot['net']     += (float)$r['net_pay'];
}

$weekLabel = date('M d', strtotime($start)) . ' – ' . date('M d, Y', strtotime($end));
$page_title = 'Week: ' . $weekLabel;
$page_subtitle = 'Stored payroll for this week — view or download';
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Payroll Week <?= htmlspecialchars($weekLabel) ?> - TGME</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="app">
  <?php $active = 'payroll'; include 'includes/sidebar.php'; ?>
  <div class="main">
    <?php include 'includes/topbar.php'; ?>

    <p style="margin-bottom:12px;">
      <a href="payroll.php" style="color:#3b5bfd;">&larr; Back to Payroll</a>
    </p>

    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px;">
        <div>
          <h3 style="margin:0;">📅 Week <?= htmlspecialchars($weekLabel) ?></h3>
          <p style="color:#6b7280;font-size:13px;margin:4px 0 0;">
            <?= count($rows) ?> employee record(s) stored for this period
          </p>
        </div>
        <div style="display:flex;gap:8px;">
          <a class="btn primary" href="payroll_week.php?start=<?= urlencode($start) ?>&end=<?= urlencode($end) ?>&export=csv">
            ⬇ Download CSV
          </a>
          <button type="button" class="btn" onclick="window.print()">🖶 Print</button>
        </div>
      </div>

      <div class="kpis" style="grid-template-columns:repeat(5,1fr);margin-bottom:16px;">
        <div class="kpi"><b><?= count($rows) ?></b><span>Employees</span></div>
        <div class="kpi green"><b><?= $tot['present'] ?></b><span>Present Days</span></div>
        <div class="kpi orange"><b><?= $tot['late'] ?></b><span>Late Days</span></div>
        <div class="kpi"><b>₱<?= number_format($tot['gross'], 2) ?></b><span>Total Gross</span></div>
        <div class="kpi green"><b>₱<?= number_format($tot['net'], 2) ?></b><span>Total Net Pay</span></div>
      </div>

      <table>
        <thead>
          <tr>
            <th>Employee</th>
            <th>Emp No</th>
            <th>Dept</th>
            <th>Present</th>
            <th>Late</th>
            <th>Absent</th>
            <th>Gross</th>
            <th>Late Ded.</th>
            <th>Other Ded.</th>
            <th>Adjustment</th>
            <th>Net Pay</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r):
            $otherDed = (float)$r['sss_deduction'] + (float)$r['philhealth_deduction']
                      + (float)$r['pagibig_deduction'] + (float)$r['other_deduction'];
          ?>
            <tr>
              <td>
                <a href="employee_view.php?id=<?= (int)$r['emp_id'] ?>" style="color:#3b5bfd;">
                  <?= htmlspecialchars($r['last_name'] . ', ' . $r['first_name']) ?>
                </a>
              </td>
              <td><?= htmlspecialchars($r['emp_no']) ?></td>
              <td><?= htmlspecialchars($r['department'] ?: '—') ?></td>
              <td><?= (int)$r['days_present'] ?></td>
              <td><?= (int)$r['days_late'] ?></td>
              <td><?= (int)$r['days_absent'] ?></td>
              <td>₱<?= number_format($r['gross_pay'], 2) ?></td>
              <td style="color:<?= ($r['late_deduction'] ?? 0) > 0 ? '#c0293c' : '#6b7280' ?>;">
                <?= ($r['late_deduction'] ?? 0) > 0 ? '-₱' . number_format($r['late_deduction'], 2) : '—' ?>
              </td>
              <td style="color:<?= $otherDed > 0 ? '#c0293c' : '#6b7280' ?>;">
                <?= $otherDed > 0 ? '-₱' . number_format($otherDed, 2) : '—' ?>
              </td>
              <td style="color:<?= $r['adjustment'] < 0 ? '#c0293c' : ($r['adjustment'] > 0 ? '#1f8a4c' : '#6b7280') ?>;">
                <?= $r['adjustment'] != 0 ? (($r['adjustment'] > 0 ? '+' : '') . '₱' . number_format($r['adjustment'], 2)) : '—' ?>
              </td>
              <td><b>₱<?= number_format($r['net_pay'], 2) ?></b></td>
              <td>
                <?= icon_btn('print', 'payslip_view.php?id=' . (int)$r['id'], ['title' => 'Print Slip', 'target' => '_blank']) ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$rows): ?>
            <tr><td colspan="12" style="text-align:center;color:#9aa0b0;">No payroll stored for this week.</td></tr>
          <?php else: ?>
            <tr style="background:#f8f9fc;font-weight:600;">
              <td colspan="3">TOTAL</td>
              <td><?= $tot['present'] ?></td>
              <td><?= $tot['late'] ?></td>
              <td><?= $tot['absent'] ?></td>
              <td>₱<?= number_format($tot['gross'], 2) ?></td>
              <td style="color:#c0293c;"><?= $tot['late_ded'] > 0 ? '-₱' . number_format($tot['late_ded'], 2) : '—' ?></td>
              <td style="color:#c0293c;"><?= $tot['other_ded'] > 0 ? '-₱' . number_format($tot['other_ded'], 2) : '—' ?></td>
              <td><?= $tot['adj'] != 0 ? (($tot['adj'] > 0 ? '+' : '') . '₱' . number_format($tot['adj'], 2)) : '—' ?></td>
              <td><b>₱<?= number_format($tot['net'], 2) ?></b></td>
              <td></td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
</body>
</html>
