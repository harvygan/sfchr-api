const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const CSRF = CFG.csrfToken || '';
let retentionApprovalsTable = null;
let selectedRequest = null;

function money(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escapeHtml(value) {
    return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
}

function badge(status) {
    const colors = { pending: 'warning', approved: 'info', rejected: 'danger', cancelled: 'secondary', completed: 'success' };
    const label = status === 'rejected' ? 'Disapproved' : String(status || '').replaceAll('_', ' ');
    return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(label)}</span>`;
}

function monthName(month) {
    const names = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    return names[Number(month || 0)] || '-';
}

function payPeriodLabel(period) {
    const value = Number(period || 0);
    if (value >= 4 && value <= 8) {
        return `${value - 3}${value - 3 === 1 ? 'st' : value - 3 === 2 ? 'nd' : value - 3 === 3 ? 'rd' : 'th'} Week`;
    }

    return value === 1 ? '15th Payroll' : value === 2 ? '30th Payroll' : '-';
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
        error: options.errorCallback,
        complete: options.complete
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
    retentionApprovalsTable = $('#retentionApprovalsTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        scrollX: true,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: { emptyTable: 'No retention authorization requests found.' }
    });

    $('#retentionApprovalSearch').on('keyup', function () {
        retentionApprovalsTable.search(this.value).draw();
    });
}

function actionButtons(row) {
    const buttons = [`<button type="button" class="btn btn-sm btn-outline-primary btn-view-retention-approval" data-id="${row.id}">Review</button>`];

    buttons.push(`<a class="btn btn-sm btn-outline-secondary" href="${ROUTES.print.replace('__ID__', row.id)}" target="_blank" rel="noopener">Print</a>`);

    if (row.can_approve) {
        buttons.push(`<button type="button" class="btn btn-sm btn-outline-success btn-open-approve-retention" data-id="${row.id}">Authorize Deduction</button>`);
    }

    if (row.can_reject) {
        buttons.push(`<button type="button" class="btn btn-sm btn-outline-danger btn-open-reject-retention" data-id="${row.id}">Decline / Disagree</button>`);
    }

    return `<div class="d-flex justify-content-end gap-1 flex-wrap">${buttons.join('')}</div>`;
}

function loadRows() {
    request({
        method: 'GET',
        url: ROUTES.list,
        data: { status: $('#retentionApprovalStatus').val() || 'all' },
        successCallback: function (response) {
            retentionApprovalsTable.clear();
            (response.data || []).forEach(function (row) {
                retentionApprovalsTable.row.add([
                    escapeHtml(row.reference_no || ''),
                    escapeHtml(row.deduction_display),
                    badge(row.status),
                    escapeHtml(row.created_at || ''),
                    escapeHtml(row.requested_by || ''),
                    actionButtons(row)
                ]);
            });
            retentionApprovalsTable.draw();
        },
        errorCallback: function (xhr) {
            validationError(xhr, 'Failed to load retention authorization requests.');
        }
    });
}

function detailBlock(title, items) {
    return `
        <div class="approval-panel mb-3">
            <h6 class="fw-semibold mb-3">${escapeHtml(title)}</h6>
            <div class="row g-3">
                ${items.map(item => `
                    <div class="col-md-${item.w || 4}">
                        <small class="text-muted">${escapeHtml(item.label)}</small>
                        <div class="fw-semibold">${item.html ? item.value : escapeHtml(item.value || '-')}</div>
                    </div>
                `).join('')}
            </div>
        </div>
    `;
}

function historyTable(rows) {
    return `
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle">
                <thead class="table-light">
                    <tr><th>Date</th><th>Action</th><th>Description</th><th>Actor</th></tr>
                </thead>
                <tbody>
                    ${(rows || []).map(row => `
                        <tr>
                            <td>${escapeHtml(row.created_at || '')}</td>
                            <td>${escapeHtml(row.action || '')}</td>
                            <td>${escapeHtml(row.description || '')}</td>
                            <td>${escapeHtml(row.actor || '')}</td>
                        </tr>
                    `).join('') || '<tr><td colspan="4" class="text-muted">No history records found.</td></tr>'}
                </tbody>
            </table>
        </div>
    `;
}

function renderDetails(row) {
    const snapshots = row.snapshots || {};
    const approval = row.approval || {};
    const setting = row.setting || {};

    $('#retentionApprovalDetailsBody').html(`
        ${detailBlock('Request Summary', [
            { label: 'Reference No.', value: row.reference_no },
            { label: 'Request Date', value: row.created_at },
            { label: 'Status', value: badge(row.status), html: true },
            { label: 'Requested By', value: row.requested_by },
            { label: 'Deduction', value: row.deduction_display },
            { label: 'Total Amount', value: row.total_amount ? money(row.total_amount) : 'Open-ended' },
            { label: 'Payment Schedule', value: row.payment_schedule || 'Every payroll period' },
            { label: 'Coverage', value: row.coverage_label || '-' },
            { label: 'Deduction Weeks', value: row.deduction_weeks || row.deduction_period_label || '-' },
            { label: 'Start Period', value: row.deduction_start_label || `${monthName(row.start_month)} ${row.start_year || '-'} / ${payPeriodLabel(row.start_pay_period)}` },
            { label: 'End Period', value: row.deduction_end_label || '-' }
        ])}
        ${detailBlock('Employee Information Snapshot', [
            { label: 'Employee Name', value: snapshots.employee_name },
            { label: 'Employee Code', value: snapshots.employee_code },
            { label: 'Department', value: snapshots.department },
            { label: 'Position', value: snapshots.position },
            { label: 'Date Hired', value: snapshots.date_hired },
            { label: 'Company', value: snapshots.company_name },
            { label: 'Noted By', value: snapshots.noted_by },
            { label: 'Operations Manager', value: snapshots.operations_manager }
        ])}
        ${detailBlock('Purpose / Details', [
            { label: 'Purpose', value: row.purpose, w: 12 },
            { label: 'Mode of Payment', value: String(row.mode_of_payment || '').replaceAll('_', ' ') },
            { label: 'Deduction Type', value: String(row.deduction_type || '').replaceAll('_', ' ') },
            { label: 'Payroll Setting', value: setting.id ? `#${setting.id} - ${setting.status}` : 'Not yet active' },
            { label: 'Approved At', value: approval.approved_at },
            { label: 'Disapproved At', value: approval.rejected_at },
            { label: 'Disapproval Reason', value: approval.rejection_reason, w: 12 }
        ])}
        <div class="approval-statement mb-3">
            <strong>Authorization Statement</strong>
            <div class="mt-2">${escapeHtml(row.approval_statement || '')}</div>
        </div>
        <div class="approval-panel">
            <h6 class="fw-semibold mb-3">Audit History</h6>
            ${historyTable(row.histories)}
        </div>
    `);

    const footerButtons = ['<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>'];
    if (row.can_approve) {
        footerButtons.unshift(`<button type="button" class="btn btn-success btn-open-approve-retention" data-id="${row.id}">Authorize Deduction</button>`);
    }
    if (row.can_reject) {
        footerButtons.unshift(`<button type="button" class="btn btn-outline-danger btn-open-reject-retention" data-id="${row.id}">Decline / Disagree</button>`);
    }
    $('#retentionApprovalDetailsFooter').html(footerButtons.join(''));
}

function loadDetails(id, callback) {
    request({
        method: 'GET',
        url: ROUTES.show.replace('__ID__', id),
        successCallback: function (response) {
            selectedRequest = response.data || {};
            if (typeof callback === 'function') {
                callback(selectedRequest);
            }
        },
        errorCallback: function (xhr) {
            validationError(xhr, 'Failed to load retention request details.');
        }
    });
}

function showDetails(id) {
    loadDetails(id, function (row) {
        renderDetails(row);
        $('#retentionApprovalDetailsModal').modal('show');
    });
}

function openApprove(id) {
    loadDetails(id, function (row) {
        $('#approveRequestId').val(row.id);
        $('#approvalPurpose').val(row.purpose || '');
        $('#approvalConfirmed').prop('checked', false);
        $('#approvalStatementText').text(row.approval_statement || '');
        $('#retentionApproveModal').modal('show');
    });
}

function openReject(id) {
    $('#rejectRequestId').val(id);
    $('#retentionRejectForm')[0].reset();
    $('#retentionRejectModal').modal('show');
}

$(function () {
    initTable();
    loadRows();

    $('#retentionApprovalStatus').on('change', loadRows);

    $(document).on('click', '.btn-view-retention-approval', function () {
        showDetails($(this).data('id'));
    });

    $(document).on('click', '.btn-open-approve-retention', function () {
        openApprove($(this).data('id'));
    });

    $(document).on('click', '.btn-open-reject-retention', function () {
        openReject($(this).data('id'));
    });

    $('#retentionApproveForm').on('submit', function (event) {
        event.preventDefault();
        const id = $('#approveRequestId').val();
        const button = $('#btnSubmitApproval');
        button.prop('disabled', true).text('Authorizing...');

        request({
            method: 'POST',
            url: ROUTES.approve.replace('__ID__', id),
            data: $(this).serialize(),
            successCallback: function (response) {
                $('#retentionApproveModal').modal('hide');
                $('#retentionApprovalDetailsModal').modal('hide');
                Swal.fire('Authorized', response.message || 'Retention authorization recorded.', 'success');
                loadRows();
            },
            errorCallback: function (xhr) {
                validationError(xhr, 'Unable to authorize this deduction.');
            },
            complete: function () {
                button.prop('disabled', false).text('Authorize Deduction');
            }
        });
    });

    $('#retentionRejectForm').on('submit', function (event) {
        event.preventDefault();
        const id = $('#rejectRequestId').val();
        const button = $('#btnSubmitRejection');
        button.prop('disabled', true).text('Submitting...');

        request({
            method: 'POST',
            url: ROUTES.reject.replace('__ID__', id),
            data: $(this).serialize(),
            successCallback: function (response) {
                $('#retentionRejectModal').modal('hide');
                $('#retentionApprovalDetailsModal').modal('hide');
                Swal.fire('Declined', response.message || 'Retention authorization declined.', 'success');
                loadRows();
            },
            errorCallback: function (xhr) {
                validationError(xhr, 'Unable to decline this authorization.');
            },
            complete: function () {
                button.prop('disabled', false).text('Decline / Disagree');
            }
        });
    });
});
