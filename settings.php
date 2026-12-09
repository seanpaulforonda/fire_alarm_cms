<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
$currentUser = require_login();
$pdo = get_db();

$isAdmin = ($currentUser['role'] === 'admin');
$flashSuccess = '';
$flashError = '';

$allowedKeys = [
    'smoke_warning_threshold',
    'smoke_danger_threshold',
    'temp_warning_threshold',
    'temp_danger_threshold',
    'auto_incident_cooldown_sec',
    'flame_active_low',
    'device_offline_timeout_sec',
    'require_api_token',
    'sound_alert_enabled',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!$isAdmin) {
        http_response_code(403);
        $flashError = 'Only administrators can modify system calibration and hardware settings.';
    } else {
        $stmtUpd = $pdo->prepare("
            UPDATE system_settings
            SET setting_value = :val, updated_by = :uid
            WHERE setting_key = :k
        ");
        foreach ($allowedKeys as $key) {
            if (array_key_exists($key, $_POST)) {
                $val = trim((string) $_POST[$key]);
                $stmtUpd->execute([
                    ':val' => $val,
                    ':uid' => $currentUser['id'],
                    ':k'   => $key,
                ]);
            }
        }
        log_user_activity($pdo, $currentUser['id'], 'SETTINGS_UPDATE', 'System Settings', 'Updated sensor thresholds and hardware integration settings');
        $flashSuccess = 'System settings saved and applied to live hardware ingestion.';
    }
}

$settings = get_system_settings($pdo);

$pageTitle = 'System Settings';
require __DIR__ . '/includes/header.php';
?>

<?php if ($flashSuccess !== ''): ?>
    <div class="cms-pill cms-pill-success w-100 justify-content-start py-2 px-3 mb-3" style="border-radius: var(--radius-control); white-space: normal;" role="status">
        <?= h($flashSuccess) ?>
    </div>
<?php endif; ?>
<?php if ($flashError !== ''): ?>
    <div class="cms-pill cms-pill-danger w-100 justify-content-start py-2 px-3 mb-3" style="border-radius: var(--radius-control); white-space: normal;" role="alert">
        <?= h($flashError) ?>
    </div>
<?php endif; ?>

