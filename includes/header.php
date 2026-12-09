<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/auth.php';

if (!isset($currentUser) || !is_array($currentUser)) {
    $currentUser = require_login();
}

$pageTitle = isset($pageTitle) && is_string($pageTitle) && $pageTitle !== ''
    ? $pageTitle
    : 'Fire Alarm CMS';

$canControlAlarm = in_array($currentUser['role'], ['admin', 'operator'], true);

$nameParts = preg_split('/\s+/', trim($currentUser['full_name'])) ?: [];
$userInitials = '';
foreach (array_slice($nameParts, 0, 2) as $part) {
    if ($part !== '') {
        $userInitials .= strtoupper(substr($part, 0, 1));
    }
}
if ($userInitials === '') {
    $userInitials = strtoupper(substr($currentUser['username'], 0, 2));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= h(csrf_token()) ?>">
    <title><?= h($pageTitle) ?> | Fire Alarm CMS</title>
    <link rel="stylesheet" href="assets/vendor/bootstrap.min.css">
    <link rel="stylesheet" href="assets/css/custom.css">
</head>
<body class="cms-body" data-user-role="<?= h($currentUser['role']) ?>">
<a class="cms-skip-link" href="#main-content">Skip to main content</a>

<div class="cms-shell">
    <div id="sidebar-backdrop" class="cms-drawer-backdrop" aria-hidden="true"></div>

    <?php require __DIR__ . '/sidebar.php'; ?>

    <div class="cms-workspace surface-panel">
        <header class="cms-topbar no-print" role="banner">
            <div class="cms-topbar-left">
                <button
                    type="button"
                    id="mobile-nav-toggle"
                    class="btn-tactile btn-tactile-icon cms-mobile-toggle"
                    aria-label="Open navigation menu"
                    aria-controls="cms-sidebar"
                    aria-expanded="false"
                >
                    <svg width="18" height="18" viewBox="0 0 18 18" fill="none" aria-hidden="true">
                        <path d="M2.5 4.5H15.5M2.5 9H15.5M2.5 13.5H15.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
                    </svg>
                </button>

                <div class="cms-topbar-heading">
                    <h1 class="cms-topbar-title"><?= h($pageTitle) ?></h1>
                    <span id="nav-poll-status" class="cms-poll-meta d-none d-md-inline" aria-live="polite"></span>
                </div>
            </div>

            <div class="cms-topbar-right">
                <div class="cms-popover-wrap">
                    <button
                        type="button"
                        id="nav-notif-toggle"
                        class="btn-tactile btn-tactile-compact cms-notif-trigger"
                        aria-label="Unread alerts"
                        aria-haspopup="true"
                        aria-expanded="false"
                        aria-controls="nav-notif-menu"
                    >
                        <svg width="15" height="15" viewBox="0 0 16 16" fill="none" aria-hidden="true">
                            <path d="M8 2.25A3.75 3.75 0 0 0 4.25 6v2.1c0 .58-.2 1.15-.57 1.6l-.68.82c-.3.36-.04.9.43.9h9.14c.47 0 .73-.54.43-.9l-.68-.82a2.5 2.5 0 0 1-.57-1.6V6A3.75 3.75 0 0 0 8 2.25Z" stroke="currentColor" stroke-width="1.45" stroke-linejoin="round"/>
                            <path d="M6.4 12.25a1.65 1.65 0 0 0 3.2 0" stroke="currentColor" stroke-width="1.45" stroke-linecap="round"/>
                        </svg>
                        <span class="d-none d-sm-inline">Alerts</span>
                        <span id="nav-unread-count" class="cms-count-badge d-none">0</span>
                    </button>

                    <div
                        id="nav-notif-menu"
                        class="cms-popover surface-overlay"
                        role="region"
                        aria-label="Unread alerts"
                        hidden
                    >
                        <div class="cms-popover-head">
                            <span class="cms-popover-title">Unread alerts</span>
                            <button
                                type="button"
                                id="nav-mark-all-read"
                                class="cms-link-action"
                                onclick="markAllNotificationsRead()"
                            >
                                Mark all read
                            </button>
                        </div>
                        <div id="nav-notif-list" class="cms-popover-body">
                            <div class="cms-popover-state">No unread alerts.</div>
                        </div>
                        <div class="cms-popover-foot">
                            <a href="notifications.php" class="cms-link-action">All notifications</a>
                        </div>
                    </div>
                </div>

                <?php if ($canControlAlarm): ?>
                    <button
                        type="button"
                        id="nav-reset-alarm-btn"
                        class="btn-tactile btn-tactile-compact"
                        onclick="triggerGlobalReset(0, 'Emergency reset triggered from CMS header bar', this)"
                    >
                        Reset alarm
                    </button>
                <?php endif; ?>

                <a href="users.php" class="cms-user-chip" title="<?= h($currentUser['full_name'] . ' (' . ucfirst($currentUser['role']) . ')') ?>">
                    <span class="cms-user-avatar" aria-hidden="true"><?= h($userInitials) ?></span>
                    <span class="cms-user-name d-none d-lg-inline"><?= h($currentUser['username']) ?></span>
                </a>
            </div>
        </header>

        <section
            id="global-alarm-banner"
            class="cms-alarm-banner d-none no-print"
            role="alert"
            aria-live="assertive"
            aria-atomic="true"
        >
            <div class="cms-alarm-banner-inner">
                <div class="cms-alarm-banner-lead">
                    <span class="cms-alarm-pulse" aria-hidden="true"></span>
                    <div class="cms-alarm-copy">
                        <div class="cms-alarm-title">Fire alarm active</div>
                        <div id="global-alarm-summary" class="cms-alarm-summary">
                            Dangerous sensor conditions detected.
                        </div>
                    </div>
                </div>

                <div class="cms-alarm-actions">
                    <button
                        type="button"
                        id="btn-mute-siren"
                        class="btn-alarm-ghost"
                        onclick="toggleSirenMute()"
                    >
                        Mute siren
                    </button>
                    <?php if ($canControlAlarm): ?>
                        <button
                            type="button"
                            id="btn-banner-reset-alarm"
                            class="btn-alarm-solid"
                            onclick="triggerGlobalReset(0, 'Alarm silenced and reset from global emergency banner', this)"
                        >
                            Silence and reset
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <main id="main-content" class="cms-main" tabindex="-1">
