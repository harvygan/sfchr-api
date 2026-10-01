const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
let accountChargesTable = null;

function money(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escapeHtml(value) {
    return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
}

function badge(status) {
    const colors = { approved: 'info', active: 'primary', ongoing: 'primary', fully_paid: 'success', rejected: 'danger', cancelled: 'secondary', pending: 'warning', reversed: 'dark' };
    const label = status === 'rejected' ? 'Disapproved' : String(status || '').replaceAll('_', ' ');
    return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(label)}</span>`;
}

function sourceLabel(sourceType) {
    const labels = {
        cash_advance: 'Cash Advance',
        general_charge: 'General Employee Charge',
        loan: 'Loan',
    };

    return labels[sourceType] || String(sourceType || '').replaceAll('_', ' ');
}

function initTable() {
    accountChargesTable = $('#accountChargesTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        scrollX: false,
        pageLength: 10,
        dom: "<'dt-scroll'tr>",
        language: { emptyTable: 'No employee account charges or loans found.' }
    });
    window.LeaveCreditDataTableFooter?.bind(accountChargesTable);

    $('#accountChargesSearch').on('keyup', function () {
        accountChargesTable.search(this.value).draw();
    });
}

function filters() {
    return {
        status: $('#accountChargeStatus').val(),
        source_type: $('#accountChargeSource').val(),
        date_from: $('#accountChargeDateFrom').val(),
        date_to: $('#accountChargeDateTo').val()
    };
}

function loadRows() {
    $.get(ROUTES.list, filters(), function (response) {
        accountChargesTable.clear();
        (response.data || []).forEach(function (row) {
            accountChargesTable.row.add([
                `${escapeHtml(row.employee_code)} ${escapeHtml(row.employee_name)}`,
                escapeHtml(sourceLabel(row.source_type)),
                escapeHtml(row.deduction_name),
                money(row.approved_amount),
                money(row.paid_amount),
                money(row.remaining_balance),
                money(row.deduction_per_payroll),
                escapeHtml(row.start_period),
                escapeHtml(row.end_period),
                badge(row.status),
                `
                    <div class="d-flex justify-content-end gap-1">
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-primary btn-view-charge"
                            data-id="${row.id}"
                            data-type="${row.record_type || 'account_charge'}"
                            title="View"
                        >
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                `
            ]);
        });
        accountChargesTable.draw();
    });
}

function detailTable(title, rows, columns) {
    const emptyMessage = title.includes('Actual Payroll') ? 'No payroll deduction has been posted yet.' : 'No records found.';
    return `
        <h6 class="fw-semibold mt-3">${title}</h6>
        <div class="table-responsive">
            <table class="table table-sm table-bordered">
                <thead><tr>${columns.map(col => `<th>${col.label}</th>`).join('')}</tr></thead>
                <tbody>
                    ${(rows || []).map(row => `<tr>${columns.map(col => `<td>${escapeHtml(row[col.key] ?? '')}</td>`).join('')}</tr>`).join('') || `<tr><td colspan="${columns.length}" class="text-muted">${emptyMessage}</td></tr>`}
                </tbody>
            </table>
        </div>`;
}

function showCharge(id, type) {
    const route = type === 'loan' && ROUTES.showLoan
        ? ROUTES.showLoan
        : ROUTES.show;

    $.get(route.replace('__ID__', id), function (response) {
        const row = response.data || {};
        $('#accountChargeDetailsBody').html(`
            <div class="row g-3">
                <div class="col-md-3"><small class="text-muted">Employee</small><div class="fw-semibold">${escapeHtml(row.employee_name)}</div></div>
                <div class="col-md-3"><small class="text-muted">Type</small><div class="fw-semibold">${escapeHtml(sourceLabel(row.source_type))}</div></div>
                <div class="col-md-3"><small class="text-muted">Approved</small><div class="fw-semibold">${money(row.approved_amount)}</div></div>
                <div class="col-md-3"><small class="text-muted">Paid</small><div class="fw-semibold">${money(row.paid_amount)}</div></div>
                <div class="col-md-3"><small class="text-muted">Balance</small><div class="fw-semibold">${money(row.remaining_balance)}</div></div>
            </div>
            <div class="small text-muted mt-3">Deduction frequency: ${escapeHtml(row.deduction_frequency_label || 'Legacy')}; schedule: ${escapeHtml(row.start_period || row.start_deduction_date || '')} through ${escapeHtml(row.end_period || '')}.</div>
            ${detailTable('Projected Amortization Plan', row.schedules, [
                { key: 'installment_sequence', label: 'No.' },
                { key: 'period', label: 'Schedule Period' },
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
                { key: 'posted_at', label: 'Posted At' },
                { key: 'reversed_at', label: 'Reversed At' }
            ])}
            ${detailTable('Audit History', row.histories, [
                { key: 'created_at', label: 'Date' },
                { key: 'action', label: 'Action' },
                { key: 'description', label: 'Description' },
                { key: 'actor', label: 'Actor' }
            ])}
        `);
        $('#accountChargeDetailsModal').modal('show');
    });
}

$(function () {
    initTable();
    loadRows();
    $('#accountChargeStatus, #accountChargeSource, #accountChargeDateFrom, #accountChargeDateTo').on('change', loadRows);
    $(document).on('click', '.btn-view-charge', function () {
        showCharge($(this).data('id'), $(this).data('type'));
    });
});
