const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const CSRF = CFG.csrfToken || '';
const PERMISSIONS = CFG.permissions || {};

let scTable;
let scModal;
let scViewModal;
let selectedId = null;
let employeeOptionsLoaded = false;

$(function () {
    scModal = new bootstrap.Modal(document.getElementById('serviceChargeModal'));
    scViewModal = new bootstrap.Modal(document.getElementById('serviceChargeViewModal'));
    initSelects();
    initTable();
    bindEvents();
    loadEmployees();
    loadRows();
});

function initSelects() {
    if (!$.fn.select2) return;
    $('#filterMonth, #filterYear, #filterPeriod, #filterStatus, #filterDepartment').select2({ width: '100%' });
    $('#scEmployee, #scMonth, #scYear, #scPeriod').select2({ width: '100%', dropdownParent: $('#serviceChargeModal') });
}

function initTable() {
    scTable = $('#serviceChargeTable').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        dom: "<'dt-scroll'tr>" + "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: { emptyTable: 'No service charge filings found.' },
        columnDefs: [
            { targets: [5], className: 'text-end' },
            { targets: [10], className: 'text-center', orderable: false, searchable: false }
        ]
    });
}

function bindEvents() {
    $('#scSearch').on('keyup', function () {
        scTable.search(this.value).draw();
    });

    $('#filterMonth, #filterYear, #filterPeriod, #filterStatus, #filterDepartment, #filterFrom').on('change', loadRows);

    $('#btnAddServiceCharge').on('click', function () {
        resetForm();
        scModal.show();
    });

    $('#btnSaveServiceCharge').on('click', saveRow);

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
        approveRow(selectedId);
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
    const cls = value === 'approved' ? 'bg-success' : value === 'disapproved' ? 'bg-danger' : value === 'cancelled' ? 'bg-secondary' : 'bg-warning text-dark';
    return `<span class="badge ${cls}">${escapeHtml(value)}</span>`;
}

function loadEmployees() {
    return ajax({ url: ROUTES.employees })
        .done(function (res) {
            const $select = $('#scEmployee');
            $select.empty().append('<option value="">Select employee</option>');
            (res.data || []).forEach(function (row) {
                $select.append(`<option value="${row.id}">${escapeHtml(row.name)} ${row.code ? '(' + escapeHtml(row.code) + ')' : ''}</option>`);
            });
            employeeOptionsLoaded = true;
            if ($.fn.select2) $select.trigger('change.select2');
        });
}

