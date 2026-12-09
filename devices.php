<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
$currentUser = require_login();
$pdo = get_db();

$canManage = in_array($currentUser['role'], ['admin', 'operator'], true);
$flashSuccess = '';
$flashError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (!$canManage) {
        http_response_code(403);
        $flashError = 'Viewer accounts cannot modify devices or queue hardware commands.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'save_device') {
            $deviceId       = (int) ($_POST['device_id'] ?? 0);
            $deviceCode     = strtoupper(trim((string) ($_POST['device_code'] ?? '')));
            $deviceName     = trim((string) ($_POST['device_name'] ?? ''));
            $controllerType = trim((string) ($_POST['controller_type'] ?? 'Arduino Mega/Uno + ESP8266'));
            $locationId     = (int) ($_POST['location_id'] ?? 0);
            $apiToken       = trim((string) ($_POST['api_token'] ?? ''));
            $status         = (string) ($_POST['status'] ?? 'offline');

            if ($apiToken === '') {
                $apiToken = 'FIRE_CMS_' . strtoupper(bin2hex(random_bytes(6)));
            }

            if ($deviceCode === '' || $deviceName === '' || $locationId <= 0 || !in_array($status, ['online', 'offline', 'maintenance'], true)) {
                $flashError = 'Device code, name, valid monitoring location, and status are required.';
            } else {
                try {
                    if ($deviceId > 0) {
                        $pdo->prepare("
                            UPDATE devices
                            SET device_code = :code, device_name = :name, controller_type = :ctrl,
                                location_id = :loc, api_token = :tok, status = :st
                            WHERE id = :id
                        ")->execute([
                            ':code' => $deviceCode,
                            ':name' => $deviceName,
                            ':ctrl' => $controllerType,
                            ':loc'  => $locationId,
                            ':tok'  => $apiToken,
                            ':st'   => $status,
                            ':id'   => $deviceId,
                        ]);
                        log_user_activity($pdo, $currentUser['id'], 'DEVICE_UPDATE', 'Device Management', "Updated device {$deviceCode} ({$deviceName})");
                        $flashSuccess = "Device {$deviceCode} updated.";
                    } else {
                        $pdo->prepare("
                            INSERT INTO devices (device_code, device_name, api_token, controller_type, location_id, status)
                            VALUES (:code, :name, :tok, :ctrl, :loc, :st)
                        ")->execute([
                            ':code' => $deviceCode,
                            ':name' => $deviceName,
                            ':tok'  => $apiToken,
                            ':ctrl' => $controllerType,
                            ':loc'  => $locationId,
                            ':st'   => $status,
                        ]);
                        log_user_activity($pdo, $currentUser['id'], 'DEVICE_CREATE', 'Device Management', "Registered device {$deviceCode} ({$deviceName})");
                        $flashSuccess = "Device {$deviceCode} registered.";
                    }
                } catch (PDOException $e) {
                    $flashError = 'Device code must be unique. Could not save device.';
                }
            }
        } elseif ($action === 'queue_reset') {
            $deviceId = (int) ($_POST['device_id'] ?? 0);
            if ($deviceId > 0) {
                reset_device_alarm($pdo, $deviceId, 'reset_web', $currentUser['id'], 'Remote alarm reset queued from Device Management');
                log_user_activity($pdo, $currentUser['id'], 'ALARM_RESET', 'Device Management', "Queued remote reset for device ID {$deviceId}");
                $flashSuccess = 'Remote alarm reset queued for next hardware heartbeat.';
            }
        } elseif ($action === 'trigger_test') {
            $deviceId = (int) ($_POST['device_id'] ?? 0);
            if ($deviceId > 0) {
                $pdo->prepare("UPDATE devices SET pending_command = 'trigger_alarm', alarm_active = 1 WHERE id = :id")
                    ->execute([':id' => $deviceId]);
                $pdo->prepare("
                    INSERT INTO alarm_logs (device_id, alarm_action, buzzer_state, led_state, relay_state, triggered_by_user_id, remarks)
                    VALUES (:dev, 'test_triggered', 1, 'red', 1, :uid, 'Remote alarm test triggered from Device Management')
                ")->execute([
                    ':dev' => $deviceId,
                    ':uid' => $currentUser['id'],
                ]);
                log_user_activity($pdo, $currentUser['id'], 'ALARM_TEST', 'Device Management', "Triggered remote alarm test on device ID {$deviceId}");
                $flashSuccess = 'Test alarm command queued. Device will receive command ALARM on next poll.';
            }
        }
    }
}

