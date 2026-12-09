# Fire Detection and Alarm System CMS Roadmap and Build Guide

Official Project Title: Design and Development of an Arduino-Based Fire Detection and Alarm System with Web-Based Content Management, Real-Time Monitoring, and Automated Emergency Notification

Target Platform: PHP 8.2, MySQL (MariaDB), Apache (XAMPP), Bootstrap 5, Chart.js, Vanilla JavaScript
Difficulty: Difficult | Group Size: 10 to 20 Members
Integration Dates: December 5 and December 6

> Educational Prototype Notice: This project is an educational prototype and is not a certified life-safety fire alarm. Actual buildings require approved fire detection and alarm equipment.

---

## Phase 1: Environment prerequisites and XAMPP setup

Follow these steps to prepare your local server and database environment before writing code.

### 1.1 Verify XAMPP installation and PHP 8.2
1. Open the XAMPP Control Panel (`C:\xampp\xampp-control.exe`) as Administrator.
2. Click Start next to Apache and MySQL. Verify both module labels turn green and show active ports (Apache on port `80` or `8080`, MySQL on port `3306`).
3. Open Command Prompt or PowerShell and check the PHP version:
   ```powershell
   C:\xampp\php\php.exe -v
   ```
   Confirm the output shows `PHP 8.2.x`.
4. Enable required PHP extensions in `C:\xampp\php\php.ini`. Open `php.ini` in Notepad, press `Ctrl+F` to find each line below, and delete the semicolon (`;`) at the start of the line if one is there (a semicolon comments out the line):
   ```ini
   extension=pdo_mysql
   extension=mysqli
   extension=mbstring
   extension=openssl
   extension=curl
   ```
5. Set the timezone in `C:\xampp\php\php.ini` so all sensor logs and incident timestamps match local time:
   ```ini
   date.timezone = "Asia/Manila"
   ```
   Restart Apache in the XAMPP Control Panel after saving `php.ini`.

### 1.2 Configure Apache and firewall for December 5/6 local Wi-Fi access
During hardware integration, the ESP8266 or ESP32 will send HTTP requests to your laptop over a mobile hotspot or local Wi-Fi router. Windows Firewall blocks incoming port `80` connections by default.

1. Open PowerShell as Administrator and run this command to allow incoming HTTP requests on port `80` across private and public local networks:
   ```powershell
   New-NetFirewallRule -DisplayName "XAMPP Apache Fire Alarm CMS" -Direction Inbound -LocalPort 80 -Protocol TCP -Action Allow
   ```
2. Find your laptop's local Wi-Fi IPv4 address:
   ```powershell
   ipconfig
   ```
   Look under `Wireless LAN adapter Wi-Fi` for `IPv4 Address` (for example, `192.168.1.105` or `192.168.43.100`). The Arduino team will point their ESP8266/ESP32 HTTP client to `http://<YOUR_IPV4_ADDRESS>/fire_alarm_cms/api/ingest.php`.

---

## Phase 2: Project directory structure and core configuration

Create the project folder at `C:\xampp\htdocs\fire_alarm_cms` with a flat, modular file structure so every required CMS module has its own dedicated page and logic.

### 2.1 Folder hierarchy
Create the following folders and files inside `C:\xampp\htdocs\fire_alarm_cms\`:

```text
C:\xampp\htdocs\fire_alarm_cms\
├── CMS_ROADMAP.md
├── index.php                       (Redirects to dashboard.php or login.php)
├── login.php                       (Module 1: Login interface)
├── logout.php                      (Session destruction and activity log)
├── dashboard.php                   (Module 2: Dashboard and Analytics)
├── devices.php                     (Module 3: Device Management)
├── sensors.php                     (Module 4: Sensor Monitoring)
├── incidents.php                   (Module 5: Fire Incident Management)
├── alarms.php                      (Module 6: Alarm History and Logs)
├── temperature.php                 (Module 7: Temperature Monitoring)
├── notifications.php               (Module 8: Notifications and Alerts)
├── locations.php                   (Module 9: Monitoring Location Management)
├── reports.php                     (Module 10: Reports and Analytics)
├── settings.php                    (Module 11: System Settings)
├── activity_logs.php               (Module 12: User Activity Logs)
├── users.php                       (Module 1: User Management - Create, Read, Update, Delete [CRUD])
├── simulator.php                   (Software testing tool for fake sensor data)
├── config\
│   ├── db.php                      (PHP Data Objects [PDO] database connection and helper functions)
│   └── auth.php                    (Login session check, user role check, form security token [CSRF], activity logger)
├── includes\
│   ├── header.php                  (Bootstrap 5 head, CSRF meta tag, global alarm banner, audio alert)
│   ├── sidebar.php                 (Navigation menu for all 12 modules)
│   └── footer.php                  (Bootstrap JS, Chart.js, live polling script)
├── api\
│   ├── ingest.php                  (Hardware endpoint: receives sensor readings, returns commands)
│   ├── live_status.php             (Frontend endpoint: returns JSON for dashboard polling)
│   ├── reset_alarm.php             (Hardware & UI endpoint: queues or executes alarm reset)
│   └── mark_notification.php       (Frontend endpoint: marks one or all alerts as read)
├── assets\
│   ├── css\
│   │   └── custom.css              (Status badges, blinking alarm banner, print styles)
│   ├── js\
│   │   └── app.js                  (2-second fetch polling, Chart.js updater, Web Audio siren)
│   └── vendor\                     (Local copies of Bootstrap 5 and Chart.js for offline demo)
│       ├── bootstrap.min.css
│       ├── bootstrap.bundle.min.js
│       └── chart.umd.min.js
└── database\
    └── schema.sql                  (Complete SQL script to create all tables and default starter data)
```

### 2.2 Download offline frontend libraries
Because December 5/6 integration may happen in a classroom or lab with a local router that has no internet access, download the CSS and JS libraries locally into `assets/vendor/`:

```powershell
New-Item -ItemType Directory -Force -Path "C:\xampp\htdocs\fire_alarm_cms\assets\vendor"
Invoke-WebRequest -Uri "https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" -OutFile "C:\xampp\htdocs\fire_alarm_cms\assets\vendor\bootstrap.min.css"
Invoke-WebRequest -Uri "https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" -OutFile "C:\xampp\htdocs\fire_alarm_cms\assets\vendor\bootstrap.bundle.min.js"
Invoke-WebRequest -Uri "https://cdn.jsdelivr.net/npm/chart.js@4.4.2/dist/chart.umd.min.js" -OutFile "C:\xampp\htdocs\fire_alarm_cms\assets\vendor\chart.umd.min.js"
```

---

## Phase 3: MySQL database schema (8 required tables + activity logs)

The project guidelines list 8 required database tables in Section 7 (`users`, `devices`, `sensor_logs`, `fire_incidents`, `alarm_logs`, `notifications`, `monitoring_locations`, `system_settings`) and require Module 12 (`User Activity Logs`). Including the `user_activity_logs` table satisfies both Section 5 (Module 12) and Section 7.

Save the SQL script below to `C:\xampp\htdocs\fire_alarm_cms\database\schema.sql`. To load it into MySQL: open `http://localhost/phpmyadmin` in your browser, click the **Import** tab at the top, click **Choose File** and select your `schema.sql` file, then scroll down and click **Import** (or **Go**).

