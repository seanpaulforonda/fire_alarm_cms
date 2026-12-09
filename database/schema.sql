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
('smoke_warning_threshold', '200', 'thresholds', 'MQ-2 analog/PPM level for Yellow Warning LED'),
('smoke_danger_threshold', '400', 'thresholds', 'MQ-2 analog/PPM level that triggers Fire Alarm'),
('temp_warning_threshold', '35.0', 'thresholds', 'DHT22 temperature (Celsius) for warning alert'),
('temp_danger_threshold', '40.0', 'thresholds', 'DHT22 temperature (Celsius) that triggers Fire Alarm'),
('flame_active_low', '0', 'hardware', 'Set to 1 if Arduino sends raw active-low pin (0 = fire), or 0 if normalized (1 = fire)'),
('device_offline_timeout_sec', '15', 'hardware', 'Seconds without heartbeat before device shows Offline'),
('require_api_token', '0', 'hardware', 'Set to 0 during Dec 5/6 lab integration for easy testing; 1 to enforce token'),
('sound_alert_enabled', '1', 'notifications', 'Play browser siren audio when an active fire incident occurs'),
('auto_incident_cooldown_sec', '30', 'thresholds', 'Minimum seconds after an alarm reset before auto-triggering a new incident');
