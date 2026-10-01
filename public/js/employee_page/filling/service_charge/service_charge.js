const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const CSRF = CFG.csrfToken || '';
const PERMISSIONS = CFG.permissions || {};

let table;
let modal;
let viewModal;

$(function () {
    modal = new bootstrap.Modal(document.getElementById('escModal'));
    viewModal = new bootstrap.Modal(document.getElementById('escViewModal'));
    initSelects();
    table = $('#escTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: "<'dt-scroll'tr>",
        language: { emptyTable: 'No service charge filing found.' },
        columnDefs: [{ targets: [4], className: 'text-end' }, { targets: [8], className: 'text-end', orderable: false, searchable: false }]
    });
    window.LeaveCreditDataTableFooter?.bind(table);
    bindEvents();
    loadRows();
});

function initSelects() {
    if (!$.fn.select2) return;

    $('#escStatus').select2({ width: '100%' });
}

function bindEvents() {
    $('#escSearch').on('keyup', function () { table.search(this.value).draw(); });
    $('#escStatus').on('change', loadRows);
    $('#btnAddEsc').on('click', function () { resetForm(); modal.show(); });
    $('#btnSaveEsc').on('click', saveRow);
    $('#escTable tbody').on('click', '.btn-view', function () { viewRow($(this).data('id')); });
    $('#escTable tbody').on('click', '.btn-edit', function () { editRow($(this).data('id')); });
    $('#escTable tbody').on('click', '.btn-cancel', function () { cancelRow($(this).data('id')); });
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

function loadRows() {
    ajax({ url: ROUTES.list, data: { status: $('#escStatus').val() } }).done(function (res) {
        table.clear();
        (res.data || []).forEach(function (row, index) {
            table.row.add([
                index + 1,
                escapeHtml(row.filing_date || ''),
                escapeHtml(row.payroll_period_text || ''),
                escapeHtml(row.department_approver || '—'),
                money(row.service_charge_amount),
                badge(row.status),
                row.applied_to_payroll ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-secondary">No</span>',
                reasonCell(row),
                actions(row)
            ]);
        });
        table.draw(false);
    });
}

function reasonCell(row) {
    const reason = escapeHtml(row.reason || '');
    const disapprovalReason = escapeHtml(row.disapproval_reason || '');
    if (!disapprovalReason) return reason;

    return `${reason ? `${reason}<br>` : ''}<span class="text-danger"><strong>Disapproval:</strong> ${disapprovalReason}</span>`;
}

function actions(row) {
    let html = '<div class="d-flex justify-content-end gap-1">';
    html += `<button type="button" class="btn btn-outline-primary btn-sm esc-action-btn btn-view" data-id="${row.id}" title="View details" aria-label="View service charge details"><i class="fas fa-eye" aria-hidden="true"></i></button>`;
    if (PERMISSIONS.create && row.can_edit) html += `<button type="button" class="btn btn-outline-success btn-sm esc-action-btn btn-edit" data-id="${row.id}" title="Edit filing" aria-label="Edit service charge filing"><i class="fas fa-edit" aria-hidden="true"></i></button>`;
    if (PERMISSIONS.create && row.can_cancel) html += `<button type="button" class="btn btn-outline-danger btn-sm esc-action-btn btn-cancel" data-id="${row.id}" title="Cancel filing" aria-label="Cancel service charge filing"><i class="fas fa-ban" aria-hidden="true"></i></button>`;
    return html + '</div>';
}

function viewRow(id) {
    ajax({ url: route(ROUTES.show, id) }).done(function (res) {
        const row = res.data || {};
        const disapproval = row.disapproval_reason
            ? `<div class="esc-view-disapproval"><strong>Disapproval reason:</strong> ${escapeHtml(row.disapproval_reason)}</div>`
            : '';
        const reason = escapeHtml(row.reason || 'Not provided');
        const approver = escapeHtml(row.department_approver || 'Not assigned');
        const payrollPeriod = escapeHtml(row.payroll_period_text || 'Not yet assigned by HR');

        $('#escViewDetails').html(`
            <div class="esc-view-summary">
                <div><div class="esc-view-summary-label">Service Charge Amount</div><div class="esc-view-summary-amount">PHP ${money(row.service_charge_amount)}</div></div>
                <div class="esc-view-summary-status">${badge(row.status)}</div>
            </div>
            <div class="row g-2 esc-view-detail-grid">
                <div class="col-sm-6"><div class="esc-view-detail"><div class="esc-view-detail-label">Filing Date</div><div class="esc-view-detail-value">${escapeHtml(row.filing_date || 'Not provided')}</div></div></div>
                <div class="col-sm-6"><div class="esc-view-detail"><div class="esc-view-detail-label">Payroll Period</div><div class="esc-view-detail-value">${payrollPeriod}</div></div></div>
                <div class="col-sm-6"><div class="esc-view-detail"><div class="esc-view-detail-label">Department Approver</div><div class="esc-view-detail-value">${approver}</div></div></div>
                <div class="col-sm-6"><div class="esc-view-detail"><div class="esc-view-detail-label">Applied to Payroll</div><div class="esc-view-detail-value">${row.applied_to_payroll ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-secondary">No</span>'}</div></div></div>
            </div>
            <div class="esc-view-reason"><div class="esc-view-detail-label">Reason</div><div class="esc-view-reason-value">${reason}</div>${disapproval}</div>
        `);
        viewModal.show();
    }).fail(function (xhr) {
        Swal.fire('Failed', xhr.responseJSON?.message || 'Unable to load service charge details.', 'error');
    });
}

function resetForm() {
    $('#escId').val('');
    $('#escModalLabel').text('New Service Charge Filing');
    $('#escFilingDate').val(new Date().toISOString().slice(0, 10));
    $('#escAmount').val('');
    $('#escReason').val('');
}

function saveRow() {
    const submitButton = document.getElementById('btnSaveEsc');
    if (!employeeSubmitGuardBegin(submitButton)) return;

    ajax({
        method: 'POST',
        url: ROUTES.store,
        data: {
            id: $('#escId').val(),
            filing_date: $('#escFilingDate').val(),
            service_charge_amount: $('#escAmount').val(),
            reason: $('#escReason').val(),
            _token: CSRF
        }
    }).done(function (res) {
        employeeSubmitGuardEnd(submitButton);
        Swal.fire('Saved', res.message || 'Service charge saved.', 'success');
        modal.hide();
        loadRows();
    }).fail(function (xhr) {
        employeeSubmitGuardEnd(submitButton);
        Swal.fire('Failed', xhr.responseJSON?.message || 'Unable to save service charge.', 'error');
    });
}

function editRow(id) {
    ajax({ url: route(ROUTES.show, id) }).done(function (res) {
        const row = res.data || {};
        $('#escId').val(row.id);
        $('#escModalLabel').text('Edit Service Charge Filing');
        $('#escFilingDate').val(row.filing_date);
        $('#escAmount').val(row.service_charge_amount);
        $('#escReason').val(row.reason || '');
        modal.show();
    });
}

function cancelRow(id) {
    Swal.fire({
        title: 'Cancel filing?',
        text: 'This filing will be marked as cancelled.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc3545',
        cancelButtonColor: '#6c757d',
        cancelButtonText: 'Keep filing',
        confirmButtonText: 'Cancel filing'
    }).then(function (result) {
        if (!result.isConfirmed) return;
        ajax({ method: 'POST', url: route(ROUTES.cancel, id), data: { _token: CSRF } }).done(function (res) {
            Swal.fire('Cancelled', res.message || 'Service charge cancelled.', 'success');
            loadRows();
        });
    });
}