### 3.1 Complete `database/schema.sql`

```sql
CREATE DATABASE IF NOT EXISTS fire_alarm_cms
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE fire_alarm_cms;

-- 1. monitoring_locations (Module 9)
CREATE TABLE monitoring_locations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    location_name VARCHAR(100) NOT NULL,
    building VARCHAR(100) NOT NULL DEFAULT 'Main Building',
    floor_level VARCHAR(50) NOT NULL DEFAULT 'Ground Floor',
    room_number VARCHAR(50) DEFAULT NULL,
    description TEXT DEFAULT NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. users (Module 1)
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(120) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'operator', 'viewer') NOT NULL DEFAULT 'operator',
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    last_login DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 3. devices (Module 3)
-- Includes alarm_active and pending_command columns so the web dashboard can send reset or test commands back to the ESP8266/ESP32
CREATE TABLE devices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    device_code VARCHAR(50) NOT NULL UNIQUE,
    device_name VARCHAR(100) NOT NULL,
    api_token VARCHAR(64) NOT NULL,
    controller_type VARCHAR(50) NOT NULL DEFAULT 'Arduino + ESP8266/ESP32',
    location_id INT NOT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    mac_address VARCHAR(30) DEFAULT NULL,
    alarm_active TINYINT(1) NOT NULL DEFAULT 0,
    pending_command ENUM('none', 'reset_alarm', 'trigger_alarm') NOT NULL DEFAULT 'none',
    last_seen DATETIME DEFAULT NULL,
    status ENUM('online', 'offline', 'maintenance') NOT NULL DEFAULT 'offline',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_devices_location FOREIGN KEY (location_id)
        REFERENCES monitoring_locations(id) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 4. sensor_logs (Module 4 & Module 7)
-- Stores raw and normalized readings from MQ-2, Flame Sensor, and DHT22
CREATE TABLE sensor_logs (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    device_id INT NOT NULL,
    smoke_value DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    flame_detected TINYINT(1) NOT NULL DEFAULT 0,
    flame_raw INT DEFAULT NULL,
    temperature_c DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    humidity_pct DECIMAL(5,2) DEFAULT NULL,
    evaluation_status ENUM('normal', 'warning', 'danger') NOT NULL DEFAULT 'normal',
    raw_payload TEXT DEFAULT NULL,
    recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_sensor_device_time (device_id, recorded_at),
    INDEX idx_sensor_recorded_at (recorded_at),
    CONSTRAINT fk_sensor_logs_device FOREIGN KEY (device_id)
        REFERENCES devices(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 5. fire_incidents (Module 5)
CREATE TABLE fire_incidents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    device_id INT NOT NULL,
    location_id INT NOT NULL,
    trigger_source ENUM('smoke', 'flame', 'temperature', 'multi_sensor', 'hardware_override', 'manual') NOT NULL,
    severity ENUM('warning', 'critical') NOT NULL DEFAULT 'critical',
    peak_smoke DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    peak_temperature DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    flame_state TINYINT(1) NOT NULL DEFAULT 0,
    status ENUM('active', 'acknowledged', 'resolved', 'false_alarm') NOT NULL DEFAULT 'active',
    acknowledged_by INT DEFAULT NULL,
    resolved_by INT DEFAULT NULL,
    resolution_notes TEXT DEFAULT NULL,
    started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    acknowledged_at DATETIME DEFAULT NULL,
    resolved_at DATETIME DEFAULT NULL,
    INDEX idx_incident_status (status),
    INDEX idx_incident_started (started_at),
    CONSTRAINT fk_incidents_device FOREIGN KEY (device_id)
        REFERENCES devices(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_incidents_location FOREIGN KEY (location_id)
        REFERENCES monitoring_locations(id) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_incidents_ack_user FOREIGN KEY (acknowledged_by)
        REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_incidents_res_user FOREIGN KEY (resolved_by)
        REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 6. alarm_logs (Module 6)
CREATE TABLE alarm_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    device_id INT NOT NULL,
    incident_id INT DEFAULT NULL,
    alarm_action ENUM('activated', 'reset_web', 'reset_button', 'silenced', 'test_triggered') NOT NULL,
    buzzer_state TINYINT(1) NOT NULL DEFAULT 0,
    led_state ENUM('green', 'yellow', 'red', 'off') NOT NULL DEFAULT 'green',
    relay_state TINYINT(1) NOT NULL DEFAULT 0,
    triggered_by_user_id INT DEFAULT NULL,
    remarks VARCHAR(255) DEFAULT NULL,
    logged_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_alarm_logged_at (logged_at),
    CONSTRAINT fk_alarm_device FOREIGN KEY (device_id)
        REFERENCES devices(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_alarm_incident FOREIGN KEY (incident_id)
        REFERENCES fire_incidents(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_alarm_user FOREIGN KEY (triggered_by_user_id)
        REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 7. notifications (Module 8)
CREATE TABLE notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    incident_id INT DEFAULT NULL,
    device_id INT DEFAULT NULL,
    alert_type ENUM('fire_alert', 'high_temp', 'smoke_warning', 'device_offline', 'alarm_reset', 'system') NOT NULL,
    severity ENUM('info', 'warning', 'danger') NOT NULL DEFAULT 'danger',
    title VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    read_by INT DEFAULT NULL,
    read_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_notif_unread (is_read, created_at),
    CONSTRAINT fk_notif_incident FOREIGN KEY (incident_id)
        REFERENCES fire_incidents(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_notif_device FOREIGN KEY (device_id)
        REFERENCES devices(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_notif_read_user FOREIGN KEY (read_by)
        REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 8. system_settings (Module 11)
CREATE TABLE system_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) NOT NULL UNIQUE,
    setting_value VARCHAR(255) NOT NULL,
    setting_group VARCHAR(50) NOT NULL DEFAULT 'general',
    description VARCHAR(255) DEFAULT NULL,
    updated_by INT DEFAULT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_settings_user FOREIGN KEY (updated_by)
        REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- 9. user_activity_logs (Module 12)
CREATE TABLE user_activity_logs (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    action_type VARCHAR(50) NOT NULL,
    module_name VARCHAR(50) NOT NULL,
    description TEXT NOT NULL,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_activity_created (created_at),
    CONSTRAINT fk_activity_user FOREIGN KEY (user_id)
        REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

-- Default Seed Data
INSERT INTO monitoring_locations (location_name, building, floor_level, room_number, description) VALUES
('Main Server & Control Room', 'Engineering Building', '2nd Floor', 'Room 204', 'Primary prototype testing zone');

-- Default Admin Account: username = admin, password = admin123
INSERT INTO users (full_name, username, email, password_hash, role, status) VALUES
('System Administrator', 'admin', 'admin@firecms.local', '$2y$10$PGnotEwhkTGuvBBdBlnpduOItUDcNhbNemypUVpADcCTBNYXOY0BK', 'admin', 'active');

INSERT INTO devices (device_code, device_name, api_token, controller_type, location_id, status) VALUES
('ARD-NODE-01', 'Main Fire Detection Prototype', 'FIRE_CMS_SECRET_2026', 'Arduino Mega/Uno + ESP8266', 1, 'offline');

INSERT INTO system_settings (setting_key, setting_value, setting_group, description) VALUES
('smoke_warning_threshold', '300', 'thresholds', 'MQ-2 analog/PPM level for Yellow Warning LED'),
('smoke_danger_threshold', '450', 'thresholds', 'MQ-2 analog/PPM level that triggers Fire Alarm'),
('temp_warning_threshold', '40.0', 'thresholds', 'DHT22 temperature (Celsius) for warning alert'),
('temp_danger_threshold', '50.0', 'thresholds', 'DHT22 temperature (Celsius) that triggers Fire Alarm'),
('flame_active_low', '0', 'hardware', 'Set to 1 if Arduino sends raw active-low pin (0 = fire), or 0 if normalized (1 = fire)'),
('device_offline_timeout_sec', '15', 'hardware', 'Seconds without heartbeat before device shows Offline'),
('require_api_token', '0', 'hardware', 'Set to 0 during Dec 5/6 lab integration for easy testing; 1 to enforce token'),
('sound_alert_enabled', '1', 'notifications', 'Play browser siren audio when an active fire incident occurs'),
('auto_incident_cooldown_sec', '30', 'thresholds', 'Minimum seconds after an alarm reset before auto-triggering a new incident');
```

