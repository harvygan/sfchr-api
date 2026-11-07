const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const CSRF = CFG.csrfToken || '';
const PERMISSIONS = CFG.permissions || {};
const SERVICE_CHARGE_FILTER_STATE = window.HrmisFilterState?.create(CFG.permissions?.filterState || {});
const scheduleServiceChargeFilterReload = window.HrmisFilterState?.createReloadScheduler
    ? window.HrmisFilterState.createReloadScheduler(() => loadRows())
    : () => loadRows();

let scTable;
let scModal;
let scViewModal;
let selectedId = null;

const SERVICE_CHARGE_PERIOD_OPTIONS = {
    regular: [
        { value: '1', label: '15th of the Month' },
        { value: '2', label: '30th of the Month' },
        { value: '3', label: '15th and 30th of the Month' }
    ],
    weekly: [
        { value: '1', label: '1st Week' },
        { value: '2', label: '2nd Week' },
        { value: '3', label: '3rd Week' },
        { value: '4', label: '4th Week' },
        { value: '5', label: '5th Week' }
    ]
};

$(function () {
    scModal = new bootstrap.Modal(document.getElementById('serviceChargeModal'));
    scViewModal = new bootstrap.Modal(document.getElementById('serviceChargeViewModal'));
    initSelects();
    initTable();
    restoreFilterState();
    bindEvents();
    loadEmployees();
    loadRows();
});

function initSelects() {
    syncPeriodOptions('#filterPeriod', $('#filterScheduleType').val() || 'regular', '', true);
    syncPeriodOptions('#scPeriod', $('#scScheduleType').val() || 'regular', '1', false);
    if (!$.fn.select2) return;

    $('#filterMonth, #filterYear, #filterScheduleType, #filterPeriod').select2({
        width: '100%',
        allowClear: false
    });
    $('#filterStatus').select2({ width: '100%', placeholder: 'All Status', allowClear: true });
    $('#filterBranch').select2({ width: '100%', placeholder: 'All Branch', allowClear: true });
    $('#filterDepartment').select2({ width: '100%', placeholder: 'All Department', allowClear: true });
    $('#scEmployee, #scMonth, #scYear, #scScheduleType, #scPeriod').select2({ width: '100%', dropdownParent: $('#serviceChargeModal') });
}

function syncPeriodOptions(selector, scheduleType, selectedValue, includeAll) {
    const $select = $(selector);
    if (!$select.length) return;

    const options = SERVICE_CHARGE_PERIOD_OPTIONS[scheduleType === 'weekly' ? 'weekly' : 'regular'];
    const current = String(selectedValue ?? $select.val() ?? '');
    const valid = options.some(option => option.value === current);
    let html = includeAll ? '<option value="">All Periods</option>' : '';
    html += options.map(function (option) {
        const selected = valid && option.value === current ? ' selected' : (!valid && !includeAll && option === options[0] ? ' selected' : '');
        return `<option value="${option.value}"${selected}>${escapeHtml(option.label)}</option>`;
    }).join('');
    $select.html(html).trigger('change.select2');
}

function initTable() {
    scTable = $('#serviceChargeTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        layout: { topStart: null, topEnd: null, bottomStart: null, bottomEnd: null },
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        dom: "<'dt-scroll'tr>",
        language: {
            emptyTable: 'No service charge filings found.',
            info: 'Showing _START_ to _END_ of _TOTAL_ entries',
            infoEmpty: 'Showing 0 to 0 of 0 entries',
            lengthMenu: '_MENU_ entries per page'
        },
        columnDefs: [
            { targets: [5], className: 'text-end' },
            { targets: [10], className: 'text-center', orderable: false, searchable: false }
        ]
    });
    window.LeaveCreditDataTableFooter?.bind(scTable);
}

