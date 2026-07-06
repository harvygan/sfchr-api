const MON_CFG = window.dtrMonitoringConfig || {};
const MON_ROUTES = MON_CFG.routes || {};
const MON_PERMISSIONS = MON_CFG.permissions || {};
const MON_CSRF = MON_CFG.csrfToken || '';

let monitoringTable = null;
let monitoringRows = [];
let monitoringStatus = 'pending';

$(document).ready(function () {
    initMonitoringTable();
    bindMonitoringEvents();

    if ($.fn.select2) {
        $('#monitoringBranch, #monitoringDepartment').select2({ width: 'resolve' });
    }

    if (MON_PERMISSIONS.view) {
        loadMonitoring();
    }
});

function initMonitoringTable() {
    monitoringTable = $('#monitoringTable').DataTable({
        deferRender: true,
        processing: false,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: true,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        pageLength: 10,
        language: {
            emptyTable: 'No DTR monitoring issues found.'
        },
        columnDefs: [
            { targets: [12], className: 'text-center', orderable: false, searchable: false }
        ]
    });
}

function bindMonitoringEvents() {
    $('#btnLoadMonitoring').on('click', loadMonitoring);

    $('#monitoringBranch, #monitoringDepartment').on('change', loadMonitoring);

    $('#monitoringTab .nav-link').on('click', function () {
        $('#monitoringTab .nav-link').removeClass('active');
        $(this).addClass('active');
        monitoringStatus = $(this).data('status');
        loadMonitoring();
    });

    $('#monitoringSearch').on('keyup', function () {
        monitoringTable.search(this.value).draw();
    });

    $('#monitoringTable tbody').on('click', '.btn-monitoring-decision', function () {
        const index = Number($(this).data('index'));
        const row = monitoringRows[index];

        if (!row || !MON_PERMISSIONS.decide) {
            return;
        }

        decideMonitoring(row);
    });
}

function monitoringFilters() {
    return {
        branch: $('#monitoringBranch').val() || '',
        department: $('#monitoringDepartment').val() || '',
        status: monitoringStatus
    };
}

function loadMonitoring() {
    if (!MON_PERMISSIONS.view) {
        return;
    }

    const filters = monitoringFilters();
    $.ajax({
        method: 'GET',
        url: MON_ROUTES.load,
        data: filters,
        success: function (res) {
            monitoringRows = res?.data?.list || [];
            renderMonitoringRows();
        },
        error: function (xhr) {
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load DTR monitoring.', 'error');
        }
    });
}

function renderMonitoringRows() {
    const rows = monitoringRows.map(function (row, index) {
        return [
            index + 1,
            escapeHtml(row.date || ''),
            escapeHtml(row.dtrid || ''),
            escapeHtml(row.employee_name || ''),
            escapeHtml(row.issue_label || ''),
            escapeHtml(formatTime(row.am_in)),
            escapeHtml(formatTime(row.am_out)),
            escapeHtml(formatTime(row.pm_in)),
            escapeHtml(formatTime(row.pm_out)),
            escapeHtml(formatRaw(row)),
            escapeHtml(row.approved_ot || ''),
            statusBadge(row.status),
            actionButtons(row, index)
        ];
    });

    monitoringTable.clear().rows.add(rows).draw(false);
    monitoringTable.columns.adjust().draw(false);
}

function decideMonitoring(row) {
    Swal.fire({
        icon: 'question',
        title: 'Approve monitoring item?',
        html: decisionFormHtml(),
        showCancelButton: true,
        confirmButtonText: 'Approve',
        preConfirm: function () {
            const actualOut = $('#monitoringActualOut').val() || '';
            const remarks = ($('#monitoringDecisionRemarks').val() || '').trim();

            if (!actualOut) {
                Swal.showValidationMessage('Actual OUT time is required.');
                return false;
            }

            if (!remarks) {
                Swal.showValidationMessage('Remarks are required.');
                return false;
            }

            return { actual_out: actualOut, remarks: remarks };
        }
    }).then(function (result) {
        if (!result.isConfirmed) {
            return;
        }

        $.ajax({
            method: 'POST',
            url: MON_ROUTES.decide,
            data: {
                _token: MON_CSRF,
                dtrid: row.dtrid,
                date: row.date,
                issue_type: row.issue_type,
                status: 'approved',
                actual_out: result.value?.actual_out || '',
                remarks: result.value?.remarks || ''
            },
            success: function (res) {
                Swal.fire({ icon: 'success', title: res.message || 'Saved.', timer: 900, showConfirmButton: false });
                loadMonitoring();
            },
            error: function (xhr) {
                Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to save decision.', 'error');
            }
        });
    });
}

function decisionFormHtml() {
    return `
        <div class="text-start text-muted mb-2">
            Enter the actual OUT time to clear this monitoring item.
        </div>
        <div class="text-start mb-2">
            <label for="monitoringActualOut" class="form-label fw-semibold">Actual OUT time</label>
            <input id="monitoringActualOut" type="time" class="form-control">
        </div>
        <div class="text-start">
            <label for="monitoringDecisionRemarks" class="form-label fw-semibold">Remarks</label>
            <textarea id="monitoringDecisionRemarks" class="form-control" rows="3" placeholder="Reason for disapproval"></textarea>
        </div>
    `;
}

function actionButtons(row, index) {
    if (!MON_PERMISSIONS.decide) {
        return '';
    }

    return `
        <div class="d-inline-flex gap-1">
            <button type="button" class="btn btn-outline-success monitoring-action btn-monitoring-decision" data-index="${index}" title="Approve">
                <i class="bi bi-check-lg"></i>
            </button>
        </div>
    `;
}

function statusBadge(status) {
    const value = status || 'pending';
    return `<span class="monitoring-status ${escapeHtml(value)}">${escapeHtml(value.toUpperCase())}</span>`;
}

function formatRaw(row) {
    if (!row.last_raw_time) {
        return '';
    }

    return `${formatTime(row.last_raw_time)} ${row.last_raw_type || ''}`.trim();
}

function formatTime(value) {
    if (!value) {
        return '';
    }

    return String(value).slice(0, 5);
}

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}