---

## Phase 4: Flexible hardware-to-CMS API architecture

You do not know the hardware team's exact sensor calibration, parameter names, or HTTP method (GET vs POST vs JSON) yet. This API design solves that problem so you will not need to rewrite your backend on December 5 or 6.

### 4.1 How the hardware adapter works (`api/ingest.php`)
1. **Accepts GET, POST, or JSON data**: Reads JSON body (`php://input`), URL query strings (`$_GET`), and form data (`$_POST`) at the same time. Whether the Arduino team uses `HTTPClient` with `GET /api/ingest.php?smoke=420&temp=36.5&flame=1` or `POST` with a JSON payload, both work immediately.
2. **Accepts different sensor variable names**: Hardware teams often name variables differently (`smoke` vs `mq2` vs `gas`, `temp` vs `temperature` vs `dht_temp`, `flame` vs `fire` vs `ir`). The script checks a list of common aliases for each sensor.
3. **Setting to flip inverted flame sensor readings (`0` vs `1`)**: Many Arduino flame sensor modules output `LOW` (`0` digital, or `< 400` analog) when flame is detected and `HIGH` (`1` digital, or `> 700` analog) when clear. Instead of editing Arduino code or PHP code on December 5, you can flip `flame_active_low` between `0` and `1` inside Module 11 (System Settings). If the request omits a flame parameter completely, the script safely defaults to "no flame".
4. **Server-side threshold check + hardware override + reset cooldown**:
   - The CMS compares `smoke_value` and `temperature_c` against `system_settings` thresholds in the database.
   - If the Arduino team already wrote threshold logic in their sketch and sends `alarm=1` or `fire_detected=1`, the CMS honors that hardware override and triggers an incident even if raw numbers are below database thresholds.
   - If an operator resets the alarm while smoke or heat is still clearing around the sensor, `auto_incident_cooldown_sec` (default `30` seconds) prevents the next poll from immediately re-triggering a duplicate fire incident during that cooldown window.
   - If the physical push button on the enclosure is pressed and the Arduino sends `reset=1` or `button_reset=1`, the CMS resolves active incidents, logs `reset_button` in `alarm_logs`, and clears the alarm state.
5. **Sending commands back in the HTTP reply**: Every time the ESP8266/ESP32 sends sensor readings to `api/ingest.php`, the PHP script replies with a JSON message. This reply tells the Arduino whether the alarm should turn on (`"alarm": 1`), whether an admin clicked "Reset Alarm" (`"command": "RESET"`) or "Test Alarm" (`"command": "ALARM"`) on the website, and what the current danger thresholds are.

### 4.2 Complete `api/ingest.php` code

```php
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
$smokeWarn   = (float) ($settings['smoke_warning_threshold'] ?? 300);
$smokeDanger = (float) ($settings['smoke_danger_threshold'] ?? 450);
$tempWarn    = (float) ($settings['temp_warning_threshold'] ?? 40.0);
$tempDanger  = (float) ($settings['temp_danger_threshold'] ?? 50.0);
$cooldownSec = (int) ($settings['auto_incident_cooldown_sec'] ?? 30);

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
if ($evalStatus === 'danger' && $commandToSend !== 'ALARM') {
    $stmtCooldown = $pdo->prepare("
        SELECT id FROM alarm_logs
        WHERE device_id = :dev
          AND alarm_action IN ('reset_web', 'reset_button')
          AND logged_at >= (NOW() - INTERVAL :cd SECOND)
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
} elseif ($evalStatus === 'warning') {
    // Warning notification throttled to at most once every 60 seconds
    $stmtRecentWarn = $pdo->prepare("
        SELECT id FROM notifications
        WHERE device_id = :dev AND severity = 'warning' AND created_at >= (NOW() - INTERVAL 60 SECOND)
        LIMIT 1
    ");
    $stmtRecentWarn->execute([':dev' => $deviceId]);
    if (!$stmtRecentWarn->fetch()) {
        $alertType = ($tempVal >= $tempWarn) ? 'high_temp' : 'smoke_warning';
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
```

---

## Phase 5: Backend PHP core (`config/db.php`, `config/auth.php`, and live APIs)

Build the shared database connection, authentication guard, activity logger, and JSON polling endpoints before building the 12 UI pages.

### 5.1 Database helper (`config/db.php`)

```php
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
```

### 5.2 Authentication and session guard (`config/auth.php`)
This file checks whether the user is signed in, checks their role (`admin`, `operator`, or `viewer`), and provides a Cross-Site Request Forgery (`CSRF`) security token to protect form submissions. In every HTML `<form method="POST">`, include `<input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">` and call `verify_csrf()` at the top of your POST handler.

```php
<?php
declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/db.php';

function require_login(): array {
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
    return [
        'id'        => (int) $_SESSION['user_id'],
        'username'  => (string) $_SESSION['username'],
        'full_name' => (string) $_SESSION['full_name'],
        'role'      => (string) $_SESSION['role']
    ];
}

function require_role(array $allowedRoles): void {
    $user = require_login();
    if (!in_array($user['role'], $allowedRoles, true)) {
        http_response_code(403);
        die('Access denied: insufficient role permissions.');
    }
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void {
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals(csrf_token(), (string)$token)) {
        http_response_code(419);
        die('Invalid CSRF token.');
    }
}
```

