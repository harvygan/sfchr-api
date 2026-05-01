const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const CSRF = CFG.csrfToken || '';
let retentionTransactionsTable = null;
let retentionWithdrawalsTable = null;

function money(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escapeHtml(value) {
    return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
}

function badge(status) {
    const colors = { pending: 'warning', approved: 'info', rejected: 'danger', released: 'success', active: 'success', inactive: 'secondary' };
    return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(String(status || '').replaceAll('_', ' '))}</span>`;
}

function request(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
    }

    return $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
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

function initTables() {
    retentionTransactionsTable = $('#retentionTransactionsTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        scrollX: true,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: { emptyTable: 'No retention transactions found.' }
    });

    retentionWithdrawalsTable = $('#retentionWithdrawalsTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        scrollX: true,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: { emptyTable: 'No withdrawal requests found.' }
    });
}

function loadSummary() {
    request({
        method: 'GET',
        url: ROUTES.summary,
        successCallback: function (response) {
            const row = response.data || {};
            $('#retentionBalance').text(money(row.balance));
            $('#retentionDeduction').text(money(row.deduction_amount));
            $('#retentionPending').text(row.pending_requests || 0);
            $('#retentionWithdrawn').text(money(row.total_withdrawn));
            $('#retentionSettingStatus').replaceWith(badge(row.deduction_status || 'inactive').replace('<span', '<span id="retentionSettingStatus"'));
        }
    });
}

function loadTransactions() {
    request({
        method: 'GET',
        url: ROUTES.transactions,
        successCallback: function (response) {
            retentionTransactionsTable.clear();
            (response.data || []).forEach(function (row) {
                retentionTransactionsTable.row.add([
                    escapeHtml(row.created_at || ''),
                    escapeHtml(String(row.transaction_type || '').replaceAll('_', ' ')),
                    money(row.amount),
                    money(row.running_balance),
                    escapeHtml(row.remarks || '')
                ]);
            });
            retentionTransactionsTable.draw();
        }
    });
}

function loadWithdrawals() {
    request({
        method: 'GET',
        url: ROUTES.withdrawals,
        successCallback: function (response) {
            retentionWithdrawalsTable.clear();
            (response.data || []).forEach(function (row) {
                retentionWithdrawalsTable.row.add([
                    escapeHtml(row.created_at || ''),
                    money(row.requested_amount),
                    money(row.current_balance_at_request),
                    badge(row.status),
                    escapeHtml(row.request_reason || ''),
                    escapeHtml(row.rejection_reason || '')
                ]);
            });
            retentionWithdrawalsTable.draw();
        }
    });
}

function reloadAll() {
    loadSummary();
    loadTransactions();
    loadWithdrawals();
}

$(function () {
    initTables();
    reloadAll();

    $('#retentionWithdrawalForm').on('submit', function (event) {
        event.preventDefault();

        request({
            method: 'POST',
            url: ROUTES.storeWithdrawal,
            data: $(this).serialize(),
            successCallback: function (response) {
                $('#retentionWithdrawalModal').modal('hide');
                $('#retentionWithdrawalForm')[0].reset();
                Swal.fire('Saved', response.message || 'Withdrawal request submitted.', 'success');
                reloadAll();
            },
            errorCallback: function (xhr) {
                validationError(xhr, 'Unable to submit retention withdrawal request.');
            }
        });
    });
});
