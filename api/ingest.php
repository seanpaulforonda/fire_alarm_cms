<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../config/db.php';

$pdo = get_db();
$settings = get_system_settings($pdo);

// 1. Merge GET, POST, and raw JSON body so any ESP8266/ESP32 format works
$rawBody = file_get_contents('php://input');
$jsonBody = [];
if (!empty($rawBody)) {
    $decoded = json_decode($rawBody, true);
    if (is_array($decoded)) {
        $jsonBody = $decoded;
    }
}
$input = array_merge($_GET, $_POST, $jsonBody);

// Helper to extract the first matching alias
function pick_val(array $source, array $keys, $default = null) {
    foreach ($keys as $k) {
        if (array_key_exists($k, $source) && $source[$k] !== '') {
            return $source[$k];
        }
    }
    return $default;
}

// 2. Identify the device (defaults to ARD-NODE-01 if hardware team omits device_code)
$deviceCode = (string) pick_val($input, ['device_code', 'device', 'node', 'id', 'dev'], 'ARD-NODE-01');
$apiToken   = (string) pick_val($input, ['api_token', 'token', 'key'], '');

$stmt = $pdo->prepare("SELECT * FROM devices WHERE device_code = :code LIMIT 1");
$stmt->execute([':code' => $deviceCode]);
$device = $stmt->fetch();

if (!$device) {
    $stmt = $pdo->query("SELECT * FROM devices ORDER BY id ASC LIMIT 1");
    $device = $stmt->fetch();
}

if (!$device) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'No device registered in CMS']);
    exit;
}

if (($settings['require_api_token'] ?? '0') === '1' && $apiToken !== $device['api_token']) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Invalid API token']);
    exit;
}

$deviceId   = (int) $device['id'];
$locationId = (int) $device['location_id'];

// 3. Handle physical push-button reset sent from Arduino
$hwReset = pick_val($input, ['reset', 'button_reset', 'alarm_reset', 'btn_reset'], 0);
if ((int)$hwReset === 1 || strtolower((string)$hwReset) === 'true') {
    reset_device_alarm($pdo, $deviceId, 'reset_button', null, 'Physical push button pressed on Arduino prototype');
    echo json_encode([
        'ok'      => true,
        'alarm'   => 0,
        'buzzer'  => 0,
        'relay'   => 0,
        'led'     => 'GREEN',
        'command' => 'RESET',
        'message' => 'Alarm reset via physical push button'
    ]);
    exit;
}

// 4. Parse sensor readings using flexible aliases
$smokeVal = (float) pick_val($input, ['smoke', 'mq2', 'smoke_value', 'gas', 'ppm'], 0.0);
$tempVal  = (float) pick_val($input, ['temp', 'temperature', 'temperature_c', 'dht_temp', 't'], 0.0);
$humVal   = pick_val($input, ['humidity', 'hum', 'dht_hum', 'h'], null);
$humVal   = ($humVal !== null) ? (float) $humVal : null;

// Support both active-high and active-low digital (0/1) and analog (0-1023) flame sensors safely
$flameActiveLow = (int) ($settings['flame_active_low'] ?? 0);
$flameRawInput  = pick_val($input, ['flame', 'flame_detected', 'fire', 'ir', 'flame_sensor'], null);

if ($flameRawInput === null) {
    // No flame parameter was sent in this request: default to clear (no flame)
    $flameRawInt   = ($flameActiveLow === 1) ? 1 : 0;
    $flameDetected = 0;
} elseif (!is_numeric($flameRawInput)) {
    $isTrueWord    = in_array(strtolower((string)$flameRawInput), ['true', 'detected', 'yes', 'on', 'fire'], true);
    $flameRawInt   = $isTrueWord ? 1 : 0;
    $flameDetected = $isTrueWord ? 1 : 0;
} else {
    $flameRawInt = (int) $flameRawInput;
    if ($flameRawInt <= 1) {
        // Digital pin (0 or 1)
        $flameDetected = ($flameActiveLow === 1) ? (($flameRawInt === 0) ? 1 : 0) : (($flameRawInt === 1) ? 1 : 0);
    } else {
        // Analog pin (2 to 1023): active-low sensors drop below 400 when flame is present; active-high rise above 600
        $flameDetected = ($flameActiveLow === 1) ? (($flameRawInt < 400) ? 1 : 0) : (($flameRawInt > 600) ? 1 : 0);
    }
}

// Optional explicit hardware alarm flag if Arduino evaluates locally
$hwAlarmFlag = (int) pick_val($input, ['alarm', 'fire_alarm', 'buzzer', 'triggered'], 0);

// 5. Evaluate readings against database thresholds
$smokeWarn   = (float) ($settings['smoke_warning_threshold'] ?? 200);
$smokeDanger = (float) ($settings['smoke_danger_threshold'] ?? 400);
$tempWarn    = (float) ($settings['temp_warning_threshold'] ?? 35.0);
$tempDanger  = (float) ($settings['temp_danger_threshold'] ?? 40.0);
$cooldownSec = max(0, (int) ($settings['auto_incident_cooldown_sec'] ?? 30));

