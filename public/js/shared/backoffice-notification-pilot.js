(function () {
    const config = window.backOfficeNotificationPilotConfig || {};
    const intervalMs = Number(config.pollIntervalMs) > 0 ? Number(config.pollIntervalMs) : 5000;

    if (!config.notificationStatusUrl) {
        return;
    }

    let requestInFlight = false;

    function syncCategory(category, state) {
        const tiles = Array.from(document.querySelectorAll(`[data-live-notification-category="${category}"]`));
        const hasUnread = state?.has_unread === true;
        const ariaLabel = state?.label || 'New notification';

        if (!tiles.length) {
            return;
        }

        tiles.forEach((tile) => {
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
        });
    }

    function syncTab(tabName, hasUnread, ariaLabel) {
        const tab = document.querySelector(`.rb-tab[data-ribbon="${tabName}"]`);

        if (!tab) {
            return;
        }

        const liveTabDot = tab.querySelector(`[data-live-notification-tab="${tabName}"]`);
        const markedTabDot = tab.querySelector(`[data-notification-tab-dot="${tabName}"]`);

        if (hasUnread && !tab.querySelector('.rb-tab-dot')) {
            const tabDot = document.createElement('span');
            tabDot.className = 'rb-tab-dot';
            tabDot.dataset.liveNotificationTab = tabName;
            tabDot.setAttribute('aria-label', ariaLabel);
            tab.appendChild(tabDot);
        } else if (!hasUnread) {
            liveTabDot?.remove();
            markedTabDot?.remove();
        }
    }

    async function fetchNotificationState() {
        const response = await fetch(config.notificationStatusUrl, {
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

    async function refreshNotifications() {
        if (requestInFlight || document.hidden) {
            return;
        }

        requestInFlight = true;

        try {
            const state = await fetchNotificationState();

            if (!state) {
                return;
            }

            Object.entries(state.categories || {}).forEach(([category, categoryState]) => {
                syncCategory(category, categoryState);
            });

            Object.entries(state.tabs || {}).forEach(([tabName, hasUnread]) => {
                syncTab(tabName, hasUnread === true, 'New notifications or pending actions');
            });
        } catch (error) {
            // Notification refresh is non-critical; retain the current UI on transient failures.
        } finally {
            requestInFlight = false;
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        refreshNotifications();
        window.setInterval(refreshNotifications, intervalMs);
    });

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            refreshNotifications();
        }
    });

    window.refreshNotifications = refreshNotifications;
})();