### 5.3 Live dashboard polling endpoint (`api/live_status.php`)
The browser polls this endpoint every 2 seconds to update sensor cards, connection badges, charts, and the emergency alarm banner without reloading the page. When an online device stops sending heartbeats for longer than `device_offline_timeout_sec`, this script marks it `offline` and logs a `device_offline` notification.

```php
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
```

### 5.4 Web alarm reset endpoint (`api/reset_alarm.php`)

```php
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
```

### 5.5 Mark notification read endpoint (`api/mark_notification.php`)
Used by Module 8 (`notifications.php`) and the top navigation notification dropdown to mark a single notification (`id`) or all notifications (`mark_all=1`) as read.

```php
<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/auth.php';

$user = require_login();
verify_csrf();
$pdo  = get_db();

$notifId = (int) ($_POST['id'] ?? 0);
$markAll = (int) ($_POST['mark_all'] ?? 0);

if ($markAll === 1) {
    $pdo->prepare("
        UPDATE notifications
        SET is_read = 1, read_by = :uid, read_at = NOW()
        WHERE is_read = 0
    ")->execute([':uid' => $user['id']]);
    log_user_activity($pdo, $user['id'], 'NOTIF_READ_ALL', 'Notifications', 'Marked all notifications as read');
} elseif ($notifId > 0) {
    $pdo->prepare("
        UPDATE notifications
        SET is_read = 1, read_by = :uid, read_at = NOW()
        WHERE id = :id
    ")->execute([':uid' => $user['id'], ':id' => $notifId]);
}

echo json_encode(['ok' => true]);
```

---

## Phase 6: Shared UI layout and real-time JavaScript engine

### 6.1 Shared header and global alarm banner (`includes/header.php`)
Every CMS page includes `includes/header.php`, which renders:
- `<meta name="csrf-token" content="<?= h(csrf_token()) ?>">` inside `<head>` so JavaScript fetch calls (`api/reset_alarm.php` and `api/mark_notification.php`) can include the security token automatically.
- A sticky top navigation bar showing live device connection status (`ONLINE` / `OFFLINE`), an unread notifications bell badge, and a quick **Reset Alarm** button.
- A high-visibility red blinking emergency banner (`#global-alarm-banner`, hidden when normal) that appears automatically across every page whenever `alarm_triggered` is `true`, accompanied by a synthesized Web Audio API siren sound (which works offline without external MP3 files) and a one-click **Silence & Reset Alarm** button.

### 6.2 Sidebar navigation (`includes/sidebar.php`)
Include direct links to all 12 required modules plus the software simulator:
1. Dashboard & Analytics (`dashboard.php`)
2. Sensor Monitoring (`sensors.php`)
3. Temperature Monitoring (`temperature.php`)
4. Fire Incident Management (`incidents.php`)
5. Alarm History & Logs (`alarms.php`)
6. Notifications & Alerts (`notifications.php`)
7. Device Management (`devices.php`)
8. Monitoring Locations (`locations.php`)
9. Reports & Analytics (`reports.php`)
10. System Settings (`settings.php`)
11. User Management (`users.php`)
12. User Activity Logs (`activity_logs.php`)
13. Hardware Simulator (`simulator.php` - marked as a dev/test utility)

### 6.3 Real-time polling and offline siren (`assets/js/app.js`)
Write `assets/js/app.js` to run on every authenticated page:
```javascript
let sirenAudioCtx = null;
let sirenMuted = false;

function getCsrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : '';
}

function playEmergencyTone() {
    if (sirenMuted) return;
    try {
        if (!sirenAudioCtx) {
            sirenAudioCtx = new (window.AudioContext || window.webkitAudioContext)();
        }
        const osc = sirenAudioCtx.createOscillator();
        const gain = sirenAudioCtx.createGain();
        osc.type = 'sawtooth';
        osc.frequency.setValueAtTime(680, sirenAudioCtx.currentTime);
        osc.frequency.linearRampToValueAtTime(980, sirenAudioCtx.currentTime + 0.35);
        gain.gain.setValueAtTime(0.15, sirenAudioCtx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, sirenAudioCtx.currentTime + 0.45);
        osc.connect(gain);
        gain.connect(sirenAudioCtx.destination);
        osc.start();
        osc.stop(sirenAudioCtx.currentTime + 0.45);
    } catch (e) {
        // Browser blocked autoplay until user clicks anywhere on page
    }
}

async function pollLiveStatus() {
    try {
        const res = await fetch('api/live_status.php', { cache: 'no-store' });
        const data = await res.json();
        if (!data.ok) return;

        // 1. Update global unread badge
        const badge = document.getElementById('nav-unread-count');
        if (badge) {
            badge.textContent = data.unread_count;
            badge.classList.toggle('d-none', data.unread_count === 0);
        }

        // 2. Toggle global emergency alarm banner
        const banner = document.getElementById('global-alarm-banner');
        if (banner) {
            if (data.alarm_triggered) {
                banner.classList.remove('d-none');
                if (data.settings && data.settings.sound_alert_enabled === '1') {
                    playEmergencyTone();
                }
            } else {
                banner.classList.add('d-none');
                sirenMuted = false;
            }
        }

        // 3. If on dashboard.php, update cards and Chart.js
        if (typeof window.updateDashboardWidgets === 'function') {
            window.updateDashboardWidgets(data);
        }
    } catch (err) {
        console.error('Live status polling error:', err);
    }
}

async function triggerGlobalReset() {
    const formData = new FormData();
    formData.append('csrf_token', getCsrfToken());
    formData.append('remarks', 'Emergency reset triggered from CMS header bar');
    const res = await fetch('api/reset_alarm.php', { method: 'POST', body: formData });
    const data = await res.json();
    if (data.ok) {
        pollLiveStatus();
        if (window.location.pathname.endsWith('incidents.php') || window.location.pathname.endsWith('alarms.php')) {
            window.location.reload();
        }
    }
}

document.addEventListener('DOMContentLoaded', () => {
    pollLiveStatus();
    setInterval(pollLiveStatus, 2000);
});
```

---

## Phase 7: Step-by-step guide for all 12 required CMS modules

Every module listed in Section 5 of the project guidelines must be operational, connected to MySQL, and free of static placeholder data.

### Module 1: Login and User Management (`login.php`, `logout.php`, `users.php`)
- **`login.php`**:
  - Form inputs: `username` and `password`.
  - Queries `SELECT * FROM users WHERE username = :u AND status = 'active' LIMIT 1`.
  - Verifies password with `password_verify($password, $user['password_hash'])`. The default admin account seeded in `schema.sql` uses username `admin` and password `admin123`.
  - Updates `last_login = NOW()`, sets `$_SESSION['user_id']`, `$_SESSION['username']`, `$_SESSION['full_name']`, `$_SESSION['role']`, and calls `log_user_activity($pdo, $user['id'], 'LOGIN', 'Authentication', 'User signed in')`.
