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

    function initSalaryVisibility(root) {
        const toggle = root.querySelector('#empdashSalaryToggle');
        const salary = root.querySelector('#empdashSalaryAmount');
        const grade = root.querySelector('#empdashSalaryGrade');

        if (!toggle || !salary || !grade) return;

        const icon = toggle.querySelector('i');
        const animationTimers = new WeakMap();
        let visible = false;

        function setValue(element, value, animate) {
            const timer = animationTimers.get(element);
            if (timer) clearTimeout(timer);

            element.classList.remove('is-changing');
            element.textContent = value;

            if (!animate) return;

            // Restart the short reveal animation for each toggle.
            void element.offsetWidth;
            element.classList.add('is-changing');
            animationTimers.set(element, setTimeout(function () {
                element.classList.remove('is-changing');
                animationTimers.delete(element);
            }, 260));
        }

        function render(animate) {
            setValue(salary, visible ? salary.dataset.visibleValue : salary.dataset.hiddenValue, animate);
            setValue(grade, visible ? grade.dataset.visibleValue : grade.dataset.hiddenValue, animate);
            toggle.setAttribute('aria-pressed', String(visible));
            toggle.setAttribute('aria-label', visible ? 'Hide salary details' : 'Show salary details');
            toggle.title = visible ? 'Hide salary details' : 'Show salary details';

            if (icon) {
                icon.classList.toggle('bi-eye', visible);
                icon.classList.toggle('bi-eye-slash', !visible);
            }
        }

        toggle.addEventListener('click', function () {
            visible = !visible;
            render(true);
        });

        // Always start with salary details concealed on each dashboard load.
        render(false);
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
        initSalaryVisibility(root);
        initFilterSelects();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
