(function () {
  'use strict';

  const bindings = new WeakMap();
  const DEFAULT_MAX_HEIGHT = 430;
  const DEFAULT_MIN_HEIGHT = 168;
  const DEFAULT_SAFETY_GAP = 12;

  function pixels(value) {
    const parsed = Number.parseFloat(value);
    return Number.isFinite(parsed) ? parsed : 0;
  }

  function calculate(table, options) {
    const container = table.table().container();
    const scrollBody = container?.querySelector('.dt-scroll-body');
    if (!scrollBody) return null;

    const tableId = table.table().node()?.id;
    const footerHost = Array.from(container.closest('.leave-credit-page')?.querySelectorAll('.dt-bottom-host') || [])
      .find(element => element.dataset.tableHost === tableId);
    const footer = container.querySelector('.dt-bottom') || footerHost;
    const cardBody = container.closest('.card-body');
    const footerStyle = footer ? window.getComputedStyle(footer) : null;
    const cardStyle = cardBody ? window.getComputedStyle(cardBody) : null;
    const footerReserve = (footer?.getBoundingClientRect().height || 0)
      + pixels(footerStyle?.marginTop)
      + pixels(footerStyle?.marginBottom);
    const cardReserve = pixels(cardStyle?.paddingBottom);
    const firstRow = scrollBody.querySelector('tbody tr');
    const measuredRowHeight = firstRow?.getBoundingClientRect().height || 0;
    const measuredMinimum = measuredRowHeight > 0 ? Math.ceil(measuredRowHeight * 3) : 0;
    const minimum = Math.max(options.minimumHeight, Math.min(240, measuredMinimum));
    const available = Math.floor(
      window.innerHeight
      - scrollBody.getBoundingClientRect().top
      - footerReserve
      - cardReserve
      - options.safetyGap
    );

    return Math.max(minimum, Math.min(options.maximumHeight, available));
  }

  function bind(table, suppliedOptions) {
    if (!table?.table || !table?.settings) return null;

    const container = table.table().container();
    if (!container) return null;

    bindings.get(container)?.destroy();

    const options = {
      minimumHeight: DEFAULT_MIN_HEIGHT,
      maximumHeight: DEFAULT_MAX_HEIGHT,
      safetyGap: DEFAULT_SAFETY_GAP,
      ...(suppliedOptions || {}),
    };
    let resizeTimer = null;
    let frame = null;

    const apply = () => {
      const height = calculate(table, options);
      const scrollBody = container.querySelector('.dt-scroll-body');
      const settings = table.settings()[0];
      if (height === null || !scrollBody || !settings?.oScroll) return;

      const value = `${height}px`;
      settings.oScroll.sY = value;
      scrollBody.style.maxHeight = value;
      scrollBody.style.height = value;
      table.columns.adjust();
    };

    const schedule = () => {
      if (frame !== null) window.cancelAnimationFrame(frame);
      frame = window.requestAnimationFrame(() => {
        frame = null;
        apply();
      });
    };

    const onResize = () => {
      window.clearTimeout(resizeTimer);
      resizeTimer = window.setTimeout(schedule, 120);
    };

    const drawEvent = 'draw.leaveCreditViewport';
    table.on(drawEvent, schedule);
    window.addEventListener('resize', onResize, { passive: true });
    schedule();

    const binding = {
      apply: schedule,
      destroy() {
        table.off(drawEvent, schedule);
        window.removeEventListener('resize', onResize);
        window.clearTimeout(resizeTimer);
        if (frame !== null) window.cancelAnimationFrame(frame);
        const scrollBody = container.querySelector('.dt-scroll-body');
        if (scrollBody) {
          scrollBody.style.maxHeight = '';
          scrollBody.style.height = '';
        }
        bindings.delete(container);
      },
    };
    bindings.set(container, binding);

    return binding;
  }

  window.LeaveCreditDataTableViewport = Object.freeze({
    initialHeight: `${DEFAULT_MAX_HEIGHT}px`,
    bind,
  });
})();