- **`users.php`**:
  - Restricted to `admin` role for adding, editing, and activating/deactivating user accounts (`operator` and `viewer` accounts can view their profile or change their own password).
  - Features: Add new user (Full Name, Username, Email, Password, Role `admin`/`operator`/`viewer`), edit user role/details, activate/deactivate user accounts, and reset user passwords.
  - Logs every user creation or update to `user_activity_logs`.

### Module 2: Dashboard and Analytics (`dashboard.php`)
Implements all 6 Required Dashboard Features from Section 6 of the guidelines:
1. **Current temperature and smoke sensor readings**: Live metric cards (`#card-temp`, `#card-smoke`) showing current numeric values (`°C` and `PPM / Analog`) and color-coded status badges (`NORMAL`, `WARNING`, `DANGER`).
2. **Flame detection status and fire alarm status**: Live cards (`#card-flame`, `#card-alarm`) showing `FLAME DETECTED` vs `CLEAR` and `ALARM ACTIVE (SIREN ON)` vs `STANDBY`, plus a direct **Reset Alarm** button.
3. **Number of recorded incidents**: Summary card showing total incidents, active incidents, and resolved incidents today.
4. **Device connection status**: Live table/card listing each registered Arduino node (`ARD-NODE-01`), its assigned location, IP address, last heartbeat timestamp, and a green `ONLINE` or gray `OFFLINE` badge.
5. **Recent fire alerts**: Live feed of the latest 5 notifications and fire incidents with timestamps and severity badges.
6. **Daily, weekly, and monthly reports**: Tabbed summary widget at the bottom of the dashboard showing incident counts, peak smoke, and peak temperature grouped by Today (Daily), Last 7 Days (Weekly), and Last 30 Days (Monthly), plus a real-time dual-axis Chart.js line graph of the last 20 smoke and temperature readings.

### Module 3: Device Management (`devices.php`)
- Displays all registered Arduino + ESP8266/ESP32 controller nodes joined with `monitoring_locations`.
- Columns: Device Code (`ARD-NODE-01`), Device Name, Controller Type, Assigned Location, API Token, Last IP Address, Last Seen, Pending Command, and Status (`online`, `offline`, `maintenance`).
- Actions:
  - **Add / Edit Device**: Form to set `device_code`, `device_name`, `controller_type`, `location_id`, `api_token`, and status.
  - **Queue Remote Reset**: Sets `pending_command = 'reset_alarm'` for that device.
  - **Test Alarm Trigger**: Sets `pending_command = 'trigger_alarm'` and `alarm_active = 1`, and inserts a `test_triggered` row in `alarm_logs` so the next ESP8266/ESP32 poll receives `"command": "ALARM"` and `"alarm": 1`.

### Module 4: Sensor Monitoring (`sensors.php`)
- Real-time and historical view of all three required sensors: MQ-2 Smoke Sensor, Flame Sensor, and DHT22 Temperature/Humidity Sensor.
- Top section: Live gauges/cards for Smoke value, Flame state (with raw sensor reading), Temperature (`°C`), and Humidity (`%`), plus the current LED indicator simulation (Green / Yellow / Red circle).
- Filterable table of `sensor_logs`: filter by Device, Evaluation Status (`normal`, `warning`, `danger`), and Date range, showing up to 100 recent logs with a **Clear Old Normal Logs** maintenance button and **Export CSV** button.

### Module 5: Fire Incident Management (`incidents.php`)
- Lists all automatically and manually recorded rows in `fire_incidents`.
- Filter tabs: `All Incidents`, `Active / Unresolved`, `Acknowledged`, `Resolved`, and `False Alarm`.
- Columns: Incident ID, Started At, Device & Location, Trigger Source (`smoke`, `flame`, `temperature`, `multi_sensor`, `hardware_override`), Peak Smoke, Peak Temp, Flame Detected, Status Badge, Acknowledged By, Resolved By, and Resolution Notes.
- Operational actions on each incident row:
  - **Acknowledge**: Marks `status = 'acknowledged'`, records `acknowledged_by = $_SESSION['user_id']` and `acknowledged_at = NOW()`.
  - **Resolve & Reset Alarm**: Opens a modal to enter `resolution_notes`, marks `status = 'resolved'`, calls `reset_device_alarm()` to turn off the buzzer/relay, and logs the action.
  - **Mark False Alarm**: Sets `status = 'false_alarm'`, resets the hardware alarm, and records the operator's note.
  - **Log Manual Incident**: Allows an operator to record a drill or manual fire incident.

### Module 6: Alarm History and Logs (`alarms.php`)
- Dedicated audit trail of every buzzer, LED indicator, relay activation, and reset event stored in `alarm_logs`.
- Columns: Log ID, Timestamp (`logged_at`), Device, Linked Incident ID, Action (`activated`, `reset_web`, `reset_button`, `silenced`, `test_triggered`), Buzzer State (`ON`/`OFF`), LED Indicator (`GREEN`/`YELLOW`/`RED`), Relay State (`ACTIVE`/`INACTIVE`), Triggered By (System/Hardware or User Full Name), and Remarks.
- Includes quick action buttons at the top: **Reset All Active Alarms (Web)** and **Trigger Alarm Test**.

### Module 7: Temperature Monitoring (`temperature.php`)
- Dedicated page for tracking DHT22 temperature and humidity.
- Summary cards: Current Temperature (`°C` and converted `°F`), Current Humidity (`%`), Today's Peak Temperature, Today's Average Temperature, and Current Temperature Limits (`Warning: 40°C`, `Danger: 50°C`).
- Chart.js temperature trend chart plotting DHT22 temperature and humidity over time with horizontal reference lines for the warning and danger thresholds.
- Table listing every time the temperature went over the warning limit (`temperature_c >= temp_warning_threshold`) with location and timestamp.

### Module 8: Notifications and Alerts (`notifications.php`)
- In-app emergency notification center reading from `notifications`.
- Filter by Unread / All and by Alert Type (`fire_alert`, `high_temp`, `smoke_warning`, `device_offline`, `alarm_reset`).
- Actions:
  - **Mark as Read** (single item via `api/mark_notification.php` or form POST).
  - **Mark All as Read** button.
  - **Test Browser Siren & Popup Alert** button so you can verify audio and visual emergency alerts on the projector/laptop before the presentation.

### Module 9: Monitoring Location Management (`locations.php`)
- Full Create, Read, Update, and Delete (`CRUD`) interface for `monitoring_locations`.
- Fields: Location Name (e.g., `Chemistry Lab`, `Main Control Panel`), Building, Floor Level, Room Number, Description, and Status (`active`, `inactive`).
- Shows how many devices and historical incidents are linked to each location. Prevents deleting a location that currently has an assigned device.

