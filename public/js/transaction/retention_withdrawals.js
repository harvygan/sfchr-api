const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const RETENTION_WITHDRAWAL_FILTER_STATE = window.HrmisFilterState?.create(CFG.filterState || {});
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
    const label = status === 'rejected' ? 'Disapproved' : String(status || '').replaceAll('_', ' ');
    return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(label)}</span>`;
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
        searching: false,
        ordering: false,
        autoWidth: false,
        responsive: false,
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        dom: "<'dt-scroll'tr>",
        language: {
            emptyTable: 'No retention withdrawal requests found.',
            info: 'Showing _START_ to _END_ of _TOTAL_ entries',
            infoEmpty: 'Showing 0 to 0 of 0 entries',
            lengthMenu: '_MENU_ entries per page'
        },
        columnDefs: [
            { targets: [1, 2], className: 'text-end' },
            { targets: 4, className: 'text-start' },
            { targets: 5, orderable: false, searchable: false, className: 'text-end' }
        ]
    });

    window.LeaveCreditDataTableFooter?.bind(retentionWithdrawalsTable);
}

function initFilters() {
    if (!window.jQuery || !$.fn || typeof $.fn.select2 !== 'function') return;

    $('#retentionStatus').select2({
        width: '100%',
        minimumResultsForSearch: Infinity,
        dropdownAutoWidth: false,
        allowClear: true,
        placeholder: 'All'
    });
    $('#retentionBranch, #retentionDepartment').select2({
        width: '100%',
        minimumResultsForSearch: Infinity,
        allowClear: true,
        placeholder: function () { return $(this).find('option:first').text(); }
    });
}

function filters() {
    return {
        status: $('#retentionStatus').val(),
        employee: $('#retentionEmployeeSearch').val(),
        date_from: $('#retentionDateFrom').val(),
        date_to: $('#retentionDateTo').val(),
        branch_id: $('#retentionBranch').val() || '',
        department_id: $('#retentionDepartment').val() || ''
    };
}

function saveRetentionWithdrawalFilterState() {
    RETENTION_WITHDRAWAL_FILTER_STATE?.save({
        status: $('#retentionStatus').val() || 'all',
        date_from: $('#retentionDateFrom').val() || '',
        date_to: $('#retentionDateTo').val() || '',
        branch_id: $('#retentionBranch').val() || '',
        department_id: $('#retentionDepartment').val() || ''
    });
}

function restoreRetentionWithdrawalFilterState() {
    const saved = RETENTION_WITHDRAWAL_FILTER_STATE?.load() || {};
    if (saved.date_from !== undefined) $('#retentionDateFrom').val(saved.date_from);
    if (saved.date_to !== undefined) $('#retentionDateTo').val(saved.date_to);
    window.HrmisFilterState?.restoreSelectValue('#retentionStatus', saved.status || 'all');
    window.HrmisFilterState?.restoreSelectValue('#retentionBranch', saved.branch_id);
    window.HrmisFilterState?.restoreSelectValue('#retentionDepartment', saved.department_id);
    $('#retentionStatus, #retentionBranch, #retentionDepartment').trigger('change.select2');
}

function actionButtons(row, inModal = false) {
    const buttons = [`<button type="button" class="btn btn-sm btn-outline-primary retention-action-icon btn-view-retention" data-id="${row.id}" title="View details" aria-label="View details"><i class="bi bi-eye"></i><span class="visually-hidden">View details</span></button>`];
    if (CFG.permissions?.print) {
        buttons.push(`<a class="btn btn-sm btn-outline-secondary retention-action-icon" target="_blank" href="${ROUTES.print.replace('__ID__', row.id)}" title="Print details" aria-label="Print details"><i class="bi bi-printer"></i><span class="visually-hidden">Print details</span></a>`);
    }

    if (!inModal) {
        return `<div class="d-flex justify-content-end gap-1 flex-wrap">${buttons.join('')}</div>`;
    }

    buttons.length = 0;
    if (CFG.permissions?.print) {
        buttons.push(`<a class="btn btn-outline-secondary" target="_blank" href="${ROUTES.print.replace('__ID__', row.id)}"><i class="bi bi-printer me-1"></i> Print</a>`);
    }

    if (row.status === 'pending') {
        buttons.push(`<button type="button" class="btn btn-success btn-approve-retention" data-id="${row.id}"><i class="bi bi-check-circle me-1"></i> Approve</button>`);
        buttons.push(`<button type="button" class="btn btn-outline-danger btn-reject-retention" data-id="${row.id}"><i class="bi bi-x-circle me-1"></i> Disapprove</button>`);
    }

    if (row.status === 'approved') {
        buttons.push(`<button type="button" class="btn btn-success btn-release-retention" data-id="${row.id}"><i class="bi bi-check-circle me-1"></i> Release</button>`);
    }

    buttons.push('<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="bi bi-x-lg me-1"></i> Close</button>');

    return `<div class="retention-request-action-buttons">${buttons.join('')}</div>`;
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
                    actionButtons(row, false)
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
        <section class="retention-request-card retention-request-card--wide">
            <div class="retention-request-card-header">
                <i class="bi bi-clock-history"></i>
                <div>
                    <h6>${escapeHtml(title)}</h6>
                    <p>Recent activity recorded against the employee's retention balance.</p>
                </div>
            </div>
            <div class="retention-request-card-body retention-request-history-body">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 retention-request-history-table">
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
            </div>
        </section>
    `;
}

