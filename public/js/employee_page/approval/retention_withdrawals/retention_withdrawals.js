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
                : 'warning';
        const label = normalized === 'rejected' ? 'Disapproved' : readable(status || '-');

        return `<span class="badge bg-${color}">${escapeHtml(label)}</span>`;
    }

    function detailInfo(label, value, html = false, wide = false) {
        const renderedValue = html
            ? value
            : escapeHtml(displayValue(value));

        return `
            <div class="retention-withdrawal-detail-info-item${wide ? ' retention-withdrawal-detail-info-item--wide' : ''}">
                <div class="retention-withdrawal-detail-info-label">${escapeHtml(label)}</div>
                <div class="retention-withdrawal-detail-info-value">${renderedValue}</div>
            </div>
        `;
    }

    function detailCard(title, subtitle, icon, body, wide = false) {
        return `
            <section class="retention-withdrawal-detail-card${wide ? ' retention-withdrawal-detail-card--wide' : ''}">
                <div class="retention-withdrawal-detail-card-header">
                    <span class="retention-withdrawal-detail-card-icon"><i class="fas ${escapeHtml(icon)}" aria-hidden="true"></i></span>
                    <div>
                        <h6 class="retention-withdrawal-detail-card-title">${escapeHtml(title)}</h6>
                        <small class="retention-withdrawal-detail-card-subtitle">${escapeHtml(subtitle)}</small>
                    </div>
                </div>
                <div class="retention-withdrawal-detail-card-body">${body}</div>
            </section>
        `;
    }

    function actionButtons(row, inModal = false) {
        if (!inModal) {
            return `<button type="button" class="btn btn-sm btn-outline-primary withdrawal-review" data-id="${escapeHtml(row.id)}"><i class="fas fa-eye me-1" aria-hidden="true"></i>View</button>`;
        }

        const buttons = [];
        if (row.can_approve && config.permissions.approve) {
            buttons.push(`<button type="button" class="btn btn-success withdrawal-approve" data-id="${escapeHtml(row.id)}"><i class="fas fa-check-circle me-1" aria-hidden="true"></i>Approve</button>`);
        }
        if (row.can_reject && config.permissions.reject) {
            buttons.push(`<button type="button" class="btn btn-outline-danger withdrawal-reject" data-id="${escapeHtml(row.id)}"><i class="fas fa-times-circle me-1" aria-hidden="true"></i>Disapprove</button>`);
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
        dom: "<'dt-scroll't><'dt-bottom'lip>",
        language: {
            emptyTable: 'No retention withdrawal requests found.'
        }
    });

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
        const withdrawalType = readable(row.withdrawal_type);
        const managerStatus = row.operations_manager_status || row.status;

        $('#retentionWithdrawalManagerDetailsBody').html(`
            <div class="retention-withdrawal-detail-hero">
                <div class="retention-withdrawal-detail-person">
                    <div class="retention-withdrawal-detail-avatar">
                        <i class="fas fa-user" aria-hidden="true"></i>
                    </div>
                    <div>
                        <div class="retention-withdrawal-detail-eyebrow">Retention Withdrawal Request</div>
                        <div class="retention-withdrawal-detail-person-name">${escapeHtml(employeeName)}</div>
                        <div class="retention-withdrawal-detail-person-meta">Review the requested withdrawal and retention schedule.</div>
                    </div>
                </div>
                <div class="retention-withdrawal-detail-status">
                    ${statusBadge(managerStatus)}
                    <small>Operations manager review</small>
                </div>
            </div>

            <div class="retention-withdrawal-detail-panels">
                ${detailCard('Withdrawal details', 'Amount and approval information.', 'fa-hand-holding-usd', `
                    <div class="retention-withdrawal-detail-info-grid">
                        ${detailInfo('Employee', row.employee_name)}
                        ${detailInfo('Withdrawal amount', money(row.requested_amount))}
                        ${detailInfo('Withdrawal type', withdrawalType)}
                        ${detailInfo('Requested at', row.created_at)}
                        ${detailInfo('Request status', statusBadge(managerStatus), true)}
                    </div>
                `)}

                ${detailCard('Retention schedule', 'Schedule captured when the withdrawal was filed.', 'fa-calendar-alt', `
                    <div class="retention-withdrawal-detail-info-grid">
                        ${detailInfo('Deduction start', row.deduction_start_label || row.deduction_start_date)}
                        ${detailInfo('Deduction end', row.deduction_end_label || row.deduction_end_date)}
                        ${detailInfo('Effective retention end', row.effective_retention_end_date)}
                    </div>
                `)}
            </div>

            ${detailCard('Reason / remarks', 'Information supplied with the withdrawal request.', 'fa-comment-alt', `
                <p class="retention-withdrawal-detail-note">${escapeHtml(displayValue(row.request_reason))}</p>
            `, true)}
        `);

        $('#retentionWithdrawalManagerDetailsFooter').html(`
            ${actionButtons(row, true)}
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                <i class="fas fa-times me-1" aria-hidden="true"></i>Close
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

    $(document).on('click', '.withdrawal-approve', function () {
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

    $(document).on('click', '.withdrawal-reject', function () {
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
