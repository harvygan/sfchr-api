const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let dtOtPending = null;
let dtOtApproved = null;
let dtOtDisapproved = null;

const TABLE_IDS = ['otPendingTable', 'otApprovedTable', 'otDisapprovedTable'];
const stickySyncFrames = {};

$(document).ready(function () {
    initTables();
    bindEvents();
    bindResizeEvents();

    if (PERMISSIONS.view) {
        loadActiveOtTab();
    }
});

function initTables() {
    dtOtPending = $('#otPendingTable').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom(),
        pageLength: 10,
        language: {
            emptyTable: 'No overtime claim request found.'
        },
        drawCallback: function () {
            queueTableSync('otPendingTable');
        },
        initComplete: function () {
            queueTableSync('otPendingTable');
        }
    });

    dtOtApproved = $('#otApprovedTable').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom(),
        pageLength: 10,
        language: {
            emptyTable: 'No approved overtime claims found.'
        },
        drawCallback: function () {
            queueTableSync('otApprovedTable');
        },
        initComplete: function () {
            queueTableSync('otApprovedTable');
        }
    });

    dtOtDisapproved = $('#otDisapprovedTable').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom(),
        pageLength: 10,
        language: {
            emptyTable: 'No disapproved overtime claims yet.'
        },
        drawCallback: function () {
            queueTableSync('otDisapprovedTable');
        },
        initComplete: function () {
            queueTableSync('otDisapprovedTable');
        }
    });

    adjustVisibleTables();
    queueAllTableSync();
}

function bindEvents() {
    $('#otClaimSearch').on('keyup', function () {
        const dt = getActiveOtDT();
        if (dt) {
            dt.search(this.value).draw();
        }
    });

    $('#otFrom, #otTo').on('change', function () {
        loadActiveOtTab();
    });

    $('#otClaimTabs [data-bs-toggle="tab"]').on('shown.bs.tab', function () {
        adjustVisibleTables();
        applyTableSearch();
        loadActiveOtTab();
    });
}

function bindResizeEvents() {
    const onResize = debounce(function () {
        adjustVisibleTables();
        queueAllTableSync();
    }, 120);

    $(window).on('resize orientationchange', onResize);
}

function debounce(fn, wait) {
    let timer = null;

    return function (...args) {
        clearTimeout(timer);
        timer = setTimeout(() => fn.apply(this, args), wait);
    };
}

function dtDom() {
    return "<'dt-scroll'tr>";
}

function adjustVisibleTables() {
    window.requestAnimationFrame(function () {
        if ($.fn.dataTable) {
            $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
        }

        syncVisibleStickyHeaders();
        renderAllFooters();
    });
}

function applyTableSearch() {
    const dt = getActiveOtDT();
    if (dt) {
        dt.search($('#otClaimSearch').val() || '').draw();
    }
}

function getOtFilters() {
    return {
        from: $('#otFrom').val(),
        to: $('#otTo').val()
    };
}

function getActiveOtKey() {
    const active = document.querySelector('#otClaimTabs .nav-link.active');

    if (!active) {
        return 'pending';
    }

    if (active.id === 'tab-ot-approved') {
        return 'approved';
    }

    if (active.id === 'tab-ot-disapproved') {
        return 'disapproved';
    }

    return 'pending';
}

function getActiveOtDT() {
    const key = getActiveOtKey();

    if (key === 'approved') {
        return dtOtApproved;
    }

    if (key === 'disapproved') {
        return dtOtDisapproved;
    }

    return dtOtPending;
}

function getTableApiById(tableId) {
    if (tableId === 'otPendingTable') return dtOtPending;
    if (tableId === 'otApprovedTable') return dtOtApproved;
    if (tableId === 'otDisapprovedTable') return dtOtDisapproved;
    return null;
}

function footerHost(tableId) {
    return document.querySelector(`.dt-bottom-host[data-table-host="${tableId}"]`);
}

function pageButtons(currentPage, totalPages) {
    const pages = [];
    const start = Math.max(0, currentPage - 1);
    const end = Math.min(totalPages - 1, currentPage + 1);

    for (let i = start; i <= end; i++) {
        pages.push(i);
    }

    return pages;
}

function footerInfoText(info) {
    if (!info || info.recordsDisplay === 0) {
        return 'Showing 0 to 0 of 0 entries';
    }

    return `Showing ${info.start + 1} to ${info.end} of ${info.recordsDisplay} entries`;
}