<form method="POST" action="settings.php">
    <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">

    <div class="row g-3 mb-4">
        <div class="col-lg-4">
            <div class="cms-card h-100">
                <div class="cms-card-header">
                    <h3 class="cms-card-title">Sensor calibration &amp; thresholds</h3>
                </div>
                <div class="cms-card-body">
                    <div class="mb-3">
                        <label for="smoke_warning_threshold" class="form-label">Smoke warning threshold (MQ-2)</label>
                        <input type="number" step="1" id="smoke_warning_threshold" name="smoke_warning_threshold" class="form-control cms-mono" value="<?= h($settings['smoke_warning_threshold'] ?? '200') ?>" <?= $isAdmin ? '' : 'disabled' ?> required>
                    </div>
                    <div class="mb-3">
                        <label for="smoke_danger_threshold" class="form-label">Smoke danger threshold (MQ-2)</label>
                        <input type="number" step="1" id="smoke_danger_threshold" name="smoke_danger_threshold" class="form-control cms-mono" value="<?= h($settings['smoke_danger_threshold'] ?? '400') ?>" <?= $isAdmin ? '' : 'disabled' ?> required>
                    </div>
                    <div class="mb-3">
                        <label for="temp_warning_threshold" class="form-label">Temperature warning (°C)</label>
                        <input type="number" step="0.5" id="temp_warning_threshold" name="temp_warning_threshold" class="form-control cms-mono" value="<?= h($settings['temp_warning_threshold'] ?? '35.0') ?>" <?= $isAdmin ? '' : 'disabled' ?> required>
                    </div>
                    <div class="mb-3">
                        <label for="temp_danger_threshold" class="form-label">Temperature danger (°C)</label>
                        <input type="number" step="0.5" id="temp_danger_threshold" name="temp_danger_threshold" class="form-control cms-mono" value="<?= h($settings['temp_danger_threshold'] ?? '40.0') ?>" <?= $isAdmin ? '' : 'disabled' ?> required>
                    </div>
                    <div>
                        <label for="auto_incident_cooldown_sec" class="form-label">Reset cooldown window (seconds)</label>
                        <input type="number" step="1" min="0" id="auto_incident_cooldown_sec" name="auto_incident_cooldown_sec" class="form-control cms-mono" value="<?= h($settings['auto_incident_cooldown_sec'] ?? '30') ?>" <?= $isAdmin ? '' : 'disabled' ?> required>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="cms-card h-100">
                <div class="cms-card-header">
                    <h3 class="cms-card-title">Hardware integration &amp; polarity</h3>
                </div>
                <div class="cms-card-body">
                    <div class="mb-3">
                        <label for="flame_active_low" class="form-label">Flame sensor polarity</label>
                        <select id="flame_active_low" name="flame_active_low" class="form-select" <?= $isAdmin ? '' : 'disabled' ?>>
                            <option value="0" <?= ($settings['flame_active_low'] ?? '0') === '0' ? 'selected' : '' ?>>Standard (1 or HIGH = flame detected)</option>
                            <option value="1" <?= ($settings['flame_active_low'] ?? '0') === '1' ? 'selected' : '' ?>>Active-Low (0 or LOW = flame detected)</option>
                        </select>
                        <div class="mt-1" style="font-size: 11.5px; color: var(--root-ink-10);">
                            Use Active-Low if clear air reads as detected.
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="device_offline_timeout_sec" class="form-label">Device offline timeout (seconds)</label>
                        <input type="number" step="1" min="5" id="device_offline_timeout_sec" name="device_offline_timeout_sec" class="form-control cms-mono" value="<?= h($settings['device_offline_timeout_sec'] ?? '15') ?>" <?= $isAdmin ? '' : 'disabled' ?> required>
                    </div>
                    <div>
                        <label for="require_api_token" class="form-label">API token enforcement</label>
                        <select id="require_api_token" name="require_api_token" class="form-select" <?= $isAdmin ? '' : 'disabled' ?>>
                            <option value="0" <?= ($settings['require_api_token'] ?? '0') === '0' ? 'selected' : '' ?>>Disabled (Open for local lab testing)</option>
                            <option value="1" <?= ($settings['require_api_token'] ?? '0') === '1' ? 'selected' : '' ?>>Required (Enforce device api_token)</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="cms-card h-100">
                <div class="cms-card-header">
                    <h3 class="cms-card-title">Emergency alert preferences</h3>
                </div>
                <div class="cms-card-body">
                    <div class="mb-3">
                        <label for="sound_alert_enabled" class="form-label">Browser emergency siren audio</label>
                        <select id="sound_alert_enabled" name="sound_alert_enabled" class="form-select" <?= $isAdmin ? '' : 'disabled' ?>>
                            <option value="1" <?= ($settings['sound_alert_enabled'] ?? '1') === '1' ? 'selected' : '' ?>>Enabled (Play siren on active fire)</option>
                            <option value="0" <?= ($settings['sound_alert_enabled'] ?? '1') === '0' ? 'selected' : '' ?>>Muted (Visual banner only)</option>
                        </select>
                    </div>
                    <div class="cms-empty-state text-start p-3">
                        <div class="cms-empty-state-title" style="font-size: 13px;">Hardware ingest endpoint</div>
                        <div class="cms-mono" style="font-size: 11.5px; word-break: break-all;">
                            http://192.168.1.12/fire_alarm_cms/api/ingest.php
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php if ($isAdmin): ?>
        <div class="d-flex justify-content-end">
            <button type="submit" class="btn-tactile-primary">Save system settings</button>
        </div>
    <?php endif; ?>
</form>

<?php require __DIR__ . '/includes/footer.php'; ?>