### Module 10: Reports and Analytics (`reports.php`)
- Satisfies Section 6 ("Daily, weekly, and monthly reports"), Section 8 ("CMS generates incident reports"), and Section 9 ("Incident history and reports").
- Period selector: **Daily** (Today or specific date), **Weekly** (Last 7 days), **Monthly** (Current month or last 30 days), and **Custom Date Range**.
- Displays:
  1. Summary totals: Total Fire Incidents, Critical vs False Alarms, Peak Smoke Recorded, Peak Temperature Recorded, Total Alarm Activations, and Average Resolution Time.
  2. Breakdown tables: Incidents by Trigger Source (`smoke`, `flame`, `temperature`, `multi_sensor`), Incidents by Location, and Full Incident Log for the selected range.
  3. **Export to CSV** (`?export=csv`) and **Print Official Report** (`window.print()` formatted with a clean print stylesheet hiding the sidebar and buttons).

### Module 11: System Settings (`settings.php`)
- Operational configuration form backed by `system_settings`. Grouping the settings into three cards makes December 5/6 calibration fast:
  1. **Sensor Calibration & Alarm Thresholds**:
     - `smoke_warning_threshold` (default `300`)
     - `smoke_danger_threshold` (default `450`)
     - `temp_warning_threshold` (default `40.0`)
     - `temp_danger_threshold` (default `50.0`)
     - `auto_incident_cooldown_sec` (default `30`)
  2. **Hardware Integration & Polarity Adapter**:
     - `flame_active_low`: Dropdown (`0` = Standard `1 means flame`, `1` = Active-Low `0 means flame`)
     - `device_offline_timeout_sec` (default `15` seconds)
     - `require_api_token`: Dropdown (`0` = Open for local lab integration, `1` = Require token match)
  3. **Emergency Alert Preferences**:
     - `sound_alert_enabled`: Dropdown (`1` = Enable browser siren audio, `0` = Mute audio)
- Every save updates `system_settings` and writes a record to `user_activity_logs`.

### Module 12: User Activity Logs (`activity_logs.php`)
- Complete audit log reading from `user_activity_logs` joined with `users`.
- Columns: Timestamp, User (Full Name & Username, or `System/Hardware`), Role, Module Name, Action Type (`LOGIN`, `LOGOUT`, `ALARM_RESET`, `INCIDENT_RESOLVE`, `SETTINGS_UPDATE`, `DEVICE_UPDATE`, `USER_CREATE`), Description, and IP Address.
- Includes search/filter by User, Action Type, and Date.

---

## Phase 8: Software testing without hardware (`simulator.php`)

Before meeting the hardware and enclosure teams on December 5 or 6, use `simulator.php` to test every module, alarm trigger, and report end-to-end using your browser.

### 8.1 Build `simulator.php`
Create `C:\xampp\htdocs\fire_alarm_cms\simulator.php` with one-click preset buttons that send real HTTP requests to `api/ingest.php`:
1. **Preset 1: Normal Environment Heartbeat** (`smoke=120`, `temp=27.5`, `humidity=62`, `flame=0`) -> verifies device turns `ONLINE`, LED is `GREEN`, and live chart updates.
2. **Preset 2: Smoke Warning Level** (`smoke=350`, `temp=29.0`, `flame=0`) -> verifies `WARNING` status, `YELLOW` LED state, and warning notification creation.
3. **Preset 3: Critical Smoke Fire Incident** (`smoke=620`, `temp=34.0`, `flame=0`) -> verifies automatic row in `fire_incidents`, `activated` row in `alarm_logs`, `fire_alert` in `notifications`, and the red blinking banner + siren on `dashboard.php`.
4. **Preset 4: Flame Sensor Trigger** (`smoke=180`, `temp=31.0`, `flame=1`) -> verifies flame detection triggers immediate critical alarm.
5. **Preset 5: High Temperature Trigger** (`smoke=150`, `temp=56.5`, `flame=0`) -> verifies DHT22 thermal breach triggers incident and appears on `temperature.php`.
6. **Preset 6: Physical Push Button Reset** (`reset=1`) -> simulates pressing the physical reset button on the Arduino enclosure and verifies the CMS resolves the active incident and turns the alarm off.
7. **Auto-Stream Toggle**: A JavaScript checkbox that sends a normal reading every 3 seconds so you can watch the live Chart.js graph animate continuously.

### 8.2 Pre-integration software verification walkthrough
Run these 5 checks on your laptop before December 5:
1. Open `http://localhost/fire_alarm_cms/login.php` and sign in with `admin` / `admin123`.
2. Open `http://localhost/fire_alarm_cms/dashboard.php` in Tab 1 and `http://localhost/fire_alarm_cms/simulator.php` in Tab 2.
3. In Tab 2, click **Preset 1 (Normal)**, then **Preset 3 (Critical Smoke)**. Confirm Tab 1 displays the red emergency banner within 2 seconds, sounds the browser siren, increments the incident counter, and shows `ALARM ACTIVE`.
4. Click **Reset Alarm** in Tab 1. Then click **Preset 1 (Normal)** in Tab 2 and inspect the JSON response in `simulator.php`: confirm `"command": "RESET"` is returned to the hardware and the incident status moves to `resolved`.
5. Visit `reports.php`, verify the incident appears in Daily/Weekly/Monthly reports, and test **Export CSV** and **Print Official Report**.

---

## Phase 9: December 5 & 6 hardware integration playbook

Use this exact sequence when you meet the hardware and enclosure teams on December 5 or 6.

### Step 1: Connect to the same Wi-Fi network (5 minutes)
1. Connect both your XAMPP laptop and the ESP8266/ESP32 to the same mobile hotspot or Wi-Fi router (use a 2.4 GHz band; ESP8266/ESP32 cannot connect to 5 GHz Wi-Fi).
2. Run `ipconfig` on your laptop and write down your IPv4 address (for example, `192.168.43.100`).
3. On a phone connected to the same hotspot, open `http://<YOUR_IPV4_ADDRESS>/fire_alarm_cms/api/live_status.php` in the phone browser.
   - If you see JSON output, your firewall and Apache are ready.
   - If it times out, re-run the firewall command from Phase 1.2 or temporarily disable Windows Defender Firewall for the local network.

### Step 2: Drop-in ESP8266 / ESP32 HTTP code snippet for the hardware team (10 minutes)
Give the Arduino/ESP programmer this ready-to-use HTTP request format. They only need to fill in their Wi-Fi SSID, password, your laptop IPv4 address, and their sensor variables (`smokeVal`, `tempVal`, `humVal`, `flameVal`, `resetPressed`):

