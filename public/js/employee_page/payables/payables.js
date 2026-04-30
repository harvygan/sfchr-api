const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
let payablesTable = null;

function money(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escapeHtml(value) {
    return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
}

function badge(status) {
    const colors = { approved: 'info', active: 'primary', ongoing: 'primary', fully_paid: 'success', rejected: 'danger', cancelled: 'secondary', pending: 'warning' };
    return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(String(status || '').replaceAll('_', ' '))}</span>`;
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
        autoWidth: false,
        scrollX: true,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: { emptyTable: 'No payables found.' }
    });

    $('#payablesSearch').on('keyup', function () {
        payablesTable.search(this.value).draw();
    });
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

function loadPayables() {
    $.get(ROUTES.list, function (response) {
        const summary = response.summary || {};
        $('#sumLoan').text(money(summary.total_loan_amount));
        $('#sumCashAdvance').text(money(summary.total_cash_advance_amount));
        $('#sumTotalPayable').text(money(summary.total_payable_amount));
        $('#sumPaid').text(money(summary.total_paid));
        $('#sumBalance').text(money(summary.remaining_balance));

        payablesTable.clear();
        (response.data || []).forEach(function (row) {
            payablesTable.row.add([
                escapeHtml(sourceLabel(row.source_type)),
                escapeHtml(row.deduction_name),
                money(row.approved_amount),
                money(row.paid_amount),
                money(row.remaining_balance),
                money(row.deduction_per_payroll),
                money(row.retention_amount),
                escapeHtml(row.next_deduction_period),
                badge(row.status),
                `<div class="text-end"><button type="button" class="btn btn-sm btn-outline-primary btn-view-payable" data-id="${row.id}" data-type="${escapeHtml(row.record_type || 'account_charge')}">View</button></div>`
            ]);
        });
        payablesTable.draw();
    });
}

function showPayable(id, type) {
    const route = type === 'loan' ? ROUTES.showLoan : ROUTES.show;

    $.get(route.replace('__ID__', id), function (response) {
        const row = response.data || {};
        $('#payableDetailsBody').html(`
            <div class="row g-3">
                <div class="col-md-3"><small class="text-muted">Approved</small><div class="fw-semibold">${money(row.approved_amount)}</div></div>
                <div class="col-md-3"><small class="text-muted">Paid</small><div class="fw-semibold">${money(row.paid_amount)}</div></div>
                <div class="col-md-3"><small class="text-muted">Balance</small><div class="fw-semibold">${money(row.remaining_balance)}</div></div>
                <div class="col-md-3"><small class="text-muted">Status</small><div>${badge(row.status)}</div></div>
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
