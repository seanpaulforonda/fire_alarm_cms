<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Manila');

function get_db(): PDO {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $host = '127.0.0.1';
    $db   = 'fire_alarm_cms';
    $user = 'root';
    $pass = '';
    $dsn  = "mysql:host={$host};dbname={$db};charset=utf8mb4";

    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    return $pdo;
}

function get_system_settings(PDO $pdo): array {
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings");
    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $out[$row['setting_key']] = $row['setting_value'];
    }
    return $out;
}

function log_user_activity(PDO $pdo, ?int $userId, string $actionType, string $moduleName, string $description): void {
    $stmt = $pdo->prepare("
        INSERT INTO user_activity_logs (user_id, action_type, module_name, description, ip_address)
        VALUES (:uid, :act, :mod, :desc, :ip)
    ");
    $stmt->execute([
        ':uid'  => $userId,
        ':act'  => $actionType,
        ':mod'  => $moduleName,
        ':desc' => $description,
        ':ip'   => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
    ]);
}

function reset_device_alarm(PDO $pdo, int $deviceId, string $actionSource, ?int $userId, string $remarks): void {
    // 1. Queue reset_alarm command for ESP8266/ESP32 and clear alarm_active
    $pdo->prepare("
        UPDATE devices
        SET alarm_active = 0,
            pending_command = :cmd
        WHERE id = :id
    ")->execute([
        ':cmd' => ($actionSource === 'reset_web') ? 'reset_alarm' : 'none',
        ':id'  => $deviceId
    ]);

    // 2. Resolve open incidents for this device
    $stmtOpen = $pdo->prepare("SELECT id FROM fire_incidents WHERE device_id = :dev AND status IN ('active', 'acknowledged')");
    $stmtOpen->execute([':dev' => $deviceId]);
    $incidents = $stmtOpen->fetchAll();

    $lastIncidentId = null;
    foreach ($incidents as $inc) {
        $lastIncidentId = (int) $inc['id'];
        $pdo->prepare("
            UPDATE fire_incidents
            SET status = 'resolved',
                resolved_by = :uid,
                resolved_at = NOW(),
                resolution_notes = COALESCE(resolution_notes, :notes)
            WHERE id = :id
        ")->execute([
            ':uid'   => $userId,
            ':notes' => $remarks,
            ':id'    => $lastIncidentId
        ]);
    }

    // 3. Record in alarm_logs
    $pdo->prepare("
        INSERT INTO alarm_logs (device_id, incident_id, alarm_action, buzzer_state, led_state, relay_state, triggered_by_user_id, remarks)
        VALUES (:dev, :inc, :act, 0, 'green', 0, :uid, :rem)
    ")->execute([
        ':dev' => $deviceId,
        ':inc' => $lastIncidentId,
        ':act' => $actionSource,
        ':uid' => $userId,
        ':rem' => $remarks
    ]);

    // 4. Create notification confirming reset
    $pdo->prepare("
        INSERT INTO notifications (incident_id, device_id, alert_type, severity, title, message)
        VALUES (:inc, :dev, 'alarm_reset', 'info', 'Fire Alarm Reset', :msg)
    ")->execute([
        ':inc' => $lastIncidentId,
        ':dev' => $deviceId,
        ':msg' => $remarks
    ]);
}

function h(?string $val): string {
    return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
}