$evalStatus = 'normal';
$triggers   = [];

if ($flameDetected === 1) {
    $evalStatus = 'danger';
    $triggers[] = 'flame';
}
if ($smokeVal >= $smokeDanger) {
    $evalStatus = 'danger';
    $triggers[] = 'smoke';
} elseif ($smokeVal >= $smokeWarn && $evalStatus !== 'danger') {
    $evalStatus = 'warning';
}

if ($tempVal >= $tempDanger) {
    $evalStatus = 'danger';
    $triggers[] = 'temperature';
} elseif ($tempVal >= $tempWarn && $evalStatus !== 'danger') {
    $evalStatus = 'warning';
}

if ($hwAlarmFlag === 1 && $evalStatus !== 'danger') {
    $evalStatus = 'danger';
    $triggers[] = 'hardware_override';
}

$hwState = strtoupper((string) pick_val($input, ['state'], ''));
if ($evalStatus === 'normal' && in_array($hwState, ['HEAT_WARN', 'SMOKE_WARN'], true)) {
    $evalStatus = 'warning';
}

// 6. Check if a web admin queued a remote reset or test trigger command
$pendingCommand = $device['pending_command'];
$commandToSend  = 'NONE';

if ($pendingCommand === 'reset_alarm') {
    $commandToSend = 'RESET';
    $pdo->prepare("UPDATE devices SET pending_command = 'none', alarm_active = 0 WHERE id = :id")
        ->execute([':id' => $deviceId]);
    $evalStatus = 'normal';
} elseif ($pendingCommand === 'trigger_alarm') {
    $commandToSend = 'ALARM';
    $pdo->prepare("UPDATE devices SET pending_command = 'none', alarm_active = 1 WHERE id = :id")
        ->execute([':id' => $deviceId]);
    $evalStatus = 'danger';
    if (empty($triggers)) {
        $triggers[] = 'manual';
    }
}

