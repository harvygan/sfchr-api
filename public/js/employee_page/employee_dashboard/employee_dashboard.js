(function () {
    'use strict';

    function formatNumber(value) {
        return Number(value || 0).toLocaleString();
    }

    function animateCounter(el) {
        const target = Number(el.dataset.target || 0);
        const duration = 950;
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
        root.querySelectorAll('.empdash-counter[data-target]').forEach(animateCounter);
    }

    function initChartBars(root) {
        root.querySelectorAll('.empdash-chart__bar[data-height]').forEach(function (bar) {
            if (bar.classList.contains('is-empty')) {
                bar.style.height = '0%';
                return;
            }

            const height = Math.max(0, Math.min(100, Number(bar.dataset.height || 0)));
            const delay = Number(bar.dataset.delay || 0);

            setTimeout(function () {
                requestAnimationFrame(function () {
                    bar.style.height = height + '%';
                });
            }, delay);
        });
    }

    function initInteractiveCards(root) {
        const cards = root.querySelectorAll('.empdash-hover-card');

        cards.forEach(function (card) {
            card.addEventListener('pointermove', function (event) {
                const rect = card.getBoundingClientRect();
                const px = ((event.clientX - rect.left) / rect.width) * 100;
                const py = ((event.clientY - rect.top) / rect.height) * 100;
                const rx = ((py - 50) / 14) * -1;
                const ry = (px - 50) / 16;

                card.style.setProperty('--mx', px + '%');
                card.style.setProperty('--my', py + '%');
                card.style.setProperty('--rx', rx + 'deg');
                card.style.setProperty('--ry', ry + 'deg');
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

    function initFilterSelects() {
        const $selects = $('.js-empdash-select2');

        if ($selects.length && $.fn.select2) {
            $selects.select2({
                width: '100%',
                minimumResultsForSearch: Infinity,
                dropdownCssClass: 'empdash-select2-dropdown'
            });
        }

        $(document).on('change', '.js-empdash-submit', function () {
            const form = this.closest('form');
            if (form) {
                form.submit();
            }
        });
    }

    function boot() {
        const root = document.getElementById('empdashDashboard');
        if (!root) return;

        initCounters(root);
        initChartBars(root);
        initInteractiveCards(root);
        initFilterSelects();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();