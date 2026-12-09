<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
$currentUser = require_login();
$pdo = get_db();

$period   = (string) ($_GET['period'] ?? 'weekly');
$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo   = trim((string) ($_GET['date_to'] ?? ''));

$today = date('Y-m-d');
if ($period === 'daily') {
    $startDate = $today;
    $endDate   = $today;
    $periodLabel = 'Daily Report (' . $today . ')';
} elseif ($period === 'monthly') {
    $startDate = date('Y-m-d', strtotime('-29 days'));
    $endDate   = $today;
    $periodLabel = 'Monthly Report (Last 30 Days)';
} elseif ($period === 'custom' && $dateFrom !== '' && $dateTo !== '') {
    $startDate = $dateFrom;
    $endDate   = $dateTo;
    $periodLabel = "Custom Report ({$startDate} to {$endDate})";
} else {
    $period    = 'weekly';
    $startDate = date('Y-m-d', strtotime('-6 days'));
    $endDate   = $today;
    $periodLabel = 'Weekly Report (Last 7 Days)';
}

$rangeParams = [':s' => $startDate, ':e' => $endDate];

$stmtSummary = $pdo->prepare("
    SELECT COUNT(*) AS total_incidents,
           SUM(CASE WHEN status <> 'false_alarm' THEN 1 ELSE 0 END) AS real_incidents,
           SUM(CASE WHEN status = 'false_alarm' THEN 1 ELSE 0 END) AS false_alarms,
           COALESCE(MAX(peak_smoke), 0) AS peak_smoke,
           COALESCE(MAX(peak_temperature), 0) AS peak_temp,
           AVG(CASE WHEN resolved_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, started_at, resolved_at) END) AS avg_res_min
    FROM fire_incidents
    WHERE DATE(started_at) BETWEEN :s AND :e
");
$stmtSummary->execute($rangeParams);
$summary = $stmtSummary->fetch() ?: [
    'total_incidents' => 0,
    'real_incidents'  => 0,
    'false_alarms'    => 0,
    'peak_smoke'      => 0,
    'peak_temp'       => 0,
    'avg_res_min'     => null,
];

