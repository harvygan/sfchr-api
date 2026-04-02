const ACTIVITY_LOGS_CFG = window.activityLogsConfig || {};
const ACTIVITY_LOGS_ROUTES = ACTIVITY_LOGS_CFG.routes || {};
const ACTIVITY_LOGS_PERMISSIONS = ACTIVITY_LOGS_CFG.permissions || {};
const ACTIVITY_LOGS_DEFAULTS = ACTIVITY_LOGS_CFG.defaults || {};

let activityLogsTable = null;
let activityLogDetailModal = null;
const activityLogCache = new Map();
const ACTIVITY_LOGS_TABLE_IDS = ['activityLogsTable'];
const activityLogStickySyncFrames = {};

$(document).ready(function () {
    initializeActivityLogsPage();
});

function initializeActivityLogsPage() {
    initializeSelect2();
    initializeDetailModal();
    initializeDataTable();
    bindActivityLogEvents();
    bindResizeEvents();
    applyPermissionUI();
    adjustVisibleTables();
    queueAllTableSync();

    if (ACTIVITY_LOGS_PERMISSIONS.view) {
        activityLogsTable.ajax.reload();
    }
}

function initializeSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const select2Config = {
        width: '100%',
        dropdownAutoWidth: false
    };

    $('#filterModule').select2({
        ...select2Config,
        placeholder: 'All Modules',
        allowClear: true
    });

    $('#filterAction').select2({
        ...select2Config,
        placeholder: 'All Actions',
        allowClear: true
    });
}

function dtDom() {
    return "<'dt-scroll'tr>";
}

function bindResizeEvents() {
    const onResize = debounce(function () {
        adjustVisibleTables();
        queueAllTableSync();
    }, 120);

    $(window).on('resize orientationchange', onResize);
}

function initializeDetailModal() {
    const modalElement = document.getElementById('activityLogDetailModal');
    if (modalElement && window.bootstrap) {
        activityLogDetailModal = new bootstrap.Modal(modalElement);
    }
}

function initializeDataTable() {
    activityLogsTable = $('#activityLogsTable').DataTable({
        processing: true,
        serverSide: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        pageLength: 25,
        deferLoading: 0,
        order: [[1, 'desc']],
        dom: dtDom(),
        ajax: {
            url: ACTIVITY_LOGS_ROUTES.list,
            type: 'GET',
            data: function (d) {
                d.date_from = $('#filterDateFrom').val();
                d.date_to = $('#filterDateTo').val();
                d.module = $('#filterModule').val();
                d.action = $('#filterAction').val();
            },
            dataSrc: function (json) {
                activityLogCache.clear();

                const rows = Array.isArray(json.data) ? json.data : [];
                rows.forEach(function (row) {
                    activityLogCache.set(String(row.logid), row);
                });

                return rows;
            },
            error: function (xhr) {
                if (xhr.status === 403) {
                    Swal.fire('Access denied', 'You do not have permission to view activity logs.', 'warning');
                    return;
                }

                let message = 'Failed to load activity logs.';
                if (xhr.responseJSON?.message) {
                    message = xhr.responseJSON.message;
                }

                Swal.fire('Error', message, 'error');
            }
        },
        columns: [
            {
                data: 'row_number',
                name: 'row_number',
                orderable: false,
                searchable: false,
                className: 'text-center'
            },
            {
                data: 'logged_at',
                name: 'logged_at'
            },
            {
                data: null,
                name: 'user',
                render: function (_, __, row) {
                    return renderActorCell(row);
                }
            },
            {
                data: null,
                name: 'employee',
                render: function (_, __, row) {
                    return renderEmployeeCell(row);
                }
            },
            {
                data: null,
                name: 'module',
                orderable: false,
                render: function (_, __, row) {
                    return renderBadge('module', row.module_key, row.module_label);
                }
            },
            {
                data: null,
                name: 'action',
                orderable: false,
                render: function (_, __, row) {
                    return renderBadge('action', row.action_key, row.action_label);
                }
            },
            {
                data: null,
                name: 'activity',
                render: function (_, __, row) {
                    return renderActivityCell(row);
                }
            },
            {
                data: null,
                name: 'details',
                orderable: false,
                searchable: false,
                className: 'text-center',
                render: function (_, __, row) {
                    return `
                        <button type="button"
                                class="btn btn-sm btn-outline-primary js-view-log"
                                data-log-id="${escapeHtml(row.logid)}">
                            <i class="bi bi-eye"></i>
                        </button>
                    `;
                }
            }
        ],
        language: {
            emptyTable: 'No activity logs found for the selected filters.'
        },
        drawCallback: function () {
            queueTableSync('activityLogsTable');
        },
        initComplete: function () {
            queueTableSync('activityLogsTable');
        }
    });
}

function bindActivityLogEvents() {
    $('#btnApplyFilters').on('click', function () {
        if (!ACTIVITY_LOGS_PERMISSIONS.view) {
            return;
        }

        activityLogsTable.ajax.reload();
    });

    $('#btnResetFilters').on('click', function () {
        resetFilters();
        if (ACTIVITY_LOGS_PERMISSIONS.view) {
            activityLogsTable.search('').ajax.reload();
        }
    });

    $('#activityLogsSearch').on('keyup', debounce(function () {
        if (!ACTIVITY_LOGS_PERMISSIONS.view) {
            return;
        }

        const searchValue = String(this.value || '').trim();

        if (searchValue !== '' && searchValue.length < 2) {
            return;
        }

        activityLogsTable.search(searchValue).draw();
    }, 250));

    $('#activityLogsTable tbody').on('click', '.js-view-log', function () {
        const logId = $(this).data('log-id');
        const row = activityLogCache.get(String(logId));

        if (!row) {
            return;
        }

        openLogDetail(row);
    });
}

