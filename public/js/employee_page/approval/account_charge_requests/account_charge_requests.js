(function ($) {
    'use strict';
    const config = window.accountChargeApprovalConfig || {};
    const routes = config.routes || {};
    const escapeHtml = value => $('<div>').text(value ?? '').html();
    const money = value => Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const route = (template, id) => String(template || '').replace('__ID__', encodeURIComponent(id));
    let table;
    let activeStatus = 'pending';
    let listRequestSequence = 0;

    function departmentStatus(row) {
        if (row.status === 'cancelled') return { label: 'Cancelled', tone: 'secondary', className: 'cancelled' };
        const status = row.department_approval_status === 'pending' && row.status === 'rejected'
            ? 'rejected'
            : (row.department_approval_status || 'pending');
        if (status === 'approved') return { label: 'Approved', tone: 'success', className: 'approved' };
        if (status === 'rejected') return { label: 'Disapproved', tone: 'danger', className: 'rejected' };
        return { label: 'Pending', tone: 'warning', className: 'pending' };
    }

    function departmentStatusBadge(row) {
        const status = departmentStatus(row);
        return `<span class="badge bg-${status.tone}${status.tone === 'warning' ? ' text-dark' : ''}">${status.label}</span>`;
    }

    function showError(xhr, fallback) {
        const errors = Object.values(xhr?.responseJSON?.errors || {}).flat().filter(Boolean);
        window.Swal?.fire('Unable to continue', errors.join('<br>') || xhr?.responseJSON?.message || fallback, 'error');
    }

    function loadRows(status = activeStatus) {
        activeStatus = status;
        const requestSequence = ++listRequestSequence;
        $.get(routes.list, { status }).done(response => {
            if (requestSequence !== listRequestSequence) return;
            table.clear();
            (response.data || []).forEach(row => table.row.add([
                escapeHtml(row.reference_no),
                `${escapeHtml(row.employee_code)} ${escapeHtml(row.employee_name)}`.trim(),
                escapeHtml(row.department || '—'),
                escapeHtml(row.category_label),
                `PHP ${money(row.total_amount)}`,
                escapeHtml(row.number_of_installments),
                escapeHtml(row.frequency_label),
                escapeHtml(row.filed_at),
                departmentStatusBadge(row),
                `<button type="button" class="btn btn-sm btn-outline-primary account-charge-review account-charge-approval-action" data-id="${escapeHtml(row.id)}" title="View account charge" aria-label="View account charge"><i class="fas fa-eye" aria-hidden="true"></i></button>`
            ]));
            table.draw();
            window.refreshNotifications?.();
        }).fail(xhr => {
            if (requestSequence === listRequestSequence) showError(xhr, 'Could not load assigned Account Charges.');
        });
    }

    function detailField(label, value, wide = false) {
        const text = value === null || value === undefined || String(value).trim() === '' ? '-' : value;
        return `<div class="account-charge-review-field${wide ? ' account-charge-review-field--wide' : ''}"><span>${escapeHtml(label)}</span><strong>${escapeHtml(text)}</strong></div>`;
    }

    function detailPanel(title, subtitle, icon, fields) {
        return `<section class="account-charge-review-card">
            <header class="account-charge-review-card__header"><span class="account-charge-review-card__icon"><i class="fas ${icon}" aria-hidden="true"></i></span><div><h6>${escapeHtml(title)}</h6><p>${escapeHtml(subtitle)}</p></div></header>
            <div class="account-charge-review-card__body"><div class="account-charge-review-fields">${fields}</div></div>
        </section>`;
    }

    function detailRows(row) {
        const employee = `${row.employee_code || ''} ${row.employee_name || ''}`.trim() || 'Employee';
        const scheduleRows = (row.schedule || []).map((item, index) => `<tr>
            <td>${escapeHtml(item.installment ?? index + 1)}</td>
            <td>${escapeHtml(item.period || item.label || '-')}</td>
            <td class="text-end text-nowrap">PHP ${money(item.amount)}</td>
        </tr>`).join('');
        const schedule = scheduleRows || '<tr><td colspan="3" class="text-center text-muted py-3">No payroll schedule preview is available.</td></tr>';
        const installmentCount = row.number_of_installments ?? (row.schedule || []).length;
        const visibleScheduleRows = Math.min(Math.max((row.schedule || []).length, 1), 4);
        const scheduleViewportHeight = 44 + (visibleScheduleRows * 44);
        const approvalStatus = departmentStatus(row);

        return `<section class="account-charge-review-hero">
            <div class="account-charge-review-identity">
                <span class="account-charge-review-avatar"><i class="fas fa-user" aria-hidden="true"></i></span>
                <div>
                    <span class="account-charge-review-eyebrow">Account charge request</span>
                    <h6>${escapeHtml(employee)}</h6>
                    <div class="account-charge-review-meta">${escapeHtml([row.department, row.category_label].filter(Boolean).join(' · ') || '-')}</div>
                    <span class="account-charge-review-reference">${escapeHtml(row.reference_no || '-')}</span>
                </div>
            </div>
            <div class="account-charge-review-amount">
                <span>Total charge</span>
                <strong>PHP ${money(row.total_amount)}</strong>
                <span class="account-charge-review-status account-charge-review-status--${approvalStatus.className}">${approvalStatus.label}</span>
            </div>
        </section>

        <div class="account-charge-review-panels">
            ${detailPanel('Charge details', 'The reason and category submitted for review.', 'fa-file-alt', `
                ${detailField('Category', row.category_label)}
                ${detailField('Incident date', row.incident_date)}
                ${detailField('Reason', row.description, true)}
                ${detailField('Filing remarks', row.filing_remarks, true)}
            `)}
            ${detailPanel('Review and payroll terms', 'Filing information and proposed deduction terms.', 'fa-user-check', `
                ${detailField('Department approver', row.department_approver)}
                ${detailField('Filed by', row.filed_by)}
                ${detailField('Filed at', row.filed_at)}
                ${detailField('Installments', installmentCount)}
                ${detailField('Payroll frequency', row.frequency_label)}
            `)}
            ${supportingDocumentHtml(row)}
        </div>

        <section class="account-charge-review-schedule">
            <header class="account-charge-review-schedule__header"><i class="fas fa-calendar-alt" aria-hidden="true"></i><h6>Proposed payroll schedule</h6><span class="account-charge-review-schedule__count">${escapeHtml(installmentCount)} installments</span></header>
            <div class="table-responsive account-charge-review-schedule__viewport" role="region" aria-label="Proposed payroll schedule" tabindex="0" style="height: ${scheduleViewportHeight}px"><table class="table table-sm align-middle">
                <thead><tr><th>Installment</th><th>Payroll period</th><th class="text-end">Amount</th></tr></thead>
                <tbody>${schedule}</tbody>
            </table></div>
        </section>`;
    }

    function supportingDocumentHtml(row) {
        const document = row.supporting_document;
        const filename = escapeHtml(document?.original_filename || 'Supporting document');
        const fileContent = document?.download_url
            ? `<a class="account-charge-review-document__link" href="${escapeHtml(document.download_url)}" target="_blank" rel="noopener noreferrer">View / Download Document</a><div class="small text-muted mt-1">${filename}</div>`
            : '<span class="text-muted">No supporting document</span>';
        return `<section class="account-charge-review-card account-charge-review-document">
            <header class="account-charge-review-card__header"><span class="account-charge-review-card__icon"><i class="fas fa-paperclip" aria-hidden="true"></i></span><div><h6>Supporting document</h6><p>Document filed with this Account Charge.</p></div></header>
            <div class="account-charge-review-card__body">${fileContent}</div>
        </section>`;
    }

    function showDetails(row) {
        $('#accountChargeApprovalDetailBody').html(detailRows(row));
        const actions = [];
        const isPending = row.department_approval_status === 'pending' && row.status === 'pending';
        if (isPending && config.canReject) actions.push(`<button type="button" class="btn btn-outline-danger" id="accountChargeReject" data-id="${escapeHtml(row.id)}"><i class="fas fa-ban me-1" aria-hidden="true"></i>Disapprove</button>`);
        if (isPending && config.canApprove) actions.push(`<button type="button" class="btn btn-success" id="accountChargeApprove" data-id="${escapeHtml(row.id)}"><i class="fas fa-check me-1" aria-hidden="true"></i>Approve</button>`);
        actions.push('<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i>Close</button>');
        $('#accountChargeApprovalDetailFooter').addClass('account-charge-review-modal__footer').html(actions.join(''));
        $('#accountChargeApprovalDetailModal').modal('show');
    }

    function decide(id, decision, reason) {
        const url = route(decision === 'approve' ? routes.approve : routes.reject, id);
        const data = { _token: config.csrfToken };
        if (decision === 'reject') data.rejection_reason = reason;
        $.post(url, data).done(response => {
            $('#accountChargeApprovalDetailModal').modal('hide');
            window.Swal?.fire(decision === 'approve' ? 'Approved' : 'Disapproved', response.message, 'success');
            loadRows();
        }).fail(xhr => showError(xhr, 'The Account Charge decision could not be recorded.'));
    }

    $(function () {
        const statusFilter = $('#accountChargeApprovalStatus');
        if ($.fn.select2 && !statusFilter.hasClass('select2-hidden-accessible')) {
            statusFilter.select2({
                width: '100%',
                minimumResultsForSearch: Infinity
            });
        }

        table = $('#accountChargeApprovalsTable').DataTable({
            pageLength: 10,
            responsive: false,
            autoWidth: false,
            ordering: false,
            searching: true,
            lengthChange: true,
            dom: "<'dt-scroll'tr>",
            language: { emptyTable: 'No Account Charge requests found for this status.' }
        });
        window.LeaveCreditDataTableFooter?.bind(table);
        $('#accountChargeApprovalSearch').on('input', function () { table.search(this.value).draw(); });
        loadRows();
        statusFilter.on('change', function () {
            table.page('first');
            loadRows(String(this.value));
        });
        $(document).on('click', '.account-charge-review', function () {
            $.get(route(routes.show, $(this).data('id'))).done(response => showDetails(response.data || {})).fail(xhr => showError(xhr, 'Could not load this Account Charge.'));
        });
        $(document).on('click', '#accountChargeApprove', function () {
            const id = $(this).data('id');
            window.Swal?.fire({ title: 'Approve Account Charge?', text: 'This forwards the frozen charge terms to the employee for Authorization to Deduct. It does not activate payroll deduction.', icon: 'question', showCancelButton: true, confirmButtonText: 'Approve' }).then(result => { if (result.isConfirmed) decide(id, 'approve'); });
        });
        $(document).on('click', '#accountChargeReject', function () {
            const id = $(this).data('id');
            window.Swal?.fire({ title: 'Disapprove Account Charge', input: 'textarea', inputLabel: 'Reason', inputValidator: value => !value || value.trim().length < 3 ? 'Provide a reason of at least 3 characters.' : undefined, showCancelButton: true, confirmButtonText: 'Disapprove' }).then(result => { if (result.isConfirmed) decide(id, 'reject', result.value); });
        });
    });
})(jQuery);