$stmtAlarms = $pdo->prepare("
    SELECT COUNT(*)
    FROM alarm_logs
    WHERE alarm_action IN ('activated', 'test_triggered')
      AND DATE(logged_at) BETWEEN :s AND :e
");
$stmtAlarms->execute($rangeParams);
$totalAlarmActivations = (int) $stmtAlarms->fetchColumn();

$stmtBySource = $pdo->prepare("
    SELECT trigger_source, COUNT(*) AS cnt
    FROM fire_incidents
    WHERE DATE(started_at) BETWEEN :s AND :e
    GROUP BY trigger_source
    ORDER BY cnt DESC
");
$stmtBySource->execute($rangeParams);
$bySource = $stmtBySource->fetchAll();

$stmtByLocation = $pdo->prepare("
    SELECT l.location_name, COUNT(*) AS cnt
    FROM fire_incidents i
    JOIN monitoring_locations l ON l.id = i.location_id
    WHERE DATE(i.started_at) BETWEEN :s AND :e
    GROUP BY l.id, l.location_name
    ORDER BY cnt DESC
");
$stmtByLocation->execute($rangeParams);
$byLocation = $stmtByLocation->fetchAll();

$stmtLogs = $pdo->prepare("
    SELECT i.*, d.device_code, d.device_name, l.location_name
    FROM fire_incidents i
    JOIN devices d ON d.id = i.device_id
    JOIN monitoring_locations l ON l.id = i.location_id
    WHERE DATE(i.started_at) BETWEEN :s AND :e
    ORDER BY i.id DESC
");
$stmtLogs->execute($rangeParams);
$incidentLogs = $stmtLogs->fetchAll();

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="fire_incident_report_' . $startDate . '_to_' . $endDate . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Incident ID', 'Started At', 'Device Code', 'Location', 'Trigger Source', 'Severity', 'Peak Smoke', 'Peak Temp (C)', 'Flame', 'Status', 'Resolved At', 'Notes']);
    foreach ($incidentLogs as $row) {
        fputcsv($out, [
            $row['id'],
            $row['started_at'],
            $row['device_code'],
            $row['location_name'],
            $row['trigger_source'],
            $row['severity'],
            $row['peak_smoke'],
            $row['peak_temperature'],
            $row['flame_state'] ? 'YES' : 'NO',
            $row['status'],
            $row['resolved_at'],
            $row['resolution_notes'],
        ]);
    }
    fclose($out);
    exit;
}

$pageTitle = 'Reports & Analytics';
require __DIR__ . '/includes/header.php';
?>

<div class="cms-page-head no-print">
    <div>
        <h2 class="cms-page-title"><?= h($periodLabel) ?></h2>
        <p class="cms-page-desc">
            <span class="cms-mono"><?= h($startDate) ?></span> to <span class="cms-mono"><?= h($endDate) ?></span>
            &middot; Prepared by <?= h($currentUser['full_name']) ?>
        </p>
    </div>
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <a href="reports.php?<?= h(http_build_query(['period' => $period, 'date_from' => $startDate, 'date_to' => $endDate, 'export' => 'csv'])) ?>" class="btn-tactile">
            Export CSV
        </a>
        <button type="button" class="btn-tactile-primary" onclick="window.print()">
            Print report
        </button>
    </div>
</div>

<!-- Print Header (only when printing) -->
<div class="cms-card mb-3 d-none d-print-block">
    <div class="cms-card-body d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h3 class="cms-card-title mb-1"><?= h($periodLabel) ?></h3>
            <div style="font-size: 12.5px; color: var(--root-ink-11);">
                Range: <span class="cms-mono"><?= h($startDate) ?></span> to <span class="cms-mono"><?= h($endDate) ?></span>
                | Prepared by: <?= h($currentUser['full_name']) ?>
            </div>
        </div>
        <div class="cms-mono" style="font-size: 12px; color: var(--root-ink-10);">
            Generated <?= date('Y-m-d H:i:s') ?>
        </div>
    </div>
</div>

<!-- Period Selector -->
<div class="cms-card mb-4 no-print">
    <div class="cms-card-body">
        <form method="GET" action="reports.php" class="row g-3 align-items-end">
            <div class="col-sm-4 col-md-3">
                <label for="r_period" class="form-label">Report period</label>
                <select id="r_period" name="period" class="form-select">
                    <option value="daily" <?= $period === 'daily' ? 'selected' : '' ?>>Daily (Today)</option>
                    <option value="weekly" <?= $period === 'weekly' ? 'selected' : '' ?>>Weekly (Last 7 days)</option>
                    <option value="monthly" <?= $period === 'monthly' ? 'selected' : '' ?>>Monthly (Last 30 days)</option>
                    <option value="custom" <?= $period === 'custom' ? 'selected' : '' ?>>Custom date range</option>
                </select>
            </div>
            <div class="col-sm-4 col-md-3">
                <label for="r_from" class="form-label">From</label>
                <input type="date" id="r_from" name="date_from" class="form-control" value="<?= h($startDate) ?>">
            </div>
            <div class="col-sm-4 col-md-3">
                <label for="r_to" class="form-label">To</label>
                <input type="date" id="r_to" name="date_to" class="form-control" value="<?= h($endDate) ?>">
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn-tactile-primary">Generate report</button>
            </div>
        </form>
    </div>
</div>

<!-- Summary Totals -->
<section class="cms-telemetry-band cols-6 mb-4" aria-label="Report summary metrics">
    <div class="cms-telemetry-cell">
        <div class="cms-metric-label">Incidents</div>
        <div class="cms-metric-value" style="font-size: 22px;"><?= (int) $summary['total_incidents'] ?></div>
    </div>
    <div class="cms-telemetry-cell">
        <div class="cms-metric-label">Confirmed</div>
        <div class="cms-metric-value" style="font-size: 22px;"><?= (int) $summary['real_incidents'] ?></div>
    </div>
    <div class="cms-telemetry-cell">
        <div class="cms-metric-label">False alarms</div>
        <div class="cms-metric-value" style="font-size: 22px;"><?= (int) $summary['false_alarms'] ?></div>
    </div>
    <div class="cms-telemetry-cell">
        <div class="cms-metric-label">Peak smoke</div>
        <div class="cms-metric-value" style="font-size: 22px;"><?= number_format((float) $summary['peak_smoke'], 1) ?></div>
    </div>
    <div class="cms-telemetry-cell">
        <div class="cms-metric-label">Peak temp</div>
        <div class="cms-metric-value" style="font-size: 22px;"><?= number_format((float) $summary['peak_temp'], 1) ?>°C</div>
    </div>
    <div class="cms-telemetry-cell">
        <div class="cms-metric-label">Alarms</div>
        <div class="cms-metric-value" style="font-size: 22px;"><?= $totalAlarmActivations ?></div>
        <div class="cms-telemetry-sub">
            Avg resolve <?= $summary['avg_res_min'] !== null ? number_format((float) $summary['avg_res_min'], 1) . 'm' : '--' ?>
        </div>
    </div>
</section>

<!-- Breakdown Tables -->
<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="cms-card h-100">
            <div class="cms-card-header"><h3 class="cms-card-title">Incidents by trigger source</h3></div>
            <div class="cms-table-wrap border-0 shadow-none">
                <table class="cms-table">
                    <thead><tr><th>Trigger source</th><th>Count</th></tr></thead>
                    <tbody>
                        <?php if (empty($bySource)): ?>
                            <tr><td colspan="2" class="text-center py-3">No incidents in selected range.</td></tr>
                        <?php else: ?>
                            <?php foreach ($bySource as $row): ?>
                                <tr>
                                    <td><?= h(strtoupper(str_replace('_', ' ', $row['trigger_source']))) ?></td>
                                    <td class="cms-mono"><?= (int) $row['cnt'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="cms-card h-100">
            <div class="cms-card-header"><h3 class="cms-card-title">Incidents by location</h3></div>
            <div class="cms-table-wrap border-0 shadow-none">
                <table class="cms-table">
                    <thead><tr><th>Monitoring location</th><th>Count</th></tr></thead>
                    <tbody>
                        <?php if (empty($byLocation)): ?>
                            <tr><td colspan="2" class="text-center py-3">No incidents in selected range.</td></tr>
                        <?php else: ?>
                            <?php foreach ($byLocation as $row): ?>
                                <tr>
                                    <td><?= h($row['location_name']) ?></td>
                                    <td class="cms-mono"><?= (int) $row['cnt'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Full Incident Log -->
<div class="cms-card">
    <div class="cms-card-header">
        <h3 class="cms-card-title">Incident log</h3>
        <span class="cms-count-meta"><?= count($incidentLogs) ?> incidents</span>
    </div>
    <?php if (empty($incidentLogs)): ?>
        <div class="cms-card-body">
            <div class="cms-empty-state">
                <div class="cms-empty-state-title">No incidents recorded in this date range</div>
                <p class="mb-0" style="font-size: 12.5px;">Select a wider date range or run a simulated fire incident to test reporting.</p>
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
                        <th>Peak smoke</th>
                        <th>Peak temp</th>
                        <th>Status</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($incidentLogs as $inc): ?>
                        <tr>
                            <td class="cms-mono">#<?= (int) $inc['id'] ?></td>
                            <td class="cms-mono"><?= h($inc['started_at']) ?></td>
                            <td><?= h($inc['device_code']) ?> / <?= h($inc['location_name']) ?></td>
                            <td><?= h(strtoupper(str_replace('_', ' ', $inc['trigger_source']))) ?></td>
                            <td class="cms-mono"><?= number_format((float) $inc['peak_smoke'], 1) ?></td>
                            <td class="cms-mono"><?= number_format((float) $inc['peak_temperature'], 1) ?>°C</td>
                            <td><?= h(strtoupper(str_replace('_', ' ', $inc['status']))) ?></td>
                            <td><?= h($inc['resolution_notes'] ?? '--') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
