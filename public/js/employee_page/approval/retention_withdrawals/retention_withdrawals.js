$(function () {
    const config = window.retentionWithdrawalManagerConfig;
    const replaceId = (url, id) => url.replace('__ID__', id);
    const escapeHtml = value => $('<div>').text(value ?? '').html();
    const money = value => Number(value || 0).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });

    function readable(value) {
        return String(value || '')
            .replaceAll('_', ' ')
            .replace(/\b\w/g, character => character.toUpperCase());
    }

    function displayValue(value) {
        return value === null || value === undefined || String(value).trim() === ''
            ? '-'
            : value;
    }

    function statusBadge(status) {
        const normalized = String(status || '').toLowerCase();
        const color = normalized === 'approved'
            ? 'success'
            : normalized === 'rejected'
                ? 'danger'
                : 'warning text-dark';
        const label = normalized === 'rejected' ? 'Disapproved' : readable(status || '-');

        return `<span class="badge rounded-pill bg-${color}">${escapeHtml(label)}</span>`;
    }

    function detail(label, value) {
        return `<div class="vale-detail-item"><div class="vale-detail-label">${escapeHtml(label)}</div><div class="vale-detail-value">${value}</div></div>`;
    }

    function cardHeader(icon, title, subtitle) {
        return `<div class="vale-request-card-header"><i class="bi ${icon}"></i><div><h6>${escapeHtml(title)}</h6><p>${escapeHtml(subtitle)}</p></div></div>`;
    }

    function actionButtons(row, inModal = false) {
        if (!inModal) {
            return `<button type="button" class="btn btn-sm btn-outline-primary withdrawal-review" data-id="${escapeHtml(row.id)}"><i class="fas fa-eye me-1" aria-hidden="true"></i>View</button>`;
        }

        const buttons = [];
        if (row.can_reject && config.permissions.reject) {
            buttons.push(`<button type="button" class="btn btn-outline-danger approval-decision-btn approval-decision-disapprove reject-withdrawal" data-id="${escapeHtml(row.id)}"><i class="fas fa-ban" aria-hidden="true"></i> Disapprove</button>`);
        }
        if (row.can_approve && config.permissions.approve) {
            buttons.push(`<button type="button" class="btn btn-success approval-decision-btn approval-decision-approve approve-withdrawal" data-id="${escapeHtml(row.id)}"><i class="fas fa-check" aria-hidden="true"></i> Approve</button>`);
        }

        return buttons.join(' ');
    }

    const statusSelect = $('#retentionWithdrawalManagerStatus');
    if ($.fn.select2 && !statusSelect.hasClass('select2-hidden-accessible')) {
        statusSelect.select2({
            width: '100%',
            minimumResultsForSearch: Infinity
        });
    }

    const table = $('#retentionWithdrawalManagerTable').DataTable({
        pageLength: 10,
        dom: "<'dt-scroll'tr>",
        language: {
            emptyTable: 'No retention withdrawal requests found.'
        }
    });
    window.LeaveCreditDataTableFooter?.bind(table);

    function load() {
        $.get(config.routes.list, { status: statusSelect.val() })
            .done(response => {
                table.clear();
                (response.data || []).forEach(row => {
                    table.row.add([
                        escapeHtml(row.employee_name),
                        money(row.requested_amount),
                        escapeHtml(readable(row.withdrawal_type)),
                        escapeHtml(row.created_at),
                        statusBadge(row.operations_manager_status),
                        actionButtons(row)
                    ]);
                });
                table.draw();
            });
    }

    function renderDetails(row) {
        const employeeName = displayValue(row.employee_name);
        const department = displayValue(row.department);
        const managerStatus = row.operations_manager_status || row.status;
        const requestReason = String(row.request_reason || '').trim();
        const departmentApprover = displayValue(row.department_approver_name);
        const retention = row.retention || {};
        const withdrawalOutcome = readable(row.withdrawal_type || 'continue_retention');
        const schedule = [retention.deduction_start, retention.deduction_end]
            .filter(value => value && value !== '-')
            .join(' to ') || '-';

        $('#retentionWithdrawalManagerDetailsBody').html(`
            <div class="vale-request-overview">
                <div class="vale-request-person">
                    <div class="vale-request-person-icon"><i class="bi bi-person"></i></div>
                    <div>
                        <div class="vale-request-eyebrow">Employee</div>
                        <div class="vale-request-person-name">${escapeHtml(employeeName)}</div>
                        <div class="vale-request-person-meta">Retention withdrawal request #${escapeHtml(row.id)}</div>
                    </div>
                </div>
                <div class="vale-request-overview-amount">
                    <div class="vale-request-eyebrow">Requested amount</div>
                    <strong>PHP ${money(row.requested_amount)}</strong>
                </div>
            </div>

            <div class="vale-request-panels">
                <section class="vale-request-card">
                    ${cardHeader('bi-file-earmark-text', 'Request information', 'Details submitted by the employee.')}
                        <div class="vale-request-card-body">
                            <div class="vale-request-detail-grid">
                                ${detail('Department', escapeHtml(department))}
                                ${detail('Selected retention', escapeHtml(displayValue(retention.reference)))}
                                ${detail('Selected retention balance', `PHP ${money(row.selected_retention_balance ?? row.current_balance_at_request)}`)}
                                ${detail('Balance after approval', `PHP ${money(row.balance_after_approval)}`)}
                                ${detail('Requested at', escapeHtml(row.created_at || '-'))}
                                ${detail('Withdrawal outcome', escapeHtml(withdrawalOutcome))}
                        </div>
                        ${requestReason ? `<div class="vale-request-note"><strong>Reason / remarks:</strong> ${escapeHtml(requestReason)}</div>` : ''}
                    </div>
                </section>

                <section class="vale-request-card">
                    ${cardHeader('bi-person-check', 'Approval routing', 'Confirm the request before forwarding it.')}
                    <div class="vale-request-card-body">
                        <div class="vale-request-approval-list">
                            <div class="vale-request-approval-item">
                                <div class="vale-detail-label">Request status</div>
                                <div class="vale-detail-value">${statusBadge(managerStatus)}</div>
                            </div>
                            <div class="vale-request-approval-item">
                                <div class="vale-detail-label">Department approver</div>
                                <div class="vale-detail-value">${escapeHtml(departmentApprover)}</div>
                            </div>
                            <div class="vale-request-approval-item">
                                <div class="vale-detail-label">Coverage</div>
                                <div class="vale-detail-value">${escapeHtml(displayValue(retention.coverage))}</div>
                            </div>
                            <div class="vale-request-approval-item">
                                <div class="vale-detail-label">Deduction periods</div>
                                <div class="vale-detail-value">${escapeHtml(displayValue(retention.periods))}</div>
                            </div>
                            <div class="vale-request-approval-item">
                                <div class="vale-detail-label">Deduction schedule</div>
                                <div class="vale-detail-value">${escapeHtml(schedule)}</div>
                            </div>
                            ${row.withdrawal_type === 'end_retention' ? `
                                <div class="vale-request-approval-item">
                                    <div class="vale-detail-label">Effective retention end</div>
                                    <div class="vale-detail-value">${escapeHtml(displayValue(retention.effective_end || row.effective_retention_end_date))}</div>
                                </div>
                            ` : ''}
                        </div>
                    </div>
                </section>
            </div>
        `);

        $('#retentionWithdrawalManagerDetailsFooter').html(`
            ${actionButtons(row, true)}
            <button type="button" class="btn btn-outline-secondary approval-decision-btn approval-decision-close" data-bs-dismiss="modal">
                <i class="fas fa-times" aria-hidden="true"></i> Close
            </button>
        `);
    }

    $(document).on('click', '.withdrawal-review', function () {
        $.get(replaceId(config.routes.show, $(this).data('id')))
            .done(response => {
                renderDetails(response.data || {});
                $('#retentionWithdrawalManagerDetailsModal').modal('show');
            });
    });

    $(document).on('click', '.approve-withdrawal', function () {
        const id = $(this).data('id');
        Swal.fire({
            title: 'Approve withdrawal request?',
            text: 'This forwards the request to HR/Payroll.',
            icon: 'warning',
            showCancelButton: true
        }).then(result => {
            if (!result.isConfirmed) return;

            $.post(replaceId(config.routes.approve, id), { _token: config.csrfToken })
                .done(response => {
                    Swal.fire('Approved', response.message, 'success');
                    $('#retentionWithdrawalManagerDetailsModal').modal('hide');
                    load();
                });
        });
    });

    $(document).on('click', '.reject-withdrawal', function () {
        $('#retentionWithdrawalManagerRejectId').val($(this).data('id'));
        $('#retentionWithdrawalManagerRejectReason').val('');
        $('#retentionWithdrawalManagerRejectModal').modal('show');
    });

    $('#retentionWithdrawalManagerRejectForm').on('submit', function (event) {
        event.preventDefault();

        $.post(
            replaceId(config.routes.reject, $('#retentionWithdrawalManagerRejectId').val()),
            $(this).serialize()
        ).done(response => {
            Swal.fire('Disapproved', response.message, 'success');
            $('.modal').modal('hide');
            load();
        });
    });

    statusSelect.on('change', load);
    $('#retentionWithdrawalManagerSearch').on('input', function () {
        table.search(this.value).draw();
    });

    load();
});
