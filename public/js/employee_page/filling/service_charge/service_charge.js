const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const CSRF = CFG.csrfToken || '';
const PERMISSIONS = CFG.permissions || {};

let table;
let modal;

$(function () {
    modal = new bootstrap.Modal(document.getElementById('escModal'));
    initSelects();
    table = $('#escTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        pageLength: 10,
        dom: "<'dt-scroll'tr>" + "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: { emptyTable: 'No service charge filing found.' },
        columnDefs: [{ targets: [4], className: 'text-end' }, { targets: [8], className: 'text-end', orderable: false, searchable: false }]
    });
    bindEvents();
    loadRows();
});

function initSelects() {
    if (!$.fn.select2) return;

    $('#escStatus').select2({ width: '100%' });
    $('#escMonth, #escYear, #escPeriod').select2({
        width: '100%',
        dropdownParent: $('#escModal')
    });
}

function bindEvents() {
    $('#escSearch').on('keyup', function () { table.search(this.value).draw(); });
    $('#escStatus').on('change', loadRows);
    $('#btnAddEsc').on('click', function () { resetForm(); modal.show(); });
    $('#btnSaveEsc').on('click', saveRow);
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
                escapeHtml(row.reason || ''),
                actions(row)
            ]);
        });
        table.draw(false);
    });
}

function actions(row) {
    let html = '<div class="d-flex justify-content-end gap-1">';
    if (PERMISSIONS.create && row.can_edit) html += `<button class="btn btn-outline-success btn-sm btn-edit" data-id="${row.id}"><i class="bi bi-pencil-square"></i></button>`;
    if (PERMISSIONS.create && row.can_cancel) html += `<button class="btn btn-outline-danger btn-sm btn-cancel" data-id="${row.id}"><i class="bi bi-trash"></i></button>`;
    return html + '</div>';
}

function resetForm() {
    $('#escId').val('');
    $('#escFilingDate').val(new Date().toISOString().slice(0, 10));
    $('#escAmount').val('');
    $('#escPeriod').val($('#escPeriod option:first').val()).trigger('change');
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
            payroll_month: $('#escMonth').val(),
            payroll_year: $('#escYear').val(),
            payroll_period_id: $('#escPeriod').val(),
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
        $('#escFilingDate').val(row.filing_date);
        $('#escAmount').val(row.service_charge_amount);
        $('#escMonth').val(row.payroll_month).trigger('change');
        $('#escYear').val(row.payroll_year).trigger('change');
        $('#escPeriod').val(row.payroll_period_id).trigger('change');
        $('#escReason').val(row.reason || '');
        modal.show();
    });
}

function cancelRow(id) {
    Swal.fire({ title: 'Cancel filing?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Cancel filing' }).then(function (result) {
        if (!result.isConfirmed) return;
        ajax({ method: 'POST', url: route(ROUTES.cancel, id), data: { _token: CSRF } }).done(function (res) {
            Swal.fire('Cancelled', res.message || 'Service charge cancelled.', 'success');
            loadRows();
        });
    });
}