function loadRows() {
    ajax({
        url: ROUTES.list,
        data: {
            month: $('#filterMonth').val(),
            year: $('#filterYear').val(),
            period: $('#filterPeriod').val(),
            status: $('#filterStatus').val(),
            department_id: $('#filterDepartment').val(),
            from: $('#filterFrom').val()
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

function renderActions(row) {
    let html = `<div class="d-flex justify-content-center gap-1">
        <button class="btn btn-outline-primary btn-sm btn-view-sc" data-id="${row.id}" title="View"><i class="bi bi-eye"></i></button>`;

    if (PERMISSIONS.create && row.can_edit) {
        html += `<button class="btn btn-outline-success btn-sm btn-edit-sc" data-id="${row.id}" title="Edit"><i class="bi bi-pencil-square"></i></button>`;
    }

    if (PERMISSIONS.create && row.can_cancel) {
        html += `<button class="btn btn-outline-danger btn-sm btn-cancel-sc" data-id="${row.id}" title="Cancel"><i class="bi bi-trash"></i></button>`;
    }

    return html + '</div>';
}

function resetForm() {
    selectedId = null;
    $('#scId').val('');
    $('#scEmployee').val('').trigger('change');
    $('#scFilingDate').val(new Date().toISOString().slice(0, 10));
    $('#scAmount').val('');
    $('#scMonth').val($('#filterMonth').val()).trigger('change');
    $('#scYear').val($('#filterYear').val()).trigger('change');
    $('#scPeriod').val($('#scPeriod option:first').val()).trigger('change');
    $('#scReason').val('');
    $('#scRemarks').val('');
}

function payload() {
    return {
        employee_id: $('#scEmployee').val(),
        filing_date: $('#scFilingDate').val(),
        service_charge_amount: $('#scAmount').val(),
        payroll_month: $('#scMonth').val(),
        payroll_year: $('#scYear').val(),
        payroll_period_id: $('#scPeriod').val(),
        reason: $('#scReason').val(),
        remarks: $('#scRemarks').val(),
        _token: CSRF
    };
}

function saveRow() {
    const id = $('#scId').val();
    ajax({
        method: 'POST',
        url: id ? route(ROUTES.update, id) : ROUTES.store,
        data: payload()
    }).done(function (res) {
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
        selectedId = row.id;
        $('#scId').val(row.id);
        $('#scEmployee').val(row.employee_id).trigger('change');
        $('#scFilingDate').val(row.filing_date);
        $('#scAmount').val(row.service_charge_amount);
        $('#scMonth').val(row.payroll_month).trigger('change');
        $('#scYear').val(row.payroll_year).trigger('change');
        $('#scPeriod').val(row.payroll_period_id).trigger('change');
        $('#scReason').val(row.reason || '');
        $('#scRemarks').val(row.remarks || '');
        scModal.show();
    });
}

function showDetails(id) {
    ajax({ url: route(ROUTES.show, id) }).done(function (res) {
        const row = res.data || {};
        selectedId = row.id;
        $('#serviceChargeDetails').html(`
            <div class="row g-3">
              <div class="col-md-6"><strong>Employee:</strong><br>${escapeHtml(row.employee_name || '')}</div>
              <div class="col-md-6"><strong>Payroll Period:</strong><br>${escapeHtml(row.payroll_period_text || '')}</div>
              <div class="col-md-6"><strong>Amount:</strong><br>${money(row.service_charge_amount)}</div>
              <div class="col-md-6"><strong>Status:</strong><br>${statusBadge(row.status)}</div>
              <div class="col-12"><strong>Reason:</strong><br>${escapeHtml(row.reason || '')}</div>
              <div class="col-12"><strong>Remarks:</strong><br>${escapeHtml(row.remarks || '')}</div>
            </div>
        `);
        $('#btnApproveServiceCharge').toggle(Boolean(PERMISSIONS.approve && row.can_approve));
        $('#btnDisapproveServiceCharge').toggle(Boolean(PERMISSIONS.disapprove && row.can_disapprove));
        scViewModal.show();
    });
}

function approveRow(id) {
    ajax({ method: 'POST', url: route(ROUTES.approve, id), data: { _token: CSRF } })
        .done(function (res) {
            Swal.fire('Approved', res.message || 'Service charge approved.', 'success');
            scViewModal.hide();
            loadRows();
        });
}

function disapproveRow(id) {
    Swal.fire({
        title: 'Disapprove service charge',
        input: 'textarea',
        inputLabel: 'Reason',
        inputValidator: value => !value ? 'Reason is required.' : undefined,
        showCancelButton: true
    }).then(function (result) {
        if (!result.isConfirmed) return;
        ajax({ method: 'POST', url: route(ROUTES.disapprove, id), data: { reason: result.value, _token: CSRF } })
            .done(function (res) {
                Swal.fire('Disapproved', res.message || 'Service charge disapproved.', 'success');
                scViewModal.hide();
                loadRows();
            });
    });
}

function cancelRow(id) {
    Swal.fire({ title: 'Cancel filing?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Cancel filing' })
        .then(function (result) {
            if (!result.isConfirmed) return;
            ajax({ method: 'POST', url: route(ROUTES.cancel, id), data: { _token: CSRF } })
                .done(function (res) {
                    Swal.fire('Cancelled', res.message || 'Service charge cancelled.', 'success');
                    loadRows();
                });
        });
}
