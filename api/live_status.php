<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

$pdo = get_db();
$settings = get_system_settings($pdo);
$timeoutSec = (int) ($settings['device_offline_timeout_sec'] ?? 15);

// Find any online devices whose last heartbeat exceeded the timeout, mark them offline, and create a notification
$stmtTimedOut = $pdo->prepare("
    SELECT id, device_name, device_code
    FROM devices
    WHERE status = 'online'
      AND (last_seen IS NULL OR TIMESTAMPDIFF(SECOND, last_seen, NOW()) > :timeout)
");
$stmtTimedOut->execute([':timeout' => $timeoutSec]);
$timedOutDevices = $stmtTimedOut->fetchAll();

foreach ($timedOutDevices as $td) {
    $pdo->prepare("UPDATE devices SET status = 'offline' WHERE id = :id")
        ->execute([':id' => $td['id']]);
    $pdo->prepare("
        INSERT INTO notifications (device_id, alert_type, severity, title, message)
        VALUES (:dev, 'device_offline', 'warning', :title, :msg)
    ")->execute([
        ':dev'   => $td['id'],
        ':title' => 'Device Offline: ' . $td['device_name'],
        ':msg'   => sprintf('Device %s (%s) has not sent a sensor heartbeat in over %d seconds.', $td['device_name'], $td['device_code'], $timeoutSec)
    ]);
}

// Latest reading across active devices
$latestSensor = $pdo->query("
    SELECT s.*, d.device_name, d.device_code, d.status AS device_status, d.alarm_active, d.last_seen,
           l.location_name, l.building, l.floor_level
    FROM sensor_logs s
    JOIN devices d ON d.id = s.device_id
    JOIN monitoring_locations l ON l.id = d.location_id
    ORDER BY s.id DESC
    LIMIT 1
")->fetch();

// Device summary
$devices = $pdo->query("
    SELECT d.*, l.location_name,
           TIMESTAMPDIFF(SECOND, d.last_seen, NOW()) AS seconds_ago
    FROM devices d
    JOIN monitoring_locations l ON l.id = d.location_id
    ORDER BY d.id ASC
")->fetchAll();

// Last 20 sensor readings for live Chart.js line chart
$recentReadings = array_reverse($pdo->query("
    SELECT smoke_value, temperature_c, COALESCE(humidity_pct, 0) AS humidity_pct,
           flame_detected, DATE_FORMAT(recorded_at, '%H:%i:%s') AS time_label
    FROM sensor_logs
    ORDER BY id DESC
    LIMIT 20
")->fetchAll());

// Counts and active incidents
$totalIncidents = (int) $pdo->query("SELECT COUNT(*) FROM fire_incidents")->fetchColumn();
$activeIncidents = $pdo->query("
    SELECT i.*, d.device_name, l.location_name
    FROM fire_incidents i
    JOIN devices d ON d.id = i.device_id
    JOIN monitoring_locations l ON l.id = i.location_id
    WHERE i.status IN ('active', 'acknowledged')
    ORDER BY i.started_at DESC
")->fetchAll();

// Recent unread notifications
$unreadNotifications = $pdo->query("
    SELECT * FROM notifications
    WHERE is_read = 0
    ORDER BY created_at DESC
    LIMIT 5
")->fetchAll();

$unreadCount = (int) $pdo->query("SELECT COUNT(*) FROM notifications WHERE is_read = 0")->fetchColumn();

echo json_encode([
    'ok'                   => true,
    'server_time'          => date('Y-m-d H:i:s'),
    'latest_sensor'        => $latestSensor ?: null,
    'devices'              => $devices,
    'chart_readings'       => $recentReadings,
    'total_incidents'      => $totalIncidents,
    'active_incidents'     => $activeIncidents,
    'alarm_triggered'      => count($activeIncidents) > 0,
    'unread_notifications' => $unreadNotifications,
    'unread_count'         => $unreadCount,
    'settings'             => $settings
]);
