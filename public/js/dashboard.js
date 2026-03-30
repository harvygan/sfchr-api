(function () {
    'use strict';

    function formatNumber(value) {
        return Number(value || 0).toLocaleString();
    }

    function formatPercent(value) {
        const number = Number(value || 0);
        return `${number % 1 === 0 ? number.toFixed(0) : number.toFixed(1)}%`;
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

    function animateRing(ring) {
        const target = Math.max(0, Math.min(100, Number(ring.dataset.percent || 0)));
        const startColor = ring.dataset.colorStart || 'var(--dbx-primary)';
        const endColor = ring.dataset.colorEnd || 'var(--dbx-primary-2)';
        const valueEl = ring.querySelector('.dbx-ring__value');
        const duration = 1100;
        const startTime = performance.now();

        ring.style.setProperty('--ring-start', startColor);
        ring.style.setProperty('--ring-end', endColor);
        ring.style.setProperty('--ring-percent', '0%');

        function step(now) {
            const progress = Math.min((now - startTime) / duration, 1);
            const eased = 1 - Math.pow(1 - progress, 3);
            const value = target * eased;

            ring.style.setProperty('--ring-percent', `${value}%`);

            if (valueEl) {
                valueEl.textContent = formatPercent(value);
            }

            if (progress < 1) {
                requestAnimationFrame(step);
            } else {
                ring.style.setProperty('--ring-percent', `${target}%`);
                if (valueEl) {
                    valueEl.textContent = formatPercent(target);
                }
            }
        }

        requestAnimationFrame(step);
    }

    function initRings(root) {
        root.querySelectorAll('.dbx-ring[data-percent]').forEach(animateRing);
    }

    function initProgressBars(root) {
        root.querySelectorAll('.dbx-progress__bar[data-progress]').forEach(function (bar) {
            const target = Math.max(0, Math.min(100, Number(bar.dataset.progress || 0)));
            requestAnimationFrame(function () {
                bar.style.width = `${target}%`;
            });
        });
    }

    function initInteractiveCards(root) {
        const cards = root.querySelectorAll('.dbx-hover-card');

        cards.forEach(function (card) {
            card.addEventListener('pointermove', function (event) {
                const rect = card.getBoundingClientRect();
                const px = ((event.clientX - rect.left) / rect.width) * 100;
                const py = ((event.clientY - rect.top) / rect.height) * 100;
                const rx = ((py - 50) / 12) * -1;
                const ry = (px - 50) / 14;

                card.style.setProperty('--mx', `${px}%`);
                card.style.setProperty('--my', `${py}%`);
                card.style.setProperty('--rx', `${rx}deg`);
                card.style.setProperty('--ry', `${ry}deg`);
                card.classList.add('is-interactive');
            });

            card.addEventListener('pointerleave', function () {
                card.style.setProperty('--mx', '50%');
                card.style.setProperty('--my', '50%');
                card.style.setProperty('--rx', '0deg');
                card.style.setProperty('--ry', '0deg');
                card.classList.remove('is-interactive');
            });
        });
    }

    function boot() {
        const root = document.getElementById('dbxDashboard');
        if (!root) return;

        initCounters(root);
        initRings(root);
        initProgressBars(root);
        initInteractiveCards(root);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();