function detailValue(label, value, className = '') {
    return `
        <div>
            <div class="retention-detail-label">${escapeHtml(label)}</div>
            <div class="retention-detail-value ${className}">${value || '<span class="text-muted">-</span>'}</div>
        </div>
    `;
}

function showDetails(id) {
    request({
        method: 'GET',
        url: ROUTES.show.replace('__ID__', id),
        successCallback: function (response) {
            const row = response.data || {};
            const reason = String(row.request_reason || '').trim();
            const rejectionReason = String(row.rejection_reason || '').trim();
            const departmentApprover = row.department_approver_name || '-';
            const retention = row.retention || {};
            const withdrawalOutcome = String(row.withdrawal_type || 'continue_retention')
                .replaceAll('_', ' ')
                .replace(/\b\w/g, character => character.toUpperCase());
            const schedule = [retention.deduction_start, retention.deduction_end]
                .filter(value => value && value !== '-')
                .join(' to ') || '-';
            $('#retentionDetailsBody').html(`
                <div class="retention-request-overview">
                    <div class="retention-request-person">
                        <div class="retention-request-person-icon"><i class="bi bi-person"></i></div>
                        <div>
                            <div class="retention-request-eyebrow">Employee</div>
                            <div class="retention-request-person-name">${escapeHtml(row.employee_name || '-')}</div>
                            <div class="retention-request-person-meta">${escapeHtml(row.employee_code || '')}${row.department ? ` <span aria-hidden="true">|</span> ${escapeHtml(row.department)}` : ''}</div>
                        </div>
                    </div>
                    <div class="retention-request-overview-amount">
                        <div class="retention-request-eyebrow">Requested amount</div>
                        <strong>PHP ${money(row.requested_amount)}</strong>
                    </div>
                </div>

                <div class="retention-request-panels">
                    <section class="retention-request-card">
                        <div class="retention-request-card-header">
                            <i class="bi bi-file-earmark-text"></i>
                            <div>
                                <h6>Request information</h6>
                                <p>Review the balance and request details.</p>
                            </div>
                        </div>
                        <div class="retention-request-card-body">
                            <div class="retention-request-detail-grid">
                                ${detailValue('Selected retention', escapeHtml(retention.reference || '-'))}
                                ${detailValue('Selected retention balance', `PHP ${money(row.selected_retention_balance ?? row.current_balance_at_request ?? row.current_balance)}`, 'retention-detail-value--amount')}
                                ${detailValue('Balance after approval', `PHP ${money(row.balance_after_approval)}`, 'retention-detail-value--amount')}
                                ${detailValue('Requested at', escapeHtml(row.created_at || '-'))}
                                ${detailValue('Request status', badge(row.status))}
                                ${detailValue('Department', escapeHtml(row.department || '-'))}
                                ${detailValue('Withdrawal outcome', escapeHtml(withdrawalOutcome))}
                            </div>
                            ${reason ? `<div class="retention-request-note"><strong>Reason / remarks</strong><div>${escapeHtml(reason)}</div></div>` : ''}
                            ${rejectionReason ? `<div class="retention-request-note retention-request-note--danger"><strong>Disapproval reason</strong><div>${escapeHtml(rejectionReason)}</div></div>` : ''}
                        </div>
                    </section>

                    <section class="retention-request-card">
                        <div class="retention-request-card-header">
                            <i class="bi bi-person-check"></i>
                            <div>
                                <h6>Approval routing</h6>
                                <p>Track department approval and HR processing.</p>
                            </div>
                        </div>
                        <div class="retention-request-card-body">
                            <div class="retention-request-approval-list">
                                <div class="retention-request-approval-item">${detailValue('Department approver', escapeHtml(departmentApprover))}</div>
                                <div class="retention-request-approval-item">${detailValue('Department status', badge(row.department_approver_status || row.operations_manager_status))}</div>
                                <div class="retention-request-approval-item">${detailValue('Approved by', escapeHtml(row.approved_by || '-'))}</div>
                                <div class="retention-request-approval-item">${detailValue('Released by', escapeHtml(row.released_by || '-'))}</div>
                                <div class="retention-request-approval-item">${detailValue('Coverage', escapeHtml(retention.coverage || '-'))}</div>
                                <div class="retention-request-approval-item">${detailValue('Deduction periods', escapeHtml(retention.periods || '-'))}</div>
                                <div class="retention-request-approval-item">${detailValue('Deduction schedule', escapeHtml(schedule))}</div>
                                ${row.withdrawal_type === 'end_retention' ? `<div class="retention-request-approval-item">${detailValue('Effective retention end', escapeHtml(retention.effective_end || row.effective_retention_end_date || '-'))}</div>` : ''}
                            </div>
                        </div>
                    </section>
                </div>
                ${detailTable('Recent Retention Transactions', row.transactions)}
            `);
            $('#retentionDetailsFooter').html(actionButtons(row, true));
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
            $('#retentionDetailsModal').modal('hide');
            Swal.fire(successTitle, response.message || 'Action completed.', 'success');
            loadRows();
        },
        errorCallback: function (xhr) {
            validationError(xhr, 'Unable to complete action.');
        }
    });
}

