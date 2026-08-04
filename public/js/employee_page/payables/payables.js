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
    const label = String(status || '').replaceAll('_', ' ');
    return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(label.replace(/\b\w/g, (char) => char.toUpperCase()))}</span>`;
}

function sourceLabel(sourceType) {
    const labels = {
        cash_advance: 'Cash Advance/Bale',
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

    $('#payablesTypeFilter, #payablesStatusFilter').on('change', function () {
        renderPayables();
    });

    initPayablesSelect2();
}

function initPayablesSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const base = {
        width: 'resolve',
        dropdownAutoWidth: false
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
                    ${(rows || []).map(row => `<tr>${columns.map(col => `<td>${escapeHtml(row[col.key] ?? '')}</td>`).join('')}</tr>`).join('') || `<tr><td colspan="${columns.length}" class="text-muted">${emptyMessage}</td></tr>`}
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
        <small class="d-block text-muted mt-1">${escapeHtml(row.record_type === 'loan' ? 'Loan deduction record' : 'Employee account charge')}</small>
    `;
}

function applyFilters(records) {
    const typeFilter = String($('#payablesTypeFilter').val() || '').trim().toLowerCase();
    const statusFilter = String($('#payablesStatusFilter').val() || '').trim().toLowerCase();

    return records.filter((row) => {
        const sourceType = String(row.source_type || '').trim().toLowerCase();
        const statusValue = String(row.status || '').trim().toLowerCase();

        const matchesType = !typeFilter || sourceType === typeFilter;
        const matchesStatus = !statusFilter || statusValue === statusFilter;

        return matchesType && matchesStatus;
    });
}

function renderPayables() {
    const filteredRecords = applyFilters(payablesRecords);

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
        const summary = response.summary || {};
        $('#sumLoan').text(money(summary.total_loan_amount));
        $('#sumCashAdvance').text(money(summary.total_cash_advance_amount));
        $('#sumTotalPayable').text(money(summary.total_payable_amount));
        $('#sumPaid').text(money(summary.total_paid));
        $('#sumBalance').text(money(summary.remaining_balance));

        payablesRecords = response.data || [];
        renderPayables();
    });
}

function showPayable(id, type) {
    const route = type === 'loan' ? ROUTES.showLoan : ROUTES.show;

    $.get(route.replace('__ID__', id), function (response) {
        const row = response.data || {};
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
                <div class="small text-muted mt-3">Deduction frequency: ${escapeHtml(row.deduction_frequency_label || 'Legacy')}. Start date: ${escapeHtml(row.start_deduction_date || '')}.</div>
            ${detailTable('Projected Amortization Plan', row.schedules, [
                { key: 'installment_sequence', label: 'No.' },
                { key: 'scheduled_date', label: 'Scheduled Date' },
                { key: 'payroll_cutoff_label', label: 'Payroll Cutoff' },
                { key: 'base_amount', label: 'Base Amount' },
                { key: 'additional_amount', label: 'Additional Amount' },
                { key: 'projected_total', label: 'Projected Total' },
                { key: 'remaining_after', label: 'Projected Remaining' },
                { key: 'status', label: 'Status' }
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
                { key: 'requested_effective_date', label: 'Effective Date' }, { key: 'requested_amount', label: 'Requested' }, { key: 'approved_amount', label: 'Approved' }, { key: 'status', label: 'Status' }, { key: 'rejection_reason', label: 'Review Notes' }
            ])}
        `);
        $('#payableDetailsModal').modal('show');
    });
}

$(function () {
    initTable();
    loadPayables();
    $(document).on('click', '.btn-view-payable', function () {
        showPayable($(this).data('id'), $(this).data('type'));
    });
    $(document).on('click', '.btn-payable-additional', function () { $('#payableAdditionalId').val($(this).data('id')); $('#payableAdditionalDeductionForm')[0].reset(); $('#payableAdditionalId').val($(this).data('id')); $('#payableAdditionalDeductionModal').modal('show'); });
    $('#payableAdditionalDeductionForm').on('submit', function (event) { event.preventDefault(); const id = $('#payableAdditionalId').val(); $.ajax({ type: 'POST', url: ROUTES.additionalDeduction.replace('__ID__', id), data: $(this).serialize(), headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }, success: function (response) { $('#payableAdditionalDeductionModal').modal('hide'); Swal.fire('Submitted', response.message || 'Request submitted.', 'success'); loadPayables(); }, error: function (xhr) { Swal.fire('Error', xhr.responseJSON?.message || 'Failed to submit request.', 'error'); } }); });
});
