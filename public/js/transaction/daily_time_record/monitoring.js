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
        scrollX: false,
        dom: "<'dt-scroll'tr>",
        pageLength: 10,
        language: {
            emptyTable: 'No DTR monitoring issues found.'
        },
        columnDefs: [
            { targets: [12], className: 'text-center', orderable: false, searchable: false }
        ]
    });
    window.LeaveCreditDataTableFooter?.bind(monitoringTable);
}

function bindMonitoringEvents() {
    $('#btnLoadMonitoring').on('click', loadMonitoring);

    $('#monitoringBranch, #monitoringDepartment').on('change', loadMonitoring);

    $('#monitoringTab .nav-link').on('click', function () {
        $('#monitoringTab .nav-link').removeClass('active');
        $(this).addClass('active');
        monitoringStatus = $(this).data('status');
        if (monitoringTable) {
            monitoringTable.page('first');
        }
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

    monitoringTable.clear().rows.add(rows).page('first').draw();
    monitoringTable.columns.adjust();
}

function decideMonitoring(row) {
    const missingLabel = missingOutLabel(row);

    Swal.fire({
        icon: 'question',
        title: `Approve ${missingLabel}?`,
        html: decisionFormHtml(row, missingLabel),
        showCancelButton: true,
        confirmButtonText: 'Approve',
        preConfirm: function () {
            const punches = collectMissingPunchInputs();
            const remarks = ($('#monitoringDecisionRemarks').val() || '').trim();
            const emptyField = Object.keys(punches).find(function (key) {
                return !punches[key];
            });

            if (emptyField) {
                Swal.showValidationMessage(`${punchInputLabel(emptyField)} time is required.`);
                return false;
            }

            if (Object.prototype.hasOwnProperty.call(punches, missingOutKey(row)) && !punches[missingOutKey(row)]) {
                Swal.showValidationMessage(`${missingLabel} time is required.`);
                return false;
            }

            return { punches: punches, remarks: remarks };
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
                remarks: result.value?.remarks || '',
                ...result.value?.punches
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

function decisionFormHtml(row, missingLabel) {
    const raw = formatRaw(row) || 'No raw punch';

    return `
        <div class="text-start mb-3">
            <div class="fw-semibold">${escapeHtml(row.employee_name || '')}</div>
            <div class="text-muted small">${escapeHtml(row.date || '')} - ${escapeHtml(row.issue_label || '')}</div>
        </div>
        <div class="row g-2 text-start small mb-3">
            ${punchFieldHtml('am_in', 'AM IN', row.am_in)}
            ${punchFieldHtml('am_out', 'AM OUT', row.am_out)}
            ${punchFieldHtml('pm_in', 'PM IN', row.pm_in)}
            ${punchFieldHtml('pm_out', 'PM OUT', row.pm_out)}
            <div class="col-12"><span class="text-muted">Last raw:</span> ${escapeHtml(raw)}</div>
        </div>
        <div class="text-start mb-1">
            <label for="monitoringDecisionRemarks" class="form-label fw-semibold">Remarks</label>
            <textarea id="monitoringDecisionRemarks" class="form-control" rows="3" placeholder="Optional remarks"></textarea>
        </div>
    `;
}

function missingOutLabel(row) {
    return ['missing_am_out', 'raw_last_am_in'].includes(row.issue_type) ? 'AM OUT' : 'PM OUT';
}

function missingOutKey(row) {
    return ['missing_am_out', 'raw_last_am_in'].includes(row.issue_type) ? 'am_out' : 'pm_out';
}

function punchFieldHtml(key, label, value) {
    const time = formatTime(value);
    if (time) {
        return `<div class="col-6"><span class="text-muted">${escapeHtml(label)}:</span> ${escapeHtml(time)}</div>`;
    }

    return `
        <div class="col-6">
            <label for="monitoring_${key}" class="form-label text-muted mb-1">${escapeHtml(label)}</label>
            <input type="time" id="monitoring_${key}" data-punch-key="${key}" class="form-control form-control-sm monitoring-punch-input">
        </div>
    `;
}

function collectMissingPunchInputs() {
    const punches = {};
    $('.monitoring-punch-input').each(function () {
        punches[$(this).data('punch-key')] = ($(this).val() || '').trim();
    });

    return punches;
}

function punchInputLabel(key) {
    return {
        am_in: 'AM IN',
        am_out: 'AM OUT',
        pm_in: 'PM IN',
        pm_out: 'PM OUT'
    }[key] || 'Missing punch';
}

function actionButtons(row, index) {
    if (!MON_PERMISSIONS.decide || row.status !== 'pending') {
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

    const time = String(value).trim();
    if (time === '0' || time === '00:00' || time === '00:00:00') {
        return '';
    }

    return time.slice(0, 5);
}

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}
