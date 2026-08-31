<?php
require 'config.php';
require 'includes/auth_check.php';

$action = $_POST['action'] ?? ($_GET['action'] ?? '');

if ($action === 'add') {
    $token = bin2hex(random_bytes(16));
    $stmt = $conn->prepare('INSERT INTO employees (emp_no, last_name, first_name, department, position, contact, daily_rate, status, qr_token)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->bind_param('ssssssdss',
        $_POST['emp_no'], $_POST['last_name'], $_POST['first_name'], $_POST['department'],
        $_POST['position'], $_POST['contact'], $_POST['daily_rate'], $_POST['status'], $token);
    $stmt->execute();
    header('Location: employee.php?registered=1');
    exit;
}

if ($action === 'edit') {
    $id = (int)$_POST['id'];
    $stmt = $conn->prepare('UPDATE employees SET emp_no=?, last_name=?, first_name=?, department=?, position=?, contact=?, daily_rate=?, status=? WHERE id=?');
    $stmt->bind_param('ssssssdsi',
        $_POST['emp_no'], $_POST['last_name'], $_POST['first_name'], $_POST['department'],
        $_POST['position'], $_POST['contact'], $_POST['daily_rate'], $_POST['status'], $id);
    $stmt->execute();
    // Return to the detail page when the edit came from there
    if (!empty($_POST['redirect_to']) && $_POST['redirect_to'] === 'view') {
        header('Location: employee_view.php?id=' . $id);
        exit;
    }
}

if ($action === 'update_rate') {
    header('Content-Type: application/json');
    $id = (int)($_POST['id'] ?? 0);
    $rate = $_POST['daily_rate'] ?? null;

    if (!$id || $rate === null || !is_numeric($rate) || (float)$rate < 0) {
        echo json_encode(['ok' => false, 'message' => 'Invalid rate or employee.']);
        exit;
    }

    $stmt = $conn->prepare('UPDATE employees SET daily_rate=? WHERE id=?');
    $stmt->bind_param('di', $rate, $id);
    if ($stmt->execute()) {
        echo json_encode(['ok' => true]);
    } else {
        echo json_encode(['ok' => false, 'message' => 'Database error.']);
    }
    exit;
}

if ($action === 'bulk_rate') {
    $scope = $_POST['scope'] ?? 'active';
    $mode = $_POST['mode'] ?? 'set';
    $value = (float)($_POST['value'] ?? 0);
    $department = trim($_POST['department'] ?? '');

    // Build the SET clause for the rate change (its placeholder(s) come first in the SQL)
    $set_params = []; $set_types = '';
    switch ($mode) {
        case 'increase_amount':
            $set = "daily_rate = daily_rate + ?";
            $set_params[] = $value; $set_types .= 'd';
            break;
        case 'decrease_amount':
            $set = "daily_rate = GREATEST(0, daily_rate - ?)";
            $set_params[] = $value; $set_types .= 'd';
            break;
        case 'increase_percent':
            $set = "daily_rate = daily_rate * (1 + ? / 100)";
            $set_params[] = $value; $set_types .= 'd';
            break;
        case 'decrease_percent':
            $set = "daily_rate = GREATEST(0, daily_rate * (1 - ? / 100))";
            $set_params[] = $value; $set_types .= 'd';
            break;
        case 'set':
        default:
            $set = "daily_rate = ?";
            $set_params[] = max(0, $value); $set_types .= 'd';
            break;
    }

    // Build the WHERE clause for which employees are affected (its placeholder(s) come after)
    $where_params = []; $where_types = '';
    $where = '1=1';
    if ($scope === 'active') {
        $where .= " AND status='Active'";
    } elseif ($scope === 'department') {
        $where .= " AND department = ?";
        $where_params[] = $department; $where_types .= 's';
    }
    // scope === 'all' adds no extra condition

    $params = array_merge($set_params, $where_params);
    $types = $set_types . $where_types;

    $sql = "UPDATE employees SET $set WHERE $where";
    $stmt = $conn->prepare($sql);
    if ($types) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $affected = $stmt->affected_rows;

    header('Location: payroll.php?bulk_updated=' . $affected);
    exit;
}

if ($action === 'delete') {
    $id = (int)$_GET['id'];
    $conn->query("DELETE FROM employees WHERE id=$id");
}

header('Location: employee.php');
exit;