```cpp
// Works on both ESP8266 (ESP8266HTTPClient.h) and ESP32 (HTTPClient.h)
String serverUrl = "http://192.168.43.100/fire_alarm_cms/api/ingest.php";

String url = serverUrl +
             "?device_code=ARD-NODE-01" +
             "&smoke=" + String(smokeVal) +
             "&temp=" + String(tempVal) +
             "&humidity=" + String(humVal) +
             "&flame=" + String(flameVal) +
             "&reset=" + String(resetPressed);

http.begin(client, url);
int httpCode = http.GET();

if (httpCode == 200) {
    String payload = http.getString();
    // Quick string checks so the Arduino team does not even need ArduinoJson installed:
    if (payload.indexOf("\"command\":\"RESET\"") != -1) {
        // Turn off buzzer, relay, and red LED on hardware
        alarmLatched = false;
    }
    if (payload.indexOf("\"alarm\":1") != -1 || payload.indexOf("\"command\":\"ALARM\"") != -1) {
        // CMS threshold breached or remote test triggered: activate buzzer, relay, and red LED
        alarmLatched = true;
    }
}
http.end();
```

### Step 3: Calibrate sensor polarity and thresholds in Module 11 (10 minutes)
1. Ask the hardware team to power on the Arduino with no smoke and no flame.
2. Open `sensors.php` in the CMS and look at the incoming `sensor_logs` row:
   - **Flame polarity check**: If `Flame Detected` immediately says `DETECTED` when there is no flame, their flame sensor is active-low (`0` = fire). Open `settings.php` (Module 11), change `flame_active_low` from `0` to `1`, and click Save. Next poll will show `CLEAR`.
   - **MQ-2 baseline check**: Look at the normal `smoke_value` in clean air (for example, `110` to `220`). In `settings.php`, set `smoke_warning_threshold` to roughly `80` above baseline (e.g., `300`) and `smoke_danger_threshold` to roughly `200` above baseline (e.g., `420`).
   - **DHT22 baseline check**: Look at room temperature (usually `26°C` to `32°C`). Set `temp_warning_threshold` to `38.0` and `temp_danger_threshold` to `45.0` so a hairdryer or warm air source can safely trigger it during the demo.

### Step 4: Safe dry-run demonstration test (15 minutes)
1. **Smoke test**: Hold a blown-out match or incense stick near the MQ-2 sensor inside the sensor mounting stand. Confirm the buzzer activates, red warning LED lights up, LCD updates, and the CMS dashboard displays the fire alert within 2 seconds.
2. **Web reset test**: Click **Reset Alarm** on the CMS dashboard. Confirm the ESP8266/ESP32 receives `"command":"RESET"` on its next poll and turns off the buzzer and red LED.
3. **Flame test**: Hold a lighter flame 10 to 15 cm from the flame sensor. Confirm `fire_incidents` records a `flame` incident automatically.
4. **Physical button reset test**: Press the physical Push Button on the control panel (`30 x 25 cm`). Confirm both the hardware alarm and the CMS active incident banner clear immediately.
5. **Temperature test**: Blow warm air from a hairdryer or hold a warm soldering iron tip near (not touching) the DHT22 sensor until temperature crosses `temp_danger_threshold`. Confirm `temperature.php` and `dashboard.php` log the thermal alert.

---

## Phase 10: Checklists mapped to official guidelines

### 10.1 Required Arduino Components & CMS Mapping (Guideline Section 2)
- [ ] **1. Arduino Mega/Uno (Main controller)**: Tracked in `devices.controller_type` and `devices.php` (Module 3).
- [ ] **2. MQ-2 Smoke Sensor (Smoke detection)**: Stored in `sensor_logs.smoke_value`, thresholds in `system_settings`, displayed on `dashboard.php` and `sensors.php`.
- [ ] **3. Flame Sensor (Flame detection)**: Stored in `sensor_logs.flame_detected` and `sensor_logs.flame_raw`, polarity configurable via `flame_active_low` in `settings.php`.
- [ ] **4. DHT22 (Temperature monitoring)**: Stored in `sensor_logs.temperature_c` and `sensor_logs.humidity_pct`, tracked in `temperature.php` (Module 7).
- [ ] **5. Buzzer/Siren (Audible alarm)**: State returned in `api/ingest.php` (`"buzzer": 1|0`) and logged in `alarm_logs.buzzer_state` (Module 6).
- [ ] **6. LED Indicators (Warning signals)**: State returned in `api/ingest.php` (`"led": "GREEN"|"YELLOW"|"RED"`) and logged in `alarm_logs.led_state`.
- [ ] **7. Relay Module (Controls alarm devices)**: State returned in `api/ingest.php` (`"relay": 1|0`) and logged in `alarm_logs.relay_state`.
- [ ] **8. ESP8266/ESP32 (Wi-Fi communication)**: Connects to `api/ingest.php`; heartbeat and IP address tracked in `devices.ip_address`, `devices.last_seen`, and `devices.status`.
- [ ] **9. LCD I2C (Status display)**: Displays live status on the physical control panel matching the `status` and `led` fields returned by `api/ingest.php`.
- [ ] **10. Push Button (Alarm reset)**: Sends `reset=1` to `api/ingest.php`, resolving active incidents and logging `alarm_action = 'reset_button'` in `alarm_logs`.

### 10.2 Physical Dimensions Reference Checklist for Enclosure Team (Guideline Section 3)
*(Acrylic, plywood, or metal enclosure; any dimension changes require instructor approval)*
- [ ] **Overall height**: `50–70 cm`
- [ ] **Overall width**: `40–50 cm`
- [ ] **Overall depth**: `30–40 cm`
- [ ] **Main control panel**: `30 × 25 cm`
- [ ] **Electronics compartment**: `25 × 20 × 15 cm`
- [ ] **Sensor mounting stand**: `15–20 cm` height
- [ ] **Alarm indicator panel**: `20 × 15 cm`

### 10.3 Required System Features Checklist (Guideline Section 4)
- [ ] **1. Smoke, flame, and temperature detection**: Handled by `api/ingest.php` and displayed in Modules 2, 4, and 7.
- [ ] **2. Automatic fire alarm activation**: `api/ingest.php` sets `alarm_active = 1` and returns `"alarm": 1` automatically when any sensor crosses danger thresholds.
- [ ] **3. Warning light indicators**: `api/ingest.php` computes `GREEN`, `YELLOW`, and `RED` LED states and displays visual indicators on the CMS dashboard and `sensors.php`.
- [ ] **4. Real-time sensor monitoring**: `assets/js/app.js` polls `api/live_status.php` every 2 seconds to update readings and Chart.js graphs without page reloads.
- [ ] **5. Fire incident recording**: Automatic insertion and peak-value updates in `fire_incidents` (Module 5).
- [ ] **6. Emergency notifications**: Automatic insertion in `notifications` (Module 8) plus global red blinking banner and Web Audio browser siren.
- [ ] **7. Alarm reset function**: Works both from the physical Push Button (`reset=1`) and from the web CMS (`api/reset_alarm.php` -> `"command": "RESET"`).