function bindEvents() {
    $('#scSearch').on('keyup', function () {
        scTable.search(this.value).draw();
    });

    $('#filterMonth, #filterYear, #filterPeriod').on('change.scFilters', function () {
        saveFilterState();
        loadRows();
    });
    $('#filterStatus, #filterDepartment, #filterBranch').on('change.scFilters select2:clear.scFilters', function () {
        saveFilterState();
        scheduleServiceChargeFilterReload();
    });
    $('#filterScheduleType').on('change', function () {
        syncPeriodOptions('#filterPeriod', $(this).val(), '', true);
        saveFilterState();
        loadRows();
    });

    $('#scResetFilters').on('click', function () {
        SERVICE_CHARGE_FILTER_STATE?.clear();
        $('#filterMonth').val(String(new Date().getMonth() + 1));
        $('#filterYear').val(String(new Date().getFullYear()));
        $('#filterScheduleType').val('regular');
        syncPeriodOptions('#filterPeriod', 'regular', '', true);
        $('#filterStatus, #filterBranch, #filterDepartment').val('').trigger('change.select2');
        saveFilterState();
        scheduleServiceChargeFilterReload();
    });

    $('#btnApproveServiceChargeFromEdit').on('click', function () { saveRow(true); });
    $('#btnDisapproveServiceChargeFromEdit').on('click', function () { disapproveRow(selectedId); });

    $('#scScheduleType').on('change', function () {
        syncPeriodOptions('#scPeriod', $(this).val(), null, false);
    });

    $('#serviceChargeTable tbody').on('click', '.btn-view-sc', function () {
        showDetails($(this).data('id'));
    });

    $('#serviceChargeTable tbody').on('click', '.btn-edit-sc', function () {
        editRow($(this).data('id'));
    });

    $('#serviceChargeTable tbody').on('click', '.btn-cancel-sc', function () {
        cancelRow($(this).data('id'));
    });

    $('#btnApproveServiceCharge').on('click', function () {
        saveHrPayrollPeriod(function () { approveRow(selectedId); });
    });

    $('#serviceChargeViewModal').on('change', '#scHrScheduleType', function () {
        syncHrPeriodOptions();
    });

    $('#btnDisapproveServiceCharge').on('click', function () {
        disapproveRow(selectedId);
    });
}

