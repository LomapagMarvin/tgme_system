<?php
require 'config.php';
require 'includes/auth_check.php';

$action = $_POST['action'] ?? '';

function set_msg($msg, $type = 'success') {
    $_SESSION['settings_msg'] = $msg;
    $_SESSION['settings_msg_type'] = $type;
}

if ($action === 'company') {
    $stmt = $conn->prepare("UPDATE settings SET company_name=?, branch_location=? WHERE id=1");
    $stmt->bind_param('ss', $_POST['company_name'], $_POST['branch_location']);
    $stmt->execute();
    set_msg('Company information updated.');
}

if ($action === 'schedule') {
    $late_rate = (float)($_POST['late_deduction_per_minute'] ?? 0);
    $stmt = $conn->prepare("UPDATE settings SET work_start_time=?, work_end_time=?, grace_minutes=?, break_minutes=?, work_days=?, late_deduction_per_minute=? WHERE id=1");
    $stmt->bind_param('ssiisd', $_POST['work_start_time'], $_POST['work_end_time'], $_POST['grace_minutes'], $_POST['break_minutes'], $_POST['work_days'], $late_rate);
    $stmt->execute();
    // Apply the new late deduction rate to existing payroll history
$updatePayroll = $conn->prepare("
    SELECT id, emp_id, period_start, period_end,
           gross_pay, sss_deduction, philhealth_deduction,
           pagibig_deduction, other_deduction, adjustment
    FROM payroll
");

$updatePayroll->execute();
$payrollRows = $updatePayroll->get_result()->fetch_all(MYSQLI_ASSOC);

foreach ($payrollRows as $payroll) {

    // Get total late minutes for this employee during the payroll period
    $lateStmt = $conn->prepare("
        SELECT COALESCE(SUM(late_minutes), 0) AS total_late_minutes
        FROM attendance
        WHERE emp_id = ?
          AND att_date BETWEEN ? AND ?
          AND status = 'Late'
    ");

    $lateStmt->bind_param(
        'iss',
        $payroll['emp_id'],
        $payroll['period_start'],
        $payroll['period_end']
    );

    $lateStmt->execute();

    $lateData = $lateStmt->get_result()->fetch_assoc();

    $totalLateMinutes = (int)($lateData['total_late_minutes'] ?? 0);

    // Calculate late deduction using the NEW rate
    $lateDeduction = round($totalLateMinutes * $late_rate, 2);

    // Recalculate net pay
    $netPay =
        (float)$payroll['gross_pay']
        - $lateDeduction
        - (float)$payroll['sss_deduction']
        - (float)$payroll['philhealth_deduction']
        - (float)$payroll['pagibig_deduction']
        - (float)$payroll['other_deduction']
        + (float)$payroll['adjustment'];

    // Update the existing payroll history
    $update = $conn->prepare("
        UPDATE payroll
        SET late_deduction = ?,
            net_pay = ?
        WHERE id = ?
    ");

    $update->bind_param(
        'ddi',
        $lateDeduction,
        $netPay,
        $payroll['id']
    );

    $update->execute();
}
    set_msg('Work schedule updated.');
}

if ($action === 'username') {
    $new_username = trim($_POST['new_username'] ?? '');
    $current_password = $_POST['current_password'] ?? '';

    $stmt = $conn->prepare("SELECT password FROM users WHERE id=?");
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if (!$user || !password_verify($current_password, $user['password'])) {
        set_msg('Current password is incorrect. Username not changed.', 'error');
    } elseif ($new_username === '') {
        set_msg('New username cannot be blank.', 'error');
    } else {
        $check = $conn->prepare("SELECT id FROM users WHERE username=? AND id != ?");
        $check->bind_param('si', $new_username, $_SESSION['user_id']);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            set_msg('That username is already taken.', 'error');
        } else {
            $stmt = $conn->prepare("UPDATE users SET username=? WHERE id=?");
            $stmt->bind_param('si', $new_username, $_SESSION['user_id']);
            $stmt->execute();
            $_SESSION['username'] = $new_username;
            set_msg('Username updated successfully.');
        }
    }
}

if ($action === 'password') {
    $current_password = $_POST['current_password'] ?? '';
    $new_password = trim($_POST['new_password'] ?? '');
    $new_pin = trim($_POST['new_recovery_pin'] ?? '');

    $stmt = $conn->prepare("SELECT password FROM users WHERE id=?");
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if (!$user || !password_verify($current_password, $user['password'])) {
        set_msg('Current password is incorrect. Nothing was changed.', 'error');
    } elseif ($new_password === '' && $new_pin === '') {
        set_msg('Nothing to update — enter a new password and/or a new Recovery PIN.', 'error');
    } else {
        if ($new_password !== '') {
            if (strlen($new_password) < 6) {
                set_msg('New password must be at least 6 characters. Nothing was changed.', 'error');
                header('Location: settings.php');
                exit;
            }
            $newHash = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("UPDATE users SET password=? WHERE id=?");
            $stmt->bind_param('si', $newHash, $_SESSION['user_id']);
            $stmt->execute();
        }
        if ($new_pin !== '') {
            $stmt = $conn->prepare("UPDATE users SET recovery_pin=? WHERE id=?");
            $stmt->bind_param('si', $new_pin, $_SESSION['user_id']);
            $stmt->execute();
        }
        set_msg('Security settings updated successfully.');
    }
}

header('Location: settings.php');
exit;
