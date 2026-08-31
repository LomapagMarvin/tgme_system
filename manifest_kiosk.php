<?php
/**
 * Dynamic PWA manifest for the public kiosk scanner.
 */
require 'config.php';
require 'includes/attendance_logic.php';

$k = $_GET['k'] ?? '';
$valid_token = get_kiosk_token($conn);

if (!hash_equals((string)$valid_token, (string)$k)) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Invalid kiosk token']);
    exit;
}

$settings = $conn->query("SELECT company_name FROM settings WHERE id=1")->fetch_assoc();
$company  = $settings['company_name'] ?? 'TGME';

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$base   = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
$root   = $scheme . '://' . $host . $base;

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$manifest = [
    'name'             => $company . ' – Attendance Kiosk',
    'short_name'       => 'TGME Kiosk',
    'description'      => 'QR code attendance scanner for ' . $company,
    'start_url'        => $root . '/kiosk.php?k=' . urlencode($k),
    'scope'            => $root . '/',
    'display'          => 'standalone',
    'orientation'      => 'portrait',
    'background_color' => '#1a1f3a',
    'theme_color'      => '#2e8b57',
    'icons'            => [
        [
            'src'     => $root . '/assets/img/logo.png',
            'sizes'   => '192x192',
            'type'    => 'image/png',
            'purpose' => 'any maskable',
        ],
        [
            'src'     => $root . '/assets/img/logo.png',
            'sizes'   => '512x512',
            'type'    => 'image/png',
            'purpose' => 'any maskable',
        ],
    ],
];

echo json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
