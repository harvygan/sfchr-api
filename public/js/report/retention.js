const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
let retentionReportTable = null;

function money(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escapeHtml(value) {
    return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
}

function badge(status) {
    const colors = { active: 'success', inactive: 'secondary' };
    return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(String(status || '').replaceAll('_', ' '))}</span>`;
}

function initTable() {
    retentionReportTable = $('#retentionReportTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        scrollX: true,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: { emptyTable: 'No retention savings records found.' }
    });

    $('#retentionReportSearch').on('keyup', function () {
        retentionReportTable.search(this.value).draw();
        clearTimeout(this.searchTimer);
        this.searchTimer = setTimeout(loadRows, 300);
    });
}

function filters() {
    return {
        status: $('#retentionReportStatus').val(),
        employee: $('#retentionReportSearch').val()
    };
}

function loadRows() {
    $.get(ROUTES.list, filters(), function (response) {
        const summary = response.summary || {};
        $('#activeRetentionEmployees').text(summary.active_employees || 0);
        $('#totalRetentionBalance').text(money(summary.total_balance));
        $('#totalRetentionSaved').text(money(summary.total_saved));
        $('#totalRetentionWithdrawn').text(money(summary.total_withdrawn));

        retentionReportTable.clear();
        (response.data || []).forEach(function (row) {
            retentionReportTable.row.add([
                `${escapeHtml(row.employee_code)} ${escapeHtml(row.employee_name)}`,
                money(row.deduction_amount),
                money(row.total_saved),
                money(row.total_withdrawn),
                money(row.current_balance),
                badge(row.status),
                escapeHtml(row.started_at || ''),
                `<div class="text-end"><button type="button" class="btn btn-sm btn-outline-primary btn-view-retention-transactions" data-id="${row.employee_id}">View</button></div>`
            ]);
        });
        retentionReportTable.draw();
    });
}

function showTransactions(employeeId) {
    $.get(ROUTES.transactions.replace('__ID__', employeeId), function (response) {
        const rows = response.data || [];
        $('#retentionReportDetailsBody').html(`
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle">
                    <thead><tr><th>Date</th><th>Type</th><th>Amount</th><th>Running Balance</th><th>Remarks</th></tr></thead>
                    <tbody>
                        ${rows.map(row => `
                            <tr>
                                <td>${escapeHtml(row.created_at || '')}</td>
                                <td>${escapeHtml(String(row.transaction_type || '').replaceAll('_', ' '))}</td>
                                <td>${money(row.amount)}</td>
                                <td>${money(row.running_balance)}</td>
                                <td>${escapeHtml(row.remarks || '')}</td>
                            </tr>
                        `).join('') || '<tr><td colspan="5" class="text-muted">No transactions found.</td></tr>'}
                    </tbody>
                </table>
            </div>
        `);
        $('#retentionReportDetailsModal').modal('show');
    });
}

$(function () {
    initTable();
    loadRows();

    $('#retentionReportStatus').on('change', loadRows);
    $(document).on('click', '.btn-view-retention-transactions', function () {
        showTransactions($(this).data('id'));
    });
});