$locations = $pdo->query("SELECT id, location_name, building, floor_level FROM monitoring_locations WHERE status = 'active' ORDER BY location_name ASC")->fetchAll();
$devices = $pdo->query("
    SELECT d.*, l.location_name, l.building
    FROM devices d
    JOIN monitoring_locations l ON l.id = d.location_id
    ORDER BY d.id ASC
")->fetchAll();

$pageTitle = 'Device Management';
require __DIR__ . '/includes/header.php';
?>

<div class="cms-page-head">
    <h2 class="cms-page-title">Devices</h2>
    <?php if ($canManage): ?>
        <button type="button" class="btn-tactile-primary" data-bs-toggle="modal" data-bs-target="#deviceModal" onclick="openAddDeviceModal()">
            Register device
        </button>
    <?php endif; ?>
</div>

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

<div class="cms-card">
    <div class="cms-card-header">
        <h3 class="cms-card-title">Registered hardware nodes</h3>
        <span class="cms-count-meta"><?= count($devices) ?> total</span>
    </div>

    <?php if (empty($devices)): ?>
        <div class="cms-card-body">
            <div class="cms-empty-state">
                <div class="cms-empty-state-title">No hardware devices registered</div>
                <p class="mb-0" style="font-size: 12.5px;">Register your first Arduino and ESP8266/ESP32 controller to start receiving telemetry.</p>
            </div>
        </div>
    <?php else: ?>
        <div class="cms-table-wrap border-0 shadow-none">
            <table class="cms-table">
                <thead>
                    <tr>
                        <th>Device</th>
                        <th>Controller</th>
                        <th>Location</th>
                        <th>API token</th>
                        <th>IP &amp; last seen</th>
                        <th>Pending cmd</th>
                        <th>Status</th>
                        <?php if ($canManage): ?>
                            <th>Actions</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($devices as $d): ?>
                        <?php
                        $statusClass = 'cms-pill-neutral';
                        $dotClass = 'cms-dot-neutral';
                        if ((int) $d['alarm_active'] === 1) {
                            $statusClass = 'cms-pill-danger';
                            $dotClass = 'cms-dot-red';
                        } elseif ($d['status'] === 'online') {
                            $statusClass = 'cms-pill-online';
                            $dotClass = 'cms-dot-green';
                        } elseif ($d['status'] === 'maintenance') {
                            $statusClass = 'cms-pill-warning';
                            $dotClass = 'cms-dot-amber';
                        }
                        ?>
                        <tr>
                            <td>
                                <div><?= h($d['device_name']) ?></div>
                                <div class="cms-mono" style="font-size: 11.5px; color: var(--root-ink-10);"><?= h($d['device_code']) ?></div>
                            </td>
                            <td><?= h($d['controller_type']) ?></td>
                            <td><?= h($d['location_name']) ?></td>
                            <td class="cms-mono" style="font-size: 12px;"><?= h($d['api_token']) ?></td>
                            <td class="cms-mono" style="font-size: 12px;">
                                <div><?= $d['ip_address'] ? h($d['ip_address']) : '--' ?></div>
                                <div style="color: var(--root-ink-10);"><?= $d['last_seen'] ? h($d['last_seen']) : 'Never' ?></div>
                            </td>
                            <td class="cms-mono" style="font-size: 12px;"><?= h($d['pending_command']) ?></td>
                            <td>
                                <span class="cms-pill <?= $statusClass ?>">
                                    <span class="cms-dot <?= $dotClass ?>" aria-hidden="true"></span>
                                    <?= (int) $d['alarm_active'] === 1 ? 'ALARM' : h(strtoupper($d['status'])) ?>
                                </span>
                            </td>
                            <?php if ($canManage): ?>
                                <td>
                                    <div class="d-flex align-items-center gap-1 flex-wrap">
                                        <button
                                            type="button"
                                            class="btn-tactile btn-tactile-compact"
                                            data-bs-toggle="modal"
                                            data-bs-target="#deviceModal"
                                            data-id="<?= (int) $d['id'] ?>"
                                            data-code="<?= h($d['device_code']) ?>"
                                            data-name="<?= h($d['device_name']) ?>"
                                            data-ctrl="<?= h($d['controller_type']) ?>"
                                            data-loc="<?= (int) $d['location_id'] ?>"
                                            data-token="<?= h($d['api_token']) ?>"
                                            data-status="<?= h($d['status']) ?>"
                                            onclick="openEditDeviceModal(this)"
                                        >
                                            Edit
                                        </button>
                                        <form method="POST" action="devices.php" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="queue_reset">
                                            <input type="hidden" name="device_id" value="<?= (int) $d['id'] ?>">
                                            <button type="submit" class="btn-tactile btn-tactile-compact">Reset</button>
                                        </form>
                                        <form method="POST" action="devices.php" class="d-inline">
                                            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="trigger_test">
                                            <input type="hidden" name="device_id" value="<?= (int) $d['id'] ?>">
                                            <button type="submit" class="btn-tactile btn-tactile-danger btn-tactile-compact">Test alarm</button>
                                        </form>
                                    </div>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php if ($canManage): ?>
<div class="modal fade" id="deviceModal" tabindex="-1" aria-labelledby="deviceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content cms-card">
            <form method="POST" action="devices.php">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="save_device">
                <input type="hidden" name="device_id" id="dev_id" value="0">
                <div class="modal-header border-bottom">
                    <h4 class="modal-title cms-card-title" id="deviceModalLabel">Register device</h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3 mb-3">
                        <div class="col-sm-5">
                            <label for="dev_code" class="form-label">Device code</label>
                            <input type="text" id="dev_code" name="device_code" class="form-control cms-mono" placeholder="ARD-NODE-02" required>
                        </div>
                        <div class="col-sm-7">
                            <label for="dev_name" class="form-label">Device name</label>
                            <input type="text" id="dev_name" name="device_name" class="form-control" placeholder="Prototype Unit" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="dev_ctrl" class="form-label">Controller type</label>
                        <input type="text" id="dev_ctrl" name="controller_type" class="form-control" value="Arduino Mega/Uno + ESP8266" required>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-sm-7">
                            <label for="dev_loc" class="form-label">Monitoring location</label>
                            <select id="dev_loc" name="location_id" class="form-select" required>
                                <?php foreach ($locations as $loc): ?>
                                    <option value="<?= (int) $loc['id'] ?>">
                                        <?= h($loc['location_name'] . ' (' . $loc['building'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-5">
                            <label for="dev_status" class="form-label">Status</label>
                            <select id="dev_status" name="status" class="form-select">
                                <option value="offline">Offline</option>
                                <option value="online">Online</option>
                                <option value="maintenance">Maintenance</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label for="dev_token" class="form-label">API token</label>
                        <input type="text" id="dev_token" name="api_token" class="form-control cms-mono" placeholder="Auto generated if left blank">
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn-tactile" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-tactile-primary">Save device</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php
$extraScripts = <<<'HTML'
<script>
function openAddDeviceModal() {
    document.getElementById('deviceModalLabel').textContent = 'Register device';
    document.getElementById('dev_id').value = '0';
    document.getElementById('dev_code').value = '';
    document.getElementById('dev_name').value = '';
    document.getElementById('dev_ctrl').value = 'Arduino Mega/Uno + ESP8266';
    document.getElementById('dev_token').value = '';
    document.getElementById('dev_status').value = 'offline';
}

function openEditDeviceModal(btn) {
    document.getElementById('deviceModalLabel').textContent = 'Edit device';
    document.getElementById('dev_id').value = btn.dataset.id || '0';
    document.getElementById('dev_code').value = btn.dataset.code || '';
    document.getElementById('dev_name').value = btn.dataset.name || '';
    document.getElementById('dev_ctrl').value = btn.dataset.ctrl || '';
    document.getElementById('dev_loc').value = btn.dataset.loc || '';
    document.getElementById('dev_token').value = btn.dataset.token || '';
    document.getElementById('dev_status').value = btn.dataset.status || 'offline';
}
</script>
HTML;
require __DIR__ . '/includes/footer.php';
?>
