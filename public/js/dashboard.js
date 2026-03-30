(function () {
    'use strict';

    function formatNumber(value) {
        return Number(value || 0).toLocaleString();
    }

    function animateCounter(el) {
        const target = Number(el.dataset.target || 0);
        const duration = 1100;
        const start = 0;
        const startTime = performance.now();

        function step(now) {
            const progress = Math.min((now - startTime) / duration, 1);
            const eased = 1 - Math.pow(1 - progress, 3);
            const current = Math.round(start + (target - start) * eased);

            el.textContent = formatNumber(current);

            if (progress < 1) {
                requestAnimationFrame(step);
            } else {
                el.textContent = formatNumber(target);
            }
        }

        requestAnimationFrame(step);
    }

    function initCounters(root) {
        root.querySelectorAll('.dbx-counter[data-target]').forEach(animateCounter);
    }

    function initProgressBars(root) {
        root.querySelectorAll('.dbx-progress__bar[data-progress]').forEach(function (bar) {
            const value = Math.max(0, Math.min(100, Number(bar.dataset.progress || 0)));
            requestAnimationFrame(function () {
                bar.style.width = value + '%';
            });
        });
    }

    function initBarFills(root) {
        root.querySelectorAll('.dbx-bar__fill[data-width]').forEach(function (bar) {
            const value = Math.max(0, Math.min(100, Number(bar.dataset.width || 0)));
            requestAnimationFrame(function () {
                bar.style.width = value + '%';
            });
        });
    }

    function initRings(root) {
        root.querySelectorAll('.dbx-ring[data-percent]').forEach(function (ring) {
            const percent = Math.max(0, Math.min(100, Number(ring.dataset.percent || 0)));
            const startColor = ring.dataset.colorStart || 'var(--dbx-primary)';
            const endColor = ring.dataset.colorEnd || 'var(--dbx-info)';

            ring.style.setProperty('--ring-percent', percent + '%');
            ring.style.setProperty('--ring-start', startColor);
            ring.style.setProperty('--ring-end', endColor);
        });
    }

    function boot() {
        const root = document.getElementById('dbxDashboard');
        if (!root) {
            return;
        }

        initCounters(root);
        initProgressBars(root);
        initBarFills(root);
        initRings(root);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();