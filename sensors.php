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
        $flashError = 'Viewer accounts cannot delete sensor logs.';
    } elseif (($_POST['action'] ?? '') === 'clear_old_normal') {
        $stmtDel = $pdo->prepare("
            DELETE FROM sensor_logs
            WHERE evaluation_status = 'normal'
              AND recorded_at < (NOW() - INTERVAL 7 DAY)
        ");
        $stmtDel->execute();
        $deleted = $stmtDel->rowCount();
        log_user_activity($pdo, $currentUser['id'], 'SENSOR_CLEANUP', 'Sensor Monitoring', "Cleared {$deleted} normal sensor logs older than 7 days");
        $flashSuccess = "Cleared {$deleted} normal sensor logs older than 7 days.";
    }
}

$filterDevice = (int) ($_GET['device_id'] ?? 0);
$filterStatus = (string) ($_GET['status'] ?? '');
$dateFrom     = trim((string) ($_GET['date_from'] ?? ''));
$dateTo       = trim((string) ($_GET['date_to'] ?? ''));

$where = [];
$params = [];

if ($filterDevice > 0) {
    $where[] = 's.device_id = :dev';
    $params[':dev'] = $filterDevice;
}
if (in_array($filterStatus, ['normal', 'warning', 'danger'], true)) {
    $where[] = 's.evaluation_status = :st';
    $params[':st'] = $filterStatus;
}
if ($dateFrom !== '') {
    $where[] = 'DATE(s.recorded_at) >= :df';
    $params[':df'] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = 'DATE(s.recorded_at) <= :dt';
    $params[':dt'] = $dateTo;
}

$whereSql = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';

$sqlLogs = "
    SELECT s.*, d.device_code, d.device_name
    FROM sensor_logs s
    JOIN devices d ON d.id = s.device_id
    {$whereSql}
    ORDER BY s.id DESC
    LIMIT 100
";
$stmtLogs = $pdo->prepare($sqlLogs);
$stmtLogs->execute($params);
$logs = $stmtLogs->fetchAll();

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sensor_logs_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Log ID', 'Recorded At', 'Device Code', 'Device Name', 'Smoke Value', 'Flame Detected', 'Flame Raw', 'Temperature (C)', 'Humidity (%)', 'Status']);
    foreach ($logs as $row) {
        fputcsv($out, [
            $row['id'],
            $row['recorded_at'],
            $row['device_code'],
            $row['device_name'],
            $row['smoke_value'],
            $row['flame_detected'] ? 'DETECTED' : 'CLEAR',
            $row['flame_raw'],
            $row['temperature_c'],
            $row['humidity_pct'],
            strtoupper($row['evaluation_status']),
        ]);
    }
    fclose($out);
    exit;
}

$devicesList = $pdo->query("SELECT id, device_code, device_name FROM devices ORDER BY id ASC")->fetchAll();

$pageTitle = 'Sensor Monitoring';
require __DIR__ . '/includes/header.php';
?>

<div class="cms-page-head">
    <h2 class="cms-page-title">Sensor monitoring</h2>
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <a href="sensors.php?<?= h(http_build_query(['device_id' => $filterDevice, 'status' => $filterStatus, 'date_from' => $dateFrom, 'date_to' => $dateTo, 'export' => 'csv'])) ?>" class="btn-tactile">
            Export CSV
        </a>
        <?php if ($canManage): ?>
            <form method="POST" action="sensors.php" class="d-inline" onsubmit="return confirm('Delete normal sensor logs older than 7 days?');">
                <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">
                <input type="hidden" name="action" value="clear_old_normal">
                <button type="submit" class="btn-tactile">Clear old normal logs</button>
            </form>
        <?php endif; ?>
    </div>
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

<!-- Live Sensor Gauges & LED Indicator -->
<section class="cms-telemetry-band cols-4 mb-4" aria-label="Latest sensor readings">
    <div class="cms-telemetry-cell">
        <div class="cms-metric-label mb-1">Smoke (MQ-2)</div>
        <div id="live-sens-smoke" class="cms-metric-value">--</div>
        <div id="live-sens-smoke-sub" class="cms-telemetry-sub">Waiting for sample</div>
    </div>
    <div class="cms-telemetry-cell">
        <div class="cms-metric-label mb-1">Flame sensor</div>
        <div id="live-sens-flame" class="cms-metric-value">--</div>
        <div id="live-sens-flame-raw" class="cms-telemetry-sub">Raw --</div>
    </div>
    <div class="cms-telemetry-cell">
        <div class="cms-metric-label mb-1">Temperature &amp; humidity</div>
        <div id="live-sens-temp" class="cms-metric-value">--</div>
        <div id="live-sens-hum" class="cms-telemetry-sub">Humidity --</div>
    </div>
    <div class="cms-telemetry-cell">
        <div class="cms-metric-label mb-2">Warning LED</div>
        <div class="d-flex align-items-center gap-2">
            <span id="live-sens-led" class="cms-led cms-led-off" style="width: 16px; height: 16px;" aria-hidden="true"></span>
            <span id="live-sens-led-text" class="cms-metric-value" style="font-size: 20px;">STANDBY</span>
        </div>
        <div id="live-sens-time" class="cms-telemetry-sub">No reading yet</div>
    </div>
</section>

