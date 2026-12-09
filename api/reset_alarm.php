<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/auth.php';

$user = require_login();
require_role(['admin', 'operator']);
verify_csrf();
$pdo  = get_db();

$deviceId = (int) ($_POST['device_id'] ?? 0);
$remarks  = trim((string) ($_POST['remarks'] ?? 'Alarm reset from CMS web dashboard by ' . $user['full_name']));

if ($deviceId > 0) {
    reset_device_alarm($pdo, $deviceId, 'reset_web', $user['id'], $remarks);
} else {
    $devices = $pdo->query("SELECT id FROM devices")->fetchAll();
    foreach ($devices as $d) {
        reset_device_alarm($pdo, (int)$d['id'], 'reset_web', $user['id'], $remarks);
    }
}

log_user_activity($pdo, $user['id'], 'ALARM_RESET', 'Alarm Control', $remarks);

echo json_encode(['ok' => true, 'message' => 'Alarm reset command queued for hardware and active incidents resolved.']);
