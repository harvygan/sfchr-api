(function ($) {
    'use strict';

    const CFG = window.companyLoanDepartmentApprovalConfig || {};
    const ROUTES = CFG.routes || {};
    const CSRF = CFG.csrfToken || '';
    let table = null;
    let rowsById = new Map();
    let activeRow = null;

    function escapeHtml(value) {
        return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
    }

    function money(value) {
        return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function statusBadge(row) {
        if (row.status === 'held') return '<span class="badge bg-secondary">Held for approval queue</span>';
        if (row.status === 'rejected') return '<span class="badge bg-danger">Disapproved</span>';
        if (row.department_approval_status === 'approved') return '<span class="badge bg-success">Approved</span>';
        return '<span class="badge bg-warning text-dark">Pending my review</span>';
    }

    function actionButtons(row) {
        return `<div class="d-flex justify-content-end gap-1">
            <button type="button" class="btn btn-sm btn-outline-primary btn-company-loan-details" data-id="${escapeHtml(row.id)}" title="View request" aria-label="View request"><i class="fas fa-eye" aria-hidden="true"></i></button>
        </div>`;
    }

    function showDetailsLegacy(row) {
        Swal.fire({
            title: escapeHtml(row.employee_name || 'Company Loan request'),
            html: `<div class="text-start">
                <div class="row g-3 mb-3">
                    <div class="col-sm-6"><strong>Employee ID</strong><div>${escapeHtml(row.employee_code || '—')}</div></div>
                    <div class="col-sm-6"><strong>Department</strong><div>${escapeHtml(row.department || '—')}</div></div>
                    <div class="col-sm-6"><strong>Requested amount</strong><div>PHP ${money(row.requested_amount)}</div></div>
                    <div class="col-sm-6"><strong>Preferred term</strong><div>${escapeHtml(row.requested_term_months)} months</div></div>
                    <div class="col-sm-6"><strong>Filed</strong><div>${escapeHtml(row.requested_at || '—')}</div></div>
                    <div class="col-sm-6"><strong>Payroll deduction authorization</strong><div>${row.authorized_for_deduction ? 'Authorized' : 'Not authorized'}</div></div>
                </div>
                <strong>Purpose</strong><div class="text-break" style="white-space:pre-wrap">${escapeHtml(row.purpose || '—')}</div>
                ${row.department_approval_remarks ? `<hr><strong>Decision remarks</strong><div class="text-break" style="white-space:pre-wrap">${escapeHtml(row.department_approval_remarks)}</div>` : ''}
                ${row.rejected_reason ? `<hr><strong>Disapproval reason</strong><div class="text-break" style="white-space:pre-wrap">${escapeHtml(row.rejected_reason)}</div>` : ''}
            </div>`,
            width: 680,
            confirmButtonText: 'Close'
        });
    }

    function statusInfo(row) {
        if (row.status === 'held') return { label: 'Held for approval queue', className: 'pending' };
        if (row.status === 'rejected') return { label: 'Disapproved', className: 'rejected' };
        if (row.department_approval_status === 'approved') return { label: 'Approved', className: 'approved' };
        return { label: 'Pending my review', className: 'pending' };
    }

    function detailField(label, value, wide = false) {
        const text = value === null || value === undefined || String(value).trim() === '' ? '-' : value;
        return `<div class="company-loan-review-field${wide ? ' company-loan-review-field--wide' : ''}">
            <span>${escapeHtml(label)}</span><strong>${escapeHtml(text)}</strong>
        </div>`;
    }

    function detailPanel(title, subtitle, icon, fields) {
        return `<section class="company-loan-review-card">
            <header class="company-loan-review-card__header">
                <span class="company-loan-review-card__icon"><i class="fas ${icon}" aria-hidden="true"></i></span>
                <div><h6>${escapeHtml(title)}</h6><p>${escapeHtml(subtitle)}</p></div>
            </header>
            <div class="company-loan-review-card__body"><div class="company-loan-review-fields">${fields}</div></div>
        </section>`;
    }

    function detailHtml(row, histories = []) {
        const status = statusInfo(row);
        const employee = row.employee_name || 'Unknown employee';
        const remarksReadonly = row.department_approval_status === 'pending' && row.status === 'pending' && row.filing_gate_status !== 'held' ? '' : ' readonly';
        const employeeMeta = [row.employee_code, row.department].filter(Boolean).join(' · ') || '-';

        return `<section class="company-loan-review-hero">
            <div class="company-loan-review-identity">
                <span class="company-loan-review-avatar"><i class="fas fa-user" aria-hidden="true"></i></span>
                <div>
                    <span class="company-loan-review-eyebrow">Company loan request</span>
                    <h6>${escapeHtml(employee)}</h6>
                    <div class="company-loan-review-meta">${escapeHtml(employeeMeta)}</div>
                </div>
            </div>
            <div class="company-loan-review-amount">
                <span>Requested amount</span>
                <strong>PHP ${money(row.requested_amount)}</strong>
                <span class="company-loan-review-status company-loan-review-status--${status.className}">${escapeHtml(status.label)}</span>
            </div>
        </section>

        <div class="company-loan-review-panels">
            ${detailPanel('Loan details', 'Review the amount, term, and reason submitted by the employee.', 'fa-file-alt', `
                ${detailField('Preferred term', `${row.requested_term_months || 0} months`)}
                ${detailField('Filed', row.requested_at)}
                ${detailField('Purpose / reason', row.purpose, true)}
                ${row.filing_gate_status === 'held' ? detailField('Queue status', row.filing_gate_label, true) : ''}
                ${row.letter_url ? `<div class="company-loan-review-field company-loan-review-field--wide"><span>Supporting letter</span><strong><a href="${escapeHtml(row.letter_url)}">Download ${escapeHtml(row.letter_name || 'Company Loan letter')}</a></strong></div>` : ''}
            `)}
            ${detailPanel('Review and authorization', 'Confirm the payroll deduction authorization and review status.', 'fa-user-check', `
                ${detailField('Employee ID', row.employee_code)}
                ${detailField('Department', row.department)}
                ${detailField('Payroll deduction', row.authorized_for_deduction ? 'Authorized' : 'Not authorized')}
                ${detailField('Review status', status.label)}
                ${row.department_approval_remarks ? detailField('Department remarks', row.department_approval_remarks, true) : ''}
                ${row.rejected_reason ? detailField('Disapproval reason', row.rejected_reason, true) : ''}
            `)}
        </div>
        <section class="company-loan-review-card mt-3"><header class="company-loan-review-card__header"><span class="company-loan-review-card__icon"><i class="fas fa-history" aria-hidden="true"></i></span><div><h6>Request history</h6><p>Filing and review activity recorded for this request.</p></div></header><div class="company-loan-review-card__body">${histories.length ? histories.map((item) => `<div class="border-bottom py-2"><div class="d-flex justify-content-between gap-2"><strong>${escapeHtml(String(item.action || '').replaceAll('_', ' '))}</strong><small>${escapeHtml(item.created_at || '')}</small></div><div>${escapeHtml(item.description || '')}</div>${item.actor ? `<small class="text-muted">${escapeHtml(item.actor)}</small>` : ''}</div>`).join('') : '<span class="text-muted">No request history recorded.</span>'}</div></section>

        <section class="company-loan-review-decision" id="companyLoanDecisionPanel">
            <div class="company-loan-review-decision__heading">
                <span class="company-loan-review-card__icon"><i class="fas fa-comment-alt" aria-hidden="true"></i></span>
                <div><h6>Review remarks</h6><p>Add remarks before submitting your decision. A reason is required when disapproving.</p></div>
            </div>
            <label class="company-loan-review-decision__label" for="companyLoanDecisionRemarks">Remarks</label>
            <textarea class="form-control company-loan-review-decision__input" id="companyLoanDecisionRemarks" maxlength="4000" rows="3" placeholder="Enter review remarks..."${remarksReadonly}></textarea>
            <div class="company-loan-review-decision__error" id="companyLoanDecisionError" role="alert"></div>
        </section>`;
    }

    function showDetails(row) {
        activeRow = row;
        $('#departmentCompanyLoanDetailBody').html(detailHtml(row));
        $.get(ROUTES.histories.replace('__ID__', row.id)).done(function (response) {
            if (activeRow && String(activeRow.id) === String(row.id)) $('#departmentCompanyLoanDetailBody').html(detailHtml(row, response.data || []));
        });
        $('#companyLoanDecisionRemarks').val(row.department_approval_remarks || row.rejected_reason || '');
        const actions = [];
        const isPending = row.department_approval_status === 'pending' && row.status === 'pending' && row.filing_gate_status !== 'held';
        if (isPending && CFG.canReject) {
            actions.push(`<button type="button" class="btn btn-outline-danger" id="departmentCompanyLoanDisapprove" data-id="${escapeHtml(row.id)}"><i class="fas fa-ban me-1" aria-hidden="true"></i>Disapprove</button>`);
        }
        if (isPending && CFG.canApprove) {
            actions.push(`<button type="button" class="btn btn-success" id="departmentCompanyLoanApprove" data-id="${escapeHtml(row.id)}"><i class="fas fa-check me-1" aria-hidden="true"></i>Approve</button>`);
        }
        actions.push('<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i>Close</button>');
        $('#departmentCompanyLoanDetailFooter').html(actions.join(''));
        bootstrap.Modal.getOrCreateInstance(document.getElementById('departmentCompanyLoanDetailModal')).show();
    }

    function submitDecision(row, decision) {
        const remarks = String($('#companyLoanDecisionRemarks').val() || '').trim();
        if (decision === 'reject' && remarks.length < 3) {
            $('#companyLoanDecisionError').text('Enter a disapproval reason of at least 3 characters.');
            $('#companyLoanDecisionRemarks').trigger('focus');
            return;
        }

        decide(
            row.id,
            decision,
            decision === 'reject' ? { rejection_reason: remarks } : { remarks },
            decision === 'reject' ? 'Disapproved' : 'Approved',
            decision === 'reject' ? 'Company Loan request disapproved.' : 'Company Loan request approved.'
        );
    }

    function openDecision(row, decision) {
        return submitDecision(row, decision);
        const rejecting = decision === 'reject';
        const title = rejecting ? 'Disapprove this Company Loan request' : 'Approve this Company Loan request';
        const label = rejecting ? 'Disapproval reason' : 'Department remarks (optional)';
        const placeholder = rejecting ? 'Explain why this request is being disapproved.' : 'Add remarks for HR if needed.';
        const confirmLabel = rejecting ? 'Confirm Disapproval' : 'Confirm Approval';
        const buttonClass = rejecting ? 'btn-danger' : 'btn-success';

        $('#departmentCompanyLoanDetailBody').append(`<section class="company-loan-review-decision" id="companyLoanDecisionPanel">
            <div class="company-loan-review-decision__heading">
                <span class="company-loan-review-card__icon"><i class="fas ${rejecting ? 'fa-ban' : 'fa-check'}" aria-hidden="true"></i></span>
                <div><h6>${title}</h6><p>${rejecting ? 'A reason is required before this request can be disapproved.' : 'Review the remarks before approving this request.'}</p></div>
            </div>
            <label class="company-loan-review-decision__label" for="companyLoanDecisionRemarks">${label}</label>
            <textarea class="form-control company-loan-review-decision__input" id="companyLoanDecisionRemarks" maxlength="4000" rows="3" placeholder="${placeholder}"></textarea>
            <div class="company-loan-review-decision__error" id="companyLoanDecisionError" role="alert"></div>
        </section>`);

        $('#departmentCompanyLoanDetailFooter').html(`
            <button type="button" class="btn btn-outline-secondary" id="companyLoanDecisionCancel"><i class="fas fa-arrow-left me-1" aria-hidden="true"></i>Back to review</button>
            <button type="button" class="btn ${buttonClass}" id="companyLoanDecisionConfirm"><i class="fas ${rejecting ? 'fa-ban' : 'fa-check'} me-1" aria-hidden="true"></i>${confirmLabel}</button>
        `);

        $('#companyLoanDecisionRemarks').trigger('focus');
        $('#companyLoanDecisionCancel').on('click', function () {
            if (activeRow) showDetails(activeRow);
        });
        $('#companyLoanDecisionConfirm').on('click', function () {
            const remarks = String($('#companyLoanDecisionRemarks').val() || '').trim();
            if (rejecting && remarks.length < 3) {
                $('#companyLoanDecisionError').text('Enter a disapproval reason of at least 3 characters.');
                $('#companyLoanDecisionRemarks').trigger('focus');
                return;
            }

            decide(
                row.id,
                rejecting ? 'reject' : 'approve',
                rejecting ? { rejection_reason: remarks } : { remarks },
                rejecting ? 'Disapproved' : 'Approved',
                rejecting ? 'Company Loan request disapproved.' : 'Company Loan request approved.'
            );
        });
    }

    function loadRows() {
        $.get(ROUTES.list, { status: $('#departmentCompanyLoanStatus').val() || 'pending' })
            .done(function (response) {
                table.clear();
                rowsById = new Map();
                (response.data || []).forEach(function (row, index) {
                    rowsById.set(String(row.id), row);
                    const employee = `<div class="fw-semibold">${escapeHtml(row.employee_name)}</div><small class="text-muted">${escapeHtml(row.employee_code)}</small>`;
                    const purpose = `<span class="d-inline-block company-loan-purpose" title="${escapeHtml(row.purpose)}">${escapeHtml(row.purpose)}</span>`;
                    table.row.add([
                        index + 1,
                        employee,
                        escapeHtml(row.department || ''),
                        money(row.requested_amount),
                        `${escapeHtml(row.requested_term_months)} months`,
                        purpose,
                        escapeHtml(row.requested_at || ''),
                        statusBadge(row),
                        actionButtons(row)
                    ]);
                });
                table.draw(false);
            })
            .fail(function (xhr) {
                Swal.fire('Error', xhr.responseJSON?.message || 'Unable to load assigned Company Loan requests.', 'error');
            });
    }

    function decide(id, action, data, title, successMessage) {
        $.ajax({
            method: 'POST',
            url: ROUTES[action].replace('__ID__', id),
            data,
            headers: { 'X-CSRF-TOKEN': CSRF }
        }).done(function (response) {
            bootstrap.Modal.getInstance(document.getElementById('departmentCompanyLoanDetailModal'))?.hide();
            Swal.fire(title, response.message || successMessage, 'success');
            loadRows();
        }).fail(function (xhr) {
            const errors = xhr.responseJSON?.errors || {};
            const message = Object.values(errors).map((items) => items?.[0]).filter(Boolean).join('<br>')
                || xhr.responseJSON?.message || 'Unable to update this request.';
            Swal.fire('Unable to update request', message, 'error');
        });
    }

    function forwardToHr(row) {
        return openDecision(row, 'approve');
        Swal.fire({
            title: 'Forward this request to HR?',
            text: `${row.employee_name} · PHP ${money(row.requested_amount)} over ${row.requested_term_months} months`,
            input: 'textarea',
            inputLabel: 'Department remarks (optional)',
            inputAttributes: { maxlength: 4000 },
            showCancelButton: true,
            confirmButtonText: 'Approve',
            confirmButtonColor: '#198754'
        }).then((result) => {
            if (result.isConfirmed) decide(row.id, 'approve', { remarks: result.value || '' }, 'Approved', 'Company Loan request approved.');
        });
    }

    function disapprove(row) {
        return openDecision(row, 'reject');
        Swal.fire({
            title: 'Disapprove Company Loan?',
            input: 'textarea',
            inputLabel: 'Reason',
            inputAttributes: { maxlength: 4000 },
            inputValidator: (value) => !value || !value.trim() ? 'Enter a reason for disapproval.' : undefined,
            showCancelButton: true,
            confirmButtonText: 'Disapprove',
            confirmButtonColor: '#dc3545'
        }).then((result) => {
            if (result.isConfirmed) decide(row.id, 'reject', { rejection_reason: result.value }, 'Disapproved', 'Company Loan request disapproved.');
        });
    }

    $(function () {
        const $status = $('#departmentCompanyLoanStatus');
        if ($.fn.select2 && !$status.hasClass('select2-hidden-accessible')) {
            $status.select2({ width: '100%', minimumResultsForSearch: Infinity });
        }

        table = $('#departmentCompanyLoanTable').DataTable({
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
                { targets: [3, 8], className: 'text-end' },
                { targets: [6, 7], className: 'text-nowrap' },
                { targets: [8], orderable: false, searchable: false }
            ],
            language: { emptyTable: 'No Company Loan requests are assigned to you.' }
        });

        window.LeaveCreditDataTableFooter?.bind(table);
        $('#departmentCompanyLoanSearch').on('input', function () { table.search(this.value).draw(); });
        $status.on('change', loadRows);
        $('#departmentCompanyLoanTable tbody').on('click', '.btn-company-loan-details', function () {
            const row = rowsById.get(String($(this).data('id')));
            if (row) showDetails(row);
        });
        $(document).on('click', '#departmentCompanyLoanApprove', function () {
            const row = rowsById.get(String($(this).data('id')));
            if (row) submitDecision(row, 'approve');
        });
        $(document).on('click', '#departmentCompanyLoanDisapprove', function () {
            const row = rowsById.get(String($(this).data('id')));
            if (row) submitDecision(row, 'reject');
        });
        $('#departmentCompanyLoanDetailModal').on('hidden.bs.modal', function () {
            $('#departmentCompanyLoanDetailBody, #departmentCompanyLoanDetailFooter').empty();
        });
        loadRows();
    });
})(jQuery);
