const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const CSRF = CFG.csrfToken || '';
const CAN_FILE_CASH_ADVANCE = Boolean(CFG.canFileCashAdvance);
const CAN_PRINT = Boolean(CFG.canPrint);
let cashAdvanceTable = null;
let additionalRequestRow = null;

function money(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function filingGateBadge(row) {
    if (row?.filing_gate_status === 'held') {
        return '<span class="badge bg-secondary">Held until filing reopens</span>';
    }

    return badge(row?.status);
}

function badge(status) {
    const labels = {
        pending: 'Pending',
        approved: 'Approved',
        ongoing: 'Ongoing Deduction',
        fully_paid: 'Fully Paid',
        rejected: 'Disapproved',
        cancelled: 'Cancelled'
    };
    const colors = {
        pending: 'warning',
        approved: 'info',
        ongoing: 'primary',
        fully_paid: 'success',
        rejected: 'danger',
        cancelled: 'secondary'
    };
    return `<span class="badge bg-${colors[status] || 'secondary'}">${labels[status] || escapeHtml(status)}</span>`;
}

function request(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
    }

    return $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
        processData: options.processData !== false,
        contentType: options.contentType === false ? false : 'application/x-www-form-urlencoded; charset=UTF-8',
        headers: { 'X-CSRF-TOKEN': CSRF },
        success: options.successCallback,
        error: options.errorCallback
    });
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

function syncPurposeSpecify() {
    const $purpose = $('#purposeId');
    const $selected = $purpose.find('option:selected');
    const requiresSpecify = Boolean($selected.val())
        && ($selected.data('requires-specify') === 1 || $selected.data('requires-specify') === '1');

    $('#purposeSpecifyGroup')
        .prop('hidden', !requiresSpecify)
        .attr('aria-hidden', requiresSpecify ? 'false' : 'true');
    $('#purposeSpecify')
        .prop('disabled', !requiresSpecify)
        .prop('required', requiresSpecify);

    if (!requiresSpecify) {
        $('#purposeSpecify').val('');
    }
}

function initTable() {
    cashAdvanceTable = $('#cashAdvanceTable').DataTable({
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
        columnDefs: [{ targets: [8], orderable: false, searchable: false, className: 'text-end' }],
        language: { emptyTable: 'No cash advance requests found.' }
    });

    $('#cashAdvanceSearch').on('keyup', function () {
        cashAdvanceTable.search(this.value).draw();
    });
}

function loadRows() {
    request({
        method: 'GET',
        url: ROUTES.list,
        data: { status: $('#cashAdvanceStatus').val() },
        successCallback: function (response) {
            cashAdvanceTable.clear();
            (response.data || []).forEach(function (row, index) {
                cashAdvanceTable.row.add([
                    index + 1,
                    money(row.requested_amount),
                    money(row.approved_amount),
                    money(row.paid_amount),
                    money(row.remaining_balance),
                    escapeHtml(row.requested_at || ''),
                    row.authorized_for_deduction ? '<span class="badge bg-success">Yes</span>' : '<span class="badge bg-danger">No</span>',
                    filingGateBadge(row),
                    `<div class="text-end d-flex gap-1 justify-content-end"><button type="button" class="btn btn-sm btn-outline-primary btn-view" data-id="${row.id}"><i class="bi bi-eye me-1"></i> View</button>${(row.status === 'approved' || row.status === 'ongoing') && !row.pending_additional_deduction_request ? `<button type="button" class="btn btn-sm btn-outline-warning btn-additional" data-id="${row.id}" title="Request additional recurring deduction"><i class="bi bi-plus-circle me-1"></i> Additional</button>` : ''}${CAN_PRINT ? `<a target="_blank" class="btn btn-sm btn-outline-secondary" href="${ROUTES.print.replace('__ID__', row.id)}"><i class="bi bi-printer me-1"></i> Print</a>` : ''}</div>`
                ]);
            });
            cashAdvanceTable.draw();
        },
        errorCallback: function (xhr) {
            validationError(xhr, 'Failed to load cash advance requests.');
        }
    });
}

function detailTable(title, rows, columns) {
    if (!rows || rows.length === 0) {
        const empty = title === 'Actual Payroll Deduction History' ? 'No payroll deduction has been posted yet.' : 'No projected schedule is configured yet.';
        return `<h6 class="fw-semibold mt-3">${title}</h6><p class="text-muted">${empty}</p>`;
    }

    return `
        <h6 class="fw-semibold mt-3">${title}</h6>
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle">
                <thead><tr>${columns.map(col => `<th>${col.label}</th>`).join('')}</tr></thead>
                <tbody>
                    ${rows.map(row => `<tr>${columns.map(col => `<td>${escapeHtml(col.key === 'status' && row[col.key] === 'rejected' ? 'Disapproved' : row[col.key] ?? '')}</td>`).join('')}</tr>`).join('')}
                </tbody>
            </table>
        </div>
    `;
}

