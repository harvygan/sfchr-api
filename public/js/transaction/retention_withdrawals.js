const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const CSRF = CFG.csrfToken || '';
let retentionWithdrawalsTable = null;

function money(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escapeHtml(value) {
    return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
}

function badge(status) {
    const colors = { pending: 'warning', approved: 'info', rejected: 'danger', released: 'success' };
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

function initTable() {
    retentionWithdrawalsTable = $('#retentionWithdrawalsTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        scrollX: true,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: { emptyTable: 'No retention withdrawal requests found.' }
    });
}

function filters() {
    return {
        status: $('#retentionStatus').val(),
        employee: $('#retentionEmployeeSearch').val(),
        date_from: $('#retentionDateFrom').val(),
        date_to: $('#retentionDateTo').val()
    };
}

function actionButtons(row) {
    const buttons = [`<button type="button" class="btn btn-sm btn-outline-primary btn-view-retention" data-id="${row.id}">View</button>`];

    if (row.status === 'pending') {
        buttons.push(`<button type="button" class="btn btn-sm btn-outline-success btn-approve-retention" data-id="${row.id}">Approve</button>`);
        buttons.push(`<button type="button" class="btn btn-sm btn-outline-danger btn-reject-retention" data-id="${row.id}">Reject</button>`);
    }

    if (row.status === 'approved') {
        buttons.push(`<button type="button" class="btn btn-sm btn-success btn-release-retention" data-id="${row.id}">Release</button>`);
    }

    return `<div class="d-flex justify-content-end gap-1 flex-wrap">${buttons.join('')}</div>`;
}

function loadRows() {
    request({
        method: 'GET',
        url: ROUTES.list,
        data: filters(),
        successCallback: function (response) {
            const summary = response.summary || {};
            $('#retentionPendingCount').text(summary.pending || 0);
            $('#retentionApprovedCount').text(summary.approved || 0);
            $('#retentionReleasedCount').text(summary.released || 0);
            $('#retentionWithdrawnTotal').text(money(summary.withdrawn));

            retentionWithdrawalsTable.clear();
            (response.data || []).forEach(function (row) {
                retentionWithdrawalsTable.row.add([
                    `${escapeHtml(row.employee_code)} ${escapeHtml(row.employee_name)}`,
                    money(row.requested_amount),
                    money(row.current_balance),
                    escapeHtml(row.created_at || ''),
                    badge(row.status),
                    actionButtons(row)
                ]);
            });
            retentionWithdrawalsTable.draw();
        },
        errorCallback: function (xhr) {
            validationError(xhr, 'Failed to load retention withdrawal requests.');
        }
    });
}

function detailTable(title, rows) {
    return `
        <h6 class="fw-semibold mt-3">${title}</h6>
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle">
                <thead><tr><th>Date</th><th>Type</th><th>Amount</th><th>Running Balance</th><th>Remarks</th></tr></thead>
                <tbody>
                    ${(rows || []).map(row => `
                        <tr>
                            <td>${escapeHtml(row.created_at || '')}</td>
                            <td>${escapeHtml(String(row.transaction_type || '').replaceAll('_', ' '))}</td>
                            <td>${money(row.amount)}</td>
                            <td>${money(row.running_balance)}</td>
                            <td>${escapeHtml(row.remarks || '')}</td>
                        </tr>
                    `).join('') || '<tr><td colspan="5" class="text-muted">No records found.</td></tr>'}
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
            $('#retentionDetailsBody').html(`
                <div class="row g-3">
                    <div class="col-md-3"><small class="text-muted">Employee</small><div class="fw-semibold">${escapeHtml(row.employee_name)}</div></div>
                    <div class="col-md-3"><small class="text-muted">Employee Code</small><div class="fw-semibold">${escapeHtml(row.employee_code)}</div></div>
                    <div class="col-md-3"><small class="text-muted">Current Balance</small><div class="fw-semibold">${money(row.current_balance)}</div></div>
                    <div class="col-md-3"><small class="text-muted">Requested</small><div class="fw-semibold">${money(row.requested_amount)}</div></div>
                    <div class="col-md-3"><small class="text-muted">Status</small><div>${badge(row.status)}</div></div>
                    <div class="col-md-3"><small class="text-muted">Approved By</small><div>${escapeHtml(row.approved_by || '')}</div></div>
                    <div class="col-md-3"><small class="text-muted">Released By</small><div>${escapeHtml(row.released_by || '')}</div></div>
                    <div class="col-md-12"><small class="text-muted">Request Reason</small><div>${escapeHtml(row.request_reason || '')}</div></div>
                    <div class="col-md-12"><small class="text-muted">Rejection Reason</small><div>${escapeHtml(row.rejection_reason || '')}</div></div>
                </div>
                ${detailTable('Recent Retention Transactions', row.transactions)}
            `);
            $('#retentionDetailsModal').modal('show');
        },
        errorCallback: function (xhr) {
            validationError(xhr, 'Failed to load retention details.');
        }
    });
}

function postAction(route, successTitle) {
    request({
        method: 'POST',
        url: route,
        successCallback: function (response) {
            Swal.fire(successTitle, response.message || 'Action completed.', 'success');
            loadRows();
        },
        errorCallback: function (xhr) {
            validationError(xhr, 'Unable to complete action.');
        }
    });
}

function initEmployeeSelect() {
    if (!$.fn.select2) {
        return;
    }

    $('#retentionEmployeeSelect').select2({
        dropdownParent: $('#retentionSettingModal'),
        placeholder: 'Search employee...',
        ajax: {
            url: ROUTES.employees,
            dataType: 'json',
            delay: 250,
            data: params => ({ q: params.term || '' }),
            processResults: data => data
        }
    }).on('select2:select', function (event) {
        const row = event.params.data || {};
        $('#retentionDeductionAmount').val(row.deduction_amount || 0);
        $('#retentionSettingStatus').val(row.status || 'inactive');
    });
}

$(function () {
    initTable();
    initEmployeeSelect();
    loadRows();

    $('#retentionStatus, #retentionDateFrom, #retentionDateTo').on('change', loadRows);
    $('#retentionEmployeeSearch').on('keyup', function () {
        clearTimeout(this.searchTimer);
        this.searchTimer = setTimeout(loadRows, 300);
    });

    $(document).on('click', '.btn-view-retention', function () {
        showDetails($(this).data('id'));
    });

    $(document).on('click', '.btn-approve-retention', function () {
        const id = $(this).data('id');
        Swal.fire({ title: 'Approve request?', icon: 'question', showCancelButton: true }).then(result => {
            if (result.isConfirmed) {
                postAction(ROUTES.approve.replace('__ID__', id), 'Approved');
            }
        });
    });

    $(document).on('click', '.btn-release-retention', function () {
        const id = $(this).data('id');
        Swal.fire({ title: 'Mark as released?', text: 'This will deduct the amount from the employee savings balance.', icon: 'warning', showCancelButton: true }).then(result => {
            if (result.isConfirmed) {
                postAction(ROUTES.release.replace('__ID__', id), 'Released');
            }
        });
    });

    $(document).on('click', '.btn-reject-retention', function () {
        $('#rejectRequestId').val($(this).data('id'));
        $('#retentionRejectForm')[0].reset();
        $('#retentionRejectModal').modal('show');
    });

    $('#retentionRejectForm').on('submit', function (event) {
        event.preventDefault();
        const id = $('#rejectRequestId').val();
        request({
            method: 'POST',
            url: ROUTES.reject.replace('__ID__', id),
            data: $(this).serialize(),
            successCallback: function (response) {
                $('#retentionRejectModal').modal('hide');
                Swal.fire('Rejected', response.message || 'Request rejected.', 'success');
                loadRows();
            },
            errorCallback: function (xhr) {
                validationError(xhr, 'Unable to reject request.');
            }
        });
    });

    $('#retentionSettingForm').on('submit', function (event) {
        event.preventDefault();
        request({
            method: 'POST',
            url: ROUTES.saveSetting,
            data: $(this).serialize(),
            successCallback: function (response) {
                $('#retentionSettingModal').modal('hide');
                $('#retentionSettingForm')[0].reset();
                $('#retentionEmployeeSelect').val(null).trigger('change');
                Swal.fire('Saved', response.message || 'Retention setting saved.', 'success');
            },
            errorCallback: function (xhr) {
                validationError(xhr, 'Unable to save retention setting.');
            }
        });
    });
});
