<?php
declare(strict_types=1);

$currentScript = basename($_SERVER['PHP_SELF'] ?? 'dashboard.php');

$navGroups = [
    [
        [
            'href'  => 'dashboard.php',
            'label' => 'Dashboard',
            'icon'  => '<rect x="2.5" y="2.5" width="4.75" height="4.75" rx="1" stroke="currentColor" stroke-width="1.45"/><rect x="8.75" y="2.5" width="4.75" height="4.75" rx="1" stroke="currentColor" stroke-width="1.45"/><rect x="2.5" y="8.75" width="4.75" height="4.75" rx="1" stroke="currentColor" stroke-width="1.45"/><rect x="8.75" y="8.75" width="4.75" height="4.75" rx="1" stroke="currentColor" stroke-width="1.45"/>',
        ],
        [
            'href'  => 'sensors.php',
            'label' => 'Sensors',
            'icon'  => '<path d="M2 9h2.2l1.6-4.2L8.4 12l1.8-5 1.3 2H14" stroke="currentColor" stroke-width="1.45" stroke-linecap="round" stroke-linejoin="round"/>',
        ],
        [
            'href'  => 'temperature.php',
            'label' => 'Temperature',
            'icon'  => '<path d="M9.5 9.15V3.75a1.5 1.5 0 1 0-3 0v5.4a2.75 2.75 0 1 0 3 0Z" stroke="currentColor" stroke-width="1.45" stroke-linejoin="round"/><circle cx="8" cy="11.5" r="1" fill="currentColor"/>',
        ],
    ],
    [
        [
            'href'  => 'incidents.php',
            'label' => 'Fire Incidents',
            'icon'  => '<path d="M8.3 2.2c.2 1.8-.8 2.8-1.8 3.9-1 1.1-1.7 2.1-1.7 3.5a3.2 3.2 0 0 0 6.4 0c0-1.6-.9-2.8-1.6-3.7-.2.9-.7 1.4-1.3 1.7.4-1.3.7-2.9 0-5.4Z" stroke="currentColor" stroke-width="1.45" stroke-linejoin="round"/>',
        ],
        [
            'href'  => 'alarms.php',
            'label' => 'Alarm Logs',
            'icon'  => '<path d="M4.2 12.25h7.6M5 10.5V7.5a3 3 0 1 1 6 0v3M8 2v1.25M2.75 5.25l1 .75M13.25 5.25l-1 .75" stroke="currentColor" stroke-width="1.45" stroke-linecap="round" stroke-linejoin="round"/>',
        ],
        [
            'href'  => 'notifications.php',
            'label' => 'Notifications',
            'icon'  => '<path d="M8 2.5A3.5 3.5 0 0 0 4.5 6v2c0 .6-.2 1.1-.6 1.5l-.5.6c-.3.3 0 .9.4.9h8.4c.4 0 .7-.6.4-.9l-.5-.6A2.2 2.2 0 0 1 11.5 8V6A3.5 3.5 0 0 0 8 2.5Z" stroke="currentColor" stroke-width="1.45" stroke-linejoin="round"/><path d="M6.6 12.4a1.45 1.45 0 0 0 2.8 0" stroke="currentColor" stroke-width="1.45" stroke-linecap="round"/>',
        ],
    ],
    [
        [
            'href'  => 'devices.php',
            'label' => 'Devices',
            'icon'  => '<rect x="4" y="4" width="8" height="8" rx="1.2" stroke="currentColor" stroke-width="1.45"/><path d="M6.25 2v2M9.75 2v2M6.25 12v2M9.75 12v2M2 6.25h2M2 9.75h2M12 6.25h2M12 9.75h2" stroke="currentColor" stroke-width="1.45" stroke-linecap="round"/>',
        ],
        [
            'href'  => 'locations.php',
            'label' => 'Locations',
            'icon'  => '<path d="M8 13.75s4.25-3.4 4.25-6.75a4.25 4.25 0 1 0-8.5 0c0 3.35 4.25 6.75 4.25 6.75Z" stroke="currentColor" stroke-width="1.45" stroke-linejoin="round"/><circle cx="8" cy="7" r="1.4" stroke="currentColor" stroke-width="1.4"/>',
        ],
        [
            'href'  => 'reports.php',
            'label' => 'Reports',
            'icon'  => '<path d="M4 2.5h5.5L12.5 5.5v8a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1v-10a1 1 0 0 1 1-1Z" stroke="currentColor" stroke-width="1.45" stroke-linejoin="round"/><path d="M9.5 2.5v3h3M5.5 8.5h5M5.5 11h3.5" stroke="currentColor" stroke-width="1.45" stroke-linecap="round"/>',
        ],
    ],
    [
        [
            'href'  => 'settings.php',
            'label' => 'Settings',
            'icon'  => '<circle cx="8" cy="8" r="2.2" stroke="currentColor" stroke-width="1.45"/><path d="M8 2.2v1.3M8 12.5v1.3M2.2 8h1.3M12.5 8h1.3M3.9 3.9l.95.95M11.15 11.15l.95.95M12.1 3.9l-.95.95M4.85 11.15l-.95.95" stroke="currentColor" stroke-width="1.45" stroke-linecap="round"/>',
        ],
        [
            'href'  => 'users.php',
            'label' => 'Users',
            'icon'  => '<circle cx="6.25" cy="5.5" r="2.1" stroke="currentColor" stroke-width="1.45"/><path d="M2.5 13c.4-2 1.9-3.1 3.75-3.1S9.6 11 10 13" stroke="currentColor" stroke-width="1.45" stroke-linecap="round"/><path d="M10.5 4.2a1.8 1.8 0 0 1 0 3.4M11.5 10.1c1.2.3 2 1.2 2.25 2.6" stroke="currentColor" stroke-width="1.45" stroke-linecap="round"/>',
        ],
        [
            'href'  => 'activity_logs.php',
            'label' => 'Activity Logs',
            'icon'  => '<circle cx="8" cy="8" r="5.5" stroke="currentColor" stroke-width="1.45"/><path d="M8 4.75V8l2.25 1.4" stroke="currentColor" stroke-width="1.45" stroke-linecap="round" stroke-linejoin="round"/>',
        ],
    ],
];
?>
<aside id="cms-sidebar" class="cms-sidebar surface-rail no-print" aria-label="Primary navigation">
    <div class="cms-sidebar-brand">
        <a href="dashboard.php" class="cms-brand-link">
            <span class="cms-brand-mark" aria-hidden="true">
                <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
                    <path d="M8.3 2.1c.2 1.9-.9 3-1.9 4.1-1 1.1-1.6 2.1-1.6 3.5a3.2 3.2 0 1 0 6.4 0c0-1.6-.9-2.8-1.6-3.7-.2.9-.7 1.4-1.3 1.7.4-1.3.7-2.9 0-5.6Z" fill="currentColor"/>
                </svg>
            </span>
            <span class="cms-brand-name">Fire Alarm CMS</span>
        </a>

        <button
            type="button"
            id="mobile-nav-close"
            class="btn-tactile btn-tactile-icon cms-mobile-close"
            aria-label="Close navigation menu"
        >
            <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                <path d="M4 4l8 8M12 4l-8 8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
            </svg>
        </button>
    </div>

    <nav class="cms-sidebar-nav" aria-label="CMS modules">
        <div class="cms-nav-hover-pill" aria-hidden="true"></div>
        <div class="cms-nav-active-pill" aria-hidden="true"></div>
        <?php foreach ($navGroups as $items): ?>
            <div class="cms-nav-group">
                <ul class="cms-nav-list">
                    <?php foreach ($items as $item): ?>
                        <?php $isActive = ($currentScript === $item['href']); ?>
                        <li>
                            <a
                                href="<?= h($item['href']) ?>"
                                class="cms-nav-link<?= $isActive ? ' is-active' : '' ?>"
                                <?= $isActive ? 'aria-current="page"' : '' ?>
                            >
                                <span class="cms-nav-icon" aria-hidden="true">
                                    <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
                                        <?= $item['icon'] ?>
                                    </svg>
                                </span>
                                <span class="cms-nav-label"><?= h($item['label']) ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endforeach; ?>
    </nav>

    <div class="cms-sidebar-footer">
        <a href="logout.php" class="cms-logout-link">
            <svg width="15" height="15" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                <path d="M6.25 2.75H4a1.25 1.25 0 0 0-1.25 1.25v8A1.25 1.25 0 0 0 4 13.25h2.25M10.5 11.25 13.5 8l-3-3.25M13.25 8H6.5" stroke="currentColor" stroke-width="1.45" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <span>Sign out</span>
        </a>
    </div>
</aside>
