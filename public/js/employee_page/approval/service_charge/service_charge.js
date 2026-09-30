const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const CSRF = CFG.csrfToken || '';
const PERMISSIONS = CFG.permissions || {};

let table;
let modal;
let selectedId = null;

$(function () {
    modal = new bootstrap.Modal(document.getElementById('scaModal'));
    if ($.fn.select2) $('#scaStatus').select2({ width: '100%' });
    table = $('#scaTable').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        dom: "<'dt-scroll'tr>",
        columnDefs: [{ targets: [4], className: 'text-end' }, { targets: [6], className: 'text-center', orderable: false }]
    });
    window.LeaveCreditDataTableFooter?.bind(table);
    bindEvents();
    loadRows();
});

function bindEvents() {
    $('#scaSearch').on('keyup', function () { table.search(this.value).draw(); });
    $('#scaStatus').on('change', loadRows);
    $('#scaTable tbody').on('click', '.btn-view', function () { showRow($(this).data('id')); });
    $('#btnScaApprove').on('click', function () { approve(selectedId); });
    $('#btnScaDisapprove').on('click', function () { disapprove(selectedId); });
}

function ajax(options) {
    return $.ajax({ method: options.method || 'GET', url: options.url, data: options.data || {}, headers: { 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' } });
}

function route(template, id) { return String(template || '').replace('__ID__', id); }
function escapeHtml(value) { return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;'); }
function money(value) { return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
function badge(status) {
    const value = String(status || 'pending');
    const cls = value === 'approved' ? 'bg-success' : value === 'department_approved' ? 'bg-info text-dark' : value === 'disapproved' ? 'bg-danger' : value === 'cancelled' ? 'bg-secondary' : 'bg-warning text-dark';
    const label = value === 'department_approved' ? 'Department Approved' : value.charAt(0).toUpperCase() + value.slice(1);
    return `<span class="badge ${cls}">${escapeHtml(label)}</span>`;
}

function monthOptions(selected) {
    const months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    return months.map(function (label, index) {
        const value = String(index + 1);
        return `<option value="${value}"${value === String(selected || '') ? ' selected' : ''}>${label}</option>`;
    }).join('');
}

function yearOptions(selected) {
    const currentYear = new Date().getFullYear();
    const years = new Set([Number(selected || 0), ...Array.from({ length: 11 }, (_, index) => currentYear - index)].filter(Boolean));
    return Array.from(years).sort((a, b) => b - a).map(function (year) {
        return `<option value="${year}"${String(year) === String(selected || '') ? ' selected' : ''}>${year}</option>`;
    }).join('');
}

function periodOptions(scheduleType, selected) {
    const options = scheduleType === 'weekly'
        ? [[1, '1st Week'], [2, '2nd Week'], [3, '3rd Week'], [4, '4th Week'], [5, '5th Week']]
        : [[1, '15th of the Month'], [2, '30th of the Month'], [3, '15th and 30th of the Month']];
    return '<option value="">Select period</option>' + options.map(function ([value, label]) {
        return `<option value="${value}"${String(value) === String(selected || '') ? ' selected' : ''}>${label}</option>`;
    }).join('');
}

function loadRows() {
    ajax({ url: ROUTES.list, data: { status: $('#scaStatus').val() } }).done(function (res) {
        table.clear();
        (res.data || []).forEach(function (row) {
            table.row.add([
                escapeHtml(row.employee_name || ''),
                escapeHtml(row.department || ''),
                escapeHtml(row.filing_date || ''),
                escapeHtml(row.payroll_period_text || ''),
                money(row.service_charge_amount),
                badge(row.status),
                `<button type="button" class="btn btn-outline-primary btn-sm sca-action-btn btn-view" data-id="${row.id}" title="View service charge details" aria-label="View service charge details"><i class="fas fa-eye" aria-hidden="true"></i></button>`
            ]);
        });
        table.draw(false);
    });
}

function showRow(id) {
    ajax({ url: route(ROUTES.show, id) }).done(function (res) {
        const row = res.data || {};
        selectedId = row.id;
        const filingDate = row.filing_date ? new Date(`${row.filing_date}T00:00:00`) : new Date();
        const selectedMonth = row.payroll_month || filingDate.getMonth() + 1;
        const selectedYear = row.payroll_year || filingDate.getFullYear();
        const selectedSchedule = row.schedule_type || 'regular';
        const canApprove = Boolean(PERMISSIONS.approve && row.can_approve);
        const employeeName = row.employee_name || 'Employee';
        const employeeCode = row.employee_code || '';
        const department = row.department || 'Department not assigned';
        const payrollPeriod = row.payroll_period_text || 'Not yet assigned by HR';
        const periodAssignment = canApprove
            ? `
                <section class="sca-period-assignment" aria-labelledby="scaPeriodHeading">
                    <div class="sca-review-section-heading" id="scaPeriodHeading"><i class="fas fa-calendar-alt" aria-hidden="true"></i> Payroll period assignment</div>
                    <div class="row g-2">
                      <div class="col-md-3"><label class="form-label small mb-1" for="scaPayrollMonth">Payroll Month</label><select id="scaPayrollMonth" class="form-select form-select-sm">${monthOptions(selectedMonth)}</select></div>
                      <div class="col-md-3"><label class="form-label small mb-1" for="scaPayrollYear">Payroll Year</label><select id="scaPayrollYear" class="form-select form-select-sm">${yearOptions(selectedYear)}</select></div>
                      <div class="col-md-3"><label class="form-label small mb-1" for="scaScheduleType">Schedule Type</label><select id="scaScheduleType" class="form-select form-select-sm"><option value="regular"${selectedSchedule === 'regular' ? ' selected' : ''}>Regular Cut-Off</option><option value="weekly"${selectedSchedule === 'weekly' ? ' selected' : ''}>Weekly</option></select></div>
                      <div class="col-md-3"><label class="form-label small mb-1" for="scaPeriod">Post Period</label><select id="scaPeriod" class="form-select form-select-sm">${periodOptions(selectedSchedule, row.period)}</select></div>
                    </div>
                    <small class="text-muted d-block mt-2">Choose the payroll period before approving this filing.</small>
                </section>`
            : `<div class="sca-review-detail"><div class="sca-review-detail-label">Payroll period</div><div class="sca-review-detail-value">${escapeHtml(payrollPeriod)}</div></div>`;

        $('#scaDetails').html(`
          <section class="sca-review-summary" aria-label="Service charge request summary">
            <div class="sca-review-identity">
              <div class="sca-review-avatar"><i class="fas fa-user" aria-hidden="true"></i></div>
              <div class="sca-review-identity-copy">
                <div class="sca-review-kicker">Service charge request</div>
                <div class="sca-review-name">${escapeHtml(employeeName)}</div>
                <div class="sca-review-meta">${employeeCode ? `${escapeHtml(employeeCode)} <span aria-hidden="true">&bull;</span> ` : ''}${escapeHtml(department)}</div>
              </div>
            </div>
            <div class="sca-review-amount">
              <div class="sca-review-detail-label">Service charge amount</div>
              <div class="sca-review-amount-value">PHP ${money(row.service_charge_amount)}</div>
            </div>
            <div class="sca-review-status">${badge(row.status)}</div>
          </section>

          <div class="sca-review-detail-grid">
            <div class="sca-review-detail"><div class="sca-review-detail-label">Filing date</div><div class="sca-review-detail-value">${escapeHtml(row.filing_date || '—')}</div></div>
            <div class="sca-review-detail"><div class="sca-review-detail-label">Department approver</div><div class="sca-review-detail-value">${escapeHtml(row.department_approver || 'Not assigned')}</div></div>
            ${periodAssignment}
          </div>

          <section class="sca-review-reason">
            <div class="sca-review-section-heading"><i class="fas fa-align-left" aria-hidden="true"></i> Reason</div>
            <div class="sca-review-reason-value">${escapeHtml(row.reason || 'No reason provided.')}</div>
            ${row.disapproval_reason ? `<div class="sca-review-disapproval"><strong>Disapproval reason:</strong> ${escapeHtml(row.disapproval_reason)}</div>` : ''}
          </section>
        `);
        $('#btnScaApprove').toggle(canApprove);
        $('#btnScaDisapprove').toggle(Boolean(PERMISSIONS.disapprove && row.can_disapprove));
        initPeriodSelects();
        $('#scaScheduleType').on('change', function () {
            const $period = $('#scaPeriod');
            if ($.fn.select2 && $period.hasClass('select2-hidden-accessible')) $period.select2('destroy');
            $period.html(periodOptions($(this).val(), ''));
            initPeriodSelects();
        });
        modal.show();
    });
}

function initPeriodSelects() {
    if (!$.fn.select2) return;

    $('#scaPayrollMonth, #scaPayrollYear, #scaScheduleType, #scaPeriod').each(function () {
        const $select = $(this);
        if ($select.hasClass('select2-hidden-accessible')) return;

        $select.select2({
            width: '100%',
            dropdownParent: $('#scaModal')
        });
    });
}

function approve(id) {
    const period = $('#scaPeriod').val();
    if (!$('#scaPayrollMonth').val() || !$('#scaPayrollYear').val() || !period) {
        Swal.fire('Missing payroll period', 'Select the payroll month, year, schedule type, and post period before approving.', 'warning');
        return;
    }

    ajax({
        method: 'POST',
        url: route(ROUTES.approve, id),
        data: {
            payroll_month: $('#scaPayrollMonth').val(),
            payroll_year: $('#scaPayrollYear').val(),
            schedule_type: $('#scaScheduleType').val(),
            period: period,
            _token: CSRF
        }
    }).done(function (res) {
        Swal.fire('Approved', res.message || 'Service charge approved.', 'success');
        modal.hide();
        loadRows();
    }).fail(function (xhr) {
        Swal.fire('Failed', xhr.responseJSON?.message || 'Unable to approve service charge.', 'error');
    });
}

function disapprove(id) {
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
            ajax({ method: 'POST', url: route(ROUTES.disapprove, id), data: { reason: result.value, _token: CSRF } }).done(function (res) {
                Swal.fire('Disapproved', res.message || 'Service charge disapproved.', 'success');
                loadRows();
            });
        });
    };

    const detailsModal = document.getElementById('scaModal');
    if (detailsModal?.classList.contains('show')) {
        $('#scaModal').one('hidden.bs.modal', openReasonDialog);
        modal.hide();
        return;
    }

    openReasonDialog();
}
