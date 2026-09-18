const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const CSRF = CFG.csrfToken || '';
const PERMISSIONS = CFG.permissions || {};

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
    bindEvents();
    loadEmployees();
    loadRows();
});

function initSelects() {
    syncPeriodOptions('#filterPeriod', $('#filterScheduleType').val() || 'regular', '', true);
    syncPeriodOptions('#scPeriod', $('#scScheduleType').val() || 'regular', '1', false);
    if (!$.fn.select2) return;

    $('#filterMonth, #filterYear, #filterScheduleType, #filterPeriod, #filterStatus, #filterDepartment').select2({ width: '100%' });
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

    $('#filterMonth, #filterYear, #filterPeriod, #filterStatus, #filterDepartment').on('change', loadRows);
    $('#filterScheduleType').on('change', function () {
        syncPeriodOptions('#filterPeriod', $(this).val(), '', true);
        loadRows();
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
    const cls = value === 'approved' ? 'bg-success' : value === 'department_approved' ? 'bg-info text-dark' : value === 'disapproved' ? 'bg-danger' : value === 'cancelled' ? 'bg-secondary' : 'bg-warning text-dark';
    const label = value === 'department_approved' ? 'Department Approved' : value.charAt(0).toUpperCase() + value.slice(1);
    return `<span class="badge ${cls}">${escapeHtml(label)}</span>`;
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
    ajax({
        url: ROUTES.list,
        data: {
            month: $('#filterMonth').val(),
            year: $('#filterYear').val(),
            period: $('#filterPeriod').val(),
            schedule_type: $('#filterScheduleType').val(),
            status: $('#filterStatus').val(),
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
        $('#serviceChargeDetails').html(`
            <div class="row g-3">
              <div class="col-md-6"><strong>Employee:</strong><br>${escapeHtml(row.employee_name || '')}</div>
              <div class="col-md-6"><strong>Payroll Period:</strong><br>${escapeHtml(row.payroll_period_text || '')}</div>
              <div class="col-md-6"><strong>Amount:</strong><br>${money(row.service_charge_amount)}</div>
              <div class="col-md-6"><strong>Status:</strong><br>${statusBadge(row.status)}</div>
              <div class="col-md-6"><strong>Department Approver:</strong><br>${escapeHtml(row.department_approver || '—')}</div>
              <div class="col-md-6"><strong>Department Approved By:</strong><br>${escapeHtml(row.department_approved_by || '—')}</div>
              <div class="col-md-6"><strong>Disapproved By:</strong><br>${escapeHtml(row.disapproved_by || '—')}</div>
              <div class="col-md-6"><strong>Disapproved At:</strong><br>${escapeHtml(row.disapproved_at || '—')}</div>
              ${row.status === 'pending' ? '<div class="col-12"><div class="alert alert-warning mb-0">Waiting for the configured Department Approver to approve this filing before HR can act.</div></div>' : ''}
              <div class="col-12"><strong>Reason:</strong><br>${escapeHtml(row.reason || '')}</div>
              ${row.disapproval_reason ? `<div class="col-12"><strong>Disapproval Notes:</strong><br>${escapeHtml(row.disapproval_reason)}</div>` : ''}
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
