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
        if (row.department_approval_status === 'pending') return badge('Pending Department Approval', 'warning');
        if (row.department_approval_status === 'approved') return badge('Pending HR Review', 'warning');
        return badge('Pending Review', 'warning');
    }

    function responseSummary(row) {
        if (row.status === 'approved') {
            return `PHP ${money(row.approved_amount)} · ${escapeHtml(row.approved_term_months)} months · PHP ${money(row.monthly_amortization)}/month from ${escapeHtml(row.start_month || '-')}`;
        }
        if (row.status === 'rejected') return `<span title="${escapeHtml(row.rejected_reason || '')}">Reason: ${escapeHtml(row.rejected_reason || 'No reason supplied')}</span>`;
        if (row.department_approval_status === 'pending') return 'Waiting for department approval';
        return 'Waiting for HR review';
    }

    function actionButton(row) {
        const view = `<button type="button" class="btn btn-sm btn-outline-primary company-loan-table-action btn-company-loan-detail" data-id="${escapeHtml(row.id)}" title="View request" aria-label="View Company Loan request"><i class="bi bi-eye"></i></button>`;
        const canRequest = CFG.canRequestAdditional && row.status === 'approved' && Number(row.remaining_balance || 0) > 0 && !row.pending_additional_deduction_request;
        const additional = canRequest
            ? ` <button type="button" class="btn btn-sm btn-outline-warning company-loan-table-action btn-company-loan-additional" data-id="${escapeHtml(row.id)}" title="Request additional recurring deduction" aria-label="Request additional recurring Company Loan deduction"><i class="bi bi-plus-circle" aria-hidden="true"></i></button>`
            : '';
        return `<div class="company-loan-table-actions">${view}${additional}</div>`;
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
        const amount = (value) => value === null || value === undefined || value === '' ? '-' : `PHP ${money(value)}`;
        const value = (item) => item === null || item === undefined || item === '' ? '-' : String(item);
        const selectedPeriods = Array.isArray(row.selected_periods)
            ? row.selected_periods.join(' and ')
            : value(row.selected_periods);
        const historyRows = history || [];
        const historyHtml = historyRows.length
            ? `<div class="company-loan-history-list">${historyRows.map((item) => `<div class="company-loan-history-item"><div class="company-loan-history-meta"><strong class="company-loan-history-action">${escapeHtml(String(item.action || '').replaceAll('_', ' '))}</strong><small class="company-loan-history-date">${escapeHtml(item.created_at || '')}</small></div><div class="company-loan-history-description">${escapeHtml(item.description || '')}</div>${item.actor ? `<small class="company-loan-history-actor">${escapeHtml(item.actor)}</small>` : ''}</div>`).join('')}</div>`
            : '<p class="company-loan-details-empty">No request history recorded.</p>';
        const additionalRequests = Array.isArray(row.additional_deduction_requests) ? row.additional_deduction_requests : [];
        const additionalHistory = additionalRequests.length
            ? `<div class="company-loan-history-list">${additionalRequests.map((item) => `<div class="company-loan-history-item"><div class="company-loan-history-meta"><strong class="company-loan-history-action">Additional deduction · ${escapeHtml(item.status)}</strong><small class="company-loan-history-date">${escapeHtml(item.requested_at || '')}</small></div><div class="company-loan-history-description">PHP ${money(item.requested_amount)} from ${escapeHtml(item.requested_effective_period_label || '-')} · ${escapeHtml(item.employee_reason || '')}</div>${item.rejection_reason ? `<small class="text-danger">${escapeHtml(item.rejection_reason)}</small>` : ''}${item.reviewer_remarks ? `<small class="company-loan-history-actor">HR: ${escapeHtml(item.reviewer_remarks)}</small>` : ''}</div>`).join('')}</div>`
            : '<p class="company-loan-details-empty">No additional deduction requests.</p>';
        const letter = row.letter_url ? `<a class="btn btn-outline-primary btn-sm" href="${escapeHtml(row.letter_url)}"><i class="bi bi-paperclip me-1"></i>Download ${escapeHtml(row.letter_name || 'supporting letter')}</a>` : '';
        const print = row.print_url ? `<a class="btn btn-outline-secondary btn-sm" target="_blank" rel="noopener" href="${escapeHtml(row.print_url)}"><i class="bi bi-printer me-1"></i>Print request</a>` : '';

        return `
            <div class="company-loan-details-summary">
                <div class="company-loan-details-summary-header">
                    <div><div class="company-loan-details-summary-title">Company Loan summary</div><div class="company-loan-details-summary-note">Track the requested amount and approved repayment terms.</div></div>
                    <div class="company-loan-details-status">${statusBadge(row)}</div>
                </div>
                <div class="company-loan-detail-metrics">
                    <div class="company-loan-detail-metric"><div class="company-loan-detail-metric-label">Requested</div><div class="company-loan-detail-metric-value">${escapeHtml(amount(row.requested_amount))}</div></div>
                    <div class="company-loan-detail-metric"><div class="company-loan-detail-metric-label">Approved</div><div class="company-loan-detail-metric-value">${escapeHtml(amount(row.approved_amount))}</div></div>
                    <div class="company-loan-detail-metric"><div class="company-loan-detail-metric-label">Preferred term</div><div class="company-loan-detail-metric-value">${escapeHtml(value(row.requested_term_months) === '-' ? '-' : `${row.requested_term_months} months`)}</div></div>
                    <div class="company-loan-detail-metric"><div class="company-loan-detail-metric-label">Monthly amortization</div><div class="company-loan-detail-metric-value">${escapeHtml(amount(row.monthly_amortization))}</div></div>
                </div>
            </div>

            <div class="company-loan-details-section">
                <div class="company-loan-details-section-heading">
                    <div class="company-loan-details-section-icon"><i class="bi bi-file-earmark-text"></i></div>
                    <div><h6>Request overview</h6><p>The main information submitted with this Company Loan request.</p></div>
                </div>
                <div class="company-loan-detail-grid">
                    <div><div class="company-loan-detail-label">Reason</div><div class="company-loan-detail-value">${escapeHtml(value(row.purpose))}</div></div>
                    <div><div class="company-loan-detail-label">Requested at</div><div class="company-loan-detail-value">${escapeHtml(value(row.requested_at))}</div></div>
                    <div><div class="company-loan-detail-label">Authorization</div><div class="company-loan-detail-value">${row.authorized_for_deduction ? 'Confirmed' : 'Not confirmed'}</div></div>
                    <div><div class="company-loan-detail-label">Approval routing</div><div class="company-loan-detail-value">Department approver, then HR</div></div>
                    <div><div class="company-loan-detail-label">Department approver</div><div class="company-loan-detail-value">${escapeHtml(value(row.department_approver_name))}</div></div>
                    <div><div class="company-loan-detail-label">Department decision</div><div class="company-loan-detail-value">${escapeHtml(value(row.department_approval_remarks))}</div></div>
                    <div><div class="company-loan-detail-label">HR remarks</div><div class="company-loan-detail-value">${escapeHtml(value(row.remarks || row.rejected_reason))}</div></div>
                    <div><div class="company-loan-detail-label">Authorized at</div><div class="company-loan-detail-value">${escapeHtml(value(row.authorized_at))}</div></div>
                </div>
                ${(letter || print) ? `<div class="company-loan-details-actions">${letter}${print}</div>` : ''}
            </div>

            <div class="company-loan-details-section">
                <div class="company-loan-details-section-heading">
                    <div class="company-loan-details-section-icon"><i class="bi bi-wallet2"></i></div>
                    <div><h6>Repayment setup</h6><p>How the approved Company Loan will be scheduled for payroll deduction.</p></div>
                </div>
                <div class="company-loan-repayment-strip">
                    <div><div class="company-loan-repayment-item-label">Coverage type</div><div class="company-loan-repayment-item-value">${escapeHtml(value(row.coverage_type))}</div></div>
                    <div><div class="company-loan-repayment-item-label">Deduction periods</div><div class="company-loan-repayment-item-value">${escapeHtml(selectedPeriods)}</div></div>
                    <div><div class="company-loan-repayment-item-label">Approved amount</div><div class="company-loan-repayment-item-value">${escapeHtml(amount(row.approved_amount))}</div></div>
                </div>
                <div class="company-loan-detail-grid">
                    <div><div class="company-loan-detail-label">Approved term</div><div class="company-loan-detail-value">${escapeHtml(value(row.approved_term_months) === '-' ? '-' : `${row.approved_term_months} months`)}</div></div>
                    <div><div class="company-loan-detail-label">Monthly amortization</div><div class="company-loan-detail-value">${escapeHtml(amount(row.monthly_amortization))}</div></div>
                    <div><div class="company-loan-detail-label">First deduction month</div><div class="company-loan-detail-value">${escapeHtml(value(row.start_month))}</div></div>
                    <div><div class="company-loan-detail-label">Approved at</div><div class="company-loan-detail-value">${escapeHtml(value(row.approved_at))}</div></div>
                    <div><div class="company-loan-detail-label">Department approved at</div><div class="company-loan-detail-value">${escapeHtml(value(row.department_approved_at))}</div></div>
                    <div><div class="company-loan-detail-label">Payroll loan record</div><div class="company-loan-detail-value">${escapeHtml(value(row.emloan_id))}</div></div>
                </div>
            </div>

            <div class="company-loan-details-section">
                <div class="company-loan-details-section-heading">
                    <div class="company-loan-details-section-icon"><i class="bi bi-clock-history"></i></div>
                    <div><h6>Request history</h6><p>Review the filing and approval activity recorded for this request.</p></div>
                </div>
                ${historyHtml}
            </div>

            <div class="company-loan-details-section">
                <div class="company-loan-details-section-heading">
                    <div class="company-loan-details-section-icon"><i class="bi bi-plus-circle"></i></div>
                    <div><h6>Additional deductions</h6><p>Requests for a higher recurring payroll deduction are reviewed directly by HR.</p></div>
                </div>
                ${additionalHistory}
            </div>
        `;
    }

    function openAdditionalRequest(id) {
        if (!CFG.canRequestAdditional) return;
        const row = rowsById.get(String(id));
        if (!row) return;
        const $period = $('#companyLoanAdditionalPeriod');
        $('#companyLoanAdditionalForm')[0].reset();
        $('#companyLoanAdditionalId').val(id);
        $('#companyLoanAdditionalBalance').text(`PHP ${money(row.remaining_balance)}`);
        $('#companyLoanAdditionalBase').text(`PHP ${money(row.base_deduction)}`);
        $('#companyLoanAdditionalCurrent').text(`PHP ${money(row.current_additional_deduction)}`);
        $period.html('<option value="">Loading available payroll periods…</option>').prop('disabled', true).trigger('change');
        $.get(ROUTES.additionalCutoffs.replace('__ID__', id)).done(function (response) {
            const periods = response.data || [];
            if (!periods.length) {
                $period.html('<option value="">No available payroll periods</option>').prop('disabled', true).trigger('change');
                Swal.fire('No payroll periods available', 'There are no future unposted payroll periods available for this Company Loan.', 'info');
                return;
            }
            $period.html('<option value="">Select a payroll period</option>' + periods.map(period => `<option value="${escapeHtml(period.key)}">${escapeHtml(period.label)}</option>`).join('')).prop('disabled', false).val('').trigger('change');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('companyLoanAdditionalModal')).show();
        }).fail(xhr => Swal.fire('Unable to load periods', xhr.responseJSON?.message || 'Unable to load available payroll periods.', 'error'));
    }

    function submitAdditionalRequest(event) {
        event.preventDefault();
        const form = document.getElementById('companyLoanAdditionalForm');
        if (!form.reportValidity()) return;
        const id = $('#companyLoanAdditionalId').val();
        $('#companyLoanAdditionalSubmit').prop('disabled', true);
        $.ajax({ method: 'POST', url: ROUTES.additionalRequest.replace('__ID__', id), data: $(form).serialize(), headers: { 'X-CSRF-TOKEN': CSRF } })
            .done(function (response) {
                bootstrap.Modal.getInstance(document.getElementById('companyLoanAdditionalModal'))?.hide();
                Swal.fire('Submitted', response.message || 'Additional Company Loan deduction request submitted to HR.', 'success');
                loadRows();
            })
            .fail(function (xhr) {
                const errors = xhr.responseJSON?.errors || {};
                const message = Object.values(errors).map(items => items?.[0]).filter(Boolean).join('<br>') || xhr.responseJSON?.message || 'Unable to submit the request.';
                Swal.fire('Unable to submit', message, 'error');
            })
            .always(() => $('#companyLoanAdditionalSubmit').prop('disabled', false));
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
        if ($.fn.select2) {
            $('#companyLoanAdditionalPeriod').select2({
                width: '100%',
                dropdownParent: $('#companyLoanAdditionalModal'),
                placeholder: 'Select a payroll period',
                allowClear: true
            });
        }
        $('#companyLoanStatus').on('change', loadRows);
        $('#companyLoanRequestForm').on('submit', submitRequest);
        $('#employeeCompanyLoanTable tbody').on('click', '.btn-company-loan-detail', function () { showDetails($(this).data('id')); });
        $('#employeeCompanyLoanTable tbody').on('click', '.btn-company-loan-additional', function () { openAdditionalRequest($(this).data('id')); });
        $('#companyLoanAdditionalForm').on('submit', submitAdditionalRequest);
    });
})(jQuery);