// Check if an alarm reset happened within auto_incident_cooldown_sec so lingering smoke does not immediately re-trigger
if ($cooldownSec > 0 && $evalStatus === 'danger' && $commandToSend !== 'ALARM') {
    $stmtCooldown = $pdo->prepare("
        SELECT id FROM alarm_logs
        WHERE device_id = :dev
          AND alarm_action IN ('reset_web', 'reset_button')
          AND TIMESTAMPDIFF(SECOND, logged_at, NOW()) < :cd
        ORDER BY id DESC LIMIT 1
    ");
    $stmtCooldown->execute([':dev' => $deviceId, ':cd' => $cooldownSec]);
    if ($stmtCooldown->fetch()) {
        $evalStatus = 'warning';
        $commandToSend = 'RESET';
    }
}

// 7. Insert into sensor_logs
$stmtLog = $pdo->prepare("
    INSERT INTO sensor_logs (device_id, smoke_value, flame_detected, flame_raw, temperature_c, humidity_pct, evaluation_status, raw_payload)
    VALUES (:dev, :smoke, :flame, :flame_raw, :temp, :hum, :status, :raw)
");
$stmtLog->execute([
    ':dev'       => $deviceId,
    ':smoke'     => $smokeVal,
    ':flame'     => $flameDetected,
    ':flame_raw' => $flameRawInt,
    ':temp'      => $tempVal,
    ':hum'       => $humVal,
    ':status'    => $evalStatus,
    ':raw'       => substr((string)json_encode($input), 0, 1000)
]);

// 8. Update device heartbeat
$clientIp = $_SERVER['REMOTE_ADDR'] ?? null;
$newAlarmState = ($evalStatus === 'danger') ? 1 : (int) $device['alarm_active'];
if ($commandToSend === 'RESET') {
    $newAlarmState = 0;
} elseif ($commandToSend === 'ALARM') {
    $newAlarmState = 1;
}

$pdo->prepare("
    UPDATE devices
    SET last_seen = NOW(),
        status = 'online',
        ip_address = COALESCE(:ip, ip_address),
        alarm_active = :alarm
    WHERE id = :id
")->execute([
    ':ip'    => $clientIp,
    ':alarm' => $newAlarmState,
    ':id'    => $deviceId
]);

// 9. Automatic Fire Incident, Alarm Log, and Notification creation when danger is detected
$activeIncidentId = null;
if ($evalStatus === 'danger' && $commandToSend !== 'RESET') {
    $triggerSource = count($triggers) > 1 ? 'multi_sensor' : ($triggers[0] ?? 'hardware_override');

    // Check if there is already an open incident for this device
    $stmtOpen = $pdo->prepare("
        SELECT id, peak_smoke, peak_temperature
        FROM fire_incidents
        WHERE device_id = :dev AND status IN ('active', 'acknowledged')
        ORDER BY started_at DESC LIMIT 1
    ");
    $stmtOpen->execute([':dev' => $deviceId]);
    $openIncident = $stmtOpen->fetch();

    if ($openIncident) {
        $activeIncidentId = (int) $openIncident['id'];
        // Update peak values on the active incident
        $pdo->prepare("
            UPDATE fire_incidents
            SET peak_smoke = GREATEST(peak_smoke, :smoke),
                peak_temperature = GREATEST(peak_temperature, :temp),
                flame_state = GREATEST(flame_state, :flame)
            WHERE id = :id
        ")->execute([
            ':smoke' => $smokeVal,
            ':temp'  => $tempVal,
            ':flame' => $flameDetected,
            ':id'    => $activeIncidentId
        ]);
    } else {
        // Create new fire incident
        $stmtInc = $pdo->prepare("
            INSERT INTO fire_incidents (device_id, location_id, trigger_source, severity, peak_smoke, peak_temperature, flame_state, status)
            VALUES (:dev, :loc, :src, 'critical', :smoke, :temp, :flame, 'active')
        ");
        $stmtInc->execute([
            ':dev'   => $deviceId,
            ':loc'   => $locationId,
            ':src'   => $triggerSource,
            ':smoke' => $smokeVal,
            ':temp'  => $tempVal,
            ':flame' => $flameDetected
        ]);
        $activeIncidentId = (int) $pdo->lastInsertId();

        // Log alarm activation
        $pdo->prepare("
            INSERT INTO alarm_logs (device_id, incident_id, alarm_action, buzzer_state, led_state, relay_state, remarks)
            VALUES (:dev, :inc, 'activated', 1, 'red', 1, :rem)
        ")->execute([
            ':dev' => $deviceId,
            ':inc' => $activeIncidentId,
            ':rem' => sprintf('Auto-triggered by %s (Smoke: %.1f, Temp: %.1f°C, Flame: %d)', $triggerSource, $smokeVal, $tempVal, $flameDetected)
        ]);

        // Generate emergency notification
        $title = 'EMERGENCY: Fire Alarm Triggered (' . strtoupper($triggerSource) . ')';
        $msg   = sprintf(
            'Device %s detected dangerous conditions. Smoke: %.1f, Temp: %.1f°C, Flame: %s.',
            $device['device_name'],
            $smokeVal,
            $tempVal,
            $flameDetected ? 'DETECTED' : 'None'
        );
        $pdo->prepare("
            INSERT INTO notifications (incident_id, device_id, alert_type, severity, title, message)
            VALUES (:inc, :dev, 'fire_alert', 'danger', :title, :msg)
        ")->execute([
            ':inc'   => $activeIncidentId,
            ':dev'   => $deviceId,
            ':title' => $title,
            ':msg'   => $msg
        ]);
    }
} elseif ($evalStatus === 'warning' && $commandToSend !== 'RESET') {
    // Warning notification throttled to at most once every 60 seconds
    $stmtRecentWarn = $pdo->prepare("
        SELECT id FROM notifications
        WHERE device_id = :dev AND severity = 'warning' AND created_at >= (NOW() - INTERVAL 60 SECOND)
        LIMIT 1
    ");
    $stmtRecentWarn->execute([':dev' => $deviceId]);
    if (!$stmtRecentWarn->fetch()) {
        $alertType = ($tempVal >= $tempWarn || $hwState === 'HEAT_WARN') ? 'high_temp' : 'smoke_warning';
        $pdo->prepare("
            INSERT INTO notifications (device_id, alert_type, severity, title, message)
            VALUES (:dev, :type, 'warning', :title, :msg)
        ")->execute([
            ':dev'   => $deviceId,
            ':type'  => $alertType,
            ':title' => 'Warning Threshold Exceeded on ' . $device['device_name'],
            ':msg'   => sprintf('Elevated readings recorded. Smoke: %.1f, Temperature: %.1f°C.', $smokeVal, $tempVal)
        ]);
    }
}

// 10. Determine LED and Buzzer state to report back to Arduino
$ledColor = 'GREEN';
if ($newAlarmState === 1 || $evalStatus === 'danger') {
    $ledColor = 'RED';
} elseif ($evalStatus === 'warning') {
    $ledColor = 'YELLOW';
}

echo json_encode([
    'ok'              => true,
    'device_code'     => $device['device_code'],
    'status'          => $evalStatus,
    'alarm'           => $newAlarmState,
    'buzzer'          => $newAlarmState,
    'relay'           => $newAlarmState,
    'led'             => $ledColor,
    'command'         => $commandToSend,
    'incident_id'     => $activeIncidentId,
    'thresholds'      => [
        'smoke_warn'   => $smokeWarn,
        'smoke_danger' => $smokeDanger,
        'temp_warn'    => $tempWarn,
        'temp_danger'  => $tempDanger
    ]
]);
