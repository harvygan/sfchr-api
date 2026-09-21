const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
let payablesTable = null;
let payablesRecords = [];

function money(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escapeHtml(value) {
    return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
}

function badge(status) {
    const colors = { approved: 'info', active: 'primary', ongoing: 'primary', fully_paid: 'success', rejected: 'danger', cancelled: 'secondary', pending: 'warning' };
    const label = status === 'rejected' ? 'disapproved' : String(status || '').replaceAll('_', ' ');
    return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(label.replace(/\b\w/g, (char) => char.toUpperCase()))}</span>`;
}

function sourceLabel(sourceType) {
    const labels = {
        cash_advance: 'Cash Advance',
        government_loan: 'Government Loan',
        loan: 'Loan',
        other: 'Other Charge'
    };

    return labels[sourceType] || String(sourceType || '').replaceAll('_', ' ');
}

function initTable() {
    payablesTable = $('#payablesTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        pageLength: 10,
        autoWidth: false,
        scrollX: true,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: { emptyTable: 'No payables found.' },
        columnDefs: [
            { targets: [2, 3, 4, 5], className: 'text-end' },
            { targets: [7, 8], className: 'text-center' }
        ]
    });

    $('#payablesSearch').on('keyup', function () {
        payablesTable.search(this.value).draw();
    });

    $('#payablesTypeFilter, #payablesStatusFilter, #payablesMonthFilter, #payablesYearFilter').on('change', function () {
        renderPayables();
    });

    initPayablesSelect2();
}

function initPayablesSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const base = {
        width: '100%',
        dropdownAutoWidth: false,
        allowClear: true,
        minimumResultsForSearch: Infinity
    };

    $('#payablesTypeFilter').select2({
        ...base,
        placeholder: 'All Types',
        allowClear: true
    });

    $('#payablesStatusFilter').select2({
        ...base,
        placeholder: 'All Status',
        allowClear: true
    });

    $('#payablesMonthFilter').select2({
        ...base,
        placeholder: 'All Months'
    });

    $('#payablesYearFilter').select2({
        ...base,
        placeholder: 'All Years'
    });

    $('#payableAdditionalEffectiveCutoff').select2({
        width: '100%',
        dropdownParent: $('#payableAdditionalDeductionModal'),
        placeholder: 'Select an available cutoff',
        allowClear: true
    });
}

function nextPeriodParts(row) {
    const value = String(row.next_deduction_period || '');
    const year = Number(value.match(/\b(20\d{2})\b/)?.[1] || 0);
    const monthNames = ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];
    const normalized = value.toLowerCase();
    const month = monthNames.findIndex((name) => normalized.includes(name)) + 1;

    return { month, year };
}

function detailTable(title, rows, columns) {
    const emptyMessage = title.includes('Actual Payroll') ? 'No payroll deduction has been posted yet.' : 'No records found.';
    return `
        <div class="payable-detail-table">
            <h6 class="fw-semibold">${title}</h6>
            <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-0">
                <thead><tr>${columns.map(col => `<th>${col.label}</th>`).join('')}</tr></thead>
                <tbody>
                    ${(rows || []).map(row => `<tr>${columns.map(col => `<td>${escapeHtml(col.key === 'status' && row[col.key] === 'rejected' ? 'Disapproved' : row[col.key] ?? '')}</td>`).join('')}</tr>`).join('') || `<tr><td colspan="${columns.length}" class="text-muted">${emptyMessage}</td></tr>`}
                </tbody>
            </table>
            </div>
        </div>`;
}

function payableTypeMarkup(row) {
    const type = sourceLabel(row.source_type);
    const iconMap = {
        loan: 'bi-bank',
        cash_advance: 'bi-cash-stack',
        government_loan: 'bi-building',
        other: 'bi-receipt'
    };

    return `
        <div class="d-flex align-items-center gap-2">
            <span class="d-inline-flex align-items-center justify-content-center rounded-circle text-primary bg-primary-subtle" style="width:34px;height:34px;">
                <i class="bi ${iconMap[row.source_type] || 'bi-receipt'}"></i>
            </span>
            <div class="fw-semibold">${escapeHtml(type)}</div>
        </div>
    `;
}

function payableNameMarkup(row) {
    return `
        <div class="fw-semibold">${escapeHtml(row.deduction_name || '-')}</div>
        <small class="d-block text-muted mt-1">${escapeHtml(row.record_type === 'government_loan' ? 'Official government-agency obligation' : (row.record_type === 'loan' ? 'Legacy loan deduction record' : 'Employee account charge'))}</small>
    `;
}

function applyFilters(records) {
    const typeFilter = String($('#payablesTypeFilter').val() || '').trim().toLowerCase();
    const statusFilter = String($('#payablesStatusFilter').val() || '').trim().toLowerCase();
    const monthFilter = Number($('#payablesMonthFilter').val() || 0);
    const yearFilter = Number($('#payablesYearFilter').val() || 0);

    return records.filter((row) => {
        const sourceType = String(row.source_type || '').trim().toLowerCase();
        const statusValue = String(row.status || '').trim().toLowerCase();
        const period = nextPeriodParts(row);

        const matchesType = !typeFilter || sourceType === typeFilter;
        const matchesStatus = !statusFilter || statusValue === statusFilter;
        const matchesMonth = !monthFilter || period.month === monthFilter;
        const matchesYear = !yearFilter || period.year === yearFilter;

        return matchesType && matchesStatus && matchesMonth && matchesYear;
    });
}

function renderSummary(records) {
    const totals = records.reduce((summary, row) => {
        const amount = Number(row.approved_amount || 0);
        const paid = Number(row.paid_amount || 0);
        const balance = Number(row.remaining_balance || 0);

        summary.total += amount;
        summary.paid += paid;
        summary.balance += balance;
        if (row.source_type === 'loan') summary.loan += amount;
        if (row.source_type === 'cash_advance') summary.cashAdvance += amount;
        if (row.source_type === 'government_loan') summary.governmentLoan += amount;
        return summary;
    }, { loan: 0, cashAdvance: 0, governmentLoan: 0, total: 0, paid: 0, balance: 0 });

    $('#sumLoan').text(money(totals.loan));
    $('#sumCashAdvance').text(money(totals.cashAdvance));
    $('#sumGovernmentLoan').text(money(totals.governmentLoan));
    $('#sumTotalPayable').text(money(totals.total));
    $('#sumPaid').text(money(totals.paid));
    $('#sumBalance').text(money(totals.balance));
}

function renderPayables() {
    const filteredRecords = applyFilters(payablesRecords);
    renderSummary(filteredRecords);
    $('#payablesRecordCount').text(`${filteredRecords.length} record${filteredRecords.length === 1 ? '' : 's'}`);

    payablesTable.clear();

    filteredRecords.forEach(function (row) {
        payablesTable.row.add([
            payableTypeMarkup(row),
            payableNameMarkup(row),
            money(row.approved_amount),
            money(row.paid_amount),
            money(row.remaining_balance),
            money(row.deduction_per_payroll),
            escapeHtml(row.next_deduction_period || '-'),
            badge(row.status),
            `<button type="button" class="btn btn-sm btn-outline-primary btn-view-payable" data-id="${row.id}" data-type="${escapeHtml(row.record_type || 'account_charge')}">View</button>${row.source_type === 'cash_advance' && ['approved','active','ongoing'].includes(row.status) && Number(row.remaining_balance) > 0 ? `<button type="button" class="btn btn-sm btn-outline-warning btn-payable-additional" data-id="${row.id}">Additional</button>` : ''}`
        ]);
    });

    payablesTable.draw();
}

function loadPayables() {
    $.get(ROUTES.list, function (response) {
        payablesRecords = response.data || [];
        renderPayables();
    });
}

function showPayable(id, type) {
    const route = type === 'government_loan' ? ROUTES.showGovernmentLoan : (type === 'loan' ? ROUTES.showLoan : ROUTES.show);

    $.get(route.replace('__ID__', id), function (response) {
        const row = response.data || {};
        if (type === 'government_loan') {
            $('#payableDetailsBody').html(`
                <div class="row g-3">
                    <div class="col-md-3"><div class="payable-detail-stat"><div class="label">Agency / Loan Type</div><div class="value">${escapeHtml(row.agency || '')} / ${escapeHtml(row.loan_type || '')}</div></div></div>
                    <div class="col-md-3"><div class="payable-detail-stat"><div class="label">Official Total</div><div class="value">${money(row.approved_amount)}</div></div></div>
                    <div class="col-md-3"><div class="payable-detail-stat"><div class="label">Amount Paid</div><div class="value">${money(row.paid_amount)}</div></div></div>
                    <div class="col-md-3"><div class="payable-detail-stat"><div class="label">Outstanding</div><div class="value">${money(row.remaining_balance)}</div></div></div>
                    <div class="col-md-3"><div class="payable-detail-stat"><div class="label">Monthly Amortization</div><div class="value">${money(row.official_monthly_amortization)}</div></div></div>
                    <div class="col-md-3"><div class="payable-detail-stat"><div class="label">Frequency</div><div class="value">${escapeHtml(String(row.frequency || '').replaceAll('_',' '))}</div></div></div>
                    <div class="col-md-3"><div class="payable-detail-stat"><div class="label">Start</div><div class="value">${escapeHtml(row.next_deduction_period || '')}</div></div></div>
                    <div class="col-md-3"><div class="payable-detail-stat"><div class="label">Planned End</div><div class="value">${escapeHtml(row.projected_completion_date || '')}</div></div></div>
                    <div class="col-md-3"><div class="payable-detail-stat"><div class="label">Status</div><div class="value">${badge(row.status)}</div></div></div>
                </div>
                <div class="alert alert-info mt-3">Government Loan payroll deductions are not enabled in Phase 3. Paid remains based only on effective Government Loan transactions.</div>
                ${detailTable('Official Amortization Schedule', row.schedules, [
                    { key: 'installment_sequence', label: 'No.' }, { key: 'period', label: 'Payroll Period' }, { key: 'base_amount', label: 'Scheduled Amount' }, { key: 'remaining_after', label: 'Remaining After' }, { key: 'status_display', label: 'Status' }
                ])}
            `);
            $('#payableDetailsModal').modal('show');
            return;
        }
        $('#payableDetailsBody').html(`
            <div class="row g-3">
                <div class="col-md-3"><div class="payable-detail-stat"><div class="label">Approved</div><div class="value">${money(row.approved_amount)}</div></div></div>
                <div class="col-md-3"><div class="payable-detail-stat"><div class="label">Paid</div><div class="value">${money(row.paid_amount)}</div></div></div>
                <div class="col-md-3"><div class="payable-detail-stat"><div class="label">Balance</div><div class="value">${money(row.remaining_balance)}</div></div></div>
                <div class="col-md-3"><div class="payable-detail-stat"><div class="label">Status</div><div class="value">${badge(row.status)}</div></div></div>
                <div class="col-md-3"><div class="payable-detail-stat"><div class="label">Effective Recurring Deduction</div><div class="value">${money(row.effective_recurring_deduction)}</div></div></div>
                <div class="col-md-3"><div class="payable-detail-stat"><div class="label">Projected Payments</div><div class="value">${escapeHtml(row.projected_remaining_payment_count || 0)}</div></div></div>
                <div class="col-md-3"><div class="payable-detail-stat"><div class="label">Projected Completion</div><div class="value">${escapeHtml(row.projected_completion_date || '')}</div></div></div>
            </div>
                <div class="small text-muted mt-3">Deduction frequency: ${escapeHtml(row.deduction_frequency_label || 'Legacy')}. Next period: ${escapeHtml(row.next_deduction_period || '')}.</div>
            ${detailTable('Projected Amortization Plan', row.schedules, [
                { key: 'installment_sequence', label: 'No.' },
                { key: 'period', label: 'Schedule Period' },
                { key: 'base_amount', label: 'Base Amount' },
                { key: 'additional_amount', label: 'Additional Amount' },
                { key: 'projected_total', label: 'Projected Total' },
                { key: 'remaining_after', label: 'Projected Remaining' },
                { key: 'status_display', label: 'Status' }
            ])}
            ${detailTable('Actual Payroll Deduction History', row.deductions, [
                { key: 'coverage', label: 'Payroll Coverage' },
                { key: 'scheduled_date', label: 'Scheduled Installment' },
                { key: 'base_due_amount', label: 'Base Due' },
                { key: 'additional_due_amount', label: 'Additional Due' },
                { key: 'carryover_amount', label: 'Carryover' },
                { key: 'attempted_amount', label: 'Attempted' },
                { key: 'amount', label: 'Deducted' },
                { key: 'status', label: 'Status' },
                { key: 'posted_at', label: 'Posted At' }
            ])}
            ${detailTable('Audit History', row.histories, [
                { key: 'created_at', label: 'Date' },
                { key: 'action', label: 'Action' },
                { key: 'description', label: 'Description' },
                { key: 'actor', label: 'Actor' }
            ])}
            ${detailTable('Additional Deduction Request History', row.additional_deduction_requests, [
                { key: 'requested_effective_cutoff_label', label: 'Effective Cutoff' }, { key: 'requested_amount', label: 'Requested' }, { key: 'approved_amount', label: 'Approved' }, { key: 'status', label: 'Status' }, { key: 'rejection_reason', label: 'Review Notes' }
            ])}
        `);
        $('#payableDetailsModal').modal('show');
    });
}

$(function () {
    initTable();
    loadPayables();

    $('#payablesResetFilters').on('click', function () {
        $('#payablesTypeFilter, #payablesStatusFilter, #payablesMonthFilter, #payablesYearFilter')
            .val('')
            .trigger('change');
    });

    $(document).on('click', '.btn-view-payable', function () {
        showPayable($(this).data('id'), $(this).data('type'));
    });
    $(document).on('click', '.btn-payable-additional', function () {
        const id = $(this).data('id');
        $.get(ROUTES.additionalDeductionCutoffs.replace('__ID__', id)).done(function (response) {
            const cutoffs = response.data || [];
            if (!cutoffs.length) {
                Swal.fire('No Available Cutoff', 'This Cash Advance has no unposted, unreleased scheduled cutoff available.', 'warning');
                return;
            }
            $('#payableAdditionalDeductionForm')[0].reset();
            $('#payableAdditionalId').val(id);
            $('#payableAdditionalEffectiveCutoff').html('<option value="">Select an available cutoff</option>' + cutoffs.map(cutoff => `<option value="${escapeHtml(cutoff.key)}">${escapeHtml(cutoff.label)}</option>`).join('')).trigger('change');
            $('#payableAdditionalDeductionModal').modal('show');
        }).fail(function (xhr) { Swal.fire('Error', xhr.responseJSON?.message || 'Failed to load available Cash Advance cutoffs.', 'error'); });
    });
    $('#payableAdditionalDeductionForm').on('submit', function (event) { event.preventDefault(); const id = $('#payableAdditionalId').val(); $.ajax({ type: 'POST', url: ROUTES.additionalDeduction.replace('__ID__', id), data: $(this).serialize(), headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }, success: function (response) { $('#payableAdditionalDeductionModal').modal('hide'); Swal.fire('Submitted', response.message || 'Request submitted.', 'success'); loadPayables(); }, error: function (xhr) { Swal.fire('Error', xhr.responseJSON?.message || 'Failed to submit request.', 'error'); } }); });
});