### 10.4 Required CMS Modules Checklist (Guideline Section 5)
- [ ] **1. Login and User Management** (`login.php`, `logout.php`, `users.php` connected to `users` table)
- [ ] **2. Dashboard and Analytics** (`dashboard.php` with live 2-second polling and all 6 required features)
- [ ] **3. Device Management** (`devices.php` connected to `devices` table with heartbeat and remote command queue)
- [ ] **4. Sensor Monitoring** (`sensors.php` connected to `sensor_logs` showing MQ-2, Flame, and DHT22 readings)
- [ ] **5. Fire Incident Management** (`incidents.php` connected to `fire_incidents` with Acknowledge, Resolve, False Alarm)
- [ ] **6. Alarm History and Logs** (`alarms.php` connected to `alarm_logs` tracking Buzzer, LED, Relay, and Reset actions)
- [ ] **7. Temperature Monitoring** (`temperature.php` with DHT22 trend charts and threshold breach table)
- [ ] **8. Notifications and Alerts** (`notifications.php` connected to `notifications` + live popup banner and audio siren)
- [ ] **9. Monitoring Location Management** (`locations.php` connected to `monitoring_locations` with full Create, Read, Update, Delete [CRUD])
- [ ] **10. Reports and Analytics** (`reports.php` with Daily, Weekly, Monthly views, CSV export, and printable view)
- [ ] **11. System Settings** (`settings.php` connected to `system_settings` for thresholds and active-low polarity toggle)
- [ ] **12. User Activity Logs** (`activity_logs.php` connected to `user_activity_logs` recording all admin/operator actions)

### 10.5 Required Dashboard Features Checklist (Guideline Section 6)
- [ ] **Current temperature and smoke sensor readings**
- [ ] **Flame detection status and fire alarm status**
- [ ] **Number of recorded incidents**
- [ ] **Device connection status**
- [ ] **Recent fire alerts**
- [ ] **Daily, weekly, and monthly reports**

### 10.6 Required Database Tables Checklist (Guideline Section 7 + Module 12)
- [ ] `users`
- [ ] `devices`
- [ ] `sensor_logs`
- [ ] `fire_incidents`
- [ ] `alarm_logs`
- [ ] `notifications`
- [ ] `monitoring_locations`
- [ ] `system_settings`
- [ ] `user_activity_logs` (supports Module 12)

### 10.7 System Functionality Checklist (Guideline Section 8)
- [ ] **Smoke sensor detects smoke**: MQ-2 reading crosses `smoke_danger_threshold` in `api/ingest.php`.
- [ ] **Flame sensor detects flame**: Flame reading (active-low or active-high) registers `flame_detected = 1`.
- [ ] **Temperature sensor reads temperature**: DHT22 Celsius reading saves to `sensor_logs.temperature_c` and displays on `dashboard.php` and `temperature.php`.
- [ ] **Buzzer activates during alarm conditions**: `api/ingest.php` returns `"buzzer": 1` and logs `buzzer_state = 1` in `alarm_logs`.
- [ ] **Warning LEDs activate**: `api/ingest.php` returns `"led": "GREEN" | "YELLOW" | "RED"` and logs `led_state` in `alarm_logs`.
- [ ] **CMS displays actual sensor readings**: `dashboard.php` and `sensors.php` poll `api/live_status.php` every 2 seconds for live hardware values.
- [ ] **Fire incidents are automatically recorded**: `api/ingest.php` inserts a new row into `fire_incidents` automatically whenever danger conditions occur.
- [ ] **Notifications are generated**: `api/ingest.php` and `api/live_status.php` insert rows into `notifications` automatically on danger, warning, offline, or reset events.
- [ ] **Alarm reset function works**: Both physical push button (`reset=1` to `api/ingest.php`) and CMS web button (`api/reset_alarm.php` -> `"command":"RESET"`) clear the alarm and log to `alarm_logs`.
- [ ] **CMS generates incident reports**: `reports.php` aggregates incidents by Daily, Weekly, and Monthly intervals with CSV and Print export.

### 10.8 Required Final Output Deliverables Checklist (Guideline Section 9)
- [ ] **1. Functional Arduino prototype**: Hardware and enclosure teams assemble prototype matching Section 2 and Section 3 specs.
- [ ] **2. Complete sensor integration**: MQ-2, Flame Sensor, and DHT22 wired to Arduino and streaming via ESP8266/ESP32 to `api/ingest.php`.
- [ ] **3. Working fire alarm and warning indicators**: Buzzer/siren, relay module, LCD I2C, and Green/Yellow/Red LEDs respond to sensor detections and CMS commands.
- [ ] **4. Functional web-based CMS**: All 12 operational PHP modules running in XAMPP at `http://localhost/fire_alarm_cms/`.
- [ ] **5. Connected database**: MySQL `fire_alarm_cms` database imported from `database/schema.sql` with all 9 active tables.
- [ ] **6. Real-time monitoring**: 2-second AJAX polling on `dashboard.php`, `sensors.php`, and `temperature.php` with live Chart.js charts.
- [ ] **7. Incident history and reports**: Operational `incidents.php`, `alarms.php`, and `reports.php` with Daily, Weekly, Monthly summaries, CSV export, and printable reports.
- [ ] **8. Complete documentation**: System architecture, database schema diagram, API specification, and test results derived from this guide.
- [ ] **9. User manual**: Step-by-step operating instructions for signing in, monitoring sensors, calibrating thresholds in Module 11, responding to fire alerts, resetting alarms, and printing reports.

### 10.9 Grading Criteria Alignment Checklist (Guideline Section 10 - 100% Total)
- [ ] **Physical Prototype Construction (15%)**: Enclosure built to Section 3 dimensions (`50-70 cm` height, `40-50 cm` width, `30-40 cm` depth, `30 x 25 cm` main control panel, `25 x 20 x 15 cm` electronics compartment, `15-20 cm` sensor stand, `20 x 15 cm` alarm panel); mapped as locations/devices in Modules 3 and 9.
- [ ] **Arduino Programming (20%)**: Assisted by the drop-in `HTTPClient` GET snippet and plain-string response parser (`"command":"RESET"`, `"alarm":1`, `"command":"ALARM"`) in Phase 9.
- [ ] **Fire Detection Functionality (15%)**: Server-side threshold evaluation + hardware override + 30-second reset cooldown ensures smoke, flame, and temperature detection reliably trigger alarms and notifications during the live demo.
- [ ] **CMS Development (20%)**: All 12 modules in Section 5 and all 6 dashboard features in Section 6 are dynamic PHP/MySQL pages with zero static mockup screens.
- [ ] **Database Management (10%)**: All 8 required tables from Section 7 plus `user_activity_logs` are normalized with foreign keys, indexes, and live CRUD queries via PDO prepared statements.
- [ ] **Hardware-CMS Integration (10%)**: `api/ingest.php` accepts live Wi-Fi requests from ESP8266/ESP32, stores real sensor readings, triggers automatic incidents, and sends back reset commands and threshold states.
- [ ] **Documentation and Presentation (10%)**: `CMS_ROADMAP.md`, printable reports from Module 10, and `simulator.php` backup utility support the user manual and final demonstration deliverables in Section 9.
