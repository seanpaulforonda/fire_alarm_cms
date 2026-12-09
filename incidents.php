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
        $flashError = 'Viewer accounts cannot acknowledge, resolve, or log incidents.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'acknowledge') {
            $incId = (int) ($_POST['incident_id'] ?? 0);
            if ($incId > 0) {
                $pdo->prepare("
                    UPDATE fire_incidents
                    SET status = 'acknowledged',
                        acknowledged_by = :uid,
                        acknowledged_at = COALESCE(acknowledged_at, NOW())
                    WHERE id = :id AND status = 'active'
                ")->execute([':uid' => $currentUser['id'], ':id' => $incId]);
                log_user_activity($pdo, $currentUser['id'], 'INCIDENT_ACK', 'Fire Incidents', "Acknowledged incident #{$incId}");
                $flashSuccess = "Incident #{$incId} acknowledged.";
            }
        } elseif ($action === 'resolve' || $action === 'false_alarm') {
            $incId = (int) ($_POST['incident_id'] ?? 0);
            $notes = trim((string) ($_POST['resolution_notes'] ?? ''));
            $newStatus = ($action === 'false_alarm') ? 'false_alarm' : 'resolved';

            if ($incId > 0) {
                $stmtRow = $pdo->prepare("SELECT device_id FROM fire_incidents WHERE id = :id LIMIT 1");
                $stmtRow->execute([':id' => $incId]);
                $incRow = $stmtRow->fetch();

                if ($incRow) {
                    $defaultNote = ($newStatus === 'false_alarm')
                        ? 'Marked as false alarm by ' . $currentUser['full_name']
                        : 'Resolved and alarm reset by ' . $currentUser['full_name'];
                    $finalNotes = $notes !== '' ? $notes : $defaultNote;

                    $pdo->prepare("
                        UPDATE fire_incidents
                        SET status = :st,
                            resolved_by = :uid,
                            resolved_at = NOW(),
                            resolution_notes = :notes
                        WHERE id = :id
                    ")->execute([
                        ':st'    => $newStatus,
                        ':uid'   => $currentUser['id'],
                        ':notes' => $finalNotes,
                        ':id'    => $incId,
                    ]);

                    reset_device_alarm($pdo, (int) $incRow['device_id'], 'reset_web', $currentUser['id'], $finalNotes);
                    log_user_activity($pdo, $currentUser['id'], 'INCIDENT_RESOLVE', 'Fire Incidents', "Incident #{$incId} marked {$newStatus}");
                    $flashSuccess = "Incident #{$incId} marked {$newStatus} and hardware reset queued.";
                }
            }
        } elseif ($action === 'create_manual') {
            $deviceId = (int) ($_POST['device_id'] ?? 0);
            $severity = ((string) ($_POST['severity'] ?? 'critical')) === 'warning' ? 'warning' : 'critical';
            $notes    = trim((string) ($_POST['resolution_notes'] ?? 'Manual fire drill or operator reported incident'));

            $stmtDev = $pdo->prepare("SELECT id, device_name, location_id FROM devices WHERE id = :id LIMIT 1");
            $stmtDev->execute([':id' => $deviceId]);
            $dev = $stmtDev->fetch();

            if (!$dev) {
                $flashError = 'Select a valid monitoring device.';
            } else {
                $pdo->prepare("
                    INSERT INTO fire_incidents (device_id, location_id, trigger_source, severity, resolution_notes, status)
                    VALUES (:dev, :loc, 'manual', :sev, :notes, 'active')
                ")->execute([
                    ':dev'   => (int) $dev['id'],
                    ':loc'   => (int) $dev['location_id'],
                    ':sev'   => $severity,
                    ':notes' => $notes,
                ]);
                $newIncId = (int) $pdo->lastInsertId();

                $pdo->prepare("UPDATE devices SET alarm_active = 1, pending_command = 'trigger_alarm' WHERE id = :id")
                    ->execute([':id' => (int) $dev['id']]);
                $pdo->prepare("
                    INSERT INTO alarm_logs (device_id, incident_id, alarm_action, buzzer_state, led_state, relay_state, triggered_by_user_id, remarks)
                    VALUES (:dev, :inc, 'activated', 1, 'red', 1, :uid, :rem)
                ")->execute([
                    ':dev' => (int) $dev['id'],
                    ':inc' => $newIncId,
                    ':uid' => $currentUser['id'],
                    ':rem' => $notes,
                ]);
                $pdo->prepare("
                    INSERT INTO notifications (incident_id, device_id, alert_type, severity, title, message)
                    VALUES (:inc, :dev, 'fire_alert', 'danger', :title, :msg)
                ")->execute([
                    ':inc'   => $newIncId,
                    ':dev'   => (int) $dev['id'],
                    ':title' => 'Manual Fire Incident Logged',
                    ':msg'   => $dev['device_name'] . ': ' . $notes,
                ]);
                log_user_activity($pdo, $currentUser['id'], 'INCIDENT_MANUAL', 'Fire Incidents', "Logged manual incident #{$newIncId}");
                $flashSuccess = "Manual incident #{$newIncId} logged and alarm activated.";
            }
        }
    }
}

