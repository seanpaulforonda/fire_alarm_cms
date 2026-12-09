<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
$currentUser = require_login();
$pdo = get_db();

$settings   = get_system_settings($pdo);
$tempWarn   = (float) ($settings['temp_warning_threshold'] ?? 35.0);
$tempDanger = (float) ($settings['temp_danger_threshold'] ?? 40.0);

$latest = $pdo->query("
    SELECT s.temperature_c, s.humidity_pct, s.recorded_at, d.device_code
    FROM sensor_logs s
    JOIN devices d ON d.id = s.device_id
    ORDER BY s.id DESC
    LIMIT 1
")->fetch();

$todayStats = $pdo->query("
    SELECT COUNT(*) AS samples,
           COALESCE(MAX(temperature_c), 0) AS peak_temp,
           COALESCE(AVG(temperature_c), 0) AS avg_temp
    FROM sensor_logs
    WHERE DATE(recorded_at) = CURDATE()
")->fetch() ?: ['samples' => 0, 'peak_temp' => 0, 'avg_temp' => 0];

$trendRows = array_reverse($pdo->query("
    SELECT temperature_c, COALESCE(humidity_pct, 0) AS humidity_pct,
           DATE_FORMAT(recorded_at, '%H:%i:%s') AS time_label
    FROM sensor_logs
    ORDER BY id DESC
    LIMIT 30
")->fetchAll());

$stmtBreaches = $pdo->prepare("
    SELECT s.id, s.temperature_c, s.humidity_pct, s.evaluation_status, s.recorded_at,
           d.device_code, d.device_name, l.location_name
    FROM sensor_logs s
    JOIN devices d ON d.id = s.device_id
    JOIN monitoring_locations l ON l.id = d.location_id
    WHERE s.temperature_c >= :warn
    ORDER BY s.id DESC
    LIMIT 100
");
$stmtBreaches->execute([':warn' => $tempWarn]);
$breaches = $stmtBreaches->fetchAll();

$currentC = $latest ? (float) $latest['temperature_c'] : null;
$currentF = $currentC !== null ? ($currentC * 9 / 5) + 32 : null;
$currentH = ($latest && $latest['humidity_pct'] !== null) ? (float) $latest['humidity_pct'] : null;

$pageTitle = 'Temperature Monitoring';
require __DIR__ . '/includes/header.php';
?>

<div class="cms-page-head">
    <div>
        <h2 class="cms-page-title">Temperature monitoring</h2>
        <p class="cms-page-desc">
            Warning <span class="cms-mono"><?= number_format($tempWarn, 1) ?>°C</span>
            &middot; Danger <span class="cms-mono"><?= number_format($tempDanger, 1) ?>°C</span>
        </p>
    </div>
    <a href="settings.php" class="btn-tactile">Adjust limits</a>
</div>

<section class="cms-telemetry-band cols-4 mb-4" aria-label="Temperature summary">
    <div class="cms-telemetry-cell">
        <div class="cms-metric-label mb-1">Current temperature</div>
        <div id="temp-curr-c" class="cms-metric-value"><?= $currentC !== null ? number_format($currentC, 1) . '°C' : '--' ?></div>
        <div id="temp-curr-f" class="cms-telemetry-sub"><?= $currentF !== null ? number_format($currentF, 1) . '°F' : 'Waiting for sample' ?></div>
    </div>
    <div class="cms-telemetry-cell">
        <div class="cms-metric-label mb-1">Humidity</div>
        <div id="temp-curr-h" class="cms-metric-value"><?= $currentH !== null ? number_format($currentH, 1) . '%' : '--' ?></div>
        <div class="cms-telemetry-sub">Relative humidity</div>
    </div>
    <div class="cms-telemetry-cell">
        <div class="cms-metric-label mb-1">Today peak</div>
        <div class="cms-metric-value"><?= (int) $todayStats['samples'] > 0 ? number_format((float) $todayStats['peak_temp'], 1) . '°C' : '--' ?></div>
        <div class="cms-telemetry-sub tabular-nums"><?= (int) $todayStats['samples'] ?> samples today</div>
    </div>
    <div class="cms-telemetry-cell">
        <div class="cms-metric-label mb-1">Today average</div>
        <div class="cms-metric-value"><?= (int) $todayStats['samples'] > 0 ? number_format((float) $todayStats['avg_temp'], 1) . '°C' : '--' ?></div>
        <div class="cms-telemetry-sub">Daily mean</div>
    </div>
</section>

<div class="cms-card mb-4">
    <div class="cms-card-header">
        <h3 class="cms-card-title">Temperature and humidity</h3>
        <span class="cms-count-meta">Last 30 samples</span>
    </div>
    <div class="cms-card-body">
        <?php if (empty($trendRows)): ?>
            <div class="cms-empty-state">
                <div class="cms-empty-state-title">No DHT22 readings recorded yet</div>
                <p class="mb-0" style="font-size: 12.5px;">Connect an ESP8266/ESP32 hardware node to plot the live thermal trend.</p>
            </div>
        <?php else: ?>
            <div style="position: relative; height: 290px;">
                <canvas id="tempTrendChart" aria-label="Temperature and humidity chart"></canvas>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="cms-card">
    <div class="cms-card-header">
        <h3 class="cms-card-title">Threshold breaches (&gt;= <?= number_format($tempWarn, 1) ?>°C)</h3>
        <span class="cms-count-meta"><?= count($breaches) ?> events</span>
    </div>

    <?php if (empty($breaches)): ?>
        <div class="cms-card-body">
            <div class="cms-empty-state">
                <div class="cms-empty-state-title">No thermal threshold breaches</div>
                <p class="mb-0" style="font-size: 12.5px;">Readings exceeding <?= number_format($tempWarn, 1) ?>°C will be logged here automatically.</p>
            </div>
        </div>
    <?php else: ?>
        <div class="cms-table-wrap border-0 shadow-none">
            <table class="cms-table">
                <thead>
                    <tr>
                        <th>Recorded at</th>
                        <th>Device</th>
                        <th>Location</th>
                        <th>Temperature</th>
                        <th>Humidity</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($breaches as $b): ?>
                        <tr>
                            <td class="cms-mono"><?= h($b['recorded_at']) ?></td>
                            <td><?= h($b['device_name']) ?> (<?= h($b['device_code']) ?>)</td>
                            <td><?= h($b['location_name']) ?></td>
                            <td class="cms-mono"><?= number_format((float) $b['temperature_c'], 1) ?>°C</td>
                            <td class="cms-mono"><?= $b['humidity_pct'] !== null ? number_format((float) $b['humidity_pct'], 1) . '%' : '--' ?></td>
                            <td>
                                <span class="cms-pill <?= $b['evaluation_status'] === 'danger' ? 'cms-pill-danger' : 'cms-pill-warning' ?>">
                                    <?= h(strtoupper($b['evaluation_status'])) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php
$trendJson = json_encode($trendRows);
$warnJson = json_encode($tempWarn);
$dangerJson = json_encode($tempDanger);

$extraScripts = <<<HTML
<script>
const trendData = {$trendJson};
const tempWarnVal = {$warnJson};
const tempDangerVal = {$dangerJson};

if (Array.isArray(trendData) && trendData.length > 0 && document.getElementById('tempTrendChart')) {
    const labels = trendData.map((r) => r.time_label);
    const temps = trendData.map((r) => Number(r.temperature_c));
    const hums = trendData.map((r) => Number(r.humidity_pct));
    const warnLine = labels.map(() => tempWarnVal);
    const dangerLine = labels.map(() => tempDangerVal);

    const tempCtx = document.getElementById('tempTrendChart').getContext('2d');
    const chartFont = { family: "'SF UI Display', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif", size: 11.5 };

    const tempAreaGrad = tempCtx.createLinearGradient(0, 0, 0, 280);
    tempAreaGrad.addColorStop(0, 'rgba(37, 99, 235, 0.18)');
    tempAreaGrad.addColorStop(1, 'rgba(37, 99, 235, 0.0)');

    new Chart(tempCtx, {
        type: 'line',
        data: {
            labels,
            datasets: [
                {
                    label: 'Temperature (°C)',
                    data: temps,
                    borderColor: '#2563eb',
                    backgroundColor: tempAreaGrad,
                    fill: true,
                    borderWidth: 2.25,
                    tension: 0.42,
                    cubicInterpolationMode: 'monotone',
                    pointRadius: 0,
                    pointHoverRadius: 5,
                    pointHoverBackgroundColor: '#ffffff',
                    pointHoverBorderColor: '#2563eb',
                    pointHoverBorderWidth: 2,
                    yAxisID: 'yTemp'
                },
                {
                    label: 'Humidity (%)',
                    data: hums,
                    borderColor: '#0ea5e9',
                    backgroundColor: 'transparent',
                    borderWidth: 2,
                    tension: 0.42,
                    cubicInterpolationMode: 'monotone',
                    pointRadius: 0,
                    pointHoverRadius: 5,
                    pointHoverBackgroundColor: '#ffffff',
                    pointHoverBorderColor: '#0ea5e9',
                    pointHoverBorderWidth: 2,
                    yAxisID: 'yHum'
                },
                {
                    label: 'Warning limit',
                    data: warnLine,
                    borderColor: '#f59e0b',
                    borderDash: [5, 5],
                    borderWidth: 1.4,
                    pointRadius: 0,
                    pointHoverRadius: 0,
                    yAxisID: 'yTemp'
                },
                {
                    label: 'Danger limit',
                    data: dangerLine,
                    borderColor: '#ef4444',
                    borderDash: [4, 4],
                    borderWidth: 1.4,
                    pointRadius: 0,
                    pointHoverRadius: 0,
                    yAxisID: 'yTemp'
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: {
                    align: 'end',
                    labels: {
                        usePointStyle: true,
                        pointStyle: 'circle',
                        boxWidth: 7,
                        boxHeight: 7,
                        padding: 14,
                        font: chartFont,
                        color: '#475569'
                    }
                },
                tooltip: {
                    backgroundColor: '#0f172a',
                    titleColor: '#f8fafc',
                    bodyColor: '#e2e8f0',
                    padding: 10,
                    cornerRadius: 10,
                    displayColors: true,
                    boxWidth: 8,
                    boxHeight: 8,
                    usePointStyle: true,
                    titleFont: chartFont,
                    bodyFont: chartFont
                }
            },
            scales: {
                x: { grid: { display: false }, border: { display: false }, ticks: { maxTicksLimit: 5, color: '#94a3b8', font: chartFont, padding: 6 } },
                yTemp: { type: 'linear', position: 'left', grid: { color: '#f1f5f9' }, border: { display: false }, ticks: { maxTicksLimit: 5, color: '#64748b', font: chartFont, padding: 8 }, beginAtZero: true },
                yHum: { type: 'linear', position: 'right', grid: { drawOnChartArea: false }, border: { display: false }, ticks: { maxTicksLimit: 5, color: '#0284c7', font: chartFont, padding: 8 }, beginAtZero: true, max: 100 }
            }
        }
    });
}

window.updateDashboardWidgets = function(data) {
    const s = data.latest_sensor;
    if (!s) return;
    const c = Number(s.temperature_c || 0);
    const f = (c * 9 / 5) + 32;
    window.animateMetricChange(document.getElementById('temp-curr-c'), c.toFixed(1) + '°C');
    document.getElementById('temp-curr-f').textContent = f.toFixed(1) + '°F';
    if (s.humidity_pct !== null) {
        window.animateMetricChange(document.getElementById('temp-curr-h'), Number(s.humidity_pct).toFixed(1) + '%');
    }
};
</script>
HTML;
require __DIR__ . '/includes/footer.php';
?>
