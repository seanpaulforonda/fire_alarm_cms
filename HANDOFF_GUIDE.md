# Fire Alarm CMS Handoff Guide

## Hardware Facts
- Thresholds (Uno + CMS): Smoke warn `200`, smoke alarm `400`, heat warn `35.0 °C` (`+2.0 °C` / ~18 s fast rise on Uno), heat alarm `40.0 °C`.
- Sensors: MQ-2 `AO -> A0`, DHT22 `OUT -> D4`, Flame 1 & 2 `DO -> D2, D3` (active-low on hardware; Uno sends `1`/`0`, so CMS `flame_active_low = 0`).
- Outputs & inputs: Green `D13`, Yellow `D5`, Red `D6`, Piezo `D7`, Reset button `D8`, AD16 12V buzzer on Relay 2 `D10` (active-low), LCD I2C `A4`/`A5` (`0x27`). No pump (`D9` and `IN1` empty).
- Serial link (`9600` baud): Uno `D11` -> 1k/2k divider -> NodeMCU `D6`; NodeMCU `D5` -> Uno `D12`.
- Wiring fix: Wire AD16 `X2` to bottom 12V GND rail (Step 11 text is right, SVG shows top rail).
- Device code: `ARD-NODE-01` (`require_api_token = 0`).

## 1. Setup XAMPP + DB
1. Copy `fire_alarm_cms` to `C:\xampp\htdocs\fire_alarm_cms`.
2. Start **Apache** and **MySQL** in XAMPP Control Panel.
3. Open `http://localhost/phpmyadmin` -> **Import** -> `C:\xampp\htdocs\fire_alarm_cms\database\schema.sql` -> **Import**. (Drop old `fire_alarm_cms` first if it exists, or update thresholds in **Settings**.)
4. Open `http://localhost/fire_alarm_cms/login.php` -> login `admin` / `admin123`.

## 2. Firewall + Phone Check
1. Connect laptop to **2.4 GHz Wi-Fi** (ESP8266 does not support 5 GHz). Avoid guest Wi-Fi with client isolation.
2. Run PowerShell as Admin:
   ```powershell
   New-NetFirewallRule -DisplayName "XAMPP Apache HTTP 80" -Direction Inbound -Protocol TCP -LocalPort 80 -Action Allow
   ```
3. Run `ipconfig` -> copy Wi-Fi **IPv4 Address** (never `localhost`).
4. On phone (same 2.4 GHz Wi-Fi), open `http://<LAPTOP_IPV4>/fire_alarm_cms/api/live_status.php`. Confirm JSON starts with `{"ok":true,...}`.

## 3. Flash NodeMCU
1. Open `C:\xampp\htdocs\fire_alarm_cms\arduino\fire_alarm_nodemcu.ino` in Arduino IDE. Do not revert to `/firecms/api` or add `ArduinoJson`.
2. Edit only `WIFI_SSID`, `WIFI_PASS`, and `<LAPTOP_IPV4>` in `INGEST_URL`.
3. Select **Tools > Board > NodeMCU 1.0 (ESP-12E Module)** + COM port. Keep `D5` and `D6` plugged in. Click **Upload**.
4. Open NodeMCU Serial Monitor at **`115200` baud** (Uno is **`9600` baud**). Confirm `Connected, IP: ...` and `POST ingest.php -> 200` every 2 s.
5. Wait **60 s** for MQ-2 warmup (green LED blinks, then turns solid). If warmup spike alerts CMS, click **Reset alarm** once solid.

## 4. Live Tests
Keep `http://localhost/fire_alarm_cms/dashboard.php` open. After each danger test, click **Reset alarm** and wait **> 30 s** (`auto_incident_cooldown_sec = 30`; triggering danger within 30 s makes CMS suppress it and send `RESET`).

- **Normal:** Green LED solid; CMS shows `ARD-NODE-01` **Online** with live values.
- **Smoke:** `200–399` = Yellow LED + piezo + CMS **Warning**. `>= 400` = Red LED + piezo + AD16 + CMS **Fire Incident** (`smoke`). Move smoke away -> reset in CMS -> wait > 30 s.
- **Heat:** `>= 35.0 °C` = Yellow + CMS **Warning**. `>= 40.0 °C` = Red + AD16 + CMS **Fire Incident** (`temperature`). Cool down -> reset in CMS -> wait > 30 s.
- **Flame + Web Reset:** Hold lighter ~30 cm from Flame 1/2 for **5 s** -> Uno latches `FIRE ALARM` (CMS flags within ~2 s). Remove lighter -> click **Reset alarm** in CMS -> AD16 stops, LCD shows `Reset: CMS`, **Alarm Logs** shows `RESET WEB`.
- **Button Reset:** Wait > 30 s -> trigger 5 s flame alarm -> remove lighter -> hold button `D8` for 0.3 s -> LCD shows `Reset: BUTTON`, **Alarm Logs** shows `RESET BUTTON`.
- **Note:** CMS **Trigger test** / **Test alarm** buttons test dashboard banner and browser siren only (firmware listens for `RESET` only).

## Quick Fixes
- `POST ingest.php -> -1` / `-11`: Check `<LAPTOP_IPV4>`, Apache running, port 80 firewall, 2.4 GHz Wi-Fi.
- No `From Uno:` lines: Check Uno `D11` -> 1k/2k divider -> NodeMCU `D6` and common `GND`.
- CMS reset does not stop Uno: Check NodeMCU `D5` -> Uno `D12` and `ALLOW_CMS_RESET = true` in Uno sketch.
- Temp `0.0 °C` / Humidity `--`: DHT22 failed 3 reads; check `+` (5V), `OUT` (`D4`), `-` (GND). No false heat alarm.