function renderFooter(selector) {
    const $table = $(selector);
    if (!$table.length) return;

    const tableId = $table.attr('id');
    const dt = getTableApiById(tableId);
    const host = footerHost(tableId);

    if (!dt || !host) return;

    const info = dt.page.info();
    const currentLength = dt.page.len();
    const currentPage = info.page;
    const totalPages = Math.max(info.pages, 1);

    const numberButtons = pageButtons(currentPage, totalPages)
        .map(function (pageIndex) {
            const active = pageIndex === currentPage ? ' is-active' : '';
            return `<button type="button" class="dt-page-btn${active}" data-page="${pageIndex}">${pageIndex + 1}</button>`;
        })
        .join('');

    host.innerHTML = `
        <div class="dt-bottom">
            <div class="dt-footer__length">
                <label class="dt-footer__label">
                    <select class="dt-footer__select form-select form-select-sm" data-role="length">
                        <option value="10" ${currentLength === 10 ? 'selected' : ''}>10</option>
                        <option value="25" ${currentLength === 25 ? 'selected' : ''}>25</option>
                        <option value="50" ${currentLength === 50 ? 'selected' : ''}>50</option>
                        <option value="100" ${currentLength === 100 ? 'selected' : ''}>100</option>
                    </select>
                    <span>entries per page</span>
                </label>
            </div>

            <div class="dt-footer__info">
                ${footerInfoText(info)}
            </div>

            <div class="dt-footer__paginate">
                <button type="button" class="dt-page-btn ${currentPage <= 0 ? 'is-disabled' : ''}" data-page="first" ${currentPage <= 0 ? 'disabled' : ''}>&laquo;</button>
                <button type="button" class="dt-page-btn ${currentPage <= 0 ? 'is-disabled' : ''}" data-page="prev" ${currentPage <= 0 ? 'disabled' : ''}>&lsaquo;</button>
                ${numberButtons}
                <button type="button" class="dt-page-btn ${currentPage >= totalPages - 1 ? 'is-disabled' : ''}" data-page="next" ${currentPage >= totalPages - 1 ? 'disabled' : ''}>&rsaquo;</button>
                <button type="button" class="dt-page-btn ${currentPage >= totalPages - 1 ? 'is-disabled' : ''}" data-page="last" ${currentPage >= totalPages - 1 ? 'disabled' : ''}>&raquo;</button>
            </div>
        </div>
    `;

    const lengthSelect = host.querySelector('[data-role="length"]');
    if (lengthSelect) {
        lengthSelect.addEventListener('change', function () {
            dt.page.len(Number(this.value)).draw();
        });
    }

    host.querySelectorAll('[data-page]').forEach(function (button) {
        button.addEventListener('click', function () {
            const target = this.getAttribute('data-page');

            if (target === 'first') {
                dt.page('first').draw('page');
                return;
            }

            if (target === 'prev') {
                dt.page('previous').draw('page');
                return;
            }

            if (target === 'next') {
                dt.page('next').draw('page');
                return;
            }

            if (target === 'last') {
                dt.page('last').draw('page');
                return;
            }

            dt.page(Number(target)).draw('page');
        });
    });
}

function renderAllFooters() {
    TABLE_IDS.forEach(function (id) {
        renderFooter(`#${id}`);
    });
}

function queueTableSync(tableIdOrSelector) {
    const selector = tableIdOrSelector.startsWith('#') ? tableIdOrSelector : `#${tableIdOrSelector}`;
    const key = selector;

    if (stickySyncFrames[key]) {
        cancelAnimationFrame(stickySyncFrames[key]);
    }

    stickySyncFrames[key] = requestAnimationFrame(function () {
        stickySyncFrames[key] = requestAnimationFrame(function () {
            syncStickyHeader(selector);
            renderFooter(selector);
        });
    });
}

function queueAllTableSync() {
    TABLE_IDS.forEach(function (id) {
        queueTableSync(id);
    });
}

function syncStickyHeader(selector) {
    const $table = $(selector);

    if (!$table.length || !$table.is(':visible')) {
        return;
    }

    const table = $table.get(0);
    const rows = Array.from(table.tHead?.rows || []);

    if (!rows.length) {
        return;
    }

    let topOffset = 0;
    const totalRows = rows.length;

    rows.forEach(function (row, index) {
        const rowHeight = Math.ceil(row.getBoundingClientRect().height || row.offsetHeight || 0);
        const baseZ = 40 + (totalRows - index);

        Array.from(row.cells).forEach(function (cell) {
            cell.style.top = `${topOffset}px`;
            cell.style.zIndex = String(baseZ);
        });

        topOffset += rowHeight;
    });
}

