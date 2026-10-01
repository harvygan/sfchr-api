$(function () {
    const config = window.valeManagerConfig;

    if ($.fn.select2) {
        $('#valeManagerStatus').select2({
            width: '100%',
            minimumResultsForSearch: Infinity
        });
    }

    const table = $('#valeManagerTable').DataTable({
        pageLength: 10,
        dom: "<'dt-scroll'tr>",
        language: { emptyTable: 'No Cash Advance requests found.' }
    });
    window.LeaveCreditDataTableFooter?.bind(table);

    const route = (url, id) => url.replace('__ID__', id);
    const money = value => Number(value || 0).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
    const escapeHtml = value => $('<div>').text(value ?? '').html();

    function statusBadge(status) {
        const value = String(status || 'pending').toLowerCase();
        const color = value === 'approved' ? 'success' : value === 'rejected' ? 'danger' : 'warning text-dark';
        const label = value === 'rejected' ? 'Disapproved' : value.charAt(0).toUpperCase() + value.slice(1);
        return `<span class="badge rounded-pill bg-${color}">${escapeHtml(label)}</span>`;
    }

    function actions(row, inModal) {
        if (!inModal) {
            return `<button class="btn btn-sm btn-outline-primary view-vale" data-id="${row.id}"><i class="bi bi-eye me-1"></i> View</button>`;
        }

        const buttons = [];
        if (row.can_reject && config.permissions.reject) {
            buttons.push(`<button class="btn btn-outline-danger approval-decision-btn approval-decision-disapprove reject-vale" data-id="${row.id}"><i class="fas fa-ban" aria-hidden="true"></i> Disapprove</button>`);
        }
        if (row.can_approve && config.permissions.approve) {
            buttons.push(`<button class="btn btn-success approval-decision-btn approval-decision-approve approve-vale" data-id="${row.id}"><i class="fas fa-check" aria-hidden="true"></i> Approve</button>`);
        }
        return buttons.join(' ');
    }

    function detail(label, value, className = '') {
        return `<div class="vale-detail-item ${className}"><div class="vale-detail-label">${escapeHtml(label)}</div><div class="vale-detail-value">${value}</div></div>`;
    }

    function cardHeader(icon, title, subtitle) {
        return `<div class="vale-request-card-header"><i class="bi ${icon}"></i><div><h6>${escapeHtml(title)}</h6><p>${escapeHtml(subtitle)}</p></div></div>`;
    }

    function renderDetails(row) {
        const purpose = escapeHtml(row.purpose_name_snapshot || row.purpose || '-');
        const payableTerm = escapeHtml(row.payable_term_months ? `${row.payable_term_months} months` : row.preferred_terms || 'Legacy');
        const authorization = row.authorized_for_deduction
            ? '<span class="badge rounded-pill bg-success">Confirmed</span>'
            : '<span class="badge rounded-pill bg-secondary">Not confirmed</span>';
        const purposeNote = row.purpose_specify
            ? `<div class="vale-request-note"><strong>Purpose details:</strong> ${escapeHtml(row.purpose_specify)}</div>`
            : '';

        return `
            <div class="vale-request-overview">
                <div class="vale-request-person">
                    <div class="vale-request-person-icon"><i class="bi bi-person"></i></div>
                    <div>
                        <div class="vale-request-eyebrow">Employee</div>
                        <div class="vale-request-person-name">${escapeHtml(row.employee_name || '-')}</div>
                        <div class="vale-request-person-meta">Cash advance request #${escapeHtml(row.id)}</div>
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
                            ${detail('Purpose', purpose)}
                            ${detail('Payable term', payableTerm)}
                            ${detail('Requested at', escapeHtml(row.requested_at || '-'))}
                            ${detail('Filing status', statusBadge(row.filing_gate_status || 'actionable'))}
                            ${detail('Cash Advance Letter', row.has_cash_advance_letter && row.cash_advance_letter_url ? `<a href="${escapeHtml(row.cash_advance_letter_url)}" target="_blank" rel="noopener">View / Download</a>` : '-')}
                        </div>
                        ${purposeNote}
                    </div>
                </section>

                <section class="vale-request-card">
                    ${cardHeader('bi-person-check', 'Approval routing', 'Confirm the request before forwarding it.')}
                    <div class="vale-request-card-body">
                        <div class="vale-request-approval-list">
                            <div class="vale-request-approval-item">
                                <div class="vale-detail-label">Request status</div>
                                <div class="vale-detail-value">${statusBadge(row.operations_manager_status)}</div>
                            </div>
                            <div class="vale-request-approval-item">
                                <div class="vale-detail-label">Salary deduction authorization</div>
                                <div class="vale-detail-value">${authorization}</div>
                            </div>
                            <div class="vale-request-approval-item">
                                <div class="vale-detail-label">Department approver</div>
                                <div class="vale-detail-value">${escapeHtml(row.department_approver_name || row.checked_by_name || '-')}</div>
                            </div>
                            ${row.authorized_at ? `<div class="vale-request-approval-item"><div class="vale-detail-label">Authorized at</div><div class="vale-detail-value">${escapeHtml(row.authorized_at)}</div></div>` : ''}
                        </div>
                    </div>
                </section>
            </div>
        `;
    }

    function load() {
        $.get(config.routes.list, { status: $('#valeManagerStatus').val() })
            .done(response => {
                table.clear();
                (response.data || []).forEach(row => table.row.add([
                    escapeHtml(row.employee_name),
                    money(row.requested_amount),
                    escapeHtml(row.purpose_name_snapshot || row.purpose),
                    escapeHtml(row.requested_at),
                    statusBadge(row.operations_manager_status),
                    actions(row, false)
                ]));
                table.draw();
            });
    }

    $(document).on('click', '.view-vale', function () {
        $.get(route(config.routes.show, $(this).data('id'))).done(response => {
            const row = response.data;
            $('#valeManagerDetailsBody').html(renderDetails(row));
            $('#valeManagerDetailsFooter').html(`${actions(row, true)} <button class="btn btn-outline-secondary approval-decision-btn approval-decision-close" data-bs-dismiss="modal"><i class="fas fa-times" aria-hidden="true"></i> Close</button>`);
            $('#valeManagerDetailsModal').modal('show');
        });
    });

    $(document).on('click', '.approve-vale', function () {
        const id = $(this).data('id');
        Swal.fire({
            title: 'Approve Cash Advance request?',
            text: 'This forwards the request to HR/Payroll for final verification.',
            showCancelButton: true,
            icon: 'warning'
        }).then(result => {
            if (!result.isConfirmed) return;
            $.post(route(config.routes.approve, id), { _token: config.csrfToken })
                .done(response => {
                    Swal.fire('Approved', response.message, 'success');
                    $('#valeManagerDetailsModal').modal('hide');
                    load();
                });
        });
    });

    $(document).on('click', '.reject-vale', function () {
        $('#valeManagerRejectId').val($(this).data('id'));
        $('#valeManagerRejectReason').val('');
        $('#valeManagerRejectModal').modal('show');
    });

    $('#valeManagerRejectForm').on('submit', function (event) {
        event.preventDefault();
        $.post(route(config.routes.reject, $('#valeManagerRejectId').val()), {
            _token: config.csrfToken,
            rejection_reason: $('#valeManagerRejectReason').val()
        }).done(response => {
            Swal.fire('Disapproved', response.message, 'success');
            $('#valeManagerRejectModal').modal('hide');
            $('#valeManagerDetailsModal').modal('hide');
            load();
        });
    });

    $('#valeManagerStatus').on('change', load);
    $('#valeManagerSearch').on('input', function () {
        table.search(this.value).draw();
    });

    load();
});
