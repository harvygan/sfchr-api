const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';
let adminCashAdvanceTable = null;
let selectedRequest = null;

function money(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escapeHtml(value) {
    return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
}

function badge(status) {
    const colors = { pending: 'warning', approved: 'info', ongoing: 'primary', fully_paid: 'success', rejected: 'danger', cancelled: 'secondary' };
    return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(String(status || '').replaceAll('_', ' '))}</span>`;
}

function initSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const base = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    if (!$('#adminCashAdvanceStatus').hasClass('select2-hidden-accessible')) {
        $('#adminCashAdvanceStatus').select2({
            ...base,
            placeholder: 'All',
            allowClear: true,
            minimumResultsForSearch: Infinity
        });
    }

    if (!$('#startMonth').hasClass('select2-hidden-accessible')) {
        $('#startMonth').select2({
            ...base,
            minimumResultsForSearch: Infinity,
            dropdownParent: $('#approveCashAdvanceModal')
        });
    }

    if (!$('#startPayPeriod').hasClass('select2-hidden-accessible')) {
        $('#startPayPeriod').select2({
            ...base,
            minimumResultsForSearch: Infinity,
            dropdownParent: $('#approveCashAdvanceModal')
        });
    }

    if (!$('#cashAdvanceDeductionId').hasClass('select2-hidden-accessible')) {
        $('#cashAdvanceDeductionId').select2({
            width: '100%',
            placeholder: 'Select deduction type',
            allowClear: true,
            dropdownParent: $('#approveCashAdvanceModal')
        });
    }
}

function validationError(xhr, fallback) {
    if (xhr?.status === 422) {
        const errors = xhr.responseJSON?.errors || {};
        const message = Object.values(errors).map(item => item?.[0]).filter(Boolean).join('<br>');
        Swal.fire('Validation Error', message || fallback, 'error');
        return;
    }
    Swal.fire('Error', xhr?.responseJSON?.message || fallback, 'error');
}

function initTable() {
    adminCashAdvanceTable = $('#adminCashAdvanceTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        scrollX: true,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: { emptyTable: 'No cash advance requests found.' }
    });

    $('#adminCashAdvanceSearch').on('keyup', function () {
        adminCashAdvanceTable.search(this.value).draw();
    });
}

function actionButtons(row) {
    const buttons = [`
        <button
            type="button"
            class="btn btn-sm btn-outline-primary btn-view-admin-ca"
            data-id="${row.id}"
            title="View"
        >
            <i class="fas fa-eye"></i>
        </button>
    `];
    if (PERMISSIONS.print) {
        buttons.push(`<a target="_blank" class="btn btn-sm btn-outline-secondary" href="${ROUTES.print.replace('__ID__', row.id)}" title="Print"><i class="fas fa-print"></i></a>`);
    }
    if (row.status === 'pending' && row.authorized_for_deduction && (!row.operations_manager_status || row.operations_manager_status === 'approved') && PERMISSIONS.approve) {
        buttons.push(`
            <button
                type="button"
                class="btn btn-sm btn-outline-success btn-approve-ca"
                data-id="${row.id}"
                title="Approve"
            >
                <i class="fas fa-check"></i>
            </button>
        `);
    }
    if (row.status === 'pending' && (!row.operations_manager_status || row.operations_manager_status === 'approved') && PERMISSIONS.reject) {
        buttons.push(`
            <button
                type="button"
                class="btn btn-sm btn-outline-danger btn-reject-ca"
                data-id="${row.id}"
                title="Reject"
            >
                <i class="fas fa-trash"></i>
            </button>
        `);
    }
    return `<div class="text-end d-flex justify-content-end gap-1">${buttons.join('')}</div>`;
}

function filters() {
    return {
        status: $('#adminCashAdvanceStatus').val() || 'all',
        date_from: $('#adminCashAdvanceDateFrom').val(),
        date_to: $('#adminCashAdvanceDateTo').val()
    };
}

function loadRows() {
    $.get(ROUTES.list, filters(), function (response) {
        adminCashAdvanceTable.clear();
        (response.data || []).forEach(function (row, index) {
            adminCashAdvanceTable.row.add([
                index + 1,
                `${escapeHtml(row.employee_code)} ${escapeHtml(row.employee_name)}`,
                money(row.requested_amount),
                money(row.approved_amount),
                money(row.remaining_balance),
                row.authorized_for_deduction ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>',
                escapeHtml(row.requested_at || ''),
                badge(row.status),
                actionButtons(row)
            ]);
        });
        adminCashAdvanceTable.draw();
    });
}

function loadDeductions() {
    $.get(ROUTES.deductions, function (response) {
        const options = (response.data || []).map(row => `<option value="${row.id}">${escapeHtml(row.name)}</option>`).join('');
        $('#cashAdvanceDeductionId').html(options).val(response.default_id || '');
        if ($.fn.select2 && $('#cashAdvanceDeductionId').hasClass('select2-hidden-accessible')) {
            $('#cashAdvanceDeductionId').trigger('change.select2');
        }
    });
}

function amortizationPreview() {
    const approved = Number($('#approvedAmount').val() || 0);
    const perPayroll = Number($('#deductionPerPayroll').val() || 0);
    const payrollAmount = Math.max(0, approved);
    const payments = approved > 0 && perPayroll > 0 ? Math.max(1, Math.ceil(payrollAmount / perPayroll)) : 0;

    if (payments > 0) {
        $('#numberOfPayments').val(payments);
    }

    const total = perPayroll * payments;
    const finalPayment = payrollAmount > 0 && perPayroll > 0 ? Math.max(0, payrollAmount - (perPayroll * Math.max(0, payments - 1))) : 0;
    $('#amortizationPreview').text(`Payroll-amortized amount: ${money(payrollAmount)}. Configured payroll total: ${money(total)}. Final payment will be capped at remaining balance, estimated final payment: ${money(finalPayment)}.`);
}

function openApprove(id) {
    $.get(ROUTES.show.replace('__ID__', id), function (response) {
        selectedRequest = response.data || {};
        $('#approveCashAdvanceId').val(id);
        $('#approvedAmount').val(selectedRequest.requested_amount || '');
        $('#deductionPerPayroll').val('');
        $('#numberOfPayments').val('');
        $('#approvalRemarks').val('');
        $('#approveCashAdvanceInfo').html(`
            <strong>${escapeHtml(selectedRequest.employee_name)}</strong><br>
            Requested: ${money(selectedRequest.requested_amount)}<br>
            Authorization: ${selectedRequest.authorized_for_deduction ? 'Confirmed' : 'Not authorized'}
            <br>Existing unpaid Vale balance: ${money(selectedRequest.existing_balance_amount)}
        `);
        amortizationPreview();
        $('#approveCashAdvanceModal').modal('show');
    });
}

function openReject(id) {
    $('#rejectCashAdvanceId').val(id);
    $('#rejectedReason').val('');
    $('#rejectCashAdvanceModal').modal('show');
}

function detailTable(title, rows, columns) {
    return `
        <h6 class="fw-semibold mt-3">${title}</h6>
        <div class="table-responsive">
            <table class="table table-sm table-bordered">
                <thead><tr>${columns.map(col => `<th>${col.label}</th>`).join('')}</tr></thead>
                <tbody>
                    ${(rows || []).map(row => `<tr>${columns.map(col => `<td>${escapeHtml(row[col.key] ?? '')}</td>`).join('')}</tr>`).join('') || `<tr><td colspan="${columns.length}" class="text-muted">No records found.</td></tr>`}
                </tbody>
            </table>
        </div>`;
}

function showDetails(id) {
    $.get(ROUTES.show.replace('__ID__', id), function (response) {
        const row = response.data || {};
        $('#adminCashAdvanceDetailsBody').html(`
            <div class="row g-3">
                <div class="col-md-4"><small class="text-muted">Employee</small><div class="fw-semibold">${escapeHtml(row.employee_name)}</div></div>
                <div class="col-md-4"><small class="text-muted">Requested</small><div class="fw-semibold">${money(row.requested_amount)}</div></div>
                <div class="col-md-4"><small class="text-muted">Status</small><div>${badge(row.status)}</div></div>
                <div class="col-md-12"><small class="text-muted">Purpose</small><div>${escapeHtml(row.purpose)}</div></div>
                <div class="col-md-12"><small class="text-muted">Preferred Terms</small><div>${escapeHtml(row.preferred_terms || '')}</div></div>
                <div class="col-md-4"><small class="text-muted">Operations Manager</small><div>${escapeHtml(row.operations_manager_name || '')}</div></div>
                <div class="col-md-4"><small class="text-muted">Manager Status</small><div>${badge(row.operations_manager_status || 'legacy')}</div></div>
            </div>
            ${detailTable('Schedule', row.schedules, [
                { key: 'period', label: 'Period' },
                { key: 'scheduled_amount', label: 'Scheduled' },
                { key: 'deducted_amount', label: 'Deducted' },
                { key: 'remaining_after', label: 'Remaining After' },
                { key: 'status', label: 'Status' }
            ])}
            ${detailTable('Audit History', row.histories, [
                { key: 'created_at', label: 'Date' },
                { key: 'action', label: 'Action' },
                { key: 'description', label: 'Description' },
                { key: 'actor', label: 'Actor' }
            ])}
        `);
        $('#adminCashAdvanceDetailsModal').modal('show');
    });
}

$(function () {
    initTable();
    initSelect2();
    loadDeductions();
    loadRows();

    $('#adminCashAdvanceStatus, #adminCashAdvanceDateFrom, #adminCashAdvanceDateTo').on('change', loadRows);
    $('#approvedAmount, #deductionPerPayroll').on('input', amortizationPreview);

    $(document).on('click', '.btn-approve-ca', function () { openApprove($(this).data('id')); });
    $(document).on('click', '.btn-reject-ca', function () { openReject($(this).data('id')); });
    $(document).on('click', '.btn-view-admin-ca', function () { showDetails($(this).data('id')); });

    $('#approveCashAdvanceForm').on('submit', function (event) {
        event.preventDefault();
        const id = $('#approveCashAdvanceId').val();
        $.ajax({
            type: 'POST',
            url: ROUTES.approve.replace('__ID__', id),
            data: $(this).serialize(),
            headers: { 'X-CSRF-TOKEN': CSRF },
            success: function (response) {
                $('#approveCashAdvanceModal').modal('hide');
                Swal.fire('Approved', response.message || 'Cash advance approved.', 'success');
                loadRows();
            },
            error: function (xhr) {
                validationError(xhr, 'Failed to approve cash advance.');
            }
        });
    });

    $('#rejectCashAdvanceForm').on('submit', function (event) {
        event.preventDefault();
        const id = $('#rejectCashAdvanceId').val();
        $.ajax({
            type: 'POST',
            url: ROUTES.reject.replace('__ID__', id),
            data: $(this).serialize(),
            headers: { 'X-CSRF-TOKEN': CSRF },
            success: function (response) {
                $('#rejectCashAdvanceModal').modal('hide');
                Swal.fire('Disapproved', response.message || 'Cash advance disapproved.', 'success');
                loadRows();
            },
            error: function (xhr) {
                validationError(xhr, 'Failed to disapprove cash advance.');
            }
        });
    });
});
