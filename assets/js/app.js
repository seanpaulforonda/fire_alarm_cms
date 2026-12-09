(() => {
    'use strict';

    let sirenAudioCtx = null;
    let sirenMuted = false;
    let lastAlarmTriggered = false;
    let toastTimer = null;
    let pollInFlight = false;

    const prefersReducedMotion = () =>
        window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function getCsrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') || '' : '';
    }

    function ensureAudioContext() {
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) return null;
        if (!sirenAudioCtx) {
            sirenAudioCtx = new AudioCtx();
        }
        if (sirenAudioCtx.state === 'suspended') {
            sirenAudioCtx.resume().catch(() => {});
        }
        return sirenAudioCtx;
    }

    function playEmergencyTone() {
        if (sirenMuted) return;
        try {
            const ctx = ensureAudioContext();
            if (!ctx || ctx.state !== 'running') return;

            const now = ctx.currentTime;
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();

            osc.type = 'sawtooth';
            osc.frequency.setValueAtTime(680, now);
            osc.frequency.linearRampToValueAtTime(980, now + 0.35);

            gain.gain.setValueAtTime(0.14, now);
            gain.gain.exponentialRampToValueAtTime(0.001, now + 0.45);

            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start(now);
            osc.stop(now + 0.45);
        } catch (err) {
            // Browser blocked autoplay until first user interaction
        }
    }

    function updateMuteButtonUI() {
        const btn = document.getElementById('btn-mute-siren');
        if (!btn) return;
        btn.textContent = sirenMuted ? 'Unmute siren' : 'Mute siren';
        btn.setAttribute('aria-pressed', sirenMuted ? 'true' : 'false');
    }

    function toggleSirenMute() {
        sirenMuted = !sirenMuted;
        updateMuteButtonUI();
    }

    function showCmsToast(message, type = 'info') {
        const region = document.getElementById('cms-toast-region');
        if (!region) return;

        if (toastTimer) {
            clearTimeout(toastTimer);
            toastTimer = null;
        }

        const variantClass =
            type === 'success'
                ? ' cms-toast-success'
                : type === 'danger'
                    ? ' cms-toast-danger'
                    : '';

        region.innerHTML = `<div class="cms-toast${variantClass}" role="status">${escapeHtml(message)}</div>`;
        const toastEl = region.firstElementChild;

        requestAnimationFrame(() => {
            if (toastEl) toastEl.classList.add('is-visible');
        });

        toastTimer = setTimeout(() => {
            if (toastEl) toastEl.classList.remove('is-visible');
            setTimeout(() => {
                if (region.firstElementChild === toastEl) {
                    region.innerHTML = '';
                }
            }, 220);
        }, 3200);
    }

    function animateMetricChange(el, nextText) {
        if (!el) return;
        const normalized = String(nextText);
        if (el.textContent === normalized) return;

        if (prefersReducedMotion()) {
            el.textContent = normalized;
            return;
        }

        el.classList.add('is-updating');
        setTimeout(() => {
            el.textContent = normalized;
            el.classList.remove('is-updating');
        }, 90);
    }

    function updateTopbarDeviceStatus(devices) {
        const pill = document.getElementById('nav-device-status');
        const textEl = document.getElementById('nav-device-status-text');
        if (!pill || !textEl) return;

        const dot = pill.querySelector('.cms-dot');
        const list = Array.isArray(devices) ? devices : [];
        const totalCount = list.length;
        const onlineCount = list.filter((d) => d.status === 'online').length;
        const anyAlarm = list.some((d) => Number(d.alarm_active) === 1);

        pill.classList.remove('cms-pill-neutral', 'cms-pill-online', 'cms-pill-danger', 'cms-pill-warning');
        if (dot) {
            dot.classList.remove('cms-dot-neutral', 'cms-dot-green', 'cms-dot-red', 'cms-dot-amber');
        }

        if (anyAlarm) {
            pill.classList.add('cms-pill-danger');
            if (dot) dot.classList.add('cms-dot-red');
            textEl.textContent = 'ALARM ACTIVE';
        } else if (onlineCount > 0) {
            pill.classList.add('cms-pill-online');
            if (dot) dot.classList.add('cms-dot-green');
            textEl.textContent = totalCount > 1 ? `${onlineCount}/${totalCount} ONLINE` : 'ONLINE';
        } else {
            pill.classList.add('cms-pill-neutral');
            if (dot) dot.classList.add('cms-dot-neutral');
            textEl.textContent = totalCount === 0 ? 'NO DEVICES' : 'OFFLINE';
        }
    }

    function renderNotificationPopover(notifications) {
        const container = document.getElementById('nav-notif-list');
        if (!container) return;

        const items = Array.isArray(notifications) ? notifications : [];
        if (items.length === 0) {
            container.innerHTML =
                '<div class="cms-popover-state">No unread alerts. New fire, smoke, temperature, and offline notices appear here.</div>';
            return;
        }

        container.innerHTML = items
            .map((item) => {
                const severityClass =
                    item.severity === 'danger'
                        ? 'cms-dot-red'
                        : item.severity === 'warning'
                            ? 'cms-dot-amber'
                            : 'cms-dot-blue';

                return `
                    <div class="cms-notif-item" data-notif-id="${Number(item.id)}">
                        <span class="cms-dot ${severityClass} mt-1" aria-hidden="true"></span>
                        <div class="cms-notif-item-content">
                            <div class="cms-notif-item-title">${escapeHtml(item.title)}</div>
                            <div class="cms-notif-item-msg">${escapeHtml(item.message)}</div>
                            <div class="cms-notif-item-time">${escapeHtml(item.created_at)}</div>
                        </div>
                        <button
                            type="button"
                            class="cms-link-action"
                            onclick="markNotificationRead(${Number(item.id)}, this)"
                        >
                            Read
                        </button>
                    </div>
                `;
            })
            .join('');
    }

    function updateAlarmBanner(data) {
        const banner = document.getElementById('global-alarm-banner');
        if (!banner) return;

        const summaryEl = document.getElementById('global-alarm-summary');
        const activeList = Array.isArray(data.active_incidents) ? data.active_incidents : [];

        if (data.alarm_triggered) {
            if (summaryEl && activeList.length > 0) {
                const latest = activeList[0];
                const source = String(latest.trigger_source || 'sensor').replace(/_/g, ' ').toUpperCase();
                summaryEl.textContent = `${latest.location_name} (${latest.device_name}) | Trigger: ${source} | Peak smoke: ${latest.peak_smoke} | Peak temp: ${latest.peak_temperature}°C`;
            }

            if (banner.classList.contains('d-none')) {
                banner.classList.remove('d-none');
                requestAnimationFrame(() => banner.classList.add('is-visible'));
            } else {
                banner.classList.add('is-visible');
            }

            if (!lastAlarmTriggered) {
                sirenMuted = false;
                updateMuteButtonUI();
            }

            if (data.settings && data.settings.sound_alert_enabled === '1') {
                playEmergencyTone();
            }
        } else {
            if (!banner.classList.contains('d-none')) {
                banner.classList.remove('is-visible');
                setTimeout(() => {
                    if (!banner.classList.contains('is-visible')) {
                        banner.classList.add('d-none');
                    }
                }, prefersReducedMotion() ? 10 : 200);
            }
            sirenMuted = false;
            updateMuteButtonUI();
        }

        lastAlarmTriggered = Boolean(data.alarm_triggered);
    }

    async function pollLiveStatus() {
        if (pollInFlight) return;
        pollInFlight = true;

        const pollMeta = document.getElementById('nav-poll-status');

        try {
            const res = await fetch('api/live_status.php', { cache: 'no-store' });
            if (!res.ok) {
                throw new Error(`HTTP ${res.status}`);
            }
            const data = await res.json();
            if (!data.ok) {
                throw new Error('Invalid status payload');
            }

            if (pollMeta) {
                pollMeta.classList.remove('is-error');
                pollMeta.textContent = '';
            }

            const resetHeaderBtn = document.getElementById('nav-reset-alarm-btn');
            if (resetHeaderBtn) {
                resetHeaderBtn.className = data.alarm_triggered
                    ? 'btn-tactile-danger-solid btn-tactile-compact'
                    : 'btn-tactile btn-tactile-compact';
            }

            const badge = document.getElementById('nav-unread-count');
            if (badge) {
                const unread = Number(data.unread_count || 0);
                badge.textContent = unread > 99 ? '99+' : String(unread);
                badge.classList.toggle('d-none', unread === 0);
            }

            updateTopbarDeviceStatus(data.devices);
            renderNotificationPopover(data.unread_notifications);
            updateAlarmBanner(data);

            if (typeof window.updateDashboardWidgets === 'function') {
                window.updateDashboardWidgets(data);
            }
        } catch (err) {
            if (pollMeta) {
                pollMeta.classList.add('is-error');
                pollMeta.textContent = 'Live feed unreachable. Retrying...';
            }
        } finally {
            pollInFlight = false;
        }
    }

    async function triggerGlobalReset(deviceId = 0, remarks = '', triggerBtn = null) {
        const originalText = triggerBtn ? triggerBtn.textContent : '';
        if (triggerBtn) {
            triggerBtn.disabled = true;
            triggerBtn.textContent = 'Resetting...';
        }

        try {
            const formData = new FormData();
            formData.append('csrf_token', getCsrfToken());
            if (Number(deviceId) > 0) {
                formData.append('device_id', String(deviceId));
            }
            formData.append('remarks', remarks || 'Emergency reset triggered from CMS header bar');

            const res = await fetch('api/reset_alarm.php', { method: 'POST', body: formData });
            const data = await res.json();

            if (!res.ok || !data.ok) {
                throw new Error(data.error || 'Could not reset alarm.');
            }

            showCmsToast('Alarm reset command queued for hardware.', 'success');
            await pollLiveStatus();

            if (
                window.location.pathname.endsWith('incidents.php') ||
                window.location.pathname.endsWith('alarms.php') ||
                window.location.pathname.endsWith('devices.php')
            ) {
                window.location.reload();
            }
        } catch (err) {
            showCmsToast(err.message || 'Alarm reset failed. Check server connection.', 'danger');
        } finally {
            if (triggerBtn) {
                triggerBtn.disabled = false;
                triggerBtn.textContent = originalText;
            }
        }
    }

    async function markNotificationRead(notifId, triggerEl = null) {
        if (triggerEl) triggerEl.disabled = true;
        try {
            const formData = new FormData();
            formData.append('csrf_token', getCsrfToken());
            formData.append('id', String(notifId));

            const res = await fetch('api/mark_notification.php', { method: 'POST', body: formData });
            const data = await res.json();
            if (!res.ok || !data.ok) {
                throw new Error('Failed to mark notification as read.');
            }

            await pollLiveStatus();
            if (window.location.pathname.endsWith('notifications.php')) {
                window.location.reload();
            }
        } catch (err) {
            showCmsToast('Could not update notification.', 'danger');
            if (triggerEl) triggerEl.disabled = false;
        }
    }

    async function markAllNotificationsRead() {
        try {
            const formData = new FormData();
            formData.append('csrf_token', getCsrfToken());
            formData.append('mark_all', '1');

            const res = await fetch('api/mark_notification.php', { method: 'POST', body: formData });
            const data = await res.json();
            if (!res.ok || !data.ok) {
                throw new Error('Failed to mark notifications as read.');
            }

            showCmsToast('All notifications marked as read.', 'success');
            await pollLiveStatus();
            if (window.location.pathname.endsWith('notifications.php')) {
                window.location.reload();
            }
        } catch (err) {
            showCmsToast('Could not clear notifications.', 'danger');
        }
    }

    function initNavigationAndPopover() {
        const sidebar = document.getElementById('cms-sidebar');
        const backdrop = document.getElementById('sidebar-backdrop');
        const openBtn = document.getElementById('mobile-nav-toggle');
        const closeBtn = document.getElementById('mobile-nav-close');

        function setDrawer(open) {
            if (!sidebar || !backdrop || !openBtn) return;
            sidebar.classList.toggle('is-open', open);
            backdrop.classList.toggle('is-open', open);
            openBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            document.body.style.overflow = open ? 'hidden' : '';
            if (open && closeBtn) {
                closeBtn.focus();
            } else if (!open) {
                openBtn.focus();
            }
        }

        if (openBtn) {
            openBtn.addEventListener('click', () => {
                const isOpen = sidebar && sidebar.classList.contains('is-open');
                setDrawer(!isOpen);
            });
        }
        if (closeBtn) {
            closeBtn.addEventListener('click', () => setDrawer(false));
        }
        if (backdrop) {
            backdrop.addEventListener('click', () => setDrawer(false));
        }

        const notifToggle = document.getElementById('nav-notif-toggle');
        const notifMenu = document.getElementById('nav-notif-menu');

        function setNotifMenu(open) {
            if (!notifToggle || !notifMenu) return;
            notifToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) {
                notifMenu.hidden = false;
                requestAnimationFrame(() => notifMenu.classList.add('is-open'));
            } else {
                notifMenu.classList.remove('is-open');
                setTimeout(() => {
                    if (!notifMenu.classList.contains('is-open')) {
                        notifMenu.hidden = true;
                    }
                }, prefersReducedMotion() ? 10 : 150);
            }
        }

        if (notifToggle && notifMenu) {
            notifToggle.addEventListener('click', (e) => {
                e.stopPropagation();
                const isOpen = notifMenu.classList.contains('is-open');
                setNotifMenu(!isOpen);
            });

            document.addEventListener('click', (e) => {
                if (
                    notifMenu.classList.contains('is-open') &&
                    !notifMenu.contains(e.target) &&
                    !notifToggle.contains(e.target)
                ) {
                    setNotifMenu(false);
                }
            });
        }

        document.addEventListener('keydown', (e) => {
            if (e.key !== 'Escape') return;
            if (notifMenu && notifMenu.classList.contains('is-open')) {
                setNotifMenu(false);
                if (notifToggle) notifToggle.focus();
            }
            if (sidebar && sidebar.classList.contains('is-open')) {
                setDrawer(false);
            }
        });
    }

    function initSidebarSlidingPills() {
        const nav = document.querySelector('.cms-sidebar-nav');
        if (!nav) return;

        const hoverPill = nav.querySelector('.cms-nav-hover-pill');
        const activePill = nav.querySelector('.cms-nav-active-pill');
        const links = Array.from(nav.querySelectorAll('.cms-nav-link'));
        if (!hoverPill || !activePill || links.length === 0) return;

        const STORAGE_KEY = 'cms_nav_prev_active_href';
        const activeLink = nav.querySelector('.cms-nav-link.is-active');
        let hoverVisible = false;

        function measure(el) {
            const navRect = nav.getBoundingClientRect();
            const elRect = el.getBoundingClientRect();
            return {
                left: elRect.left - navRect.left + nav.scrollLeft,
                top: elRect.top - navRect.top + nav.scrollTop,
                width: elRect.width,
                height: elRect.height,
            };
        }

        function placePill(pill, rect, instant) {
            if (instant) {
                pill.style.transition = 'none';
            }
            pill.style.width = `${rect.width}px`;
            pill.style.height = `${rect.height}px`;
            pill.style.transform = `translate3d(${rect.left}px, ${rect.top}px, 0)`;
            if (instant) {
                void pill.offsetHeight;
                pill.style.transition = '';
            }
        }

        nav.classList.add('has-sliding-pills');

        if (activeLink) {
            let prevHref = null;
            try {
                prevHref = sessionStorage.getItem(STORAGE_KEY);
                sessionStorage.removeItem(STORAGE_KEY);
            } catch (err) {
                // Ignore storage errors
            }

            const currentHref = activeLink.getAttribute('href');
            const prevLink =
                prevHref && prevHref !== currentHref
                    ? links.find((l) => l.getAttribute('href') === prevHref)
                    : null;

            const targetRect = measure(activeLink);

            if (prevLink && !prefersReducedMotion()) {
                placePill(activePill, measure(prevLink), true);
                activePill.classList.add('is-visible');
                requestAnimationFrame(() => {
                    placePill(activePill, targetRect, false);
                });
            } else {
                placePill(activePill, targetRect, true);
                activePill.classList.add('is-visible');
            }
        }

        links.forEach((link) => {
            link.addEventListener('pointerenter', (e) => {
                if (e.pointerType && e.pointerType !== 'mouse' && e.pointerType !== 'pen') return;
                if (link.classList.contains('is-active')) {
                    hoverPill.classList.remove('is-visible');
                    hoverVisible = false;
                    return;
                }

                const rect = measure(link);
                placePill(hoverPill, rect, !hoverVisible);
                hoverPill.classList.add('is-visible');
                hoverVisible = true;
            });

            link.addEventListener('click', () => {
                if (!activeLink) return;
                try {
                    sessionStorage.setItem(STORAGE_KEY, activeLink.getAttribute('href') || '');
                } catch (err) {
                    // Ignore storage errors
                }
            });
        });

        nav.addEventListener('pointerleave', () => {
            hoverPill.classList.remove('is-visible');
            hoverVisible = false;
        });

        window.addEventListener('resize', () => {
            if (activeLink) {
                placePill(activePill, measure(activeLink), true);
            }
        });
    }

    // Unlock Web Audio silently on first user interaction so siren plays if alarm fires
    const unlockAudioOnce = () => {
        ensureAudioContext();
        window.removeEventListener('pointerdown', unlockAudioOnce);
        window.removeEventListener('keydown', unlockAudioOnce);
    };
    window.addEventListener('pointerdown', unlockAudioOnce, { passive: true });
    window.addEventListener('keydown', unlockAudioOnce, { passive: true });

    // Expose required global handlers
    window.getCsrfToken = getCsrfToken;
    window.playEmergencyTone = playEmergencyTone;
    window.toggleSirenMute = toggleSirenMute;
    window.pollLiveStatus = pollLiveStatus;
    window.triggerGlobalReset = triggerGlobalReset;
    window.markNotificationRead = markNotificationRead;
    window.markAllNotificationsRead = markAllNotificationsRead;
    window.showCmsToast = showCmsToast;
    window.animateMetricChange = animateMetricChange;

    document.addEventListener('DOMContentLoaded', () => {
        initNavigationAndPopover();
        initSidebarSlidingPills();
        pollLiveStatus();
        setInterval(pollLiveStatus, 2000);
    });
})();
