<?php
require 'config.php';
require 'includes/auth_check.php';

$id = (int)($_POST['id'] ?? 0);
$late_deduction = (float)($_POST['late_deduction'] ?? 0);
$sss = (float)($_POST['sss'] ?? 0);
$phic = (float)($_POST['philhealth'] ?? 0);
$pagibig = (float)($_POST['pagibig'] ?? 0);
$other = (float)($_POST['other'] ?? 0);
$adjustment = (float)($_POST['adjustment'] ?? 0);
$adjustment_note = trim($_POST['adjustment_note'] ?? '');

$stmt = $conn->prepare('SELECT gross_pay FROM payroll WHERE id = ?');
$stmt->bind_param('i', $id);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();

if ($row) {
    $net = $row['gross_pay'] - $late_deduction - $sss - $phic - $pagibig - $other + $adjustment;

    $stmt = $conn->prepare("UPDATE payroll SET
        late_deduction=?, sss_deduction=?, philhealth_deduction=?, pagibig_deduction=?, other_deduction=?,
        adjustment=?, adjustment_note=?, net_pay=?
        WHERE id=?");
    $stmt->bind_param('ddddddsdi', $late_deduction, $sss, $phic, $pagibig, $other, $adjustment, $adjustment_note, $net, $id);
    $stmt->execute();
}

header('Location: payroll.php?updated=1');
exit;