function showDetails(id) {
    request({
        method: 'GET',
        url: ROUTES.show.replace('__ID__', id),
        successCallback: function (response) {
            const row = response.data || {};
            $('#cashAdvanceDetailsBody').html(`
                <div class="row g-3">
                    <div class="col-md-4"><small class="text-muted">Requested</small><div class="fw-semibold">${money(row.requested_amount)}</div></div>
                    <div class="col-md-4"><small class="text-muted">Approved</small><div class="fw-semibold">${money(row.approved_amount)}</div></div>
                    <div class="col-md-4"><small class="text-muted">Balance</small><div class="fw-semibold">${money(row.remaining_balance)}</div></div>
                    <div class="col-md-4"><small class="text-muted">Effective Recurring Deduction</small><div class="fw-semibold">${money(row.effective_recurring_deduction)}</div></div>
                    <div class="col-md-4"><small class="text-muted">Projected Remaining Payments</small><div class="fw-semibold">${escapeHtml(row.projected_remaining_payment_count || 0)}</div></div>
                    <div class="col-md-4"><small class="text-muted">Projected Completion</small><div class="fw-semibold">${escapeHtml(row.projected_completion_date || '')}</div></div>
                    <div class="col-md-12"><small class="text-muted">Purpose</small><div>${escapeHtml(row.purpose_name_snapshot || row.purpose)}</div>${row.purpose_specify ? `<div class="small text-muted">${escapeHtml(row.purpose_specify)}</div>` : ''}</div>
                    <div class="col-md-4"><small class="text-muted">Payable Term</small><div>${escapeHtml(row.payable_term_months ? `${row.payable_term_months} months` : row.preferred_terms || '')}</div></div>
                    <div class="col-md-4"><small class="text-muted">Filing Gate</small><div>${filingGateBadge(row)}</div></div>
                    <div class="col-md-4"><small class="text-muted">Authorized At</small><div>${escapeHtml(row.authorized_at || '')}</div></div>
                </div>
                <div class="small text-muted mt-3">Coverage: ${escapeHtml(row.coverage_label || 'Legacy')}. Deduction frequency: ${escapeHtml(row.deduction_frequency_label || 'Legacy')}. Schedule: ${escapeHtml(row.start_cutoff_label || row.start_deduction_date || '')} through ${escapeHtml(row.end_cutoff_label || '')}.</div>
                ${detailTable('Projected Amortization Plan', row.schedule, [
                    { key: 'installment_sequence', label: 'No.' },
                    { key: 'payroll_cutoff_label', label: 'Payroll Cut-off' },
                    { key: 'base_amount', label: 'Base Amount' },
                    { key: 'additional_amount', label: 'Additional Amount' },
                    { key: 'projected_total', label: 'Projected Total' },
                    { key: 'remaining_after', label: 'Projected Remaining' },
                    { key: 'status_display', label: 'Status' }
                ])}
                ${detailTable('Actual Payroll Deduction History', row.deductions, [
                    { key: 'coverage', label: 'Payroll Coverage' },
                    { key: 'period', label: 'Payroll Cut-off' },
                    { key: 'amount', label: 'Deducted Amount' },
                    { key: 'status', label: 'Status' },
                    { key: 'posted_at', label: 'Posted At' }
                ])}
                ${detailTable('Additional Deduction Request History', row.additional_deduction_requests, [
                    { key: 'requested_effective_cutoff_label', label: 'Effective Cut-off' }, { key: 'requested_amount', label: 'Requested' }, { key: 'approved_amount', label: 'Approved' }, { key: 'status', label: 'Status' }, { key: 'rejection_reason', label: 'Review Notes' }
                ])}
            `);
            $('#cashAdvanceDetailsModal').modal('show');
        },
        errorCallback: function (xhr) {
            validationError(xhr, 'Failed to load cash advance details.');
        }
    });
}

