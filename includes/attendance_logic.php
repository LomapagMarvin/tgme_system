<?php
function record_scan($conn, $token) {
    $token = trim($token);
    if ($token === '') {
        return ['ok' => false, 'message' => 'No QR token received.'];
    }

    $stmt = $conn->prepare('SELECT id, emp_no, first_name, last_name FROM employees WHERE qr_token = ? AND status = "Active"');
    $stmt->bind_param('s', $token);
    $stmt->execute();
    $emp = $stmt->get_result()->fetch_assoc();

    if (!$emp) {
        return ['ok' => false, 'message' => 'QR code not recognized or employee is inactive.'];
    }

    $today = date('Y-m-d');
    $now_time = date('H:i:s');
    $now_label = date('h:i:s A');

    $settings = $conn->query('SELECT * FROM settings WHERE id = 1')->fetch_assoc();
    $grace = (int)($settings['grace_minutes'] ?? 10);
    $break_minutes = (int)($settings['break_minutes'] ?? 60);
    $work_start = $settings['work_start_time'] ?? '08:00:00';

    $stmt = $conn->prepare('SELECT * FROM attendance WHERE emp_id = ? AND att_date = ?');
    $stmt->bind_param('is', $emp['id'], $today);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    $name = $emp['last_name'] . ', ' . $emp['first_name'];

    if (!$row) {
        // TIME IN //
        $late_cutoff = date('H:i:s', strtotime($work_start) + $grace * 60);
        $status = ($now_time > $late_cutoff) ? 'Late' : 'Present';

        $late_minutes = 0;
        if ($status === 'Late') {
            $late_minutes = max(0, round((strtotime($now_time) - strtotime($work_start)) / 60));
        }

        $stmt = $conn->prepare('INSERT INTO attendance (emp_id, att_date, time_in, status, late_minutes) VALUES (?, ?, ?, ?, ?)');
        $stmt->bind_param('isssi', $emp['id'], $today, $now_time, $status, $late_minutes);
        $stmt->execute();

        $late_note = $status === 'Late' ? " (LATE, {$late_minutes} min)" : '';
        return [
            'ok' => true,
            'action' => 'time_in',
            'message' => "$name timed IN at $now_label" . $late_note,
            'name' => $name, 'status' => $status
        ];
    } elseif (!$row['time_out']) {
        // TIME OUT //
        $seconds = strtotime($today . ' ' . $now_time) - strtotime($today . ' ' . $row['time_in']);
        $hours = max(0, ($seconds / 3600) - ($break_minutes / 60));
        $hours = round($hours, 2);

        $stmt = $conn->prepare('UPDATE attendance SET time_out = ?, hours_worked = ? WHERE id = ?');
        $stmt->bind_param('sdi', $now_time, $hours, $row['id']);
        $stmt->execute();

        return [
            'ok' => true,
            'action' => 'time_out',
            'message' => "$name timed OUT at $now_label ($hours hrs worked)",
            'name' => $name
        ];
    } else {
        return ['ok' => false, 'message' => "$name has already timed in and out for today."];
    }
}

// Returns today's list of time-in/time-out events, most recent first. //
function get_todays_scans($conn) {
    $today = date('Y-m-d');
    $sql = "SELECT e.last_name, e.first_name, a.time_in, a.time_out
            FROM attendance a
            JOIN employees e ON e.id = a.emp_id
            WHERE a.att_date = ? AND (a.time_in IS NOT NULL OR a.time_out IS NOT NULL)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('s', $today);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $events = [];
    foreach ($rows as $r) {
        $name = $r['last_name'] . ', ' . $r['first_name'];
        if ($r['time_in']) {
            $events[] = ['name' => $name, 'type' => 'Time In', 'time' => $r['time_in']];
        }
        if ($r['time_out']) {
            $events[] = ['name' => $name, 'type' => 'Time Out', 'time' => $r['time_out']];
        }
    }
    usort($events, fn($a, $b) => strcmp($b['time'], $a['time']));
    foreach ($events as &$e) {
        $e['time_label'] = date('h:i A', strtotime($e['time']));
    }
    return array_slice($events, 0, 20);
}

// Fetches (and lazily creates) the kiosk access token stored in settings. //
function get_kiosk_token($conn) {
    // Auto-add column if missing (older databases)
    $col = @$conn->query("SHOW COLUMNS FROM settings LIKE 'kiosk_token'");
    if ($col && $col->num_rows === 0) {
        $conn->query("ALTER TABLE settings ADD COLUMN kiosk_token VARCHAR(64) DEFAULT NULL");
    }

    $row = $conn->query("SELECT kiosk_token FROM settings WHERE id = 1")->fetch_assoc();
    if (!empty($row['kiosk_token'])) {
        return $row['kiosk_token'];
    }
    $token = bin2hex(random_bytes(16));
    $stmt = $conn->prepare("UPDATE settings SET kiosk_token = ? WHERE id = 1");
    $stmt->bind_param('s', $token);
    $stmt->execute();
    return $token;
}