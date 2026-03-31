const ACTIVITY_LOGS_CFG = window.activityLogsConfig || {};
const ACTIVITY_LOGS_ROUTES = ACTIVITY_LOGS_CFG.routes || {};
const ACTIVITY_LOGS_PERMISSIONS = ACTIVITY_LOGS_CFG.permissions || {};
const ACTIVITY_LOGS_DEFAULTS = ACTIVITY_LOGS_CFG.defaults || {};

let activityLogsTable = null;
let activityLogDetailModal = null;
const activityLogCache = new Map();

$(document).ready(function () {
    initializeActivityLogsPage();
});

function initializeActivityLogsPage() {
    initializeSelect2();
    initializeDetailModal();
    initializeDataTable();
    bindActivityLogEvents();
    applyPermissionUI();

    if (ACTIVITY_LOGS_PERMISSIONS.view) {
        activityLogsTable.ajax.reload();
    }
}

function initializeSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const select2Config = {
        width: 'resolve',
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
        pageLength: 25,
        deferLoading: 0,
        order: [[1, 'desc']],
        dom:
            "<'dt-scroll'tr>" +
            "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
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
            emptyTable: 'No structured activity logs found for the selected filters.'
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

        activityLogsTable.search(this.value).draw();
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
}

function renderActorCell(row) {
    const username = row.username && row.username !== 'N/A'
        ? `Username: ${escapeHtml(row.username)}`
        : 'Username: N/A';

    const actorUserId = row.actor_user_id
        ? `Actor User ID: ${escapeHtml(row.actor_user_id)}`
        : 'Actor User ID: N/A';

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
    const storedType = row.stored_action_type && row.stored_action_type !== 'N/A'
        ? `<div class="activitylogs-secondary">Stored Type: ${escapeHtml(row.stored_action_type)}</div>`
        : '';

    return `
        <div class="activitylogs-activity">
            <div class="activitylogs-activity-text">${escapeHtml(row.activity_preview)}</div>
            ${storedType}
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
    $('#detailStoredActionType').text(row.stored_action_type ?? '-');
    $('#detailActorUserId').text(row.actor_user_id ?? '-');
    $('#detailLegacyUid').text(row.uid !== '' ? row.uid : '-');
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
        parts.push(`Actor User ID: ${row.actor_user_id}`);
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
