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
        $flashError = 'Viewer accounts cannot reset or test hardware alarms.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'reset_all') {
            $devices = $pdo->query("SELECT id FROM devices")->fetchAll();
            foreach ($devices as $d) {
                reset_device_alarm($pdo, (int) $d['id'], 'reset_web', $currentUser['id'], 'All active alarms reset from Alarm History page');
            }
            log_user_activity($pdo, $currentUser['id'], 'ALARM_RESET', 'Alarm History', 'Reset all active alarms from web console');
            $flashSuccess = 'Reset command queued for all devices.';
        } elseif ($action === 'trigger_test') {
            $dev = $pdo->query("SELECT id, device_code FROM devices ORDER BY id ASC LIMIT 1")->fetch();
            if ($dev) {
                $pdo->prepare("UPDATE devices SET pending_command = 'trigger_alarm', alarm_active = 1 WHERE id = :id")
                    ->execute([':id' => (int) $dev['id']]);
                $pdo->prepare("
                    INSERT INTO alarm_logs (device_id, alarm_action, buzzer_state, led_state, relay_state, triggered_by_user_id, remarks)
                    VALUES (:dev, 'test_triggered', 1, 'red', 1, :uid, 'Alarm test triggered from Alarm History page')
                ")->execute([':dev' => (int) $dev['id'], ':uid' => $currentUser['id']]);
                log_user_activity($pdo, $currentUser['id'], 'ALARM_TEST', 'Alarm History', 'Triggered alarm test on ' . $dev['device_code']);
                $flashSuccess = "Test alarm queued for {$dev['device_code']}.";
            } else {
                $flashError = 'No registered device found to test.';
            }
        }
    }
}

$alarmLogs = $pdo->query("
    SELECT a.*, d.device_code, d.device_name, u.full_name AS actor_name
    FROM alarm_logs a
    JOIN devices d ON d.id = a.device_id
    LEFT JOIN users u ON u.id = a.triggered_by_user_id
    ORDER BY a.id DESC
    LIMIT 150
")->fetchAll();

$pageTitle = 'Alarm History & Logs';
require __DIR__ . '/includes/header.php';
?>

<div class="cms-page-head">
    <h2 class="cms-page-title">Alarm history and logs</h2>
    <?php if ($canManage): ?>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <form method="POST" action="alarms.php" class="d-inline">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="reset_all">
                <button type="submit" class="btn-tactile-primary">Reset all alarms</button>
            </form>
            <form method="POST" action="alarms.php" class="d-inline">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="trigger_test">
                <button type="submit" class="btn-tactile btn-tactile-danger">Trigger test</button>
            </form>
        </div>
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
        <h3 class="cms-card-title">Alarm event history</h3>
        <span class="cms-count-meta"><?= count($alarmLogs) ?> entries</span>
    </div>

    <?php if (empty($alarmLogs)): ?>
        <div class="cms-card-body">
            <div class="cms-empty-state">
                <div class="cms-empty-state-title">No alarm events recorded yet</div>
                <p class="mb-0" style="font-size: 12.5px;">Alarm activations and reset events will appear here when triggered.</p>
            </div>
        </div>
    <?php else: ?>
        <div class="cms-table-wrap border-0 shadow-none">
            <table class="cms-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Logged at</th>
                        <th>Device</th>
                        <th>Incident</th>
                        <th>Action</th>
                        <th>Buzzer</th>
                        <th>LED</th>
                        <th>Relay</th>
                        <th>Triggered by</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($alarmLogs as $log): ?>
                        <?php
                        $act = $log['alarm_action'];
                        $actPill = in_array($act, ['activated', 'test_triggered'], true) ? 'cms-pill-danger' : 'cms-pill-normal';
                        $ledClass = 'cms-led-' . $log['led_state'];
                        ?>
                        <tr>
                            <td class="cms-mono">#<?= (int) $log['id'] ?></td>
                            <td class="cms-mono"><?= h($log['logged_at']) ?></td>
                            <td><?= h($log['device_code']) ?></td>
                            <td class="cms-mono"><?= $log['incident_id'] ? '#' . (int) $log['incident_id'] : '--' ?></td>
                            <td><span class="cms-pill <?= $actPill ?>"><?= h(strtoupper(str_replace('_', ' ', $act))) ?></span></td>
                            <td>
                                <span class="cms-pill <?= (int) $log['buzzer_state'] === 1 ? 'cms-pill-danger' : 'cms-pill-neutral' ?>">
                                    <?= (int) $log['buzzer_state'] === 1 ? 'ON' : 'OFF' ?>
                                </span>
                            </td>
                            <td>
                                <span class="cms-led <?= h($ledClass) ?>" aria-hidden="true"></span>
                                <span class="cms-mono ms-1"><?= h(strtoupper($log['led_state'])) ?></span>
                            </td>
                            <td><?= (int) $log['relay_state'] === 1 ? 'ACTIVE' : 'INACTIVE' ?></td>
                            <td><?= $log['actor_name'] ? h($log['actor_name']) : 'System / Hardware' ?></td>
                            <td><?= h($log['remarks'] ?? '--') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
