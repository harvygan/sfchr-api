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
            { targets: [2, 3, 4, 5, 6], className: 'text-end' },
            { targets: [8, 9], className: 'text-center' }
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
    return `
        <div class="payable-detail-table">
            <h6 class="fw-semibold">${title}</h6>
            <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-0">
                <thead><tr>${columns.map(col => `<th>${col.label}</th>`).join('')}</tr></thead>
                <tbody>
                    ${(rows || []).map(row => `<tr>${columns.map(col => `<td>${escapeHtml(row[col.key] ?? '')}</td>`).join('')}</tr>`).join('') || `<tr><td colspan="${columns.length}" class="text-muted">No records found.</td></tr>`}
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
            money(row.retention_amount),
            escapeHtml(row.next_deduction_period || '-'),
            badge(row.status),
            `<button type="button" class="btn btn-sm btn-outline-primary btn-view-payable" data-id="${row.id}" data-type="${escapeHtml(row.record_type || 'account_charge')}">View</button>`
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
            </div>
            ${detailTable('Schedule', row.schedules, [
                { key: 'period', label: 'Period' },
                { key: 'scheduled_amount', label: 'Scheduled' },
                { key: 'deducted_amount', label: 'Deducted' },
                { key: 'remaining_after', label: 'Remaining After' },
                { key: 'status', label: 'Status' }
            ])}
            ${detailTable('Deduction History', row.deductions, [
                { key: 'period', label: 'Period' },
                { key: 'amount', label: 'Amount' },
                { key: 'status', label: 'Status' },
                { key: 'posted_at', label: 'Posted At' }
            ])}
            ${detailTable('Audit History', row.histories, [
                { key: 'created_at', label: 'Date' },
                { key: 'action', label: 'Action' },
                { key: 'description', label: 'Description' },
                { key: 'actor', label: 'Actor' }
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
});
