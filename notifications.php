<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
$currentUser = require_login();
$pdo = get_db();

$flashSuccess = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'mark_one') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare("UPDATE notifications SET is_read = 1, read_by = :uid, read_at = NOW() WHERE id = :id")
                ->execute([':uid' => $currentUser['id'], ':id' => $id]);
            $flashSuccess = 'Notification marked as read.';
        }
    } elseif ($action === 'mark_all') {
        $pdo->prepare("UPDATE notifications SET is_read = 1, read_by = :uid, read_at = NOW() WHERE is_read = 0")
            ->execute([':uid' => $currentUser['id']]);
        log_user_activity($pdo, $currentUser['id'], 'NOTIF_READ_ALL', 'Notifications', 'Marked all notifications as read');
        $flashSuccess = 'All notifications marked as read.';
    }
}

$filterView = (string) ($_GET['view'] ?? 'all');
$filterType = (string) ($_GET['type'] ?? '');

$where = [];
$params = [];

if ($filterView === 'unread') {
    $where[] = 'n.is_read = 0';
}
$allowedTypes = ['fire_alert', 'high_temp', 'smoke_warning', 'device_offline', 'alarm_reset', 'system'];
if (in_array($filterType, $allowedTypes, true)) {
    $where[] = 'n.alert_type = :tp';
    $params[':tp'] = $filterType;
}

$whereSql = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("
    SELECT n.*, d.device_code, u.full_name AS read_user
    FROM notifications n
    LEFT JOIN devices d ON d.id = n.device_id
    LEFT JOIN users u ON u.id = n.read_by
    {$whereSql}
    ORDER BY n.id DESC
    LIMIT 150
");
$stmt->execute($params);
$notifications = $stmt->fetchAll();

$pageTitle = 'Notifications & Alerts';
require __DIR__ . '/includes/header.php';
?>

<div class="cms-page-head">
    <h2 class="cms-page-title">Notifications and alerts</h2>
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <button type="button" class="btn-tactile" onclick="testSirenAndToast()">
            Test siren and alert
        </button>
        <form method="POST" action="notifications.php" class="d-inline">
            <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="mark_all">
            <button type="submit" class="btn-tactile-primary">Mark all read</button>
        </form>
    </div>
</div>

<?php if ($flashSuccess !== ''): ?>
    <div class="cms-pill cms-pill-success w-100 justify-content-start py-2 px-3 mb-3" style="border-radius: var(--radius-control); white-space: normal;" role="status">
        <?= h($flashSuccess) ?>
    </div>
<?php endif; ?>

<div class="cms-card mb-3">
    <div class="cms-card-body">
        <form method="GET" action="notifications.php" class="row g-3 align-items-end">
            <div class="col-sm-4 col-md-3">
                <label for="n_view" class="form-label">Read state</label>
                <select id="n_view" name="view" class="form-select">
                    <option value="all" <?= $filterView === 'all' ? 'selected' : '' ?>>All notifications</option>
                    <option value="unread" <?= $filterView === 'unread' ? 'selected' : '' ?>>Unread only</option>
                </select>
            </div>
            <div class="col-sm-4 col-md-3">
                <label for="n_type" class="form-label">Alert type</label>
                <select id="n_type" name="type" class="form-select">
                    <option value="">All types</option>
                    <option value="fire_alert" <?= $filterType === 'fire_alert' ? 'selected' : '' ?>>Fire alert</option>
                    <option value="high_temp" <?= $filterType === 'high_temp' ? 'selected' : '' ?>>High temperature</option>
                    <option value="smoke_warning" <?= $filterType === 'smoke_warning' ? 'selected' : '' ?>>Smoke warning</option>
                    <option value="device_offline" <?= $filterType === 'device_offline' ? 'selected' : '' ?>>Device offline</option>
                    <option value="alarm_reset" <?= $filterType === 'alarm_reset' ? 'selected' : '' ?>>Alarm reset</option>
                    <option value="system" <?= $filterType === 'system' ? 'selected' : '' ?>>System</option>
                </select>
            </div>
            <div class="col-sm-4 col-md-3 d-flex gap-2">
                <button type="submit" class="btn-tactile-primary">Filter</button>
                <a href="notifications.php" class="btn-tactile">Reset</a>
            </div>
        </form>
    </div>
</div>

<div class="cms-card">
    <div class="cms-card-header">
        <h3 class="cms-card-title">Alert feed</h3>
        <span class="cms-count-meta"><?= count($notifications) ?> items</span>
    </div>

    <?php if (empty($notifications)): ?>
        <div class="cms-card-body">
            <div class="cms-empty-state">
                <div class="cms-empty-state-title">No notifications found</div>
                <p class="mb-0" style="font-size: 12.5px;">Switch to All notifications or wait for incoming hardware alerts.</p>
            </div>
        </div>
    <?php else: ?>
        <div class="cms-table-wrap border-0 shadow-none">
            <table class="cms-table">
                <thead>
                    <tr>
                        <th>Timestamp</th>
                        <th>Severity</th>
                        <th>Type</th>
                        <th>Title &amp; message</th>
                        <th>Device</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($notifications as $n): ?>
                        <?php
                        $sevClass = $n['severity'] === 'danger' ? 'cms-pill-danger' : ($n['severity'] === 'warning' ? 'cms-pill-warning' : 'cms-pill-info');
                        ?>
                        <tr>
                            <td class="cms-mono"><?= h($n['created_at']) ?></td>
                            <td><span class="cms-pill <?= $sevClass ?>"><?= h(strtoupper($n['severity'])) ?></span></td>
                            <td class="cms-mono" style="font-size: 12px;"><?= h($n['alert_type']) ?></td>
                            <td>
                                <div style="font-weight: 600; color: var(--root-ink-12);"><?= h($n['title']) ?></div>
                                <div style="font-size: 12.5px;"><?= h($n['message']) ?></div>
                            </td>
                            <td class="cms-mono"><?= $n['device_code'] ? h($n['device_code']) : '--' ?></td>
                            <td>
                                <?php if ((int) $n['is_read'] === 1): ?>
                                    <span class="cms-pill cms-pill-neutral">Read</span>
                                <?php else: ?>
                                    <span class="cms-pill cms-pill-warning">Unread</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ((int) $n['is_read'] === 0): ?>
                                    <form method="POST" action="notifications.php" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="mark_one">
                                        <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
                                        <button type="submit" class="btn-tactile btn-tactile-compact">Mark read</button>
                                    </form>
                                <?php else: ?>
                                    <span style="font-size: 11.5px; color: var(--root-ink-10);">
                                        <?= $n['read_user'] ? 'By ' . h($n['read_user']) : 'Cleared' ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
function testSirenAndToast() {
    window.playEmergencyTone();
    window.showCmsToast('Test emergency audio tone and visual popup verified.', 'danger');
}
</script>
HTML;
require __DIR__ . '/includes/footer.php';
?>