function applyPermissionUI() {
    if (ACTIVITY_LOGS_PERMISSIONS.view) {
        return;
    }

    $('#activityLogsSearch').prop('disabled', true);
    $('#filterDateFrom').prop('disabled', true);
    $('#filterDateTo').prop('disabled', true);
    $('#filterModule').prop('disabled', true).trigger('change.select2');
    $('#filterAction').prop('disabled', true).trigger('change.select2');
    $('#btnApplyFilters').prop('disabled', true).addClass('disabled');
    $('#btnResetFilters').prop('disabled', true).addClass('disabled');
}

function resetFilters() {
    $('#filterDateFrom').val(ACTIVITY_LOGS_DEFAULTS.dateFrom || '');
    $('#filterDateTo').val(ACTIVITY_LOGS_DEFAULTS.dateTo || '');
    $('#filterModule').val('').trigger('change');
    $('#filterAction').val('').trigger('change');
    $('#activityLogsSearch').val('');
    activityLogCache.clear();
}

function renderActorCell(row) {
    const username = row.username && row.username !== 'N/A'
        ? `Username: ${escapeHtml(row.username)}`
        : 'Username: N/A';

    const actorUserId = row.actor_user_id
        ? `User ID: ${escapeHtml(row.actor_user_id)}`
        : 'User ID: N/A';

    return `
        <div class="activitylogs-actor">
            <div class="activitylogs-primary">${escapeHtml(row.user_display)}</div>
            <div class="activitylogs-secondary">${username}</div>
            <div class="activitylogs-secondary">${actorUserId}</div>
        </div>
    `;
}

function renderEmployeeCell(row) {
    const code = row.employee_code && row.employee_code !== ''
        ? `Code: ${escapeHtml(row.employee_code)}`
        : 'Code: N/A';

    return `
        <div class="activitylogs-employee">
            <div class="activitylogs-primary">${escapeHtml(row.employee_name)}</div>
            <div class="activitylogs-secondary">${code}</div>
        </div>
    `;
}

function renderActivityCell(row) {
    return `
        <div class="activitylogs-activity">
            <div class="activitylogs-activity-text">${escapeHtml(row.activity_preview)}</div>
        </div>
    `;
}

function renderBadge(type, key, label) {
    const className = type === 'action'
        ? `activitylogs-badge activitylogs-badge--action-${escapeHtml(key)}`
        : 'activitylogs-badge activitylogs-badge--module';

    return `<span class="${className}">${escapeHtml(label)}</span>`;
}

function openLogDetail(row) {
    $('#detailLogId').text(row.logid ?? '-');
    $('#detailLoggedAt').text(row.logged_at ?? '-');
    $('#detailActorUserId').text(row.actor_user_id ?? '-');
    $('#detailUser').text(formatDetailUser(row));
    $('#detailEmployee').text(formatDetailEmployee(row));
    $('#detailModule').text(row.module_label ?? '-');
    $('#detailAction').text(row.action_label ?? '-');
    $('#detailActivity').text(row.activity ?? '-');

    if (activityLogDetailModal) {
        activityLogDetailModal.show();
        return;
    }

    $('#activityLogDetailModal').modal('show');
}

function formatDetailUser(row) {
    const parts = [row.user_display ?? 'N/A'];

    if (row.username && row.username !== 'N/A') {
        parts.push(`Username: ${row.username}`);
    }

    if (row.actor_user_id) {
        parts.push(`User ID: ${row.actor_user_id}`);
    }

    return parts.join(' | ');
}

function formatDetailEmployee(row) {
    const parts = [row.employee_name ?? 'N/A'];

    if (row.employee_code && row.employee_code !== '') {
        parts.push(`Code: ${row.employee_code}`);
    }

    return parts.join(' | ');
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

function queueTableSync(tableIdOrSelector) {
    const selector = tableIdOrSelector.startsWith('#') ? tableIdOrSelector : `#${tableIdOrSelector}`;
    const key = selector;

    if (activityLogStickySyncFrames[key]) {
        cancelAnimationFrame(activityLogStickySyncFrames[key]);
    }

    activityLogStickySyncFrames[key] = requestAnimationFrame(function () {
        activityLogStickySyncFrames[key] = requestAnimationFrame(function () {
            syncStickyHeader(selector);
            renderFooter(selector);
        });
    });
}

function queueAllTableSync() {
    ACTIVITY_LOGS_TABLE_IDS.forEach(function (id) {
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
    $('table:visible').each(function () {
        if (this.id) {
            queueTableSync(this.id);
        }
    });
}

function getTableApiById(tableId) {
    if (tableId === 'activityLogsTable') {
        return activityLogsTable;
    }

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
    if (!$table.length) {
        return;
    }

    const tableId = $table.attr('id');
    const dt = getTableApiById(tableId);
    const host = footerHost(tableId);

    if (!dt || !host) {
        return;
    }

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
    ACTIVITY_LOGS_TABLE_IDS.forEach(function (id) {
        renderFooter(`#${id}`);
    });
}

function debounce(callback, delay) {
    let timer = null;

    return function () {
        const context = this;
        const args = arguments;

        clearTimeout(timer);
        timer = setTimeout(function () {
            callback.apply(context, args);
        }, delay);
    };
}

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}
