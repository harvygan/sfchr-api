(function () {
    const config = window.backOfficeNotificationPilotConfig || {};
    const intervalMs = Number(config.pollIntervalMs) > 0 ? Number(config.pollIntervalMs) : 5000;

    if (!config.backOfficeOvertimeRequestUrl && !config.employeeOvertimeRequestUrl) {
        return;
    }

    let requestInFlight = false;

    function syncDot({ category, ribbon, ariaLabel, hasUnread, tabHasUnread }) {
        const tile = document.querySelector(`[data-live-notification-category="${category}"]`);
        const tab = document.querySelector(`.rb-tab[data-ribbon="${ribbon}"]`);

        if (tile) {
            let tileDot = tile.querySelector(
                `[data-notification-dot-category="${category}"], [data-live-notification-dot="${category}"]`
            );

            if (hasUnread && !tileDot) {
                tileDot = document.createElement('span');
                tileDot.className = 'rb-tile-dot';
                tileDot.dataset.liveNotificationDot = category;
                tileDot.setAttribute('aria-label', ariaLabel);
                tile.appendChild(tileDot);
            } else if (!hasUnread && tileDot) {
                tileDot.remove();
            }
        }

        if (tab) {
            const liveTabDot = tab.querySelector(`[data-live-notification-dot="${category}"]`);
            const markedTabDot = tab.querySelector(`[data-notification-tab-dot="${category}"]`);
            const shouldShowTabDot = typeof tabHasUnread === 'boolean' ? tabHasUnread : hasUnread;

            if (shouldShowTabDot && !tab.querySelector('.rb-tab-dot')) {
                const tabDot = document.createElement('span');
                tabDot.className = 'rb-tab-dot';
                tabDot.dataset.liveNotificationDot = category;
                tabDot.setAttribute('aria-label', ariaLabel);
                tab.appendChild(tabDot);
            } else if (!shouldShowTabDot) {
                liveTabDot?.remove();
                markedTabDot?.remove();
            }
        }
    }

    async function fetchNotificationState(url) {
        const response = await fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        });

        if (!response.ok) {
            return null;
        }

        const payload = await response.json();
        return payload.data || null;
    }

    async function refreshOvertimeRequestNotification() {
        if (requestInFlight || document.hidden) {
            return;
        }

        requestInFlight = true;

        try {
            if (config.backOfficeOvertimeRequestUrl) {
                const state = await fetchNotificationState(config.backOfficeOvertimeRequestUrl);
                const hasUnread = state?.has_unread === true;

                if (state !== null) {
                    syncDot({
                        category: 'overtime_request',
                        ribbon: 'transactions',
                        ariaLabel: 'New employee filings or pending HR approvals',
                        hasUnread
                    });
                }
            }

            if (config.employeeOvertimeRequestUrl) {
                const state = await fetchNotificationState(config.employeeOvertimeRequestUrl);
                const hasUnread = state?.has_unread === true;

                if (state !== null) {
                    syncDot({
                        category: 'employee_overtime_request',
                        ribbon: 'approval',
                        ariaLabel: 'Pending overtime request approvals',
                        hasUnread,
                        tabHasUnread: state?.tab_has_unread
                    });
                }
            }
        } catch (error) {
            // Notification refresh is non-critical; keep the existing UI on transient failures.
        } finally {
            requestInFlight = false;
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        refreshOvertimeRequestNotification();
        window.setInterval(refreshOvertimeRequestNotification, intervalMs);
    });

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            refreshOvertimeRequestNotification();
        }
    });

    window.refreshOvertimeRequestNotification = refreshOvertimeRequestNotification;
})();
