(function ($) {
    'use strict';

    const CFG = window.companyLoanEmployeeConfig || {};
    const ROUTES = CFG.routes || {};
    const CSRF = CFG.csrfToken || '';
    let table = null;

    function escapeHtml(value) {
        return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
    }

    function money(value) {
        return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function statusBadge(status) {
        const values = {
            pending: ['Pending HR Review', 'warning'],
            pending_department: ['Pending Department Approval', 'warning'],
            approved: ['Approved', 'success'],
            rejected: ['Disapproved', 'danger']
        };
        const [label, color] = values[status] || [status || 'Unknown', 'secondary'];
        return `<span class="badge bg-${color}">${escapeHtml(label)}</span>`;
    }

    function initTable() {
        $('#companyLoanStatus').select2({ width: '100%', minimumResultsForSearch: Infinity });

        table = $('#employeeCompanyLoanTable').DataTable({
            paging: true,
            searching: true,
            ordering: false,
            lengthChange: true,
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            autoWidth: false,
            responsive: false,
            scrollX: false,
            dom: "<'dt-scroll'tr>",
            columnDefs: [
                { targets: [1], className: 'text-end' },
                { targets: [4, 5], className: 'text-nowrap' }
            ],
            language: { emptyTable: 'No Company Loan requests found.' }
        });
        window.LeaveCreditDataTableFooter?.bind(table);
        $('#companyLoanSearch').on('input', function () { table.search(this.value).draw(); });
    }

    function loadRows() {
        $.get(ROUTES.list, { status: $('#companyLoanStatus').val() || 'all' })
            .done(function (response) {
                table.clear();
                (response.data || []).forEach(function (row, index) {
                    const approvalStatus = row.status === 'rejected'
                        ? 'rejected'
                        : row.department_approval_status === 'pending'
                            ? 'pending_department'
                            : row.status === 'pending' ? 'pending' : row.status;
                    const approvedTerms = row.status === 'approved'
                        ? `${money(row.approved_amount)} · ${escapeHtml(row.approved_term_months)} mo. · ${money(row.monthly_amortization)}/mo. from ${escapeHtml(row.start_month || '-')}`
                        : row.status === 'rejected'
                            ? `<span title="${escapeHtml(row.rejected_reason || '')}">Reason: ${escapeHtml(row.rejected_reason || 'No reason supplied')}</span>`
                            : row.department_approval_status === 'pending' ? 'Waiting for department approval' : 'Waiting for HR review';
                    const purpose = `<span class="d-inline-block company-loan-purpose" title="${escapeHtml(row.purpose)}">${escapeHtml(row.purpose)}</span>`;
                    table.row.add([
                        index + 1,
                        money(row.requested_amount),
                        `${escapeHtml(row.requested_term_months)} months`,
                        purpose,
                        escapeHtml(row.requested_at || ''),
                        statusBadge(approvalStatus),
                        approvedTerms
                    ]);
                });
                table.draw(false);
            })
            .fail(function () { Swal.fire('Error', 'Unable to load Company Loan requests.', 'error'); });
    }

    function submitRequest(event) {
        event.preventDefault();
        const $form = $('#companyLoanRequestForm');
        if (!$form[0].reportValidity()) return;

        $('#companyLoanSubmit').prop('disabled', true);
        $.ajax({
            method: 'POST',
            url: ROUTES.store,
            data: $form.serialize(),
            headers: { 'X-CSRF-TOKEN': CSRF }
        }).done(function (response) {
            bootstrap.Modal.getInstance(document.getElementById('companyLoanRequestModal'))?.hide();
            $form[0].reset();
            Swal.fire('Submitted', response.message || 'Company Loan request submitted to HR.', 'success');
            loadRows();
        }).fail(function (xhr) {
            const errors = xhr.responseJSON?.errors || {};
            const message = Object.values(errors).map((items) => items?.[0]).filter(Boolean).join('<br>')
                || xhr.responseJSON?.message || 'Unable to submit the request.';
            Swal.fire('Unable to submit', message, 'error');
        }).always(function () {
            $('#companyLoanSubmit').prop('disabled', false);
        });
    }

    $(function () {
        initTable();
        loadRows();
        $('#companyLoanStatus').on('change', loadRows);
        $('#companyLoanRequestForm').on('submit', submitRequest);
    });
})(jQuery);