function ajax(options) {
    return $.ajax({
        method: options.method || 'GET',
        url: options.url,
        data: options.data || {},
        headers: { 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' }
    });
}

function route(template, id) {
    return String(template || '').replace('__ID__', id);
}

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function money(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function statusBadge(status) {
    const value = String(status || 'pending');
    const cls = value === 'approved' ? 'bg-success' : value === 'department_approved' ? 'bg-info text-dark' : value === 'disapproved' ? 'bg-danger' : value === 'cancelled' ? 'bg-secondary' : 'bg-warning text-dark';
    const label = value === 'department_approved' ? 'Department Approved' : value.charAt(0).toUpperCase() + value.slice(1);
    return `<span class="badge ${cls}">${escapeHtml(label)}</span>`;
}

function hrMonthOptions(selected) {
    const months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    return months.map((label, index) => {
        const value = String(index + 1);
        return `<option value="${value}"${value === String(selected) ? ' selected' : ''}>${label}</option>`;
    }).join('');
}

function hrYearOptions(selected) {
    const currentYear = new Date().getFullYear();
    const years = new Set([Number(selected || 0), ...Array.from({ length: 11 }, (_, index) => currentYear - index)].filter(Boolean));
    return Array.from(years).sort((a, b) => b - a).map(year => `<option value="${year}"${String(year) === String(selected) ? ' selected' : ''}>${year}</option>`).join('');
}

function hrPeriodOptions(scheduleType, selected) {
    const options = SERVICE_CHARGE_PERIOD_OPTIONS[scheduleType === 'weekly' ? 'weekly' : 'regular'];
    return '<option value="">Select period</option>' + options.map(option =>
        `<option value="${option.value}"${String(option.value) === String(selected || '') ? ' selected' : ''}>${escapeHtml(option.label)}</option>`
    ).join('');
}

function syncHrPeriodOptions() {
    const $period = $('#scHrPeriod');
    if (!$period.length) return;

    const scheduleType = $('#scHrScheduleType').val();
    $period.html(hrPeriodOptions(scheduleType, '')).trigger('change.select2');
}

function payrollPeriodDetail(row) {
    const editable = Boolean(PERMISSIONS.approve && row.can_approve && !row.applied_to_payroll);
    if (!editable) {
        return `<div class="col-sm-6"><div class="sc-admin-detail-item"><div class="sc-admin-detail-label">Payroll Period</div><div class="sc-admin-detail-value">${escapeHtml(row.payroll_period_text || 'Not yet assigned by HR')}</div></div></div>`;
    }

    const scheduleType = row.schedule_type === 'weekly' ? 'weekly' : 'regular';
    const filingDate = row.filing_date ? new Date(`${row.filing_date}T00:00:00`) : new Date();
    const selectedMonth = Number(row.payroll_month) || filingDate.getMonth() + 1;
    const selectedYear = Number(row.payroll_year) || filingDate.getFullYear();
    const selectedPeriod = String(row.period || '');

    return `<section class="sc-admin-period-assignment" aria-labelledby="scHrPeriodHeading"
        data-saved-month="${Number(row.payroll_month) || ''}" data-saved-year="${Number(row.payroll_year) || ''}"
        data-saved-schedule="${scheduleType}" data-saved-period="${escapeHtml(selectedPeriod)}">
        <div class="sc-admin-period-heading" id="scHrPeriodHeading"><i class="fas fa-calendar-alt" aria-hidden="true"></i> Payroll period assignment</div>
        <div class="row g-2">
            <div class="col-md-3"><label class="form-label small mb-1" for="scHrPayrollMonth">Payroll Month</label><select id="scHrPayrollMonth" class="form-select form-select-sm">${hrMonthOptions(selectedMonth)}</select></div>
            <div class="col-md-3"><label class="form-label small mb-1" for="scHrPayrollYear">Payroll Year</label><select id="scHrPayrollYear" class="form-select form-select-sm">${hrYearOptions(selectedYear)}</select></div>
            <div class="col-md-3"><label class="form-label small mb-1" for="scHrScheduleType">Schedule Type</label><select id="scHrScheduleType" class="form-select form-select-sm"><option value="regular"${scheduleType === 'regular' ? ' selected' : ''}>Regular Cut-Off</option><option value="weekly"${scheduleType === 'weekly' ? ' selected' : ''}>Weekly</option></select></div>
            <div class="col-md-3"><label class="form-label small mb-1" for="scHrPeriod">Post Period</label><select id="scHrPeriod" class="form-select form-select-sm">${hrPeriodOptions(scheduleType, selectedPeriod)}</select></div>
        </div>
        <small class="text-muted d-block mt-2">Set the payroll period HR will use before approving this filing.</small>
    </section>`;
}

function loadEmployees() {
    return ajax({ url: ROUTES.employees })
        .done(function (res) {
            const $select = $('#scEmployee');
            $select.empty().append('<option value="">Select employee</option>');
            (res.data || []).forEach(function (row) {
                $select.append(`<option value="${row.id}">${escapeHtml(row.name)} ${row.code ? '(' + escapeHtml(row.code) + ')' : ''}</option>`);
            });
            if ($.fn.select2) $select.trigger('change.select2');
        });
}

function loadRows() {
    saveFilterState();
    ajax({
        url: ROUTES.list,
        data: {
            month: $('#filterMonth').val(),
            year: $('#filterYear').val(),
            period: $('#filterPeriod').val(),
            schedule_type: $('#filterScheduleType').val(),
            status: $('#filterStatus').val(),
            branch_id: $('#filterBranch').val(),
            department_id: $('#filterDepartment').val()
        }
    }).done(function (res) {
        scTable.clear();
        (res.data || []).forEach(function (row) {
            scTable.row.add([
                escapeHtml(row.employee_code || row.employee_id || ''),
                escapeHtml(row.employee_name || ''),
                escapeHtml(row.department || ''),
                escapeHtml(row.filing_date || ''),
                escapeHtml(row.payroll_period_text || ''),
                money(row.service_charge_amount),
                statusBadge(row.status),
                row.applied_to_payroll ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-secondary">No</span>',
                escapeHtml(row.filed_by || ''),
                escapeHtml(row.approved_by || ''),
                renderActions(row)
            ]);
        });
        scTable.draw(false);
    });
}

function restoreFilterState() {
    const saved = SERVICE_CHARGE_FILTER_STATE?.load() || {};
    if (saved.month) $('#filterMonth').val(String(saved.month));
    if (saved.year) $('#filterYear').val(String(saved.year));
    if (saved.schedule_type) $('#filterScheduleType').val(saved.schedule_type);
    syncPeriodOptions('#filterPeriod', $('#filterScheduleType').val() || 'regular', saved.period || '', true);
    window.HrmisFilterState?.restoreSelectValue('#filterStatus', saved.status === 'all' ? '' : saved.status);
    window.HrmisFilterState?.restoreSelectValue('#filterBranch', saved.branch);
    window.HrmisFilterState?.restoreSelectValue('#filterDepartment', saved.department);
    $('#filterMonth, #filterYear, #filterScheduleType, #filterPeriod, #filterStatus, #filterBranch, #filterDepartment').trigger('change.select2');
    if (saved && Object.keys(saved).length) saveFilterState();
}

function saveFilterState() {
    SERVICE_CHARGE_FILTER_STATE?.save({
        month: $('#filterMonth').val() || '',
        year: $('#filterYear').val() || '',
        schedule_type: $('#filterScheduleType').val() || '',
        period: $('#filterPeriod').val() || '',
        status: $('#filterStatus').val() || '',
        branch: $('#filterBranch').val() || '',
        department: $('#filterDepartment').val() || ''
    });
}

function renderActions(row) {
    let html = `<div class="d-flex justify-content-center gap-1">
        <button type="button" class="btn btn-outline-primary btn-sm sc-action-btn btn-view-sc" data-id="${row.id}" title="View details" aria-label="View service charge details"><i class="fas fa-eye" aria-hidden="true"></i></button>`;

    if (PERMISSIONS.create && row.can_edit) {
        html += `<button type="button" class="btn btn-outline-success btn-sm sc-action-btn btn-edit-sc" data-id="${row.id}" title="Edit filing" aria-label="Edit service charge filing"><i class="fas fa-edit" aria-hidden="true"></i></button>`;
    }

    if (PERMISSIONS.create && row.can_cancel) {
        html += `<button type="button" class="btn btn-outline-danger btn-sm sc-action-btn btn-cancel-sc" data-id="${row.id}" title="Cancel filing" aria-label="Cancel service charge filing"><i class="fas fa-ban" aria-hidden="true"></i></button>`;
    }

    return html + '</div>';
}

function payload() {
    return {
        employee_id: $('#scEmployee').val(),
        filing_date: $('#scFilingDate').val(),
        service_charge_amount: $('#scAmount').val(),
        payroll_month: $('#scMonth').val(),
        payroll_year: $('#scYear').val(),
        schedule_type: $('#scScheduleType').val(),
        period: $('#scPeriod').val(),
        reason: $('#scReason').val(),
        _token: CSRF
    };
}

function saveRow(approveAfterSave = false) {
    const id = $('#scId').val();
    if (approveAfterSave && !id) return;

    ajax({
        method: 'POST',
        url: id ? route(ROUTES.update, id) : ROUTES.store,
        data: payload()
    }).done(function (res) {
        if (approveAfterSave) {
            approveRow(id);
            return;
        }

        Swal.fire('Saved', res.message || 'Service charge saved.', 'success');
        scModal.hide();
        loadRows();
    }).fail(function (xhr) {
        Swal.fire('Failed', xhr.responseJSON?.message || 'Unable to save service charge.', 'error');
    });
}

function editRow(id) {
    ajax({ url: route(ROUTES.show, id) }).done(function (res) {
        const row = res.data || {};
        const filingDate = row.filing_date ? new Date(`${row.filing_date}T00:00:00`) : new Date();
        const payrollMonth = row.payroll_month || filingDate.getMonth() + 1;
        const payrollYear = row.payroll_year || filingDate.getFullYear();
        selectedId = row.id;
        $('#scId').val(row.id);
        $('#serviceChargeModalLabel').text('Review Service Charge Filing');
        $('#scEmployee').val(row.employee_id).trigger('change');
        $('#scFilingDate').val(row.filing_date);
        $('#scAmount').val(row.service_charge_amount);
        $('#scMonth').val(payrollMonth).trigger('change');
        $('#scYear').val(payrollYear).trigger('change');
        $('#scScheduleType').val(row.schedule_type || 'regular').trigger('change');
        syncPeriodOptions('#scPeriod', row.schedule_type || 'regular', String(row.period || '1'), false);
        $('#scReason').val(row.reason || '');
        $('#btnApproveServiceChargeFromEdit').toggleClass('d-none', !(PERMISSIONS.approve && row.can_approve));
        $('#btnDisapproveServiceChargeFromEdit').toggleClass('d-none', !(PERMISSIONS.disapprove && row.can_disapprove));
        scModal.show();
    });
}

function showDetails(id) {
    ajax({ url: route(ROUTES.show, id) }).done(function (res) {
        const row = res.data || {};
        selectedId = row.id;

        const employeeName = String(row.employee_name || 'Employee');
        const employeeCode = String(row.employee_code || '');
        const department = String(row.department || 'Not assigned');
        const approver = String(row.department_approver || 'Not assigned');
        const filedBy = String(row.filed_by || 'Not available');
        const reason = String(row.reason || 'No reason provided.');
        const canEditPayrollPeriod = Boolean(PERMISSIONS.approve && row.can_approve && !row.applied_to_payroll);
        const details = [
            ['Filing Date', row.filing_date || 'Not provided'],
            ['Department', department],
            ['Department Approver', approver],
            ['Filed By', filedBy]
        ].map(([label, value]) => `
            <div class="col-sm-6">
                <div class="sc-admin-detail-item">
                    <div class="sc-admin-detail-label">${escapeHtml(label)}</div>
                    <div class="sc-admin-detail-value">${escapeHtml(value)}</div>
                </div>
            </div>`).join('');
        const applied = row.applied_to_payroll
            ? '<span class="badge bg-success">Applied</span>'
            : '<span class="badge bg-secondary">Not Applied</span>';
        const audit = [];
        if (row.department_approved_by) audit.push(['Department Approved By', row.department_approved_by]);
        if (row.department_approved_at) audit.push(['Department Approved At', row.department_approved_at]);
        if (row.status === 'approved' && row.approved_by) audit.push(['Approved By', row.approved_by]);
        if (row.status === 'approved' && row.approved_at) audit.push(['Approved At', row.approved_at]);
        if (row.status === 'disapproved' && row.disapproved_by) audit.push(['Disapproved By', row.disapproved_by]);
        if (row.status === 'disapproved' && row.disapproved_at) audit.push(['Disapproved At', row.disapproved_at]);
        if (row.applied_to_payroll && row.applied_at) audit.push(['Applied At', row.applied_at]);
        const auditSection = audit.length
            ? `<section class="sc-admin-audit-section">
                <h6 class="sc-admin-section-title">Approval History</h6>
                <div class="row g-2">${audit.map(([label, value]) => `
                    <div class="col-sm-6"><div class="sc-admin-detail-item">
                        <div class="sc-admin-detail-label">${escapeHtml(label)}</div>
                        <div class="sc-admin-detail-value">${escapeHtml(value)}</div>
                    </div></div>`).join('')}
                </div>
              </section>`
            : '';
        const pendingNotice = row.status === 'pending'
            ? '<div class="alert alert-warning sc-admin-pending-note" role="status"><i class="fas fa-clock me-2" aria-hidden="true"></i>Waiting for the configured Department Approver before HR can act.</div>'
            : '';
        const disapprovalNotes = row.disapproval_reason
            ? `<div class="sc-admin-disapproval-note"><div class="sc-admin-detail-label">Disapproval Notes</div><div class="sc-admin-detail-value">${escapeHtml(row.disapproval_reason)}</div></div>`
            : '';

        $('#serviceChargeDetails').html(`
            <div class="sc-admin-detail-summary">
                <div class="sc-admin-detail-employee">
                    <span class="sc-admin-detail-avatar"><i class="fas fa-user" aria-hidden="true"></i></span>
                    <div><div class="sc-admin-detail-label">Employee</div><div class="sc-admin-detail-name">${escapeHtml(employeeName)}</div>${employeeCode ? `<div class="sc-admin-detail-code">${escapeHtml(employeeCode)}</div>` : ''}</div>
                </div>
                <div class="sc-admin-detail-amount"><div class="sc-admin-detail-label">Service Charge</div><div class="sc-admin-detail-amount-value">PHP ${money(row.service_charge_amount)}</div></div>
                <div class="sc-admin-detail-status">${statusBadge(row.status)}</div>
            </div>
            <div class="row g-2 sc-admin-detail-grid">
                ${details}
                ${canEditPayrollPeriod ? '' : payrollPeriodDetail(row)}
                <div class="col-sm-6"><div class="sc-admin-detail-item"><div class="sc-admin-detail-label">Applied to Payroll</div><div class="sc-admin-detail-value">${applied}</div></div></div>
            </div>
            ${canEditPayrollPeriod ? payrollPeriodDetail(row) : ''}
            ${pendingNotice}
            <section class="sc-admin-reason-section">
                <h6 class="sc-admin-section-title">Filing Reason</h6>
                <div class="sc-admin-reason-value">${escapeHtml(reason)}</div>
                ${disapprovalNotes}
            </section>
            ${auditSection}
        `);
        if ($.fn.select2) {
            $('#scHrPayrollMonth, #scHrPayrollYear, #scHrScheduleType, #scHrPeriod').select2({
                width: '100%',
                minimumResultsForSearch: Infinity,
                dropdownParent: $('#serviceChargeViewModal')
            });
        }
        $('#btnApproveServiceCharge').toggle(Boolean(PERMISSIONS.approve && row.can_approve));
        $('#btnDisapproveServiceCharge').toggle(Boolean(PERMISSIONS.disapprove && row.can_disapprove));
        scViewModal.show();
    });
}

function saveHrPayrollPeriod(onSaved) {
    const $assignment = $('#serviceChargeDetails .sc-admin-period-assignment');
    if (!$assignment.length) {
        if (typeof onSaved === 'function') onSaved();
        return;
    }

    const payrollMonth = String($('#scHrPayrollMonth').val() || '');
    const payrollYear = String($('#scHrPayrollYear').val() || '');
    const scheduleType = String($('#scHrScheduleType').val() || '');
    const selectedPeriod = String($('#scHrPeriod').val() || '');
    if (!payrollMonth || !payrollYear || !scheduleType || !selectedPeriod) {
        Swal.fire('Missing payroll period', 'Select the payroll month, year, schedule type, and post period before approving.', 'warning');
        return;
    }

    const unchanged = payrollMonth === String($assignment.attr('data-saved-month') || '')
        && payrollYear === String($assignment.attr('data-saved-year') || '')
        && scheduleType === String($assignment.attr('data-saved-schedule') || '')
        && selectedPeriod === String($assignment.attr('data-saved-period') || '');
    if (unchanged) {
        if (typeof onSaved === 'function') onSaved();
        return;
    }

    const $button = $('#btnApproveServiceCharge');
    const originalButton = $button.html();
    $button.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Saving period...');

    ajax({
        method: 'POST',
        url: route(ROUTES.updatePayrollPeriod, selectedId),
        data: {
            payroll_month: payrollMonth,
            payroll_year: payrollYear,
            schedule_type: scheduleType,
            period: selectedPeriod,
            _token: CSRF
        }
    }).done(function (res) {
        $assignment.attr({
            'data-saved-month': payrollMonth,
            'data-saved-year': payrollYear,
            'data-saved-schedule': scheduleType,
            'data-saved-period': selectedPeriod
        });
        if (typeof onSaved === 'function') {
            onSaved();
            return;
        }
        loadRows();
        Swal.fire('Saved', res.message || 'Payroll period updated successfully.', 'success');
    }).fail(function (xhr) {
        Swal.fire('Failed', xhr.responseJSON?.message || 'Unable to update the payroll period.', 'error');
    }).always(function () {
        $button.prop('disabled', false).html(originalButton);
    });
}

function approveRow(id) {
    ajax({ method: 'POST', url: route(ROUTES.approve, id), data: { _token: CSRF } })
        .done(function (res) {
            Swal.fire('Approved', res.message || 'Service charge approved.', 'success');
            scViewModal.hide();
            scModal.hide();
            loadRows();
        })
        .fail(function (xhr) {
            Swal.fire('Failed', xhr.responseJSON?.message || 'Unable to approve service charge.', 'error');
        });
}

function disapproveRow(id) {
    const openReasonDialog = function () {
        Swal.fire({
            title: 'Disapprove service charge',
            input: 'textarea',
            inputLabel: 'Reason',
            inputPlaceholder: 'Enter the reason for disapproval',
            inputAttributes: { 'aria-label': 'Reason for disapproval' },
            inputValidator: value => !String(value || '').trim() ? 'Reason is required.' : undefined,
            showCancelButton: true,
            confirmButtonText: 'Disapprove',
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d',
            didOpen: function () {
                Swal.getInput()?.focus();
            }
        }).then(function (result) {
            if (!result.isConfirmed) return;
            ajax({ method: 'POST', url: route(ROUTES.disapprove, id), data: { reason: result.value, _token: CSRF } })
                .done(function (res) {
                    Swal.fire('Disapproved', res.message || 'Service charge disapproved.', 'success');
                    loadRows();
                });
        });
    };

    // Bootstrap's modal focus trap can steal focus from SweetAlert's textarea.
    // Close the details modal first, then open the reason dialog.
    const detailsModal = document.getElementById('serviceChargeViewModal');
    if (detailsModal?.classList.contains('show')) {
        $('#serviceChargeViewModal').one('hidden.bs.modal', openReasonDialog);
        scViewModal.hide();
        return;
    }

    const editModal = document.getElementById('serviceChargeModal');
    if (editModal?.classList.contains('show')) {
        $('#serviceChargeModal').one('hidden.bs.modal', openReasonDialog);
        scModal.hide();
        return;
    }

    openReasonDialog();
}

function cancelRow(id) {
    Swal.fire({
        title: 'Cancel filing?',
        text: 'This filing will be marked as cancelled.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Cancel filing',
        confirmButtonColor: '#dc3545',
        cancelButtonColor: '#6c757d'
    })
        .then(function (result) {
            if (!result.isConfirmed) return;
            ajax({ method: 'POST', url: route(ROUTES.cancel, id), data: { _token: CSRF } })
                .done(function (res) {
                    Swal.fire('Cancelled', res.message || 'Service charge cancelled.', 'success');
                    loadRows();
                });
        });
}