function syncVisibleStickyHeaders() {
    $('.tab-pane.show.active table').each(function () {
        queueTableSync(this.id);
    });
}

function loadActiveOtTab() {
    const key = getActiveOtKey();

    if (key === 'approved') {
        return loadOtApproved();
    }

    if (key === 'disapproved') {
        return loadOtDisapproved();
    }

    return loadOtPending();
}

function loadOtPending() {
    if (!PERMISSIONS.view) {
        dtOtPending.clear().draw(false);
        renderFooter('#otPendingTable');
        return;
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.load,
        data: getOtFilters(),
        successCallback: function (res) {
            const list = res.data?.list || [];
            const rows = list.map(function (row, index) {
                return [
                    index + 1,
                    escapeHtml(row.name ?? row.emp_name ?? ''),
                    escapeHtml(row.filing_date ?? ''),
                    escapeHtml(row.inclusive_date ?? ''),
                    escapeHtml(row.inclusive_hrs ?? ''),
                    escapeHtml(row.accomplishment ?? ''),
                    escapeHtml(row.approver ?? ''),
                    printAction(row.id)
                ];
            });

            dtOtPending.clear().rows.add(rows).draw(false);
            dtOtPending.columns.adjust().draw(false);
            applyTableSearch();
            queueTableSync('otPendingTable');
        },
        errorCallback: function (xhr) {
            dtOtPending.clear().draw(false);
            renderFooter('#otPendingTable');
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load overtime claim list.', 'error');
        }
    });
}

function loadOtApproved() {
    if (!PERMISSIONS.view) {
        dtOtApproved.clear().draw(false);
        renderFooter('#otApprovedTable');
        return;
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.approved,
        data: getOtFilters(),
        successCallback: function (res) {
            const list = res.data?.list || [];
            const rows = list.map(function (row, index) {
                return [
                    index + 1,
                    escapeHtml(row.name ?? row.emp_name ?? ''),
                    escapeHtml(row.filing_date ?? ''),
                    escapeHtml(row.inclusive_date ?? ''),
                    escapeHtml(row.accomplishment ?? ''),
                    escapeHtml(row.approver ?? ''),
                    printAction(row.id)
                ];
            });

            dtOtApproved.clear().rows.add(rows).draw(false);
            dtOtApproved.columns.adjust().draw(false);
            applyTableSearch();
            queueTableSync('otApprovedTable');
        },
        errorCallback: function (xhr) {
            dtOtApproved.clear().draw(false);
            renderFooter('#otApprovedTable');
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load approved overtime claims.', 'error');
        }
    });
}

function loadOtDisapproved() {
    if (!PERMISSIONS.view) {
        dtOtDisapproved.clear().draw(false);
        renderFooter('#otDisapprovedTable');
        return;
    }

    requestAjax({
        method: 'GET',
        url: ROUTES.disapproved,
        data: getOtFilters(),
        successCallback: function (res) {
            const list = res.data?.list || [];
            const rows = list.map(function (row, index) {
                return [
                    index + 1,
                    escapeHtml(row.name ?? row.emp_name ?? ''),
                    escapeHtml(row.filing_date ?? ''),
                    escapeHtml(row.inclusive_date ?? ''),
                    escapeHtml(row.purpose ?? ''),
                    escapeHtml(row.target ?? ''),
                    printAction(row.id)
                ];
            });

            dtOtDisapproved.clear().rows.add(rows).draw(false);
            dtOtDisapproved.columns.adjust().draw(false);
            applyTableSearch();
            queueTableSync('otDisapprovedTable');
        },
        errorCallback: function (xhr) {
            dtOtDisapproved.clear().draw(false);
            renderFooter('#otDisapprovedTable');
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load dis-approved overtime claims.', 'error');
        }
    });
}

function requestAjax(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
    }

    $.ajax({
        url: options.url,
        type: options.method || 'GET',
        data: options.data || {},
        headers: {
            'X-CSRF-TOKEN': CSRF
        },
        success: function (response) {
            if (typeof options.successCallback === 'function') {
                options.successCallback(response);
            }
        },
        error: function (xhr) {
            if (typeof options.errorCallback === 'function') {
                options.errorCallback(xhr);
            }
        }
    });
}

function escapeHtml(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function printAction(id) {
    if (!PERMISSIONS.print || !ROUTES.print) return '';
    return `<div class="text-end"><a target="_blank" class="btn btn-sm btn-outline-primary" href="${String(ROUTES.print).replace('__ID__', id)}"><i class="bi bi-printer"></i></a></div>`;
}
