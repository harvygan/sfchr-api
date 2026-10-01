const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const CSRF = CFG.csrfToken || '';
const CAN_FILE_CASH_ADVANCE = Boolean(CFG.canFileCashAdvance);
const EMPLOYEE_FILING_OPEN = CFG.employeeCashAdvanceFilingOpen !== false;
const CAN_PRINT = Boolean(CFG.canPrint);
let cashAdvanceTable = null;
let additionalRequestRow = null;
let cashAdvanceTermOptionsRequestSequence = 0;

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
        return '<span class="badge bg-secondary">Held until approval queue reopens</span>';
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
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: "<'dt-scroll'tr>",
        columnDefs: [
            { targets: [1, 2, 3, 4], className: 'text-end' },
            { targets: [5, 6, 7], className: 'text-nowrap' },
            { targets: [8], orderable: false, searchable: false, className: 'text-end' }
        ],
        language: { emptyTable: 'No cash advance requests found.' }
    });

    window.LeaveCreditDataTableFooter?.bind(cashAdvanceTable);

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
                    `<div class="cash-advance-table-actions"><button type="button" class="btn btn-sm btn-outline-primary cash-advance-table-action btn-view" data-id="${row.id}" title="View cash advance details" aria-label="View cash advance details"><i class="fas fa-eye" aria-hidden="true"></i></button>${(row.status === 'approved' || row.status === 'ongoing') && !row.pending_additional_deduction_request ? `<button type="button" class="btn btn-sm btn-outline-warning cash-advance-table-action btn-additional" data-id="${row.id}" title="Request additional recurring deduction" aria-label="Request additional recurring deduction"><i class="fas fa-plus-circle" aria-hidden="true"></i></button>` : ''}${CAN_PRINT ? `<a target="_blank" class="btn btn-sm btn-outline-secondary cash-advance-table-action" href="${ROUTES.print.replace('__ID__', row.id)}" title="Print cash advance" aria-label="Print cash advance"><i class="fas fa-print" aria-hidden="true"></i></a>` : ''}</div>`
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
        const empty = title === 'Actual Payroll Deduction History'
            ? 'No payroll deduction has been posted yet.'
            : title === 'Additional Deduction Request History'
                ? 'No additional deduction requests have been filed.'
                : 'No projected schedule is configured yet.';
        const icon = title === 'Actual Payroll Deduction History'
            ? 'bi-receipt'
            : title === 'Additional Deduction Request History'
                ? 'bi-arrow-repeat'
                : 'bi-calendar3';
        return `
            <div class="cash-advance-details-section">
                <div class="cash-advance-details-section-heading">
                    <div class="cash-advance-details-section-icon"><i class="bi ${icon}"></i></div>
                    <div><h6>${title}</h6><p>Information will appear here once it is available.</p></div>
                </div>
                <p class="cash-advance-details-empty">${empty}</p>
            </div>
        `;
    }

    const icon = title === 'Actual Payroll Deduction History'
        ? 'bi-receipt'
        : title === 'Additional Deduction Request History'
            ? 'bi-arrow-repeat'
            : 'bi-calendar3';
    return `
        <div class="cash-advance-details-section">
            <div class="cash-advance-details-section-heading">
                <div class="cash-advance-details-section-icon"><i class="bi ${icon}"></i></div>
                <div><h6>${title}</h6><p>Review the recorded amounts and status for each payroll period.</p></div>
            </div>
            <div class="cash-advance-details-table-wrap">
            <table class="table cash-advance-details-table align-middle">
                <thead><tr>${columns.map(col => `<th class="${col.numeric ? 'text-end' : ''}">${col.label}</th>`).join('')}</tr></thead>
                <tbody>
                    ${rows.map(row => `<tr>${columns.map(col => {
                        const rawValue = col.format ? col.format(row[col.key], row) : (col.key === 'status' && row[col.key] === 'rejected' ? 'Disapproved' : row[col.key] ?? '');
                        return `<td class="${col.numeric ? 'text-end' : ''}">${escapeHtml(rawValue)}</td>`;
                    }).join('')}</tr>`).join('')}
                </tbody>
            </table>
            </div>
        </div>
    `;
}