$tab = (string) ($_GET['tab'] ?? 'all');
$whereSql = '';
if ($tab === 'active') {
    $whereSql = "WHERE i.status = 'active'";
} elseif ($tab === 'acknowledged') {
    $whereSql = "WHERE i.status = 'acknowledged'";
} elseif ($tab === 'resolved') {
    $whereSql = "WHERE i.status = 'resolved'";
} elseif ($tab === 'false_alarm') {
    $whereSql = "WHERE i.status = 'false_alarm'";
}

$incidents = $pdo->query("
    SELECT i.*, d.device_code, d.device_name, l.location_name,
           ua.full_name AS ack_user, ur.full_name AS res_user
    FROM fire_incidents i
    JOIN devices d ON d.id = i.device_id
    JOIN monitoring_locations l ON l.id = i.location_id
    LEFT JOIN users ua ON ua.id = i.acknowledged_by
    LEFT JOIN users ur ON ur.id = i.resolved_by
    {$whereSql}
    ORDER BY i.id DESC
")->fetchAll();

$devicesList = $pdo->query("SELECT id, device_code, device_name FROM devices ORDER BY id ASC")->fetchAll();

$pageTitle = 'Fire Incident Management';
require __DIR__ . '/includes/header.php';
?>

<div class="cms-page-head">
    <h2 class="cms-page-title">Fire incidents</h2>
    <?php if ($canManage): ?>
        <button type="button" class="btn-tactile-primary" data-bs-toggle="modal" data-bs-target="#manualIncidentModal">
            Log manual incident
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

<ul class="nav nav-tabs mb-3">
    <?php
    $tabs = [
        'all'          => 'All incidents',
        'active'       => 'Active / Unresolved',
        'acknowledged' => 'Acknowledged',
        'resolved'     => 'Resolved',
        'false_alarm'  => 'False alarm',
    ];
    foreach ($tabs as $key => $label):
    ?>
        <li class="nav-item">
            <a class="nav-link<?= $tab === $key ? ' active' : '' ?>" href="incidents.php?tab=<?= h($key) ?>"><?= h($label) ?></a>
        </li>
    <?php endforeach; ?>
</ul>

<div class="cms-card">
    <div class="cms-card-header">
        <h3 class="cms-card-title"><?= h($tabs[$tab] ?? 'All incidents') ?></h3>
        <span class="cms-count-meta"><?= count($incidents) ?> records</span>
    </div>

    <?php if (empty($incidents)): ?>
        <div class="cms-card-body">
            <div class="cms-empty-state">
                <div class="cms-empty-state-title">No incidents in this view</div>
                <p class="mb-0" style="font-size: 12.5px;">Automatic incidents appear here whenever a sensor crosses danger thresholds.</p>
            </div>
        </div>
    <?php else: ?>
        <div class="cms-table-wrap border-0 shadow-none">
            <table class="cms-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Started at</th>
                        <th>Device &amp; location</th>
                        <th>Trigger</th>
                        <th>Peak readings</th>
                        <th>Status</th>
                        <th>Handled by / notes</th>
                        <?php if ($canManage): ?>
                            <th>Actions</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($incidents as $inc): ?>
                        <?php
                        $st = $inc['status'];
                        $pillClass = $st === 'active' ? 'cms-pill-danger' : ($st === 'acknowledged' ? 'cms-pill-warning' : ($st === 'resolved' ? 'cms-pill-normal' : 'cms-pill-neutral'));
                        ?>
                        <tr>
                            <td class="cms-mono">#<?= (int) $inc['id'] ?></td>
                            <td class="cms-mono"><?= h($inc['started_at']) ?></td>
                            <td>
                                <div><?= h($inc['device_name']) ?></div>
                                <div style="font-size: 12px; color: var(--root-ink-10);"><?= h($inc['location_name']) ?></div>
                            </td>
                            <td>
                                <span class="cms-pill cms-pill-neutral"><?= h(strtoupper(str_replace('_', ' ', $inc['trigger_source']))) ?></span>
                            </td>
                            <td class="cms-mono" style="font-size: 12px;">
                                Smoke: <?= number_format((float) $inc['peak_smoke'], 1) ?><br>
                                Temp: <?= number_format((float) $inc['peak_temperature'], 1) ?>°C<br>
                                Flame: <?= (int) $inc['flame_state'] === 1 ? 'YES' : 'NO' ?>
                            </td>
                            <td><span class="cms-pill <?= $pillClass ?>"><?= h(strtoupper(str_replace('_', ' ', $st))) ?></span></td>
                            <td style="max-width: 240px;">
                                <?php if ($inc['ack_user']): ?>
                                    <div style="font-size: 11.5px;">Ack: <?= h($inc['ack_user']) ?></div>
                                <?php endif; ?>
                                <?php if ($inc['res_user']): ?>
                                    <div style="font-size: 11.5px;">Res: <?= h($inc['res_user']) ?></div>
                                <?php endif; ?>
                                <?php if ($inc['resolution_notes']): ?>
                                    <div style="font-size: 12px; color: var(--root-ink-12);"><?= h($inc['resolution_notes']) ?></div>
                                <?php elseif (!$inc['ack_user'] && !$inc['res_user']): ?>
                                    <span style="color: var(--root-ink-10);">Awaiting response</span>
                                <?php endif; ?>
                            </td>
                            <?php if ($canManage): ?>
                                <td>
                                    <div class="d-flex flex-column gap-1">
                                        <?php if ($st === 'active'): ?>
                                            <form method="POST" action="incidents.php?tab=<?= h($tab) ?>">
                                                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="acknowledge">
                                                <input type="hidden" name="incident_id" value="<?= (int) $inc['id'] ?>">
                                                <button type="submit" class="btn-tactile btn-tactile-compact w-100">Acknowledge</button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if (in_array($st, ['active', 'acknowledged'], true)): ?>
                                            <button
                                                type="button"
                                                class="btn-tactile-primary btn-tactile-compact"
                                                data-bs-toggle="modal"
                                                data-bs-target="#resolveModal"
                                                data-id="<?= (int) $inc['id'] ?>"
                                                data-mode="resolve"
                                                onclick="openResolveModal(this)"
                                            >
                                                Resolve &amp; reset
                                            </button>
                                            <button
                                                type="button"
                                                class="btn-tactile btn-tactile-compact"
                                                data-bs-toggle="modal"
                                                data-bs-target="#resolveModal"
                                                data-id="<?= (int) $inc['id'] ?>"
                                                data-mode="false_alarm"
                                                onclick="openResolveModal(this)"
                                            >
                                                False alarm
                                            </button>
                                        <?php endif; ?>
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
<div class="modal fade" id="resolveModal" tabindex="-1" aria-labelledby="resolveModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content cms-card">
            <form method="POST" action="incidents.php?tab=<?= h($tab) ?>">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" id="res_action" value="resolve">
                <input type="hidden" name="incident_id" id="res_inc_id" value="0">
                <div class="modal-header border-bottom">
                    <h4 class="modal-title cms-card-title" id="resolveModalLabel">Resolve incident and reset alarm</h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label for="res_notes" class="form-label">Resolution notes</label>
                    <textarea id="res_notes" name="resolution_notes" class="form-control" rows="3" placeholder="Describe cause and verification action..." required></textarea>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn-tactile" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="res_submit_btn" class="btn-tactile-primary">Confirm and reset</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="manualIncidentModal" tabindex="-1" aria-labelledby="manualIncidentLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content cms-card">
            <form method="POST" action="incidents.php?tab=<?= h($tab) ?>">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="create_manual">
                <div class="modal-header border-bottom">
                    <h4 class="modal-title cms-card-title" id="manualIncidentLabel">Log manual fire incident</h4>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="man_dev" class="form-label">Device</label>
                        <select id="man_dev" name="device_id" class="form-select" required>
                            <?php foreach ($devicesList as $dl): ?>
                                <option value="<?= (int) $dl['id'] ?>"><?= h($dl['device_code'] . ' (' . $dl['device_name'] . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="man_sev" class="form-label">Severity</label>
                        <select id="man_sev" name="severity" class="form-select">
                            <option value="critical">Critical (Activate alarm)</option>
                            <option value="warning">Warning</option>
                        </select>
                    </div>
                    <div>
                        <label for="man_notes" class="form-label">Incident notes</label>
                        <textarea id="man_notes" name="resolution_notes" class="form-control" rows="3" placeholder="Manual drill or observed hazard details" required></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn-tactile" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn-tactile-danger-solid">Activate and log</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php
$extraScripts = <<<'HTML'
<script>
function openResolveModal(btn) {
    const mode = btn.dataset.mode || 'resolve';
    document.getElementById('res_inc_id').value = btn.dataset.id || '0';
    document.getElementById('res_action').value = mode;
    document.getElementById('res_notes').value = '';
    if (mode === 'false_alarm') {
        document.getElementById('resolveModalLabel').textContent = 'Mark incident as false alarm';
        document.getElementById('res_submit_btn').textContent = 'Mark false alarm and reset';
    } else {
        document.getElementById('resolveModalLabel').textContent = 'Resolve incident and reset alarm';
        document.getElementById('res_submit_btn').textContent = 'Resolve and reset alarm';
    }
}
</script>
HTML;
require __DIR__ . '/includes/footer.php';
?>
