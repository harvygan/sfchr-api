(function ($) {
    'use strict';

    const CFG = window.companyLoanAdminConfig || {};
    const ROUTES = CFG.routes || {};
    const CSRF = CFG.csrfToken || '';
    let table = null;
    let rowsById = new Map();
    let companyLoansDeductionId = '';
    let scheduleRequestSequence = 0;
    let termOptionsRequestSequence = 0;

    function escapeHtml(value) {
        return String(value ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function money(value) {
        return Number(value || 0).toLocaleString(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function statusBadge(status) {
        const values = {
            pending: ['Pending HR Review', 'warning'],
            approved: ['Approved', 'success'],
            rejected: ['Disapproved', 'danger']
        };
        const [label, color] = values[status] || [status || 'Unknown', 'secondary'];
        return `<span class="badge bg-${color}">${escapeHtml(label)}</span>`;
    }

    function initTable() {
        table = $('#companyLoanAdminTable').DataTable({
            paging: true,
            searching: true,
            ordering: false,
            lengthChange: true,
            pageLength: 25,
            lengthMenu: [10, 25, 50, 100],
            autoWidth: false,
            responsive: false,
            scrollX: false,
            dom: "<'dt-scroll'tr>",
            columnDefs: [
                { targets: [2, 7], className: 'text-end' },
                { targets: [5, 6], className: 'text-nowrap' },
                { targets: [7], orderable: false, searchable: false }
            ],
            language: { emptyTable: 'No Company Loan requests found.' }
        });
        window.LeaveCreditDataTableFooter?.bind(table);
        $('#companyLoanSearch').on('input', function () {
            table.search(this.value).draw();
        });
    }

    function actionButtons(row) {
        const view = `<button type="button" class="btn btn-sm btn-outline-primary btn-company-loan-view" data-id="${escapeHtml(row.id)}" title="Review request" aria-label="Review Company Loan request"><i class="fas fa-eye" aria-hidden="true"></i></button>`;
        return `<div class="d-flex justify-content-end gap-1">${view}</div>`;
    }

    function detail(label, value, preserveLines) {
        const text = value === null || value === undefined || value === '' ? '-' : value;
        return `<div class="company-loan-review-field${preserveLines ? ' company-loan-review-field--wide' : ''}"><span>${escapeHtml(label)}</span><strong${preserveLines ? ' class="company-loan-review-field__multiline"' : ''}>${escapeHtml(text)}</strong></div>`;
    }

    function scheduleDescription(row) {
        const periods = Array.isArray(row.selected_periods) ? row.selected_periods : [];
        if (row.coverage_type === 'weekly') {
            return periods.map((period) => `Week ${Number(period)}`).join(', ') || '-';
        }
        return periods
            .map((period) => Number(period) === 1 ? '15th cutoff' : Number(period) === 2 ? 'Month-end cutoff' : '')
            .filter(Boolean)
            .join(', ') || '-';
    }

    function renderReviewDetails(row, histories = []) {
        const employee = row.employee_name || 'Unknown employee';
        const approved = row.status === 'approved';
        const rejected = row.status === 'rejected';
        const statusLabel = row.status === 'pending' ? 'Pending HR Review' : approved ? 'Approved' : 'Disapproved';
        const statusClass = row.status === 'pending' ? '' : approved ? ' company-loan-review-status--approved' : ' company-loan-review-status--rejected';
        const requestDetails = [
            detail('Employee ID', row.employee_code),
            detail('Preferred term', `${row.requested_term_months || '-'} months`),
            detail('Filed', row.requested_at),
            detail('Payroll deduction', row.authorized_for_deduction ? 'Authorized' : 'Not authorized'),
            detail('Authorization date', row.authorized_at),
            detail('Purpose / reason', row.purpose, true)
        ].join('');
        const letter = row.letter_url
            ? `<a class="btn btn-sm btn-outline-primary mt-3" href="${escapeHtml(row.letter_url)}"><i class="fas fa-paperclip me-1" aria-hidden="true"></i>Download ${escapeHtml(row.letter_name || 'supporting letter')}</a>`
            : '';
        const decisionDetails = [
            detail('Department approver', row.department_approver_name),
            detail('Department remarks', row.department_approval_remarks, true),
            detail('Approved amount', approved ? `PHP ${money(row.approved_amount)}` : null),
            detail('Repayment term', approved ? `${row.approved_term_months || '-'} months` : null),
            detail('Payroll deduction', row.deduction_name),
            detail('Monthly amortization', row.monthly_amortization !== null ? `PHP ${money(row.monthly_amortization)}` : null),
            detail('Deduction schedule', row.coverage_type ? `${row.coverage_type === 'weekly' ? 'Weekly' : 'Regular cutoff'}: ${scheduleDescription(row)}` : null),
            detail('First deduction month', row.start_month),
            detail('Payroll loan record', row.emloan_id ? `#${row.emloan_id}` : null),
            detail('HR remarks', row.remarks, true),
            detail('Disapproval reason', rejected ? row.rejected_reason : null, true)
        ].join('');

        return `
            <section class="company-loan-review-hero">
                <div class="company-loan-review-identity">
                    <span class="company-loan-review-avatar"><i class="fas fa-user" aria-hidden="true"></i></span>
                    <div>
                        <span class="company-loan-review-eyebrow">Company Loan Request</span>
                        <h6>${escapeHtml(employee)}</h6>
                        <div class="company-loan-review-meta">${escapeHtml(row.employee_code || '-')} · ${escapeHtml(row.requested_term_months || '-')} months</div>
                    </div>
                </div>
                <div class="company-loan-review-amount">
                    <span>Requested amount</span>
                    <strong>PHP ${money(row.requested_amount)}</strong>
                    <span class="company-loan-review-status${statusClass}">${escapeHtml(statusLabel)}</span>
                </div>
            </section>
            <div class="company-loan-review-panels">
                <section class="company-loan-review-card">
                    <header class="company-loan-review-card__header"><span class="company-loan-review-card__icon"><i class="fas fa-file-alt" aria-hidden="true"></i></span><div><h6>Loan details</h6><p>Review the amount, term, and reason submitted by the employee.</p></div></header>
                    <div class="company-loan-review-card__body"><div class="company-loan-review-fields">${requestDetails}</div></div>
                </section>
                <section class="company-loan-review-card">
                    <header class="company-loan-review-card__header"><span class="company-loan-review-card__icon"><i class="fas fa-user-check" aria-hidden="true"></i></span><div><h6>Review and authorization</h6><p>Confirm payroll authorization and review status.</p></div></header>
                    <div class="company-loan-review-card__body"><div class="company-loan-review-fields">${decisionDetails}</div></div>
                </section>
            </div>
            ${letter}
            <section class="company-loan-review-card mt-3"><header class="company-loan-review-card__header"><span class="company-loan-review-card__icon"><i class="fas fa-history" aria-hidden="true"></i></span><div><h6>Request history</h6><p>Filing, department review, and HR decisions.</p></div></header><div class="company-loan-review-card__body">${histories.length ? histories.map((item) => `<div class="border-bottom py-2"><div class="d-flex justify-content-between gap-2"><strong>${escapeHtml(String(item.action || '').replaceAll('_', ' '))}</strong><small>${escapeHtml(item.created_at || '')}</small></div><div>${escapeHtml(item.description || '')}</div>${item.actor ? `<small class="text-muted">${escapeHtml(item.actor)}</small>` : ''}</div>`).join('') : '<span class="text-muted">No request history recorded.</span>'}</div></section>
        `;
    }

    function selectedPeriods() {
        return $('#companyLoanApprovalForm input[name="selected_periods[]"]:checked')
            .map(function () { return Number(this.value); })
            .get()
            .filter(Number.isFinite);
    }

    function clearSchedulePreview(message) {
        $('#companyLoanStartCutoff, #companyLoanEndMonth, #companyLoanEndCutoff, #companyLoanInstallmentCount, #companyLoanRegularAmortization, #companyLoanFinalAmortization').val('-');
        $('#companyLoanAmortizationPreview').text(message || 'Select coverage, payroll periods, and Payable Term. The server will calculate the complete deduction schedule.');
    }

    function updateSchedulePeriods() {
        const weekly = $('#companyLoanCoverage').val() === 'weekly';
        $('#companyLoanCutoffPeriodSelection').toggleClass('d-none', weekly);
        $('#companyLoanWeeklyPeriodSelection').toggleClass('d-none', !weekly);
        $('#companyLoanCutoffPeriodSelection input').prop('disabled', weekly);
        $('#companyLoanWeeklyPeriodSelection input').prop('disabled', !weekly);
        const $weeks = $('#companyLoanWeeklyPeriodSelection .company-loan-week');
        $('#companyLoanSelectAllWeeks').prop('checked', weekly && $weeks.length > 0 && $weeks.filter(':checked').length === $weeks.length);
        refreshTermOptions();
    }

    function updateAmortization() {
        const amount = Number($('#approvedAmount').val() || 0);
        const months = Number($('#approvedTermMonths').val() || 0);
        if (amount > 0 && months > 0) {
            $('#monthlyAmortization').val((amount / months).toFixed(2));
        } else {
            $('#monthlyAmortization').val('');
        }
    }

    function renderTermOptions(data, historicalTerm) {
        const $select = $('#approvedTermMonths');
        const options = Array.isArray(data?.options) ? data.options.map(Number).filter(Number.isFinite) : [];
        const current = String($select.val() || historicalTerm || '');
        const values = new Set(options.map(String));
        if (historicalTerm > 0 && !values.has(String(historicalTerm))) options.push(historicalTerm);
        $select.empty().append(new Option(options.length ? 'Select an eligible term' : 'No eligible term available', ''));
        options.forEach(function (months) {
            const historical = Number(months) === Number(historicalTerm) && !values.has(String(months));
            $select.append(new Option(`${months} month${Number(months) === 1 ? '' : 's'}${historical ? ' (historical)' : ''}`, months));
        });
        $select.val(options.map(String).includes(current) ? current : '');
        $select.prop('disabled', options.length === 0).trigger('change.select2');
        $('#companyLoanTermOptionsMessage').text(data?.message || 'The available term is calculated from the employee payroll schedule.');
        updateAmortization();
        if (!$('#approvedTermMonths').val()) clearSchedulePreview(options.length ? 'Select a Payable Term to preview the schedule.' : (data?.message || 'No eligible repayment term is available for the selected payroll periods.'));
    }

    function refreshTermOptions() {
        if (!CFG.canApprove) return;
        const id = $('#approvalRequestId').val();
        const coverage = $('#companyLoanCoverage').val();
        const periods = selectedPeriods();
        const historicalTerm = Number($('#approvedTermMonths').data('historical-term') || 0);
        if (!id || !coverage || periods.length === 0) {
            renderTermOptions({ options: [], message: 'Select at least one payroll period to determine the eligible Payable Term options.' }, historicalTerm);
            return;
        }
        const requestSequence = ++termOptionsRequestSequence;
        $('#approvedTermMonths').prop('disabled', true);
        $.ajax({
            type: 'POST',
            url: ROUTES.termOptions.replace('__ID__', id),
            data: $('#companyLoanApprovalForm').serialize(),
            headers: { 'X-CSRF-TOKEN': CSRF }
        }).done(function (response) {
            if (requestSequence !== termOptionsRequestSequence) return;
            renderTermOptions(response.data || {}, historicalTerm);
            calculateSchedule();
        }).fail(function (xhr) {
            if (requestSequence !== termOptionsRequestSequence) return;
            renderTermOptions({ options: historicalTerm ? [historicalTerm] : [], message: xhr.responseJSON?.message || 'Unable to determine eligible repayment terms.' }, historicalTerm);
        });
    }

    function calculateSchedule() {
        if (!CFG.canApprove) return;
        const id = $('#approvalRequestId').val();
        const amount = Number($('#approvedAmount').val() || 0);
        const term = Number($('#approvedTermMonths').val() || 0);
        const periods = selectedPeriods();
        if (!id || amount <= 0 || term <= 0 || !$('#companyLoanStartMonth').val() || periods.length === 0) {
            clearSchedulePreview('Select coverage, payroll periods, and Payable Term. The server will calculate the complete deduction schedule.');
            return;
        }
        updateAmortization();
        const requestSequence = ++scheduleRequestSequence;
        $.ajax({
            type: 'POST',
            url: ROUTES.preview.replace('__ID__', id),
            data: $('#companyLoanApprovalForm').serialize(),
            headers: { 'X-CSRF-TOKEN': CSRF }
        }).done(function (response) {
            if (requestSequence !== scheduleRequestSequence) return;
            const data = response.data || {};
            const start = data.start || {};
            const end = data.end || {};
            $('#companyLoanStartCutoff').val(start.label || '-');
            $('#companyLoanEndMonth').val(end.year && end.month ? `${end.year}-${String(end.month).padStart(2, '0')}` : '-');
            $('#companyLoanEndCutoff').val(end.label || '-');
            $('#companyLoanInstallmentCount').val(data.installment_count || 0);
            $('#companyLoanRegularAmortization').val(money(data.regular_amortization));
            $('#companyLoanFinalAmortization').val(money(data.final_amortization));
            $('#companyLoanAmortizationPreview').text(`${data.installment_count || 0} payroll installment(s). Regular: PHP ${money(data.regular_amortization)}. Final: PHP ${money(data.final_amortization)}.`);
        }).fail(function (xhr) {
            if (requestSequence === scheduleRequestSequence) clearSchedulePreview(xhr.responseJSON?.message || 'Unable to calculate the Company Loan schedule.');
        });
    }

    function selectCompanyLoansDeduction() {
        if (companyLoansDeductionId) {
            $('#companyLoanDeduction').val(String(companyLoansDeductionId)).trigger('change');
        }
    }

    function initDeductionSelect2() {
        const $select = $('#companyLoanDeduction');
        if (!$.fn.select2) return;
        if ($select.length && !$select.hasClass('select2-hidden-accessible')) {
            $select.select2({
                width: '100%',
                dropdownParent: $('#companyLoanViewModal'),
                placeholder: 'Select deduction',
                allowClear: false,
                minimumResultsForSearch: Infinity
            });
        }
        const $coverage = $('#companyLoanCoverage');
        if ($coverage.length && !$coverage.hasClass('select2-hidden-accessible')) {
            $coverage.select2({
                width: '100%',
                dropdownParent: $('#companyLoanViewModal'),
                minimumResultsForSearch: Infinity
            });
        }
        const $term = $('#approvedTermMonths');
        if ($term.length && !$term.hasClass('select2-hidden-accessible')) {
            $term.select2({
                width: '100%',
                dropdownParent: $('#companyLoanViewModal'),
                minimumResultsForSearch: Infinity,
                placeholder: 'Select an eligible term'
            });
        }
    }

    function openView(row) {
        const pending = row.status === 'pending';
        $('#companyLoanViewTitle').text('Company Loan Review');
        $('#companyLoanViewBody .company-loan-review-content').html(renderReviewDetails(row));
        $.get(ROUTES.histories.replace('__ID__', row.id)).done(function (response) {
            $('#companyLoanViewBody .company-loan-review-content').html(renderReviewDetails(row, response.data || []));
        });

        const $form = $('#companyLoanApprovalForm');
        $form.find('input, select, textarea').prop('disabled', false);
        $form[0].reset();
        $('#companyLoanDeduction').val('').trigger('change');
        if (pending) selectCompanyLoansDeduction();
        $('#approvalRequestId').val(row.id);
        const initialAmount = row.approved_amount !== null && row.approved_amount !== undefined
            ? Number(row.approved_amount)
            : Number(row.requested_amount || 0);
        $('#approvedAmount').val(initialAmount.toFixed(2)).attr('max', Number(row.requested_amount || 0).toFixed(2));
        const coverage = row.coverage_type || 'cutoff';
        const persistedPeriods = Array.isArray(row.selected_periods) ? row.selected_periods.map(Number) : [];
        $('#approvedTermMonths').data('historical-term', Number(row.approved_term_months || row.requested_term_months || 0));
        $('#companyLoanCoverage').val(coverage).trigger('change');
        $('#companyLoanStartMonth').val(row.start_month || CFG.defaultStartMonth || '').attr('min', CFG.defaultStartMonth || '');
        $('#companyLoanRemarks').val(pending ? '' : (row.status === 'rejected' ? (row.rejected_reason || '') : (row.remarks || '')));
        $('#companyLoanDecisionError').empty();
        $('#companyLoanCutoffPeriodSelection input').each(function () {
            this.checked = coverage === 'cutoff' ? (persistedPeriods.length ? persistedPeriods.includes(Number(this.value)) : true) : false;
        });
        $('#companyLoanWeeklyPeriodSelection input').each(function () {
            const week = Number(this.value);
            this.checked = coverage === 'weekly' && (persistedPeriods.length ? persistedPeriods.includes(week) || persistedPeriods.includes(week + 3) : true);
        });
        if (!pending && row.deduction_id) $('#companyLoanDeduction').val(String(row.deduction_id)).trigger('change');
        updateSchedulePeriods();
        renderTermOptions({ options: [Number(row.approved_term_months || row.requested_term_months || 0)].filter(Boolean) }, Number(row.approved_term_months || row.requested_term_months || 0));
        $('#approvedTermMonths').val(String(row.approved_term_months || row.requested_term_months || '')).trigger('change.select2');
        updateAmortization();
        calculateSchedule();
        if (pending) refreshTermOptions();
        if (!pending) {
            $form.find('input, select, textarea').prop('disabled', true);
            $('#approvalRequestId').prop('disabled', false);
        }

        const footer = [];
        if (pending && CFG.canReject) {
            footer.push('<button type="button" class="btn btn-outline-danger" id="companyLoanViewReject"><i class="fas fa-ban me-1" aria-hidden="true"></i>Disapprove</button>');
        }
        if (pending && CFG.canApprove) {
            footer.push('<button type="button" class="btn btn-success" id="companyLoanViewApprove"><i class="fas fa-check me-1" aria-hidden="true"></i>Approve</button>');
        }
        footer.push('<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i>Close</button>');
        $('#companyLoanViewFooter').html(footer.join(''));
        bootstrap.Modal.getOrCreateInstance(document.getElementById('companyLoanViewModal')).show();
    }

    function loadRows() {
        $.get(ROUTES.list, { status: $('#companyLoanFilterStatus').val() || 'pending' })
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
                        money(row.requested_amount),
                        `${escapeHtml(row.requested_term_months)} months`,
                        purpose,
                        escapeHtml(row.requested_at || ''),
                        statusBadge(row.status),
                        actionButtons(row)
                    ]);
                });
                table.draw(false);
            })
            .fail(function (xhr) {
                Swal.fire('Error', xhr.responseJSON?.message || 'Unable to load Company Loan requests.', 'error');
            });
    }

    function loadDeductions() {
        $.get(ROUTES.deductions).done(function (response) {
            const options = ['<option value="">Select deduction</option>'];
            const deductions = response.data || [];
            deductions.forEach(function (deduction) {
                options.push(`<option value="${escapeHtml(deduction.id)}">${escapeHtml(deduction.name)}</option>`);
            });
            $('#companyLoanDeduction').html(options.join(''));
            initDeductionSelect2();
            const companyLoans = deductions.find(function (deduction) {
                return String(deduction.name || '').trim().toLowerCase() === 'company loans';
            });
            companyLoansDeductionId = response.default_id ? String(response.default_id) : (companyLoans ? String(companyLoans.id) : '');
            selectCompanyLoansDeduction();
        }).fail(function () {
            $('#companyLoanDeduction').html('<option value="">Unable to load deductions</option>');
            initDeductionSelect2();
        });
    }

    function showDecisionError(message) {
        $('#companyLoanDecisionError').html(escapeHtml(message || 'Unable to complete this decision.'));
    }

    function submitApproval(event) {
        event.preventDefault();
        const form = document.getElementById('companyLoanApprovalForm');
        if (!form.reportValidity()) return;
        const id = $('#approvalRequestId').val();
        $('#companyLoanViewApprove').prop('disabled', true);
        $.ajax({
            method: 'POST',
            url: ROUTES.approve.replace('__ID__', id),
            data: $(form).serialize(),
            headers: { 'X-CSRF-TOKEN': CSRF }
        }).done(function (response) {
            bootstrap.Modal.getInstance(document.getElementById('companyLoanViewModal'))?.hide();
            Swal.fire('Approved', response.message || 'Company Loan approved and scheduled.', 'success');
            loadRows();
        }).fail(function (xhr) {
            const errors = xhr.responseJSON?.errors || {};
            const message = Object.values(errors).map((items) => items?.[0]).filter(Boolean).join(' ') || xhr.responseJSON?.message || 'Unable to approve this request.';
            showDecisionError(message);
        }).always(function () {
            $('#companyLoanViewApprove').prop('disabled', false);
        });
    }

    function submitRejection() {
        const id = $('#approvalRequestId').val();
        const reason = String($('#companyLoanRemarks').val() || '').trim();
        if (reason.length < 3) {
            showDecisionError('Add a short remark before disapproving this request.');
            $('#companyLoanRemarks').trigger('focus');
            return;
        }
        $('#companyLoanViewReject').prop('disabled', true);
        $.ajax({
            method: 'POST',
            url: ROUTES.reject.replace('__ID__', id),
            data: { _token: CSRF, rejected_reason: reason },
            headers: { 'X-CSRF-TOKEN': CSRF }
        }).done(function (response) {
            bootstrap.Modal.getInstance(document.getElementById('companyLoanViewModal'))?.hide();
            Swal.fire('Disapproved', response.message || 'Company Loan request disapproved.', 'success');
            loadRows();
        }).fail(function (xhr) {
            const errors = xhr.responseJSON?.errors || {};
            const message = Object.values(errors).map((items) => items?.[0]).filter(Boolean).join(' ') || xhr.responseJSON?.message || 'Unable to disapprove this request.';
            showDecisionError(message);
        }).always(function () {
            $('#companyLoanViewReject').prop('disabled', false);
        });
    }

    $(function () {
        const $statusFilter = $('#companyLoanFilterStatus');
        if ($.fn.select2 && !$statusFilter.hasClass('select2-hidden-accessible')) {
            $statusFilter.select2({ width: '100%', minimumResultsForSearch: Infinity });
        }

        initTable();
        loadRows();
        if (CFG.canApprove) loadDeductions();
        $statusFilter.on('change', loadRows);
        initDeductionSelect2();
        $('#companyLoanCoverage').on('change', updateSchedulePeriods);
        $('#approvedAmount').on('input change', function () { updateAmortization(); calculateSchedule(); });
        $('#approvedTermMonths').on('change', function () { updateAmortization(); calculateSchedule(); });
        $('#companyLoanStartMonth').on('change', function () { refreshTermOptions(); calculateSchedule(); });
        $('#companyLoanCutoffPeriodSelection input, #companyLoanWeeklyPeriodSelection input').on('change', function () {
            updateSchedulePeriods();
            calculateSchedule();
        });
        $('#companyLoanSelectAllWeeks').on('change', function () {
            $('#companyLoanWeeklyPeriodSelection .company-loan-week').prop('checked', this.checked);
            calculateSchedule();
        });
        $('#companyLoanApprovalForm').on('submit', submitApproval);
        $('#companyLoanAdminTable tbody').on('click', '.btn-company-loan-view', function () {
            const row = rowsById.get(String($(this).data('id')));
            if (row) openView(row);
        });
        $(document).on('click', '#companyLoanViewApprove', function () {
            $('#companyLoanApprovalForm').trigger('submit');
        });
        $(document).on('click', '#companyLoanViewReject', submitRejection);
    });
})(jQuery);