function showDetails(id) {
    request({
        method: 'GET',
        url: ROUTES.show.replace('__ID__', id),
        successCallback: function (response) {
            const row = response.data || {};
            const approvedAmount = Number(row.approved_amount || 0);
            const paidAmount = Number(row.paid_amount ?? Math.max(0, approvedAmount - Number(row.remaining_balance || 0)));
            const remainingBalance = Number(row.remaining_balance || 0);
            const paidPercent = approvedAmount > 0 ? Math.min(100, Math.max(0, (paidAmount / approvedAmount) * 100)) : 0;
            $('#cashAdvanceDetailsBody').html(`
                <div class="cash-advance-details-summary">
                    <div class="cash-advance-details-summary-header">
                        <div><div class="cash-advance-details-summary-title">Payment summary</div><div class="cash-advance-details-summary-note">Track the approved amount, deductions, and remaining balance.</div></div>
                        <div class="cash-advance-details-status">${filingGateBadge(row)}</div>
                    </div>
                    <div class="cash-advance-detail-metrics">
                        <div class="cash-advance-detail-metric"><div class="cash-advance-detail-metric-label">Requested</div><div class="cash-advance-detail-metric-value">PHP ${money(row.requested_amount)}</div></div>
                        <div class="cash-advance-detail-metric"><div class="cash-advance-detail-metric-label">Approved</div><div class="cash-advance-detail-metric-value">PHP ${money(approvedAmount)}</div></div>
                        <div class="cash-advance-detail-metric"><div class="cash-advance-detail-metric-label">Paid so far</div><div class="cash-advance-detail-metric-value">PHP ${money(paidAmount)}</div></div>
                        <div class="cash-advance-detail-metric"><div class="cash-advance-detail-metric-label">Remaining balance</div><div class="cash-advance-detail-metric-value">PHP ${money(remainingBalance)}</div></div>
                    </div>
                    <div class="mt-3">
                        <div class="d-flex justify-content-between small text-muted mb-2"><span>${paidPercent.toFixed(0)}% paid</span><span>${money(remainingBalance)} remaining</span></div>
                        <div class="progress" style="height: 8px;" role="progressbar" aria-valuenow="${paidPercent.toFixed(0)}" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar bg-success" style="width: ${paidPercent}%;"></div></div>
                    </div>
                </div>

                <div class="cash-advance-details-section">
                    <div class="cash-advance-details-section-heading">
                        <div class="cash-advance-details-section-icon"><i class="bi bi-file-earmark-text"></i></div>
                        <div><h6>Request overview</h6><p>The main information submitted with this Cash Advance request.</p></div>
                    </div>
                    <div class="cash-advance-detail-grid">
                        <div><div class="cash-advance-detail-label">Purpose</div><div class="cash-advance-detail-value">${escapeHtml(row.purpose_name_snapshot || row.purpose || '-')}</div></div>
                        <div><div class="cash-advance-detail-label">Payable term</div><div class="cash-advance-detail-value">${escapeHtml(row.payable_term_months ? `${row.payable_term_months} months` : row.preferred_terms || '-')}</div></div>
                        <div><div class="cash-advance-detail-label">Requested at</div><div class="cash-advance-detail-value">${escapeHtml(row.requested_at || '-')}</div></div>
                        <div><div class="cash-advance-detail-label">Authorization</div><div class="cash-advance-detail-value">${row.authorized_for_deduction ? 'Confirmed' : 'Not confirmed'}</div></div>
                        <div><div class="cash-advance-detail-label">Authorized at</div><div class="cash-advance-detail-value">${escapeHtml(row.authorized_at || '-')}</div></div>
                        <div><div class="cash-advance-detail-label">Approval queue</div><div class="cash-advance-detail-value">${filingGateBadge(row)}</div></div>
                        <div><div class="cash-advance-detail-label">Cash Advance Letter</div><div class="cash-advance-detail-value">${row.has_cash_advance_letter && row.cash_advance_letter_url ? `<a href="${escapeHtml(row.cash_advance_letter_url)}" target="_blank" rel="noopener">View / Download</a>` : '-'}</div></div>
                        ${row.purpose_specify ? `<div class="cash-advance-detail-item--wide"><div class="cash-advance-detail-label">Purpose details</div><div class="cash-advance-detail-value">${escapeHtml(row.purpose_specify)}</div></div>` : ''}
                    </div>
                </div>

                <div class="cash-advance-details-section">
                    <div class="cash-advance-details-section-heading">
                        <div class="cash-advance-details-section-icon"><i class="bi bi-wallet2"></i></div>
                        <div><h6>Repayment setup</h6><p>How the approved amount is scheduled for deduction.</p></div>
                    </div>
                    <div class="cash-advance-repayment-strip">
                        <div><div class="cash-advance-repayment-item-label">Coverage type</div><div class="cash-advance-repayment-item-value">${escapeHtml(row.coverage_label || 'Legacy')}</div></div>
                        <div><div class="cash-advance-repayment-item-label">Deduction frequency</div><div class="cash-advance-repayment-item-value">${escapeHtml(row.deduction_frequency_label || 'Legacy')}</div></div>
                        <div><div class="cash-advance-repayment-item-label">Effective recurring deduction</div><div class="cash-advance-repayment-item-value">PHP ${money(row.effective_recurring_deduction)}</div></div>
                    </div>
                    <div class="cash-advance-detail-grid">
                        <div><div class="cash-advance-detail-label">First deduction</div><div class="cash-advance-detail-value">${escapeHtml(row.start_cutoff_label || row.start_deduction_date || '-')}</div></div>
                        <div><div class="cash-advance-detail-label">Projected completion</div><div class="cash-advance-detail-value">${escapeHtml(row.projected_completion_date || '-')}</div></div>
                        <div><div class="cash-advance-detail-label">Payments remaining</div><div class="cash-advance-detail-value">${escapeHtml(row.projected_remaining_payment_count || 0)}</div></div>
                        <div><div class="cash-advance-detail-label">Additional recurring deduction</div><div class="cash-advance-detail-value">PHP ${money(row.additional_recurring_deduction)}</div></div>
                        <div><div class="cash-advance-detail-label">Last scheduled cut-off</div><div class="cash-advance-detail-value">${escapeHtml(row.end_cutoff_label || '-')}</div></div>
                        <div><div class="cash-advance-detail-label">Successful deductions</div><div class="cash-advance-detail-value">${escapeHtml(row.successful_deduction_count || 0)}</div></div>
                    </div>
                </div>

                ${detailTable('Projected Amortization Plan', row.schedule, [
                    { key: 'installment_sequence', label: 'No.' },
                    { key: 'payroll_cutoff_label', label: 'Payroll Cut-off' },
                    { key: 'base_amount', label: 'Base Amount', numeric: true, format: value => money(value) },
                    { key: 'additional_amount', label: 'Additional Amount', numeric: true, format: value => money(value) },
                    { key: 'projected_total', label: 'Projected Total', numeric: true, format: value => money(value) },
                    { key: 'remaining_after', label: 'Projected Remaining', numeric: true, format: value => money(value) },
                    { key: 'status_display', label: 'Status' }
                ])}
                ${detailTable('Actual Payroll Deduction History', row.deductions, [
                    { key: 'coverage', label: 'Payroll Coverage' },
                    { key: 'period', label: 'Payroll Cut-off' },
                    { key: 'amount', label: 'Deducted Amount', numeric: true, format: value => money(value) },
                    { key: 'status', label: 'Status' },
                    { key: 'posted_at', label: 'Posted At' }
                ])}
                ${detailTable('Additional Deduction Request History', row.additional_deduction_requests, [
                    { key: 'requested_effective_cutoff_label', label: 'Effective Cut-off' }, { key: 'requested_amount', label: 'Requested', numeric: true, format: value => money(value) }, { key: 'approved_amount', label: 'Approved', numeric: true, format: value => value === null || value === undefined ? '-' : money(value) }, { key: 'status', label: 'Status' }, { key: 'rejection_reason', label: 'Review Notes' }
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
            $('#additionalEffectiveCutoff').html('<option value="">Select an available Cut-off</option>' + cutoffs.map(cutoff => `<option value="${escapeHtml(cutoff.key)}">${escapeHtml(cutoff.label)}</option>`).join('')).trigger('change');
            $('#additionalEmployeeReason').val(''); $('#additionalAuthorization').prop('checked', false);
            $('#additionalDeductionModal').modal('show');
        }, errorCallback: xhr => validationError(xhr, 'Failed to load available Cash Advance Cut-offs.') });
    }, errorCallback: xhr => validationError(xhr, 'Failed to load cash advance details.') });
}

function initCashAdvanceSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const $modal = $('#cashAdvanceModal');
    const baseOptions = {
        width: '100%',
        allowClear: true,
        dropdownParent: $modal
    };

    $('#cashAdvanceStatus').select2({
        width: '100%',
        minimumResultsForSearch: Infinity
    });

    $('#purposeId').select2({
        ...baseOptions,
        placeholder: 'Select a purpose'
    });

    $('#payableTermMonths').select2({
        ...baseOptions,
        placeholder: 'Select a payable term',
        minimumResultsForSearch: Infinity
    });

    $('#additionalEffectiveCutoff').select2({
        width: '100%',
        allowClear: true,
        placeholder: 'Select an available cut-off',
        dropdownParent: $('#additionalDeductionModal')
    });
}

function renderEmployeeCashAdvanceTermOptions(data) {
    const $select = $('#payableTermMonths');
    const options = Array.isArray(data?.options) ? data.options : [];
    const current = String($select.val() || '');
    const availableValues = new Set(options.map(value => String(value)));

    $select.empty().append(new Option(options.length ? 'Select a term' : 'No eligible term available', ''));
    options.forEach(months => {
        const label = `${months} month${Number(months) === 1 ? '' : 's'}`;
        $select.append(new Option(label, months));
    });

    $select.val(availableValues.has(current) ? current : '');
    $select.prop('disabled', options.length === 0).trigger('change.select2');
    $('#payableTermMessage').text(data?.message || 'Maximum term is limited to the remaining eligible payroll months of the current year.');
    $('#btnSubmitCashAdvance').prop('disabled', options.length === 0);
}

function loadEmployeeCashAdvanceTermOptions() {
    const requestSequence = ++cashAdvanceTermOptionsRequestSequence;
    $('#payableTermMonths').prop('disabled', true).empty().append(new Option('Loading available terms...', ''));
    $('#btnSubmitCashAdvance').prop('disabled', true);

    request({
        method: 'GET',
        url: ROUTES.termOptions,
        successCallback: response => {
            if (requestSequence !== cashAdvanceTermOptionsRequestSequence) return;
            renderEmployeeCashAdvanceTermOptions(response.data || {});
        },
        errorCallback: xhr => {
            if (requestSequence !== cashAdvanceTermOptionsRequestSequence) return;
            renderEmployeeCashAdvanceTermOptions({
                options: [],
                message: xhr.responseJSON?.message || 'Unable to determine the remaining eligible payroll months for this Cash Advance.'
            });
        }
    });
}

$(function () {
    initTable();
    loadRows();

    initCashAdvanceSelect2();

    $('#cashAdvanceStatus').on('change', loadRows);

    if (!CAN_FILE_CASH_ADVANCE) {
        $('#btnOpenCashAdvanceModal').prop('disabled', true);
    }

    if (!EMPLOYEE_FILING_OPEN) {
        $('#btnOpenCashAdvanceModal').prop('disabled', true);
    }

    $('#btnOpenCashAdvanceModal').on('click', function (event) {
        event.preventDefault();

        if (!CAN_FILE_CASH_ADVANCE) {
            Swal.fire('Not Allowed', 'Only regular employees can file a cash advance request.', 'warning');
            return;
        }

        if (!EMPLOYEE_FILING_OPEN) {
            Swal.fire('Filing Closed', 'Cash Advance filing is currently closed. You cannot submit a new request right now. Please check back later or contact HR/Admin.', 'info');
            return;
        }

        request({
            method: 'GET',
            url: ROUTES.create,
            successCallback: response => {
                if (response.status) {
                    $('#cashAdvanceModal').modal('show');
                    loadEmployeeCashAdvanceTermOptions();
                    return;
                }
                Swal.fire('Unavailable', response.message || 'The Cash Advance request form is unavailable.', 'warning');
            },
            errorCallback: xhr => Swal.fire('Unavailable', xhr.responseJSON?.message || 'The Cash Advance request form is unavailable.', 'warning')
        });
    });

    document.getElementById('cashAdvanceModal')?.addEventListener('show.bs.modal', function (event) {
        if (!EMPLOYEE_FILING_OPEN) {
            event.preventDefault();
            Swal.fire('Filing Closed', 'Cash Advance filing is currently closed. You cannot submit a new request right now. Please check back later or contact HR/Admin.', 'info');
        }
    });

    $('#purposeId').on('change', syncPurposeSpecify);
    syncPurposeSpecify();

    $('#cashAdvanceForm').on('submit', function (event) {
        event.preventDefault();

        if (!CAN_FILE_CASH_ADVANCE) {
            Swal.fire('Not Allowed', 'Only regular employees can file a cash advance request.', 'warning');
            return;
        }

        if (!$('#payableTermMonths').val() || $('#payableTermMonths').prop('disabled')) {
            Swal.fire('Payable Term Required', 'Select an eligible Payable Term before submitting the request.', 'warning');
            return;
        }

        if (!EMPLOYEE_FILING_OPEN) {
            Swal.fire('Filing Closed', 'Cash Advance filing is currently closed. You cannot submit a new request right now. Please check back later or contact HR/Admin.', 'info');
            return;
        }

        syncPurposeSpecify();
        const purposeId = String($('#purposeId').val() || '').trim();
        if (!purposeId) {
            Swal.fire('Validation Error', 'Please select a Purpose / Reason.', 'error');
            return;
        }

        if (!$('#cashAdvanceAuthorization').is(':checked')) {
            Swal.fire('Authorization Required', 'Please authorize the salary deduction before submitting the request.', 'warning');
            return;
        }

        const letterInput = document.getElementById('cashAdvanceLetter');
        if (!letterInput?.files?.length) {
            Swal.fire('Attachment Required', 'Please attach the Cash Advance Letter before submitting the request.', 'warning');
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
                $('#purposeId, #payableTermMonths').val('').trigger('change');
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
