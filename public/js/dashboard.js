(function () {
    'use strict';

    function formatNumber(value) {
        return Number(value || 0).toLocaleString();
    }

    function animateCounter(el) {
        const target = Number(el.dataset.target || 0);
        const duration = 1000;
        const startTime = performance.now();

        function step(now) {
            const progress = Math.min((now - startTime) / duration, 1);
            const eased = 1 - Math.pow(1 - progress, 3);
            const value = Math.round(target * eased);

            el.textContent = formatNumber(value);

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

    function initRings(root) {
        root.querySelectorAll('.dbx-ring[data-percent]').forEach(function (ring) {
            const percent = Math.max(0, Math.min(100, Number(ring.dataset.percent || 0)));
            const startColor = ring.dataset.colorStart || 'var(--dbx-primary)';
            const endColor = ring.dataset.colorEnd || 'var(--dbx-primary-2)';

            ring.style.setProperty('--ring-percent', percent + '%');
            ring.style.setProperty('--ring-start', startColor);
            ring.style.setProperty('--ring-end', endColor);
        });
    }

    function initBars(root) {
        root.querySelectorAll('.dbx-bar__fill[data-width]').forEach(function (bar) {
            const width = Math.max(0, Math.min(100, Number(bar.dataset.width || 0)));
            requestAnimationFrame(function () {
                bar.style.width = width + '%';
            });
        });
    }

    function boot() {
        const root = document.getElementById('dbxDashboard');
        if (!root) return;

        initCounters(root);
        initRings(root);
        initBars(root);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();