<!-- Filter Bar -->
<div class="cms-card mb-3">
    <div class="cms-card-body">
        <form method="GET" action="sensors.php" class="row g-3 align-items-end">
            <div class="col-sm-6 col-md-3">
                <label for="f_dev" class="form-label">Device</label>
                <select id="f_dev" name="device_id" class="form-select">
                    <option value="0">All devices</option>
                    <?php foreach ($devicesList as $dl): ?>
                        <option value="<?= (int) $dl['id'] ?>" <?= $filterDevice === (int) $dl['id'] ? 'selected' : '' ?>>
                            <?= h($dl['device_code'] . ' (' . $dl['device_name'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-6 col-md-2">
                <label for="f_status" class="form-label">Status</label>
                <select id="f_status" name="status" class="form-select">
                    <option value="">All statuses</option>
                    <option value="normal" <?= $filterStatus === 'normal' ? 'selected' : '' ?>>Normal</option>
                    <option value="warning" <?= $filterStatus === 'warning' ? 'selected' : '' ?>>Warning</option>
                    <option value="danger" <?= $filterStatus === 'danger' ? 'selected' : '' ?>>Danger</option>
                </select>
            </div>
            <div class="col-sm-6 col-md-2">
                <label for="f_from" class="form-label">From date</label>
                <input type="date" id="f_from" name="date_from" class="form-control" value="<?= h($dateFrom) ?>">
            </div>
            <div class="col-sm-6 col-md-2">
                <label for="f_to" class="form-label">To date</label>
                <input type="date" id="f_to" name="date_to" class="form-control" value="<?= h($dateTo) ?>">
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn-tactile-primary">Apply filters</button>
                <a href="sensors.php" class="btn-tactile">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Historical Sensor Logs Table -->
<div class="cms-card">
    <div class="cms-card-header">
        <h3 class="cms-card-title">Recent sensor readings</h3>
        <span class="cms-count-meta"><?= count($logs) ?> rows</span>
    </div>

    <?php if (empty($logs)): ?>
        <div class="cms-card-body">
            <div class="cms-empty-state">
                <div class="cms-empty-state-title">No matching sensor logs</div>
                <p class="mb-0" style="font-size: 12.5px;">Adjust your filters or wait for incoming hardware telemetry rows.</p>
            </div>
        </div>
    <?php else: ?>
        <div class="cms-table-wrap border-0 shadow-none">
            <table class="cms-table">
                <thead>
                    <tr>
                        <th>Recorded at</th>
                        <th>Device</th>
                        <th>Smoke (MQ-2)</th>
                        <th>Flame</th>
                        <th>Temp (°C)</th>
                        <th>Humidity (%)</th>
                        <th>Evaluation</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $row): ?>
                        <?php
                        $eval = $row['evaluation_status'];
                        $pillClass = $eval === 'danger' ? 'cms-pill-danger' : ($eval === 'warning' ? 'cms-pill-warning' : 'cms-pill-normal');
                        ?>
                        <tr>
                            <td class="cms-mono"><?= h($row['recorded_at']) ?></td>
                            <td>
                                <div><?= h($row['device_name']) ?></div>
                                <div class="cms-mono" style="font-size: 11.5px; color: var(--root-ink-10);"><?= h($row['device_code']) ?></div>
                            </td>
                            <td class="cms-mono"><?= number_format((float) $row['smoke_value'], 1) ?></td>
                            <td>
                                <span class="cms-pill <?= (int) $row['flame_detected'] === 1 ? 'cms-pill-danger' : 'cms-pill-neutral' ?>">
                                    <?= (int) $row['flame_detected'] === 1 ? 'DETECTED' : 'CLEAR' ?>
                                </span>
                                <span class="cms-mono" style="font-size: 11.5px; color: var(--root-ink-10);">
                                    (raw: <?= $row['flame_raw'] !== null ? (int) $row['flame_raw'] : '--' ?>)
                                </span>
                            </td>
                            <td class="cms-mono"><?= number_format((float) $row['temperature_c'], 1) ?>°C</td>
                            <td class="cms-mono"><?= $row['humidity_pct'] !== null ? number_format((float) $row['humidity_pct'], 1) . '%' : '--' ?></td>
                            <td><span class="cms-pill <?= $pillClass ?>"><?= h(strtoupper($eval)) ?></span></td>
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
window.updateDashboardWidgets = function(data) {
    const s = data.latest_sensor;
    if (!s) return;

    window.animateMetricChange(document.getElementById('live-sens-smoke'), Number(s.smoke_value).toFixed(1));
    document.getElementById('live-sens-smoke-sub').textContent = `Device: ${s.device_code}`;

    const flameOn = Number(s.flame_detected) === 1;
    window.animateMetricChange(document.getElementById('live-sens-flame'), flameOn ? 'DETECTED' : 'CLEAR');
    document.getElementById('live-sens-flame-raw').textContent = `Raw input: ${s.flame_raw ?? '--'}`;

    window.animateMetricChange(document.getElementById('live-sens-temp'), `${Number(s.temperature_c).toFixed(1)}°C`);
    document.getElementById('live-sens-hum').textContent = `Humidity: ${s.humidity_pct !== null ? Number(s.humidity_pct).toFixed(1) + '%' : '--'}`;

    const ledEl = document.getElementById('live-sens-led');
    const ledText = document.getElementById('live-sens-led-text');
    if (s.evaluation_status === 'danger' || Number(s.alarm_active) === 1) {
        ledEl.className = 'cms-led cms-led-red';
        ledText.textContent = 'RED';
    } else if (s.evaluation_status === 'warning') {
        ledEl.className = 'cms-led cms-led-yellow';
        ledText.textContent = 'YELLOW';
    } else {
        ledEl.className = 'cms-led cms-led-green';
        ledText.textContent = 'GREEN';
    }
    document.getElementById('live-sens-time').textContent = `Updated: ${s.recorded_at}`;
};
</script>
HTML;
require __DIR__ . '/includes/footer.php';
?>
