(function ($) {
    'use strict';
    const config = window.accountChargeApprovalConfig || {};
    const routes = config.routes || {};
    const escapeHtml = value => $('<div>').text(value ?? '').html();
    const money = value => Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const route = (template, id) => String(template || '').replace('__ID__', encodeURIComponent(id));
    let table;

    function showError(xhr, fallback) {
        const errors = Object.values(xhr?.responseJSON?.errors || {}).flat().filter(Boolean);
        window.Swal?.fire('Unable to continue', errors.join('<br>') || xhr?.responseJSON?.message || fallback, 'error');
    }

    function loadRows() {
        $.get(routes.list).done(response => {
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
                `<button type="button" class="btn btn-sm btn-outline-primary account-charge-review account-charge-approval-action" data-id="${escapeHtml(row.id)}" title="Review account charge" aria-label="Review account charge"><i class="fas fa-eye" aria-hidden="true"></i></button>`
            ]));
            table.draw();
            window.refreshNotifications?.();
        }).fail(xhr => showError(xhr, 'Could not load assigned Account Charges.'));
    }

    function detailRows(row) {
        const fields = [
            ['Reference', row.reference_no], ['Employee', `${row.employee_code || ''} ${row.employee_name || ''}`.trim()],
            ['Department', row.department], ['Category', row.category_label], ['Reason', row.description],
            ['Incident date', row.incident_date || '—'], ['Total charge', `PHP ${money(row.total_amount)}`],
            ['Installments', row.number_of_installments], ['Frequency', row.frequency_label],
            ['First payroll period', row.start_period], ['Filed by', row.filed_by], ['Filed at', row.filed_at],
            ['Filing remarks', row.filing_remarks || '—']
        ];
        const schedule = (row.schedule || []).map(item => `<tr><td>${escapeHtml(item.installment)}</td><td>${escapeHtml(item.period || item.label)}</td><td class="text-end">PHP ${money(item.amount)}</td></tr>`).join('');
        return `<dl class="row mb-3">${fields.map(([label, value]) => `<dt class="col-sm-4 text-muted">${escapeHtml(label)}</dt><dd class="col-sm-8">${escapeHtml(value ?? '—')}</dd>`).join('')}</dl>
            <h6>Proposed payroll schedule</h6><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Installment</th><th>Payroll period</th><th class="text-end">Amount</th></tr></thead><tbody>${schedule || '<tr><td colspan="3">No schedule preview is available.</td></tr>'}</tbody></table></div>`;
    }

    function showDetails(row) {
        $('#accountChargeApprovalDetailBody').html(detailRows(row));
        const actions = [];
        if (config.canReject) actions.push(`<button type="button" class="btn btn-outline-danger" id="accountChargeReject" data-id="${escapeHtml(row.id)}">Disapprove</button>`);
        if (config.canApprove) actions.push(`<button type="button" class="btn btn-primary" id="accountChargeApprove" data-id="${escapeHtml(row.id)}">Approve for employee authorization</button>`);
        actions.push('<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>');
        $('#accountChargeApprovalDetailFooter').html(actions.join(' '));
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
        table = $('#accountChargeApprovalsTable').DataTable({
            pageLength: 10,
            responsive: false,
            autoWidth: false,
            ordering: false,
            searching: true,
            lengthChange: true,
            dom: "<'dt-scroll'tr>",
            language: { emptyTable: 'No Account Charges are currently assigned to you.' }
        });
        window.LeaveCreditDataTableFooter?.bind(table);
        $('#accountChargeApprovalSearch').on('input', function () { table.search(this.value).draw(); });
        loadRows();
        $('#accountChargeApprovalRefresh').on('click', loadRows);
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
