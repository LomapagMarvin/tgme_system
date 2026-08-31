  <?php
    error_reporting(E_ALL ^ E_WARNING);
    ini_set('display_errors',1);
  require 'config.php';
  require 'includes/auth_check.php';
  require 'includes/icons.php';

  $employees = $conn->query ("SELECT * FROM employees WHERE status='Active' ORDER BY last_name")->fetch_all(MYSQLI_ASSOC);
  $departments = $conn->query("SELECT DISTINCT department FROM employees WHERE department IS NOT NULL AND department != '' ORDER BY department")->fetch_all(MYSQLI_ASSOC);
  $late_rate = (float)($conn->query("SELECT late_deduction_per_minute FROM settings WHERE id=1")->fetch_assoc()['late_deduction_per_minute'] ?? 0);

  function compute_pay($conn, $emp, $start, $end, $late_rate = 0) {
      $stmt = $conn->prepare("SELECT att_date, status, hours_worked, late_minutes FROM attendance WHERE emp_id=? AND att_date BETWEEN ? AND ?");
      $stmt->bind_param('iss', $emp['id'], $start, $end);
      $stmt->execute();
      $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

      // Index attendance rows by date for quick lookup //
      $byDate = [];
      foreach ($rows as $r) {
          $byDate[$r['att_date']] = $r;
      }

      $present = 0; $late = 0; $absent = 0; $hours = 0; $late_minutes_total = 0;

      // Walk through every calendar day in the period, Monday–Saturday only, so a day with NO attendance record (never scanned, never marked) still counts as Absent instead of silently vanishing from the computation. //
      $current = strtotime($start);
      $endTs = strtotime($end);
      while ($current <= $endTs) {
          $dow = (int)date('w', $current); // 0 = Sunday
          if ($dow !== 0) {
              $dateStr = date('Y-m-d', $current);
              $r = $byDate[$dateStr] ?? null;
              if (!$r) {
                  $absent++;
              } elseif ($r['status'] === 'Present') {
                  $present++;
                  $hours += $r['hours_worked'];
              } elseif ($r['status'] === 'Late') {
                  $present++; $late++;
                  $hours += $r['hours_worked'];
                  $late_minutes_total += (int)($r['late_minutes'] ?? 0);
              } elseif ($r['status'] === 'Absent') {
                  $absent++;
              } else {
                  // Any other/unexpected status: don't count against attendance
              }
          }
          $current = strtotime('+1 day', $current);
      }

      $gross = $present * $emp['daily_rate'];
      $late_deduction = round($late_minutes_total * $late_rate, 2);
      return compact('present','late','absent','hours','gross','late_minutes_total','late_deduction');
  }

  // Ensure unique key exists so the same employee+period can never appear twice.
  // Skip quietly if the index is already present (avoids fatal "Duplicate key name").
  try {
      $idx = $conn->query("SHOW INDEX FROM payroll WHERE Key_name = 'uniq_emp_period'");
      if ($idx && $idx->num_rows === 0) {
          $conn->query("ALTER TABLE payroll ADD UNIQUE KEY uniq_emp_period (emp_id, period_start, period_end)");
      }
  } catch (Throwable $e) {
      // Index already exists or table not ready — safe to ignore
  }

  /**
   * Upsert one payroll row per employee per period.
   * ON DUPLICATE KEY UPDATE = same dates update the same row (no new history rows).
   * $onlyWithAttendance: if true, skip employees with zero present/late days (cleaner history).
   */
  function store_payroll_for_period($conn, $employees, $start, $end, $late_rate, $sss = 0, $phic = 0, $pagibig = 0, $other = 0, $adjustment = 0, $adjustment_note = '', $onlyWithAttendance = false) {
      $stmt = $conn->prepare("INSERT INTO payroll
          (emp_id, period_start, period_end, days_present, days_late, days_absent, total_hours, daily_rate, gross_pay, late_deduction, sss_deduction, philhealth_deduction, pagibig_deduction, other_deduction, adjustment, adjustment_note, net_pay)
          VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
          ON DUPLICATE KEY UPDATE
            days_present=VALUES(days_present), days_late=VALUES(days_late), days_absent=VALUES(days_absent),
            total_hours=VALUES(total_hours), daily_rate=VALUES(daily_rate), gross_pay=VALUES(gross_pay),
            late_deduction=VALUES(late_deduction),
            sss_deduction=VALUES(sss_deduction), philhealth_deduction=VALUES(philhealth_deduction),
            pagibig_deduction=VALUES(pagibig_deduction), other_deduction=VALUES(other_deduction),
            adjustment=VALUES(adjustment), adjustment_note=VALUES(adjustment_note), net_pay=VALUES(net_pay),
            generated_at=CURRENT_TIMESTAMP");

      $count = 0;
      foreach ($employees as $emp) {
          $calc = compute_pay($conn, $emp, $start, $end, $late_rate);
          // Skip employees with no work days when building cleaner auto-history
          if ($onlyWithAttendance && $calc['present'] <= 0 && $calc['late'] <= 0) {
              continue;
          }
          $net = $calc['gross'] - $calc['late_deduction'] - $sss - $phic - $pagibig - $other + $adjustment;
          $stmt->bind_param(
              'issiiidddddddddsd',
              $emp['id'], $start, $end,
              $calc['present'], $calc['late'], $calc['absent'], $calc['hours'],
              $emp['daily_rate'], $calc['gross'], $calc['late_deduction'],
              $sss, $phic, $pagibig, $other, $adjustment, $adjustment_note, $net
          );
          $stmt->execute();
          $count++;
      }
      return $count;
  }

  /** Monday–Saturday bounds. weekOffset: 0=this week, -1=last week */
  function week_bounds($weekOffset = 0, $ref = null) {
      $ref = $ref ? strtotime($ref) : time();
      $dow = (int)date('w', $ref); // 0=Sun .. 6=Sat
      $daysFromMon = ($dow === 0) ? 6 : $dow - 1;
      $monday = strtotime(date('Y-m-d', $ref) . " -$daysFromMon days") + ($weekOffset * 7 * 86400);
      $saturday = $monday + 5 * 86400;
      return [date('Y-m-d', $monday), date('Y-m-d', $saturday)];
  }

  // ---- Manual "Generate for All Employees" (upsert — never duplicates) ----
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['mode'] ?? '') === 'all') {
      $start = $_POST['period_start'];
      $end   = $_POST['period_end'];
      $sss = (float)($_POST['sss'] ?? 0);
      $phic = (float)($_POST['philhealth'] ?? 0);
      $pagibig = (float)($_POST['pagibig'] ?? 0);
      $other = (float)($_POST['other'] ?? 0);
      $adjustment = (float)($_POST['adjustment'] ?? 0);
      $adjustment_note = trim($_POST['adjustment_note'] ?? '');

      // Manual generate includes everyone (even zero attendance) so absences are recorded
      store_payroll_for_period($conn, $employees, $start, $end, $late_rate, $sss, $phic, $pagibig, $other, $adjustment, $adjustment_note, false);
      header("Location: payroll.php?generated=1&start=$start&end=$end");
      exit;
  }

  // ---- Delete one payroll record ----
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['mode'] ?? '') === 'delete_payroll') {
      $del_id = (int)($_POST['payroll_id'] ?? 0);
      if ($del_id > 0) {
          $del = $conn->prepare("DELETE FROM payroll WHERE id = ?");
          $del->bind_param('i', $del_id);
          $del->execute();
      }
      header("Location: payroll.php?deleted=1");
      exit;
  }

  // ---- Auto-store last completed week (only employees who actually worked) ----
  // Does NOT create rows for people with 0 present — keeps history clean.
  $auto_stored = false;
  $auto_count = 0;
  list($lastMon, $lastSat) = week_bounds(-1);
  $today = date('Y-m-d');
  if ($today > $lastSat && count($employees) > 0) {
      // Only auto-store if this week is not marked yet for anyone with work days
      $chk = $conn->prepare("SELECT COUNT(*) AS c FROM payroll WHERE period_start = ? AND period_end = ? AND days_present > 0");
      $chk->bind_param('ss', $lastMon, $lastSat);
      $chk->execute();
      $already = (int)$chk->get_result()->fetch_assoc()['c'];
      if ($already === 0) {
          $auto_count = store_payroll_for_period($conn, $employees, $lastMon, $lastSat, $late_rate, 0, 0, 0, 0, 0, '', true);
          $auto_stored = $auto_count > 0;
      }
  }

  // Individual history = CURRENT week only.
  // When a week ends, those rows stay in the DB but are shown under Weekly Summary (View / Download).
  list($thisMon, $thisSat) = week_bounds(0);
  $histStmt = $conn->prepare("
      SELECT p.*, e.last_name, e.first_name, e.emp_no
      FROM payroll p
      JOIN employees e ON e.id = p.emp_id
      WHERE DATE_SUB(p.period_start, INTERVAL WEEKDAY(p.period_start) DAY) = ?
      ORDER BY e.last_name ASC
  ");
  $histStmt->bind_param('s', $thisMon);
  $histStmt->execute();
  $history = $histStmt->get_result()->fetch_all(MYSQLI_ASSOC);

  // Weekly summary (ONLY_FULL_GROUP_BY safe) — one aggregated row per week
  $weekly_raw = $conn->query("
      SELECT
          DATE_SUB(p.period_start, INTERVAL WEEKDAY(p.period_start) DAY) AS week_start,
          DATE_ADD(DATE_SUB(p.period_start, INTERVAL WEEKDAY(p.period_start) DAY), INTERVAL 5 DAY) AS week_end,
          COUNT(DISTINCT p.emp_id) AS employee_count,
          COALESCE(SUM(p.days_present), 0) AS total_present,
          COALESCE(SUM(p.days_late), 0) AS total_late,
          COALESCE(SUM(p.days_absent), 0) AS total_absent,
          COALESCE(SUM(p.gross_pay), 0) AS total_gross,
          COALESCE(SUM(IFNULL(p.late_deduction, 0)), 0) AS total_late_deduction,
          COALESCE(SUM(p.sss_deduction + p.philhealth_deduction + p.pagibig_deduction + p.other_deduction), 0) AS total_deductions,
          COALESCE(SUM(p.adjustment), 0) AS total_adjustment,
          COALESCE(SUM(p.net_pay), 0) AS total_net
      FROM payroll p
      GROUP BY
          DATE_SUB(p.period_start, INTERVAL WEEKDAY(p.period_start) DAY),
          DATE_ADD(DATE_SUB(p.period_start, INTERVAL WEEKDAY(p.period_start) DAY), INTERVAL 5 DAY)
      ORDER BY week_start DESC
      LIMIT 12
  ")->fetch_all(MYSQLI_ASSOC);

  $page_title = 'Salary Computation';
  $page_subtitle = 'Manage daily rates and generate payroll based on attendance';
  ?>
  <!DOCTYPE html>
  <html>
  <head>
  <meta charset="UTF-8">
  <title>Salary Computation - TGME</title>
  <link rel="stylesheet" href="assets/css/style.css">
  </head>
  <body>
  <div class="app">
    <?php $active = 'payroll'; include 'includes/sidebar.php'; ?>
    <div class="main">
      <?php include 'includes/topbar.php'; ?>

      <?php if (isset($_GET['generated'])): ?>
        <div class="card" style="background:#e2f6ea;color:#1f8a4c;">Payroll saved for <?= htmlspecialchars($_GET['start']) ?> to <?= htmlspecialchars($_GET['end']) ?>. Existing rows for that period were updated (no duplicates).</div>
      <?php endif; ?>
      <?php if (!empty($auto_stored)): ?>
        <div class="card" style="background:#e2f6ea;color:#1f8a4c;">
          Last week (<?= htmlspecialchars($lastMon) ?> – <?= htmlspecialchars($lastSat) ?>) was auto-stored for <?= (int)$auto_count ?> employee(s) who had attendance. Empty (zero) rows were skipped.
        </div>
      <?php endif; ?>
      <?php if (isset($_GET['updated'])): ?>
        <div class="card" style="background:#e2f6ea;color:#1f8a4c;">Payroll record updated.</div>
      <?php endif; ?>
      <?php if (isset($_GET['bulk_updated'])): ?>
        <div class="card" style="background:#e2f6ea;color:#1f8a4c;">Daily rate updated for <?= (int)$_GET['bulk_updated'] ?> employee(s).</div>
      <?php endif; ?>
      <?php if (isset($_GET['deleted'])): ?>
        <div class="card" style="background:#e2f6ea;color:#1f8a4c;">Payroll record deleted.</div>
      <?php endif; ?>

      <div class="grid-2">
        <div class="card">
          <h3>✏️ Edit Daily Rate</h3>
          <p style="color:#6b7280;font-size:13px;margin-bottom:14px;">Update a one employee's daily rate directly.</p>
          <div class="form-grid" style="grid-template-columns:1fr;">
            <div>
              <label>Employee</label>
              <select id="rateEmpSelect" onchange="onRateEmpChange()">
                <?php foreach ($employees as $e): ?>
                  <option value="<?= $e['id'] ?>" data-rate="<?= $e['daily_rate'] ?>"><?= htmlspecialchars($e['last_name'].', '.$e['first_name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label>Daily Rate (₱)</label>
              <input type="number" step="0.01" id="rateSingleInput">
            </div>
          </div>
          <div id="rateSingleMsg" style="font-size:13px;margin-top:8px;"></div>
          <div class="actions"><button class="btn primary" type="button" onclick="saveSingleRate()">Save Rate</button></div>
        </div>

        <div class="card">
          <h3>Generate for All Employees</h3>
          <div style="display:flex;gap:8px;margin-bottom:14px;flex-wrap:wrap;">
            <button type="button" class="btn" onclick="fillWeek(0)">📅 This Week (Mon–Sat)</button>
            <button type="button" class="btn" onclick="fillWeek(-1)">📅 Last Week (Mon–Sat)</button>
          </div>
          <form method="post">  
            <input type="hidden" name="mode" value="all">
            <div class="form-grid">
              <div><label>Period Start</label><input type="date" name="period_start" id="allPeriodStart" required></div>
              <div><label>Period End</label><input type="date" name="period_end" id="allPeriodEnd" required></div>
              <div><label>SSS Deduction (₱)</label><input type="number" step="0.01" name="sss" value="0"></div>
              <div><label>PhilHealth Deduction (₱)</label><input type="number" step="0.01" name="philhealth" value="0"></div>
              <div><label>Pag-IBIG Deduction (₱)</label><input type="number" step="0.01" name="pagibig" value="0"></div>
              <div><label>Other Deduction (₱)</label><input type="number" step="0.01" name="other" value="0"></div>
              <div><label>Salary Adjustment (₱, + for bonus, - for deduction)</label><input type="number" step="0.01" name="adjustment" value="0"></div>
              <div><label>Adjustment Note</label><input type="text" name="adjustment_note" placeholder="e.g. Overtime bonus, cash advance, etc."></div>
            </div>
            <div class="actions"><button class="btn primary" type="submit" onclick="return confirm('Generate payroll for ALL active employees for this period?');">Generate All</button></div>
          </form>
        </div>

        <div class="card">
          <h3>💵 Update Daily Rate of all the Employees</h3>
          <form method="post" action="employee_process.php" onsubmit="return confirm('Apply this rate change to the selected employees now?');">
            <input type="hidden" name="action" value="bulk_rate">
            <div class="form-grid">
              <div>
                <label>Apply To</label>
                <select name="scope" id="bulkScope" onchange="document.getElementById('bulkDeptWrap').style.display = this.value==='department' ? '' : 'none';">
                  <option value="active">All Active Employees</option>
                  <option value="all">All Employees (Active + Inactive)</option>
                  <option value="department">A Specific Department</option>
                </select>
              </div>
              <div id="bulkDeptWrap" style="display:none;">
                <label>Department</label>
                <select name="department">
                  <?php foreach ($departments as $d): ?>
                    <option value="<?= htmlspecialchars($d['department']) ?>"><?= htmlspecialchars($d['department']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div>
                <label>Action</label>
                <select name="mode">
                  <option value="set">Set everyone to a fixed rate</option>
                  <option value="increase_amount">Increase by a fixed ₱ amount</option>
                  <option value="decrease_amount">Decrease by a fixed ₱ amount</option>
                  <option value="increase_percent">Increase by a percentage (%)</option>
                  <option value="decrease_percent">Decrease by a percentage (%)</option>
                </select>
              </div>
              <div>
                <label>Value</label>
                <input type="number" step="0.01" name="value" required placeholder="e.g. 650 or 5">
              </div>
            </div>
            <div class="actions"><button class="btn primary" type="submit">Apply Update</button></div>
          </form>
        </div>
      </div>

      <!-- Weekly summary — main archive of each completed week -->
      <div class="card">
        <h3>📊 Weekly Payroll Summary (All Employees)</h3>
        <p style="color:#6b7280;font-size:13px;margin-bottom:12px;">
          Each row is one stored week (Mon–Sat). Click the eye icon to see every employee for that week, or the download icon for a CSV file.
          Re-generating the same week updates the same rows — history does not multiply.
        </p>
        <table>
          <thead>
            <tr>
              <th>Week</th>
              <th>Employees</th>
              <th>Present Days</th>
              <th>Late Days</th>
              <th>Absent Days</th>
              <th>Total Gross</th>
              <th>Late Deductions</th>
              <th>Other Deductions</th>
              <th>Adjustments</th>
              <th>Total Net Pay</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($weekly_raw as $w):
              $ws = $w['week_start'];
              $we = $w['week_end'];
            ?>
              <tr>
                <td><b><?= date('M d', strtotime($ws)) ?> – <?= date('M d, Y', strtotime($we)) ?></b></td>
                <td><?= (int)$w['employee_count'] ?></td>
                <td><?= (int)$w['total_present'] ?></td>
                <td><?= (int)$w['total_late'] ?></td>
                <td><?= (int)$w['total_absent'] ?></td>
                <td>₱<?= number_format($w['total_gross'], 2) ?></td>
                <td style="color:<?= $w['total_late_deduction'] > 0 ? '#c0293c' : '#6b7280' ?>;">
                  <?= $w['total_late_deduction'] > 0 ? '-₱' . number_format($w['total_late_deduction'], 2) : '—' ?>
                </td>
                <td style="color:<?= $w['total_deductions'] > 0 ? '#c0293c' : '#6b7280' ?>;">
                  <?= $w['total_deductions'] > 0 ? '-₱' . number_format($w['total_deductions'], 2) : '—' ?>
                </td>
                <td style="color:<?= $w['total_adjustment'] < 0 ? '#c0293c' : ($w['total_adjustment'] > 0 ? '#1f8a4c' : '#6b7280') ?>;">
                  <?= $w['total_adjustment'] != 0 ? ($w['total_adjustment'] > 0 ? '+' : '') . '₱' . number_format($w['total_adjustment'], 2) : '—' ?>
                </td>
                <td><b>₱<?= number_format($w['total_net'], 2) ?></b></td>
                <td style="white-space:nowrap;">
                  <span class="icon-actions">
                    <?= icon_btn('view', 'payroll_week.php?start=' . urlencode($ws) . '&end=' . urlencode($we), ['title' => 'View']) ?>
                    <?= icon_btn('download', 'payroll_week.php?start=' . urlencode($ws) . '&end=' . urlencode($we) . '&export=csv', ['title' => 'Download CSV']) ?>
                  </span>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$weekly_raw): ?>
              <tr><td colspan="11" style="text-align:center;color:#9aa0b0;">No weekly data yet. Use <b>Generate All</b> or wait for the week to end (auto-store).</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>

      <!-- Individual history — unique per employee + period -->
      <div class="card">
        <h3>This Week — Individual Payroll</h3>
        <p style="color:#6b7280;font-size:13px;margin-bottom:12px;">
          Shows only the <b>current week</b> (<?= htmlspecialchars($thisMon) ?> – <?= htmlspecialchars($thisSat) ?>).
          When the week ends, these records move into the <b>Weekly Payroll Summary</b> above — use the view or download icons there for past weeks.
        </p>
        <table>
          <thead>
            <tr>
              <th>Employee</th>
              <th>Period</th>
              <th>Present</th>
              <th>Late</th>
              <th>Absent</th>
              <th>Gross</th>
              <th>Late Deduction</th>
              <th>Adjustment</th>
              <th>Net Pay</th>
              <th>Stored</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($history as $h): ?>
            <tr>
              <td>
                <a href="employee_view.php?id=<?= (int)$h['emp_id'] ?>" style="color:#3b5bfd;">
                  <?= htmlspecialchars($h['last_name'].', '.$h['first_name']) ?>
                </a>
              </td>
              <td><?= $h['period_start'] ?> – <?= $h['period_end'] ?></td>
              <td><?= (int)$h['days_present'] ?></td>
              <td><?= (int)$h['days_late'] ?></td>
              <td><?= (int)$h['days_absent'] ?></td>
              <td>₱<?= number_format($h['gross_pay'] ?? 0, 2) ?></td>
              <td style="color:<?= ($h['late_deduction'] ?? 0) > 0 ? '#c0293c' : '#6b7280' ?>;">
                <?= ($h['late_deduction'] ?? 0) > 0 ? '-₱' . number_format($h['late_deduction'], 2) : '—' ?>
              </td>
              <td style="color:<?= ($h['adjustment'] ?? 0) < 0 ? '#c0293c' : (($h['adjustment'] ?? 0) > 0 ? '#1f8a4c' : '#6b7280') ?>;">
                <?= ($h['adjustment'] ?? 0) != 0 ? (($h['adjustment'] > 0 ? '+' : '') . '₱' . number_format($h['adjustment'], 2)) : '—' ?>
              </td>
              <td><b>₱<?= number_format($h['net_pay'] ?? 0, 2) ?></b></td>
              <td><?= date('M d, Y h:i A', strtotime($h['generated_at'])) ?></td>
              <td style="white-space:nowrap;">
                <span class="icon-actions">
                  <?= icon_btn('print', 'payslip_view.php?id=' . $h['id'], ['title' => 'Print Slip', 'target' => '_blank']) ?>
                  <a href="#" class="link-edit" onclick='openAdjust(<?= json_encode($h) ?>); return false;'>Adjust</a>
                  <?= icon_btn('delete', '#', ['title' => 'Delete', 'onclick' => "openDelete(" . htmlspecialchars(json_encode($h), ENT_QUOTES) . "); return false;"]) ?>
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$history): ?>
            <tr><td colspan="11" style="text-align:center;color:#9aa0b0;">No payroll runs yet.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="modal-overlay" id="adjustModal" style="display:none;">
    <div class="modal">
      <h3>Adjust Salary</h3>
      <p style="color:#6b7280;font-size:13px;margin-bottom:14px;" id="adjustEmpLabel"></p>
      <form method="post" action="payroll_adjust.php">
        <input type="hidden" name="id" id="adjust_id">
        <div class="form-grid">
          <div><label>Late Deduction (₱)</label><input type="number" step="0.01" name="late_deduction" id="adjust_late_deduction"></div>
          <div><label>SSS Deduction (₱)</label><input type="number" step="0.01" name="sss" id="adjust_sss"></div>
          <div><label>PhilHealth Deduction (₱)</label><input type="number" step="0.01" name="philhealth" id="adjust_philhealth"></div>
          <div><label>Pag-IBIG Deduction (₱)</label><input type="number" step="0.01" name="pagibig" id="adjust_pagibig"></div>
          <div><label>Other Deduction (₱)</label><input type="number" step="0.01" name="other" id="adjust_other"></div>
          <div><label>Salary Adjustment (₱, + bonus / - deduction)</label><input type="number" step="0.01" name="adjustment" id="adjust_adjustment"></div>
          <div><label>Adjustment Note</label><input type="text" name="adjustment_note" id="adjust_adjustment_note"></div>
        </div>
        <div class="actions">
          <button type="button" class="btn" onclick="document.getElementById('adjustModal').style.display='none'">Cancel</button>
          <button type="submit" class="btn primary">Save Adjustment</button>
        </div>
      </form>
    </div>
  </div>

  <div class="modal-overlay" id="deleteModal" style="display:none;">
    <div class="modal" style="width:400px;">
      <h3>Delete Payroll Record</h3>
      <p style="color:#374151;font-size:14px;line-height:1.5;">
        Delete this payroll record for <b id="deleteEmpName"></b>?<br>
        Period: <span id="deleteEmpPeriod"></span>
      </p>
      <p style="color:#c0293c;font-size:13px;font-weight:600;margin-top:10px;">This cannot be undone.</p>
      <form method="post" id="deleteForm">
        <input type="hidden" name="mode" value="delete_payroll">
        <input type="hidden" name="payroll_id" id="delete_payroll_id">
        <div class="actions">
          <button type="button" class="btn" onclick="document.getElementById('deleteModal').style.display='none'">Cancel</button>
          <button type="submit" class="btn" style="background:#c0293c;color:#fff;border-color:#c0293c;">Delete</button>
        </div>
      </form>
    </div>
  </div>

  <script>
  // weekOffset: 0 = this week, -1 = last week, -2 = two weeks ago, etc.
  function fillWeek(weekOffset){
    const today = new Date();
    const day = today.getDay(); // 0=Sun,1=Mon,...6=Sat
    // Days since the most recent Monday (Sunday counts as 6 days after Monday)
    const diffToMonday = (day === 0) ? 6 : day - 1;

    const monday = new Date(today);
    monday.setDate(today.getDate() - diffToMonday + (weekOffset * 7));

    const saturday = new Date(monday);
    saturday.setDate(monday.getDate() + 5);

    const toInputValue = (d) => {
      const y = d.getFullYear();
      const m = String(d.getMonth() + 1).padStart(2, '0');
      const day = String(d.getDate()).padStart(2, '0');
      return `${y}-${m}-${day}`;
    };

    document.getElementById('allPeriodStart').value = toInputValue(monday);
    document.getElementById('allPeriodEnd').value = toInputValue(saturday);
  }

  function onRateEmpChange(){
    const select = document.getElementById('rateEmpSelect');
    const opt = select.options[select.selectedIndex];
    document.getElementById('rateSingleInput').value = opt.dataset.rate;
    document.getElementById('rateSingleMsg').textContent = '';
  }
  onRateEmpChange();

  function saveSingleRate(){
    const select = document.getElementById('rateEmpSelect');
    const empId = select.value;
    const newRate = document.getElementById('rateSingleInput').value;
    const msg = document.getElementById('rateSingleMsg');

    if (newRate === '' || isNaN(newRate) || Number(newRate) < 0) {
      msg.style.color = '#c0293c';
      msg.textContent = 'Enter a valid rate.';
      return;
    }

    fetch('employee_process.php', {
      method: 'POST',
      headers: {'Content-Type':'application/x-www-form-urlencoded'},
      body: 'action=update_rate&id=' + encodeURIComponent(empId) + '&daily_rate=' + encodeURIComponent(newRate)
    }).then(r => r.json()).then(data => {
      if (data.ok) {
        select.options[select.selectedIndex].dataset.rate = newRate;
        msg.style.color = '#1f8a4c';
        msg.textContent = 'Daily rate updated successfully.';
      } else {
        msg.style.color = '#c0293c';
        msg.textContent = data.message || 'Could not update rate.';
      }
    }).catch(() => {
      msg.style.color = '#c0293c';
      msg.textContent = 'Network error while saving.';
    });
  }

  function openAdjust(h){
    document.getElementById('adjustEmpLabel').textContent =
      h.last_name + ', ' + h.first_name + ' — Period: ' + h.period_start + ' to ' + h.period_end + ' — Gross: ₱' + parseFloat(h.gross_pay || 0).toFixed(2);
    document.getElementById('adjust_id').value = h.id;
    document.getElementById('adjust_late_deduction').value = h.late_deduction ?? 0;
    document.getElementById('adjust_sss').value = h.sss_deduction ?? 0;
    document.getElementById('adjust_philhealth').value = h.philhealth_deduction ?? 0;
    document.getElementById('adjust_pagibig').value = h.pagibig_deduction ?? 0;
    document.getElementById('adjust_other').value = h.other_deduction ?? 0;
    document.getElementById('adjust_adjustment').value = h.adjustment ?? 0;
    document.getElementById('adjust_adjustment_note').value = h.adjustment_note || '';
    document.getElementById('adjustModal').style.display = 'flex';
  }

  function openDelete(h){
    document.getElementById('deleteEmpName').textContent = h.last_name + ', ' + h.first_name;
    document.getElementById('deleteEmpPeriod').textContent = h.period_start + ' – ' + h.period_end;
    document.getElementById('delete_payroll_id').value = h.id;
    document.getElementById('deleteModal').style.display = 'flex';
  }
  </script>
  </body>
  </html>