function openAdditional(id) {
    additionalRequestRow = null;
    request({ method: 'GET', url: ROUTES.show.replace('__ID__', id), successCallback: function (response) {
        additionalRequestRow = response.data || {};
        const chargeId = additionalRequestRow.employee_account_charge_id;
        if (!chargeId) {
            Swal.fire('Not Available', 'This Cash Advance does not have an active account-charge schedule.', 'warning');
            return;
        }
        request({ method: 'GET', url: ROUTES.additionalDeductionCutoffs.replace('__ID__', chargeId), successCallback: function (cutoffResponse) {
            const cutoffs = cutoffResponse.data || [];
            if (!cutoffs.length) {
                Swal.fire('No Available Cut-off', 'This Cash Advance has no unposted, unreleased scheduled Cut-off available.', 'warning');
                return;
            }
            $('#additionalChargeId').val(chargeId);
            $('#additionalBalance').text(money(additionalRequestRow.remaining_balance));
            $('#additionalRequestedAmount').val('');
            $('#additionalEffectiveCutoff').html('<option value="">Select an available Cut-off</option>' + cutoffs.map(cutoff => `<option value="${escapeHtml(cutoff.key)}">${escapeHtml(cutoff.label)}</option>`).join(''));
            $('#additionalEmployeeReason').val(''); $('#additionalAuthorization').prop('checked', false);
            $('#additionalDeductionModal').modal('show');
        }, errorCallback: xhr => validationError(xhr, 'Failed to load available Cash Advance Cut-offs.') });
    }, errorCallback: xhr => validationError(xhr, 'Failed to load cash advance details.') });
}

$(function () {
    initTable();
    loadRows();

    $('#cashAdvanceStatus').on('change', loadRows);

    if (!CAN_FILE_CASH_ADVANCE) {
        $('#btnOpenCashAdvanceModal').prop('disabled', true);
    }

    $('#purposeId').on('change', syncPurposeSpecify);
    syncPurposeSpecify();

    if ($.fn.select2) {
        $('#cashAdvanceOperationsManager').select2({
            width: '100%',
            dropdownParent: $('#cashAdvanceModal'),
            placeholder: 'Search Department Approver',
            ajax: { url: ROUTES.employees, dataType: 'json', delay: 250, data: params => ({ q: params.term || '' }), processResults: data => data }
        });
    }

    $('#cashAdvanceForm').on('submit', function (event) {
        event.preventDefault();

        if (!CAN_FILE_CASH_ADVANCE) {
            Swal.fire('Not Allowed', 'Only regular employees can file a cash advance request.', 'warning');
            return;
        }

        if (!$('#authorizeDeduction').is(':checked')) {
            Swal.fire('Authorization Required', 'Please authorize salary deduction before submitting.', 'warning');
            return;
        }

        syncPurposeSpecify();
        const purposeId = String($('#purposeId').val() || '').trim();
        if (!purposeId) {
            Swal.fire('Validation Error', 'Please select a Purpose / Reason.', 'error');
            return;
        }

        const form = this;
        if (!employeeSubmitGuardBegin(form)) {
            return;
        }

        const payload = new FormData(form);
        // Keep the configured database ID authoritative at the browser/server boundary.
        payload.set('purpose_id', purposeId);

        request({
            method: 'POST',
            url: ROUTES.store,
            data: payload,
            processData: false,
            contentType: false,
            successCallback: function (response) {
                employeeSubmitGuardEnd(form);
                $('#cashAdvanceModal').modal('hide');
                $('#cashAdvanceForm')[0].reset();
                syncPurposeSpecify();
                Swal.fire('Saved', response.message || 'Cash advance request submitted.', 'success');
                loadRows();
            },
            errorCallback: function (xhr) {
                employeeSubmitGuardEnd(form);
                validationError(xhr, 'Failed to submit cash advance request.');
            }
        });
    });

    $(document).on('click', '.btn-view', function () {
        showDetails($(this).data('id'));
    });
    $(document).on('click', '.btn-additional', function () { openAdditional($(this).data('id')); });
    $('#additionalDeductionForm').on('submit', function (event) {
        event.preventDefault();
        const id = $('#additionalChargeId').val();
        const form = this;
        if (!employeeSubmitGuardBegin(form)) {
            return;
        }

        request({ method: 'POST', url: ROUTES.additionalDeduction.replace('__ID__', id), data: new FormData(this), processData: false, contentType: false,
            successCallback: response => { employeeSubmitGuardEnd(form); $('#additionalDeductionModal').modal('hide'); Swal.fire('Submitted', response.message || 'Additional deduction request submitted.', 'success'); loadRows(); },
            errorCallback: xhr => { employeeSubmitGuardEnd(form); validationError(xhr, 'Failed to submit additional deduction request.'); } });
    });
});