$(function () {
    initTable();
    initFilters();
    const defaultDateFrom = $('#retentionDateFrom').val() || '';
    const defaultDateTo = $('#retentionDateTo').val() || '';
    restoreRetentionWithdrawalFilterState();
    loadRows();

    const scheduleLoad = window.HrmisFilterState?.createReloadScheduler
        ? window.HrmisFilterState.createReloadScheduler(function () { saveRetentionWithdrawalFilterState(); loadRows(); })
        : function () { saveRetentionWithdrawalFilterState(); loadRows(); };
    $('#retentionStatus, #retentionDateFrom, #retentionDateTo, #retentionBranch, #retentionDepartment').on('change', scheduleLoad);
    $('#retentionStatus, #retentionBranch, #retentionDepartment').on('select2:clear', function () {
        $(this).val(this.id === 'retentionStatus' ? 'all' : '').trigger('change.select2');
        scheduleLoad();
    });
    $('#retentionResetFilters').on('click', function () {
        $('#retentionStatus').val('all');
        $('#retentionDateFrom').val(defaultDateFrom);
        $('#retentionDateTo').val(defaultDateTo);
        $('#retentionBranch, #retentionDepartment').val('');
        $('#retentionStatus, #retentionBranch, #retentionDepartment').trigger('change.select2');
        RETENTION_WITHDRAWAL_FILTER_STATE?.clear();
        scheduleLoad();
    });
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
                $('#retentionDetailsModal').modal('hide');
                Swal.fire('Disapproved', response.message || 'Request disapproved.', 'success');
                loadRows();
            },
            errorCallback: function (xhr) {
                validationError(xhr, 'Unable to disapprove request.');
            }
        });
    });

});
