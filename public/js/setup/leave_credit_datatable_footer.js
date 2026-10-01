(function () {
  'use strict';

  const boundTables = new WeakMap();

  function pageButtons(currentPage, totalPages, hidePageNumbers, pageWindow) {
    if (hidePageNumbers) return [currentPage];

    if (pageWindow === 'adjacent') {
      const firstPage = Math.max(0, currentPage - 1);
      const lastPage = Math.min(totalPages - 1, currentPage + 1);
      return Array.from({ length: lastPage - firstPage + 1 }, (_, offset) => firstPage + offset);
    }

    const visibleCount = Number.parseInt(pageWindow, 10);
    if (Number.isInteger(visibleCount) && visibleCount > 0) {
      const pageCount = Math.min(visibleCount, totalPages);
      const firstPage = Math.min(currentPage, Math.max(totalPages - pageCount, 0));
      return Array.from({ length: pageCount }, (_, offset) => firstPage + offset);
    }

    // Keep short lists fully visible. For longer lists, retain the first and
    // last page while showing a five-page window around the active page.
    if (totalPages <= 7) return Array.from({ length: totalPages }, (_, page) => page);

    if (currentPage <= 3) return [0, 1, 2, 3, 4, 'ellipsis-end', totalPages - 1];

    if (currentPage >= totalPages - 4) {
      return [0, 'ellipsis-start', totalPages - 5, totalPages - 4, totalPages - 3, totalPages - 2, totalPages - 1];
    }

    return [0, 'ellipsis-start', currentPage - 1, currentPage, currentPage + 1, 'ellipsis-end', totalPages - 1];
  }

  function infoText(info) {
    if (!info || info.recordsDisplay === 0) return 'Showing 0 to 0 of 0 entries';
    return `Showing ${info.start + 1} to ${info.end} of ${info.recordsDisplay} entries`;
  }

  function render(table, host) {
    const info = table.page.info();
    const currentLength = table.page.len();
    const currentPage = info.page;
    const totalPages = Math.max(info.pages, 1);
    const hidePageNumbers = host.dataset.hidePageNumbers === 'true';
    const pageWindow = host.dataset.pageWindow;
    const numberButtons = pageButtons(currentPage, totalPages, hidePageNumbers, pageWindow)
      .map(page => typeof page === 'number'
        ? `<button type="button" class="dt-page-btn${page === currentPage ? ' is-active' : ''}" data-page="${page}">${page + 1}</button>`
        : '<span class="dt-page-ellipsis" aria-hidden="true">…</span>')
      .join('');

    host.innerHTML = `
      <div class="dt-bottom">
        <div class="dt-footer__length">
          <label class="dt-footer__label">
            <select class="dt-footer__select form-select form-select-sm" data-role="length" aria-label="Entries per page">
              <option value="10" ${currentLength === 10 ? 'selected' : ''}>10</option>
              <option value="25" ${currentLength === 25 ? 'selected' : ''}>25</option>
              <option value="50" ${currentLength === 50 ? 'selected' : ''}>50</option>
              <option value="100" ${currentLength === 100 ? 'selected' : ''}>100</option>
            </select>
            <span>entries per page</span>
          </label>
        </div>
        <div class="dt-footer__info">${infoText(info)}</div>
        <div class="dt-footer__paginate">
          <button type="button" class="dt-page-btn${currentPage <= 0 ? ' is-disabled' : ''}" data-page="first" ${currentPage <= 0 ? 'disabled' : ''}>&laquo;</button>
          <button type="button" class="dt-page-btn${currentPage <= 0 ? ' is-disabled' : ''}" data-page="prev" ${currentPage <= 0 ? 'disabled' : ''}>&lsaquo;</button>
          ${numberButtons}
          <button type="button" class="dt-page-btn${currentPage >= totalPages - 1 ? ' is-disabled' : ''}" data-page="next" ${currentPage >= totalPages - 1 ? 'disabled' : ''}>&rsaquo;</button>
          <button type="button" class="dt-page-btn${currentPage >= totalPages - 1 ? ' is-disabled' : ''}" data-page="last" ${currentPage >= totalPages - 1 ? 'disabled' : ''}>&raquo;</button>
        </div>
      </div>`;

    host.querySelector('[data-role="length"]')?.addEventListener('change', event => {
      table.page.len(Number(event.target.value)).draw();
    });

    host.querySelectorAll('[data-page]').forEach(button => {
      button.addEventListener('click', () => {
        const target = button.dataset.page;
        if (target === 'first') return table.page('first').draw('page');
        if (target === 'prev') return table.page('previous').draw('page');
        if (target === 'next') return table.page('next').draw('page');
        if (target === 'last') return table.page('last').draw('page');
        return table.page(Number(target)).draw('page');
      });
    });
  }

  function bind(table) {
    if (!table || typeof table.table !== 'function') return;
    const tableId = table.table().node()?.id;
    const host = Array.from(document.querySelectorAll('.dt-bottom-host'))
      .find(element => element.dataset.tableHost === tableId);
    if (!host || boundTables.get(host) === table) return;

    boundTables.set(host, table);
    table.on('draw', () => render(table, host));
    render(table, host);
  }

  window.LeaveCreditDataTableFooter = Object.freeze({ bind });
}());
