<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
$currentUser = require_login();
$pdo = get_db();

$canControlAlarm = in_array($currentUser['role'], ['admin', 'operator'], true);

$totalIncidents = (int) $pdo->query("SELECT COUNT(*) FROM fire_incidents")->fetchColumn();
$activeIncidentsCount = (int) $pdo->query("SELECT COUNT(*) FROM fire_incidents WHERE status IN ('active', 'acknowledged')")->fetchColumn();
$resolvedTodayCount = (int) $pdo->query("SELECT COUNT(*) FROM fire_incidents WHERE status = 'resolved' AND DATE(resolved_at) = CURDATE()")->fetchColumn();

function get_period_summary(PDO $pdo, string $whereSql): array {
    $incStmt = $pdo->query("
        SELECT COUNT(*) AS incident_count,
               COALESCE(MAX(peak_smoke), 0) AS max_smoke,
               COALESCE(MAX(peak_temperature), 0) AS max_temp
        FROM fire_incidents
        WHERE {$whereSql}
    ");
    $inc = $incStmt->fetch() ?: ['incident_count' => 0, 'max_smoke' => 0, 'max_temp' => 0];

    $sensWhere = str_replace('started_at', 'recorded_at', $whereSql);
    $sensStmt = $pdo->query("
        SELECT COUNT(*) AS reading_count,
               COALESCE(MAX(smoke_value), 0) AS peak_smoke,
               COALESCE(MAX(temperature_c), 0) AS peak_temp
        FROM sensor_logs
        WHERE {$sensWhere}
    ");
    $sens = $sensStmt->fetch() ?: ['reading_count' => 0, 'peak_smoke' => 0, 'peak_temp' => 0];

    return [
        'incident_count' => (int) $inc['incident_count'],
        'reading_count'  => (int) $sens['reading_count'],
        'peak_smoke'     => max((float) $inc['max_smoke'], (float) $sens['peak_smoke']),
        'peak_temp'      => max((float) $inc['max_temp'], (float) $sens['peak_temp']),
    ];
}

$periodDaily   = get_period_summary($pdo, "DATE(started_at) = CURDATE()");
$periodWeekly  = get_period_summary($pdo, "started_at >= (NOW() - INTERVAL 7 DAY)");
$periodMonthly = get_period_summary($pdo, "started_at >= (NOW() - INTERVAL 30 DAY)");

$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
?>

<!-- 1. Live Sensor Telemetry (Unified Band, Zero Redundant Pills) -->
<section class="cms-telemetry-band mb-4" aria-label="Live sensor readings">
    <div class="cms-telemetry-cell">
        <div class="cms-telemetry-head">
            <span class="cms-metric-label">Temperature</span>
            <span id="badge-temp-status" class="cms-inline-flag d-none"></span>
        </div>
        <div id="val-temp" class="cms-metric-value">--</div>
        <div id="sub-temp" class="cms-telemetry-sub">Humidity --</div>
    </div>

    <div class="cms-telemetry-cell">
        <div class="cms-telemetry-head">
            <span class="cms-metric-label">Smoke (MQ-2)</span>
            <span id="badge-smoke-status" class="cms-inline-flag d-none"></span>
        </div>
        <div id="val-smoke" class="cms-metric-value">--</div>
        <div id="sub-smoke" class="cms-telemetry-sub">Waiting for sample</div>
    </div>

    <div class="cms-telemetry-cell">
        <div class="cms-telemetry-head">
            <span class="cms-metric-label">Flame sensor</span>
            <span id="badge-flame-status" class="cms-inline-flag d-none"></span>
        </div>
        <div id="val-flame" class="cms-metric-value">--</div>
        <div id="sub-flame" class="cms-telemetry-sub">Raw state --</div>
    </div>
</section>

<!-- 3. Telemetry Chart + Incidents & Recent Alerts -->
<div class="row g-3 mb-4">
    <div class="col-lg-8">
        <div class="cms-card h-100">
            <div class="cms-card-header">
                <h3 class="cms-card-title">Smoke and temperature</h3>
                <span id="chart-last-updated" class="cms-count-meta cms-mono"></span>
            </div>
            <div class="cms-card-body">
                <div id="chart-empty" class="cms-empty-state">
                    <div class="cms-empty-state-title">No readings yet</div>
                    <p class="mb-0" style="font-size: 12.5px;">Waiting for live telemetry from a connected hardware node.</p>
                </div>
                <div id="chart-canvas-wrap" class="d-none" style="position: relative; height: 270px;">
                    <canvas id="liveTelemetryChart" aria-label="Smoke and temperature readings"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4 d-flex flex-column gap-3">
        <div class="cms-card">
            <div class="cms-card-header">
                <h3 class="cms-card-title">Incidents</h3>
                <a href="incidents.php" class="cms-link-action">All</a>
            </div>
            <div class="cms-card-body py-3">
                <div class="d-flex justify-content-between align-items-baseline gap-2">
                    <div>
                        <div class="cms-metric-label">Active</div>
                        <div id="val-active-incidents" class="cms-metric-value" style="font-size: 20px; color: <?= $activeIncidentsCount > 0 ? 'var(--red-11)' : 'var(--root-ink-12)' ?>;"><?= $activeIncidentsCount ?></div>
                    </div>
                    <div>
                        <div class="cms-metric-label">Total</div>
                        <div id="val-total-incidents" class="cms-metric-value" style="font-size: 20px;"><?= $totalIncidents ?></div>
                    </div>
                    <div>
                        <div class="cms-metric-label">Resolved today</div>
                        <div class="cms-metric-value" style="font-size: 20px;"><?= $resolvedTodayCount ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="cms-card flex-fill">
            <div class="cms-card-header">
                <h3 class="cms-card-title">Recent alerts</h3>
                <a href="notifications.php" class="cms-link-action">All</a>
            </div>
            <div id="dash-recent-alerts" class="cms-card-body p-0">
                <div class="cms-popover-state">No unread alerts.</div>
            </div>
        </div>
    </div>
</div>

<!-- 4. Devices & Period Summaries -->
<div class="row g-3">
    <div class="col-lg-7">
        <div class="cms-card h-100">
            <div class="cms-card-header">
                <h3 class="cms-card-title">Devices</h3>
                <a href="devices.php" class="cms-link-action">Manage</a>
            </div>
            <div class="cms-table-wrap border-0 shadow-none">
                <table class="cms-table">
                    <thead>
                        <tr>
                            <th>Device</th>
                            <th>Location</th>
                            <th>Last seen</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody id="dash-devices-tbody">
                        <tr>
                            <td colspan="4" class="text-center py-4">Loading devices...</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="cms-card h-100">
            <div class="cms-card-header">
                <h3 class="cms-card-title">Period summary</h3>
                <a href="reports.php" class="cms-link-action">Reports</a>
            </div>
            <div class="cms-card-body pt-2">
                <ul class="nav nav-tabs mb-3" id="summaryTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="tab-daily" data-bs-toggle="tab" data-bs-target="#pane-daily" type="button" role="tab">Daily</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-weekly" data-bs-toggle="tab" data-bs-target="#pane-weekly" type="button" role="tab">Weekly</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="tab-monthly" data-bs-toggle="tab" data-bs-target="#pane-monthly" type="button" role="tab">Monthly</button>
                    </li>
                </ul>
                <div class="tab-content">
                    <?php
                    $tabs = [
                        'daily'   => ['data' => $periodDaily, 'active' => true],
                        'weekly'  => ['data' => $periodWeekly, 'active' => false],
                        'monthly' => ['data' => $periodMonthly, 'active' => false],
                    ];
                    foreach ($tabs as $key => $info):
                        $d = $info['data'];
                    ?>
                    <div class="tab-pane fade<?= $info['active'] ? ' show active' : '' ?>" id="pane-<?= $key ?>" role="tabpanel">
                        <div class="row g-3">
                            <div class="col-6">
                                <div class="cms-metric-label">Incidents</div>
                                <div class="cms-metric-value" style="font-size: 18px;"><?= $d['incident_count'] ?></div>
                            </div>
                            <div class="col-6">
                                <div class="cms-metric-label">Readings</div>
                                <div class="cms-metric-value" style="font-size: 18px;"><?= $d['reading_count'] ?></div>
                            </div>
                            <div class="col-6">
                                <div class="cms-metric-label">Peak smoke</div>
                                <div class="cms-metric-value" style="font-size: 18px;"><?= number_format($d['peak_smoke'], 1) ?></div>
                            </div>
                            <div class="col-6">
                                <div class="cms-metric-label">Peak temperature</div>
                                <div class="cms-metric-value" style="font-size: 18px;"><?= number_format($d['peak_temp'], 1) ?>°C</div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
$extraScripts = <<<'HTML'
<script>
let telemetryChart = null;

function setInlineFlag(el, level, text) {
    if (!el) return;
    el.classList.remove('d-none', 'is-warning', 'is-danger', 'is-normal');
    if (!level || level === 'normal') {
        el.classList.add('d-none');
        el.textContent = '';
        return;
    }
    el.classList.add(level === 'danger' ? 'is-danger' : 'is-warning');
    el.textContent = text;
}

function escapeDash(v) {
    return String(v ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

window.updateDashboardWidgets = function(data) {
    const latest = data.latest_sensor;
    const settings = data.settings || {};
    const devices = Array.isArray(data.devices) ? data.devices : [];
    const smokeWarn = Number(settings.smoke_warning_threshold || 200);
    const smokeDanger = Number(settings.smoke_danger_threshold || 400);
    const tempWarn = Number(settings.temp_warning_threshold || 35);
    const tempDanger = Number(settings.temp_danger_threshold || 40);

    if (latest) {
        const tempVal = Number(latest.temperature_c || 0);
        const smokeVal = Number(latest.smoke_value || 0);
        const humVal = latest.humidity_pct !== null ? `${Number(latest.humidity_pct).toFixed(1)}%` : '--';
        const flameOn = Number(latest.flame_detected) === 1;

        window.animateMetricChange(document.getElementById('val-temp'), `${tempVal.toFixed(1)}°C`);
        document.getElementById('sub-temp').textContent = `Humidity ${humVal} · Limit ${tempDanger}°C`;
        if (tempVal >= tempDanger) {
            setInlineFlag(document.getElementById('badge-temp-status'), 'danger', 'DANGER');
        } else if (tempVal >= tempWarn) {
            setInlineFlag(document.getElementById('badge-temp-status'), 'warning', 'WARNING');
        } else {
            setInlineFlag(document.getElementById('badge-temp-status'), 'normal', '');
        }

        window.animateMetricChange(document.getElementById('val-smoke'), smokeVal.toFixed(0));
        document.getElementById('sub-smoke').textContent = `Warn ${smokeWarn} · Danger ${smokeDanger}`;
        if (smokeVal >= smokeDanger) {
            setInlineFlag(document.getElementById('badge-smoke-status'), 'danger', 'DANGER');
        } else if (smokeVal >= smokeWarn) {
            setInlineFlag(document.getElementById('badge-smoke-status'), 'warning', 'WARNING');
        } else {
            setInlineFlag(document.getElementById('badge-smoke-status'), 'normal', '');
        }

        window.animateMetricChange(document.getElementById('val-flame'), flameOn ? 'Detected' : 'Clear');
        document.getElementById('sub-flame').textContent = `Raw ${latest.flame_raw ?? '--'} · ${latest.recorded_at.slice(11)}`;
        setInlineFlag(document.getElementById('badge-flame-status'), flameOn ? 'danger' : 'normal', flameOn ? 'FLAME' : '');

        document.getElementById('chart-last-updated').textContent = latest.recorded_at.slice(11);
    }

    // Incident counters
    const activeCount = Array.isArray(data.active_incidents) ? data.active_incidents.length : 0;
    window.animateMetricChange(document.getElementById('val-total-incidents'), data.total_incidents ?? 0);
    const activeEl = document.getElementById('val-active-incidents');
    window.animateMetricChange(activeEl, activeCount);
    if (activeEl) {
        activeEl.style.color = activeCount > 0 ? 'var(--red-11)' : 'var(--root-ink-12)';
    }

    // Devices table
    const devTbody = document.getElementById('dash-devices-tbody');
    if (devTbody) {
        if (devices.length === 0) {
            devTbody.innerHTML = '<tr><td colspan="4" class="text-center py-4">No devices registered.</td></tr>';
        } else {
            devTbody.innerHTML = devices.map((d) => {
                const isOnline = d.status === 'online';
                const pillClass = Number(d.alarm_active) === 1 ? 'cms-pill-danger' : (isOnline ? 'cms-pill-online' : 'cms-pill-neutral');
                const dotClass = Number(d.alarm_active) === 1 ? 'cms-dot-red' : (isOnline ? 'cms-dot-green' : 'cms-dot-neutral');
                const label = Number(d.alarm_active) === 1 ? 'ALARM' : String(d.status || 'offline').toUpperCase();
                return `
                    <tr>
                        <td>
                            <div>${escapeDash(d.device_name)}</div>
                            <div class="cms-mono" style="font-size: 11.5px; color: var(--root-ink-10);">${escapeDash(d.device_code)}</div>
                        </td>
                        <td>${escapeDash(d.location_name)}</td>
                        <td class="cms-mono" style="font-size: 12px;">${escapeDash(d.last_seen || 'Never')}</td>
                        <td>
                            <span class="cms-pill ${pillClass}">
                                <span class="cms-dot ${dotClass}" aria-hidden="true"></span>
                                ${escapeDash(label)}
                            </span>
                        </td>
                    </tr>
                `;
            }).join('');
        }
    }

    // Recent alerts feed
    const alertsBox = document.getElementById('dash-recent-alerts');
    if (alertsBox) {
        const alerts = Array.isArray(data.unread_notifications) ? data.unread_notifications.slice(0, 4) : [];
        if (alerts.length === 0) {
            alertsBox.innerHTML = '<div class="cms-popover-state">No unread alerts.</div>';
        } else {
            alertsBox.innerHTML = alerts.map((a) => {
                const dotClass = a.severity === 'danger' ? 'cms-dot-red' : (a.severity === 'warning' ? 'cms-dot-amber' : 'cms-dot-blue');
                return `
                    <div class="cms-notif-item">
                        <span class="cms-dot ${dotClass} mt-1" aria-hidden="true"></span>
                        <div class="cms-notif-item-content">
                            <div class="cms-notif-item-title">${escapeDash(a.title)}</div>
                            <div class="cms-notif-item-time">${escapeDash(a.created_at)}</div>
                        </div>
                    </div>
                `;
            }).join('');
        }
    }

    // Chart.js live series (low-noise scaffolding)
    const readings = Array.isArray(data.chart_readings) ? data.chart_readings : [];
    const chartEmpty = document.getElementById('chart-empty');
    const chartWrap = document.getElementById('chart-canvas-wrap');

    if (readings.length === 0) {
        chartEmpty.classList.remove('d-none');
        chartWrap.classList.add('d-none');
        return;
    }

    chartEmpty.classList.add('d-none');
    chartWrap.classList.remove('d-none');

    const labels = readings.map((r) => r.time_label);
    const smokeSeries = readings.map((r) => Number(r.smoke_value));
    const tempSeries = readings.map((r) => Number(r.temperature_c));

    if (!telemetryChart) {
        const ctx = document.getElementById('liveTelemetryChart').getContext('2d');
        const chartFont = { family: "'SF UI Display', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif", size: 11.5 };

        const smokeGrad = ctx.createLinearGradient(0, 0, 0, 260);
        smokeGrad.addColorStop(0, 'rgba(37, 99, 235, 0.18)');
        smokeGrad.addColorStop(1, 'rgba(37, 99, 235, 0.0)');

        const tempGrad = ctx.createLinearGradient(0, 0, 0, 260);
        tempGrad.addColorStop(0, 'rgba(239, 68, 68, 0.12)');
        tempGrad.addColorStop(1, 'rgba(239, 68, 68, 0.0)');

        telemetryChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels,
                datasets: [
                    {
                        label: 'Smoke',
                        data: smokeSeries,
                        yAxisID: 'ySmoke',
                        borderColor: '#2563eb',
                        backgroundColor: smokeGrad,
                        fill: true,
                        borderWidth: 2.25,
                        tension: 0.42,
                        cubicInterpolationMode: 'monotone',
                        pointRadius: 0,
                        pointHoverRadius: 5,
                        pointHoverBackgroundColor: '#ffffff',
                        pointHoverBorderColor: '#2563eb',
                        pointHoverBorderWidth: 2
                    },
                    {
                        label: 'Temp (°C)',
                        data: tempSeries,
                        yAxisID: 'yTemp',
                        borderColor: '#ef4444',
                        backgroundColor: tempGrad,
                        fill: true,
                        borderWidth: 2.25,
                        tension: 0.42,
                        cubicInterpolationMode: 'monotone',
                        pointRadius: 0,
                        pointHoverRadius: 5,
                        pointHoverBackgroundColor: '#ffffff',
                        pointHoverBorderColor: '#ef4444',
                        pointHoverBorderWidth: 2
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: { duration: 220, easing: 'easeOutQuart' },
                transitions: {
                    active: {
                        animation: { duration: 180, easing: 'easeOutQuart' }
                    }
                },
                interaction: { mode: 'index', axis: 'x', intersect: false },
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
                        animation: { duration: 180, easing: 'easeOutQuart' },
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
                    x: {
                        grid: { display: false },
                        border: { display: false },
                        ticks: { maxTicksLimit: 5, color: '#94a3b8', font: chartFont, padding: 6 }
                    },
                    ySmoke: {
                        type: 'linear',
                        position: 'left',
                        grid: { color: '#f1f5f9' },
                        border: { display: false },
                        ticks: { maxTicksLimit: 5, color: '#64748b', font: chartFont, padding: 8 },
                        beginAtZero: true
                    },
                    yTemp: {
                        type: 'linear',
                        position: 'right',
                        grid: { drawOnChartArea: false },
                        border: { display: false },
                        ticks: { maxTicksLimit: 5, color: '#dc2626', font: chartFont, padding: 8 },
                        beginAtZero: true
                    }
                }
            }
        });
        telemetryChart._sig = JSON.stringify([labels, smokeSeries, tempSeries]);
    } else {
        const nextSig = JSON.stringify([labels, smokeSeries, tempSeries]);
        if (telemetryChart._sig !== nextSig) {
            telemetryChart._sig = nextSig;
            telemetryChart.data.labels = labels;
            telemetryChart.data.datasets[0].data = smokeSeries;
            telemetryChart.data.datasets[1].data = tempSeries;
            telemetryChart.update('none');
        }
    }
};
</script>
HTML;
require __DIR__ . '/includes/footer.php';
?>
