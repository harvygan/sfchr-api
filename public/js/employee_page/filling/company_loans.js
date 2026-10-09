(function ($) {
    'use strict';

    const CFG = window.companyLoanEmployeeConfig || {};
    const ROUTES = CFG.routes || {};
    const CSRF = CFG.csrfToken || '';
    let table = null;
    let rowsById = new Map();

    function escapeHtml(value) {
        return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
    }

    function money(value) {
        return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function badge(label, tone) {
        return `<span class="badge bg-${tone}">${escapeHtml(label)}</span>`;
    }

    function statusBadge(row) {
        if (row.status === 'rejected') return badge('Disapproved', 'danger');
        if (row.status === 'approved') return badge('Approved', 'success');
        if (row.filing_gate_status === 'held') return badge('Held for queue', 'secondary');
        if (row.department_approval_status === 'pending') return badge('Pending Department Approval', 'warning');
        if (row.department_approval_status === 'approved') return badge('Pending HR Review', 'warning');
        return badge('Pending Review', 'warning');
    }

    function responseSummary(row) {
        if (row.status === 'approved') {
            return `PHP ${money(row.approved_amount)} · ${escapeHtml(row.approved_term_months)} months · PHP ${money(row.monthly_amortization)}/month from ${escapeHtml(row.start_month || '-')}`;
        }
        if (row.status === 'rejected') return `<span title="${escapeHtml(row.rejected_reason || '')}">Reason: ${escapeHtml(row.rejected_reason || 'No reason supplied')}</span>`;
        if (row.filing_gate_status === 'held') return escapeHtml(row.filing_gate_label || 'Held until the approval queue reopens');
        if (row.department_approval_status === 'pending') return 'Waiting for department approval';
        return 'Waiting for HR review';
    }

    function actionButton(row) {
        return `<button type="button" class="btn btn-sm btn-outline-primary btn-company-loan-detail" data-id="${escapeHtml(row.id)}" title="View request" aria-label="View Company Loan request"><i class="bi bi-eye"></i></button>`;
    }

    function initTable() {
        if ($.fn.select2) $('#companyLoanStatus').select2({ width: '100%', minimumResultsForSearch: Infinity });
        table = $('#employeeCompanyLoanTable').DataTable({
            paging: true, searching: true, ordering: false, lengthChange: true, pageLength: 10,
            lengthMenu: [10, 25, 50, 100], autoWidth: false, responsive: false, scrollX: false,
            dom: "<'dt-scroll'tr>",
            columnDefs: [
                { targets: [1], className: 'text-end' },
                { targets: [4, 5, 7], className: 'text-nowrap' },
                { targets: [7], searchable: false }
            ],
            language: { emptyTable: 'No Company Loan requests found.' }
        });
        window.LeaveCreditDataTableFooter?.bind(table);
        $('#companyLoanSearch').on('input', function () { table.search(this.value).draw(); });
    }

    function renderRows(rows) {
        const selectedStatus = $('#companyLoanStatus').val() || 'all';
        const filtered = rows.filter((row) => selectedStatus === 'all' || row.status === selectedStatus);
        table.clear();
        rowsById = new Map();
        filtered.forEach(function (row, index) {
            rowsById.set(String(row.id), row);
            const purpose = `<span class="d-inline-block company-loan-purpose" title="${escapeHtml(row.purpose)}">${escapeHtml(row.purpose)}</span>`;
            table.row.add([
                index + 1,
                money(row.requested_amount),
                `${escapeHtml(row.requested_term_months)} months`,
                purpose,
                escapeHtml(row.requested_at || ''),
                statusBadge(row),
                responseSummary(row),
                actionButton(row)
            ]);
        });
        table.draw(false);
    }

    function loadRows() {
        $.get(ROUTES.list).done((response) => renderRows(response.data || []))
            .fail((xhr) => Swal.fire('Error', xhr.responseJSON?.message || 'Unable to load Company Loan requests.', 'error'));
    }

    function renderDetails(row, history) {
        const fields = [
            ['Requested amount', `PHP ${money(row.requested_amount)}`],
            ['Preferred term', `${escapeHtml(row.requested_term_months)} months`],
            ['Purpose', row.purpose],
            ['Filed', row.requested_at],
            ['Status', row.filing_gate_status === 'held' ? 'Held for approval queue' : (row.department_approval_status === 'pending' ? 'Waiting for department approver' : row.department_approval_status === 'approved' ? 'Waiting for HR' : row.status)],
            ['Department approver', row.department_approver_name],
            ['Department decision', row.department_approval_remarks],
            ['HR remarks', row.remarks || row.rejected_reason],
            ['Approved amount', row.approved_amount === null ? '' : `PHP ${money(row.approved_amount)}`],
            ['Approved term', row.approved_term_months ? `${row.approved_term_months} months` : ''],
            ['Monthly amortization', row.monthly_amortization === null ? '' : `PHP ${money(row.monthly_amortization)}`],
            ['First deduction month', row.start_month]
        ];
        const details = fields.map(([label, value]) => `<div class="company-loan-detail"><span>${escapeHtml(label)}</span><strong>${escapeHtml(value || '-')}</strong></div>`).join('');
        const letter = row.letter_url ? `<a class="btn btn-sm btn-outline-primary mt-3" href="${escapeHtml(row.letter_url)}"><i class="bi bi-paperclip me-1"></i>Download ${escapeHtml(row.letter_name || 'supporting letter')}</a>` : '';
        const print = row.print_url ? `<a class="btn btn-sm btn-outline-secondary mt-3 ms-1" target="_blank" rel="noopener" href="${escapeHtml(row.print_url)}"><i class="bi bi-printer me-1"></i>Print request</a>` : '';
        const historyHtml = (history || []).length
            ? `<hr><h6 class="fw-semibold">Request history</h6><div class="list-group list-group-flush">${history.map((item) => `<div class="list-group-item bg-transparent px-0"><div class="d-flex justify-content-between gap-2"><strong>${escapeHtml(item.action.replaceAll('_', ' '))}</strong><small class="text-muted">${escapeHtml(item.created_at || '')}</small></div><div>${escapeHtml(item.description || '')}</div>${item.actor ? `<small class="text-muted">${escapeHtml(item.actor)}</small>` : ''}</div>`).join('')}</div>`
            : '<hr><p class="text-muted mb-0">No request history recorded.</p>';
        return `<div class="company-loan-details-grid">${details}</div>${letter}${print}${historyHtml}`;
    }

    function showDetails(id) {
        const row = rowsById.get(String(id));
        if (!row) return;
        $.when($.get(ROUTES.show.replace('__ID__', id)), $.get(ROUTES.history.replace('__ID__', id)))
            .done(function (details, history) {
                const fullRow = details[0]?.data || row;
                const historyRows = history[0]?.data || [];
                $('#companyLoanDetailBody').html(renderDetails(fullRow, historyRows));
                bootstrap.Modal.getOrCreateInstance(document.getElementById('companyLoanDetailModal')).show();
            })
            .fail(() => Swal.fire('Error', 'Unable to load Company Loan request details.', 'error'));
    }

    function updatePurposeSpecify() {
        const needsSpecify = $('#companyLoanPurpose option:selected').data('requires-specify') === 1 || $('#companyLoanPurpose option:selected').data('requires-specify') === '1';
        $('#companyLoanPurposeSpecifyWrap').toggleClass('d-none', !needsSpecify);
        $('#companyLoanPurposeSpecify').prop('required', !!needsSpecify);
        if (!needsSpecify) $('#companyLoanPurposeSpecify').val('');
    }

    function submitRequest(event) {
        event.preventDefault();
        const form = document.getElementById('companyLoanRequestForm');
        if (!form.reportValidity()) return;
        const data = new FormData(form);
        $('#companyLoanSubmit').prop('disabled', true);
        $.ajax({ method: 'POST', url: ROUTES.store, data, contentType: false, processData: false, headers: { 'X-CSRF-TOKEN': CSRF } })
            .done(function (response) {
                bootstrap.Modal.getInstance(document.getElementById('companyLoanRequestModal'))?.hide();
                form.reset();
                updatePurposeSpecify();
                Swal.fire('Submitted', response.message || 'Company Loan request submitted.', 'success');
                loadRows();
            })
            .fail(function (xhr) {
                const errors = xhr.responseJSON?.errors || {};
                const message = Object.values(errors).map((items) => items?.[0]).filter(Boolean).join('<br>') || xhr.responseJSON?.message || 'Unable to submit the request.';
                Swal.fire('Unable to submit', message, 'error');
            })
            .always(() => $('#companyLoanSubmit').prop('disabled', false));
    }

    $(function () {
        initTable();
        loadRows();
        $('#companyLoanStatus').on('change', loadRows);
        $('#companyLoanRequestForm').on('submit', submitRequest);
        $('#companyLoanPurpose').on('change', updatePurposeSpecify);
        $('#employeeCompanyLoanTable tbody').on('click', '.btn-company-loan-detail', function () { showDetails($(this).data('id')); });
    });
})(jQuery);
