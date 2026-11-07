(function ($) {
    'use strict';

    const CFG = window.companyLoanAdminConfig || {};
    const ROUTES = CFG.routes || {};
    const CSRF = CFG.csrfToken || '';
    const FILTER_STATE = window.HrmisFilterState?.create(CFG.filterState || {});
    let table = null;
    let additionalTable = null;
    let additionalRowsById = new Map();
    let rowsById = new Map();
    let companyLoansDeductionId = '';
    let scheduleRequestSequence = 0;
    let termOptionsRequestSequence = 0;
    let reviewDetailsSequence = 0;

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

    function initAdditionalTable() {
        if (!$.fn.DataTable || !$('#companyLoanAdditionalTable').length) return;
        if ($.fn.DataTable.isDataTable('#companyLoanAdditionalTable')) {
            additionalTable = $('#companyLoanAdditionalTable').DataTable();
            return;
        }
        additionalTable = $('#companyLoanAdditionalTable').DataTable({
            paging: true, searching: true, ordering: false, lengthChange: true,
            pageLength: 25, lengthMenu: [10, 25, 50, 100], autoWidth: false,
            responsive: false, scrollX: false, dom: "<'dt-scroll'tr>",
            columnDefs: [{ targets: [0, 1, 3, 4, 5, 6, 7, 8], className: 'text-nowrap' }, { targets: [12], orderable: false, searchable: false }],
            language: { emptyTable: 'No additional deduction requests found.' }
        });
        window.LeaveCreditDataTableFooter?.bind(additionalTable);
        $('#companyLoanAdditionalSearch').on('input', function () { additionalTable.search(this.value).draw(); });
    }

    function loadAdditionalRequests() {
        if (!additionalTable) initAdditionalTable();
        if (!additionalTable) return;
        $.get(ROUTES.additionalRequests, {
            status: $('#companyLoanAdditionalStatus').val() || 'pending',
            branch_id: $('#companyLoanAdditionalBranch').val() || '',
            department_id: $('#companyLoanAdditionalDepartment').val() || ''
        }).done(function (response) {
            const rows = response.data || [];
            additionalRowsById = new Map();
            additionalTable.settings()[0].oLanguage.sEmptyTable = ($('#companyLoanAdditionalStatus').val() || 'pending') === 'pending'
                ? 'No pending additional deduction requests.' : 'No additional deduction requests found.';
            additionalTable.clear();
            rows.forEach(function (row, index) {
                additionalRowsById.set(String(row.id), row);
                const tone = row.status === 'approved' ? 'success' : row.status === 'rejected' ? 'danger' : 'warning';
                const label = row.status === 'rejected' ? 'Disapproved' : row.status === 'pending' ? 'Pending HR Review' : 'Approved';
                const action = row.status === 'pending' && (CFG.canApproveAdditional || CFG.canRejectAdditional)
                    ? `<button type="button" class="btn btn-sm btn-outline-primary btn-review-company-loan-additional" data-id="${escapeHtml(row.id)}">Review</button>` : '';
                additionalTable.row.add([
                    index + 1, `#${escapeHtml(row.id)}`, `${escapeHtml(row.employee_code)} ${escapeHtml(row.employee_name)}`,
                    `#${escapeHtml(row.company_loan_request_id)}`, money(row.approved_loan_amount), money(row.remaining_balance),
                    money(row.base_deduction), money(row.current_additional_deduction), money(row.requested_amount),
                    escapeHtml(row.requested_effective_period_label || row.requested_effective_period),
                    `<span class="badge bg-${tone}">${label}</span>`, escapeHtml(row.requested_at || ''),
                    `<div class="d-flex justify-content-end">${action}</div>`
                ]);
            });
            additionalTable.draw(false);
        }).fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Unable to load additional Company Loan deduction requests.', 'error'));
    }

    function openAdditionalReview(id) {
        const row = additionalRowsById.get(String(id));
        if (!row) return;
        $.get(ROUTES.additionalCutoffs.replace('__ID__', id)).done(function (response) {
            const periods = response.data || [];
            if (!periods.length) {
                Swal.fire('No payroll periods available', 'There are no future unposted payroll periods available for this Company Loan. The request cannot be approved retroactively.', 'warning');
                return;
            }
            $('#companyLoanAdditionalReviewId').val(id);
            $('#companyLoanAdditionalApprovedAmount').val(row.requested_amount).attr('max', row.requested_amount);
            const options = periods.map(period => `<option value="${escapeHtml(period.key)}">${escapeHtml(period.label)}</option>`).join('');
            $('#companyLoanAdditionalApprovedPeriod').html('<option value="">Select an available payroll period</option>' + options);
            const requested = periods.some(period => period.key === response.requested_period) ? response.requested_period : '';
            $('#companyLoanAdditionalApprovedPeriod').val(requested);
            $('#companyLoanAdditionalReviewerRemarks').val('');
            $('#companyLoanAdditionalReviewSummary').html(`<div class="approval-summary-top"><div class="approval-summary-employee"><div class="approval-summary-avatar"><i class="fas fa-user" aria-hidden="true"></i></div><div><div class="approval-summary-eyebrow">Company Loan #${escapeHtml(row.company_loan_request_id)}</div><div class="approval-summary-name">${escapeHtml(row.employee_name)}</div><div class="approval-summary-request-id">${escapeHtml(row.employee_code)} · Filed ${escapeHtml(row.requested_at || '-')}</div></div></div><div class="approval-summary-amount"><div class="approval-summary-eyebrow">Requested per payroll</div><strong>PHP ${money(row.requested_amount)}</strong></div></div><div class="approval-summary-grid mt-3"><div><div class="approval-summary-label">Remaining loan balance</div><div class="approval-summary-value">PHP ${money(row.remaining_balance)}</div></div><div><div class="approval-summary-label">Current base deduction</div><div class="approval-summary-value">PHP ${money(row.base_deduction)}</div></div><div><div class="approval-summary-label">Requested first period</div><div class="approval-summary-value">${escapeHtml(response.requested_period_label || row.requested_effective_period_label || '-')}</div></div><div><div class="approval-summary-label">Employee reason</div><div class="approval-summary-value approval-summary-value--muted">${escapeHtml(response.employee_reason || row.employee_reason || '-')}</div></div></div>`);
            $('#companyLoanAdditionalReviewForm button[type="submit"]').toggle(!!CFG.canApproveAdditional);
            $('#companyLoanAdditionalRejectButton').toggle(!!CFG.canRejectAdditional);
            bootstrap.Modal.getOrCreateInstance(document.getElementById('companyLoanAdditionalReviewModal')).show();
        }).fail(xhr => Swal.fire('Unable to load periods', xhr.responseJSON?.message || 'Unable to load available payroll periods.', 'error'));
    }

    function submitAdditionalApproval(event) {
        event.preventDefault();
        if (!CFG.canApproveAdditional) return;
        const form = document.getElementById('companyLoanAdditionalReviewForm');
        if (!form.reportValidity()) return;
        const id = $('#companyLoanAdditionalReviewId').val();
        $.ajax({ method: 'POST', url: ROUTES.additionalApprove.replace('__ID__', id), data: $(form).serialize(), headers: { 'X-CSRF-TOKEN': CSRF } })
            .done(response => { bootstrap.Modal.getInstance(document.getElementById('companyLoanAdditionalReviewModal'))?.hide(); Swal.fire('Approved', response.message || 'Additional Company Loan deduction approved.', 'success'); loadAdditionalRequests(); loadRows(); })
            .fail(xhr => { const errors = xhr.responseJSON?.errors || {}; const message = Object.values(errors).map(items => items?.[0]).filter(Boolean).join(' ') || xhr.responseJSON?.message || 'Unable to approve this request.'; Swal.fire('Unable to approve', message, 'error'); });
    }

    function submitAdditionalRejection(event) {
        event.preventDefault();
        if (!CFG.canRejectAdditional) return;
        const form = document.getElementById('companyLoanAdditionalRejectForm');
        if (!form.reportValidity()) return;
        const id = $('#companyLoanAdditionalRejectId').val();
        $.ajax({ method: 'POST', url: ROUTES.additionalReject.replace('__ID__', id), data: $(form).serialize(), headers: { 'X-CSRF-TOKEN': CSRF } })
            .done(response => { bootstrap.Modal.getInstance(document.getElementById('companyLoanAdditionalRejectModal'))?.hide(); Swal.fire('Disapproved', response.message || 'Additional Company Loan deduction disapproved.', 'success'); loadAdditionalRequests(); })
            .fail(xhr => { const errors = xhr.responseJSON?.errors || {}; const message = Object.values(errors).map(items => items?.[0]).filter(Boolean).join(' ') || xhr.responseJSON?.message || 'Unable to disapprove this request.'; Swal.fire('Unable to disapprove', message, 'error'); });
    }

    function actionButtons(row) {
        const view = `<button type="button" class="btn btn-sm btn-outline-primary btn-company-loan-view" data-id="${escapeHtml(row.id)}" title="Review request" aria-label="Review Company Loan request"><i class="fas fa-eye" aria-hidden="true"></i></button>`;
        return `<div class="d-flex justify-content-end gap-1">${view}</div>`;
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

    function companyLoanDetailInfo(label, value, className = '') {
        const hasValue = value !== null && value !== undefined && String(value).trim() !== '';
        return `<div class="details-info-item ${className}"><div class="details-info-label">${escapeHtml(label)}</div><div class="details-info-value${hasValue ? '' : ' details-info-value--muted'}">${hasValue ? value : '-'}</div></div>`;
    }

    function companyLoanDetailStat(label, value, hint, className = '') {
        return `<div class="details-stat ${className}"><div class="details-stat-label">${escapeHtml(label)}</div><div class="details-stat-value">${value}</div>${hint ? `<div class="details-stat-hint">${escapeHtml(hint)}</div>` : ''}</div>`;
    }

    function companyLoanDetailCard(title, subtitle, icon, body, className = '') {
        return `<section class="details-card ${className}"><div class="details-card-header"><div class="details-card-icon"><i class="fas ${icon}" aria-hidden="true"></i></div><div><h6 class="details-card-title">${escapeHtml(title)}</h6><small class="details-card-subtitle">${escapeHtml(subtitle)}</small></div></div><div class="details-card-body">${body}</div></section>`;
    }

    function companyLoanScheduleBadge(status) {
        const colors = { pending: 'warning', approved: 'info', ongoing: 'primary', fully_paid: 'success', rejected: 'danger', cancelled: 'secondary' };
        const label = status === 'rejected' ? 'Disapproved' : String(status || '').replaceAll('_', ' ');
        return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(label)}</span>`;
    }

    function renderProjectedAmortization(schedules, meta = null, error = '') {
        const rows = Array.isArray(schedules) ? schedules : [];
        const message = error || (schedules === null ? 'Loading projected payroll amortization...' : 'No future payroll amortization is available yet.');
        const page = Number(meta?.page || 1);
        const lastPage = Number(meta?.last_page || 1);
        const total = Number(meta?.total || 0);
        const perPage = Number(meta?.per_page || 50);
        const from = total ? ((page - 1) * perPage) + 1 : 0;
        const to = Math.min(page * perPage, total);
        const pagination = lastPage > 1
            ? `<div class="details-table-pagination"><span>Showing ${from} to ${to} of ${total} entries</span><div><button type="button" class="btn btn-sm btn-outline-primary company-loan-schedule-page" data-page="${page - 1}" ${page <= 1 ? 'disabled' : ''}>Previous</button><span>Page ${page} of ${lastPage}</span><button type="button" class="btn btn-sm btn-outline-primary company-loan-schedule-page" data-page="${page + 1}" ${page >= lastPage ? 'disabled' : ''}>Next</button></div></div>`
            : '';
        const sequenceOffset = (page - 1) * perPage;
        return `<section class="details-card details-table-card"><div class="details-card-header"><div class="details-card-icon"><i class="fas fa-table" aria-hidden="true"></i></div><div><h6 class="details-card-title">Projected amortization</h6><small class="details-card-subtitle">Each scheduled deduction and the balance after it.</small></div></div><div class="details-table-wrap table-responsive"><table class="table table-hover details-table"><thead><tr><th>No.</th><th>Payroll period</th><th>Base amount</th><th>Additional</th><th>Total</th><th>Balance after</th><th>Status</th></tr></thead><tbody>${rows.length ? rows.map((schedule, index) => `<tr><td>${escapeHtml(schedule.installment_sequence ?? (sequenceOffset + index + 1))}</td><td>${escapeHtml(schedule.payroll_cutoff_label || '-')}</td><td>${money(schedule.base_amount)}</td><td>${money(schedule.additional_amount)}</td><td>${money(schedule.projected_total)}</td><td>${money(schedule.remaining_after)}</td><td>${companyLoanScheduleBadge(schedule.status)}</td></tr>`).join('') : `<tr><td colspan="7" class="details-empty">${escapeHtml(message)}</td></tr>`}</tbody></table></div>${pagination}</section>`;
    }

    function renderReviewDetails(row, histories = [], schedules = null, scheduleMeta = null, scheduleError = '') {
        const employee = row.employee_name || 'Unknown employee';
        const approved = row.status === 'approved';
        const rejected = row.status === 'rejected';
        const statusLabel = row.status === 'pending' ? 'Pending HR Review' : approved ? 'Approved' : 'Disapproved';
        const approvedAmount = Number(row.approved_amount || 0);
        const requestedAmount = Number(row.requested_amount || 0);
        const paidAmount = Number(row.paid_amount || 0);
        const remainingBalance = Number(row.remaining_balance || 0);
        const balanceTotal = Math.max(approvedAmount, paidAmount + remainingBalance, requestedAmount, 0);
        const paidPercent = balanceTotal > 0 ? Math.min(100, Math.max(0, (paidAmount / balanceTotal) * 100)) : 0;
        const baseDeduction = Number(row.base_deduction_per_payroll || 0);
        const additionalDeduction = Number(row.additional_recurring_deduction || 0);
        const effectiveDeduction = Number(row.effective_recurring_deduction || 0);
        const deductionSchedule = `${row.coverage_type === 'weekly' ? 'Weekly' : 'Regular cut-off'}: ${scheduleDescription(row)}`;
        const hrDecision = histories.find(item => ['hr_approved', 'hr_rejected'].includes(item.action));
        const letter = row.letter_url
            ? `<a href="${escapeHtml(row.letter_url)}" target="_blank" rel="noopener noreferrer">View / Download Letter</a><div class="details-info-value details-info-value--muted">${escapeHtml(row.letter_name || 'Supporting letter')}</div>`
            : '-';
        const departmentStatus = row.department_approval_status === 'approved'
            ? '<span class="badge bg-success">Approved</span>'
            : row.department_approval_status === 'rejected'
                ? '<span class="badge bg-danger">Disapproved</span>'
                : '<span class="badge bg-secondary">Pending</span>';
        const historyRows = histories.length
            ? histories.map(item => `<tr><td>${escapeHtml(item.created_at || '-')}</td><td>${escapeHtml(String(item.action || '').replaceAll('_', ' '))}</td><td>${escapeHtml(item.description || '-')}</td><td>${escapeHtml(item.actor || '-')}</td></tr>`).join('')
            : '<tr><td colspan="4" class="details-empty">No request history recorded.</td></tr>';

        return `
            <div class="details-hero">
                <div class="details-employee">
                    <div class="details-avatar">${escapeHtml((employee.split(/\s+/).filter(Boolean).slice(0, 2).map(part => part.charAt(0)).join('') || 'E').toUpperCase())}</div>
                    <div>
                        <div class="details-eyebrow">Company Loan Request</div>
                        <h3 class="details-employee-name">${escapeHtml(employee)}</h3>
                        <div class="details-employee-meta">${escapeHtml([row.employee_code, row.department, row.branch].filter(Boolean).join(' • ') || 'Employee information')}</div>
                    </div>
                </div>
                <div class="details-hero-status">
                    <span class="badge bg-${row.status === 'pending' ? 'warning text-dark' : approved ? 'info' : 'danger'}">${escapeHtml(statusLabel)}</span>
                    <small>Current request status</small>
                </div>
            </div>

            <div class="details-stat-grid">
                ${companyLoanDetailStat('Requested amount', money(requestedAmount), 'Original request', 'details-stat--primary')}
                ${companyLoanDetailStat('Approved amount', approvedAmount > 0 ? money(approvedAmount) : '-', approvedAmount > 0 ? 'Approved for payroll' : 'Not approved yet')}
                ${companyLoanDetailStat('Remaining balance', money(remainingBalance), `${Math.round(paidPercent)}% paid`)}
                ${companyLoanDetailStat('Effective deduction', approved ? money(effectiveDeduction) : '-', approved ? (row.coverage_type === 'weekly' ? 'Per weekly payroll' : 'Per payroll cut-off') : 'Set by HR after review')}
            </div>

            <div class="details-content-grid">
                <div class="details-column">
                    ${companyLoanDetailCard('Request information', 'What the employee submitted', 'fa-file-alt', `
                        <div class="details-info-grid">
                            ${companyLoanDetailInfo('Reason', escapeHtml(row.purpose || '-'))}
                            ${companyLoanDetailInfo('Preferred repayment term', escapeHtml(`${row.requested_term_months || '-'} months`))}
                            ${companyLoanDetailInfo('Requested at', escapeHtml(row.requested_at || '-'))}
                            ${companyLoanDetailInfo('Payroll deduction authorization', row.authorized_for_deduction ? '<span class="badge bg-success">Authorized</span>' : '<span class="badge bg-secondary">Not authorized</span>')}
                            ${companyLoanDetailInfo('Authorized at', escapeHtml(row.authorized_at || '-'))}
                            ${companyLoanDetailInfo('Supporting letter', letter, 'details-info-item--wide')}
                        </div>
                    `)}
                    ${companyLoanDetailCard('Repayment setup', 'How the approved amount will be collected', 'fa-calendar-alt', `
                        <div class="details-info-grid">
                            ${companyLoanDetailInfo('Approved amount', approved ? `PHP ${money(row.approved_amount)}` : '-')}
                            ${companyLoanDetailInfo('Repayment term', approved ? `${escapeHtml(row.approved_term_months || '-')} months` : '-')}
                            ${companyLoanDetailInfo('Payroll deduction', escapeHtml(row.deduction_name || '-'))}
                            ${companyLoanDetailInfo('Monthly amortization', row.monthly_amortization !== null && row.monthly_amortization !== undefined ? `PHP ${money(row.monthly_amortization)}` : '-')}
                            ${companyLoanDetailInfo('Effective deduction per payroll', approved ? `PHP ${money(effectiveDeduction)}` : '-')}
                            ${companyLoanDetailInfo('Deduction schedule', approved ? escapeHtml(deductionSchedule) : '-')}
                            ${companyLoanDetailInfo('First deduction month', escapeHtml(row.start_month || '-'))}
                            ${companyLoanDetailInfo('Payroll loan record', row.emloan_id ? `#${escapeHtml(row.emloan_id)}` : '-')}
                            ${companyLoanDetailInfo('HR remarks', escapeHtml(row.remarks || '-'), 'details-info-item--wide')}
                            ${companyLoanDetailInfo('Disapproval reason', escapeHtml(rejected ? row.rejected_reason || '-' : '-'), 'details-info-item--wide')}
                        </div>
                    `)}
                </div>

                <div class="details-column">
                    <section class="details-card details-balance-card">
                        <div class="details-card-header"><div class="details-card-icon"><i class="fas fa-chart-line" aria-hidden="true"></i></div><div><h6 class="details-card-title">Balance progress</h6><small class="details-card-subtitle">Paid versus the approved amount</small></div></div>
                        <div class="details-card-body">
                            <div class="details-balance-head"><div><div class="details-balance-caption">Paid so far</div><div class="details-balance-total">${money(paidAmount)}</div></div><div class="text-end"><div class="details-balance-caption">Total to repay</div><div class="fw-bold">${money(balanceTotal)}</div></div></div>
                            <div class="details-progress" aria-label="Repayment progress"><div class="details-progress-bar" style="width:${paidPercent.toFixed(2)}%"></div></div>
                            <div class="details-progress-label"><span>${Math.round(paidPercent)}% paid</span><span>${money(remainingBalance)} remaining</span></div>
                            <div class="details-balance-list"><div class="details-balance-row"><span>Base deduction</span><span>${money(baseDeduction)}</span></div><div class="details-balance-row"><span>Additional deduction</span><span>${money(additionalDeduction)}</span></div><div class="details-balance-row"><span>Successful deductions</span><span>${escapeHtml(row.successful_deduction_count ?? 0)}</span></div></div>
                        </div>
                    </section>

                    ${companyLoanDetailCard('Approval ownership', 'People and organizational context', 'fa-user-check', `
                        <div class="details-info-grid">
                            ${companyLoanDetailInfo('Department approver', escapeHtml(row.department_approver_name || '-'), 'details-info-item--wide')}
                            ${companyLoanDetailInfo('Department approval', departmentStatus)}
                            ${companyLoanDetailInfo('Approved by', escapeHtml(row.department_approved_by_name || '-'))}
                            ${companyLoanDetailInfo('Approved at', escapeHtml(row.department_approved_at || '-'))}
                            ${companyLoanDetailInfo('HR reviewer', escapeHtml(hrDecision?.actor || '-'))}
                            ${companyLoanDetailInfo('Department', escapeHtml(row.department || '-'))}
                            ${companyLoanDetailInfo('Branch', escapeHtml(row.branch || '-'))}
                            ${companyLoanDetailInfo('Department remarks', escapeHtml(row.department_approval_remarks || '-'), 'details-info-item--wide')}
                        </div>
                    `)}
                </div>
            </div>

            ${renderProjectedAmortization(schedules, scheduleMeta, scheduleError)}

            <section class="details-card details-table-card">
                <div class="details-card-header"><div class="details-card-icon"><i class="fas fa-history" aria-hidden="true"></i></div><div><h6 class="details-card-title">Request history</h6><small class="details-card-subtitle">Recorded actions related to this request.</small></div></div>
                <div class="details-table-wrap table-responsive"><table class="table table-hover details-table"><thead><tr><th>Date</th><th>Action</th><th>Description</th><th>Actor</th></tr></thead><tbody>${historyRows}</tbody></table></div>
            </section>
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

    function renderTermAvailability(data) {
        const $term = $('#approvedTermMonths');
        const available = data?.available === true;
        $term.prop('disabled', !available);
        updateAmortization();
        if (!available) {
            clearSchedulePreview(data?.message || 'No eligible payroll period is available for the selected schedule.');
        }
    }

    function refreshTermOptions() {
        if (!CFG.canApprove) return;
        const id = $('#approvalRequestId').val();
        const coverage = $('#companyLoanCoverage').val();
        const periods = selectedPeriods();
        if (!id || !coverage || periods.length === 0) {
            renderTermAvailability({ available: false, message: 'Select at least one payroll period to preview the Company Loan schedule.' });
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
            renderTermAvailability(response.data || {});
            if (response.data?.available) calculateSchedule();
        }).fail(function (xhr) {
            if (requestSequence !== termOptionsRequestSequence) return;
            renderTermAvailability({ available: false, message: xhr.responseJSON?.message || 'Unable to determine an eligible payroll schedule.' });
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
    }

    function openView(row) {
        const pending = row.status === 'pending';
        const canReview = pending && (!!CFG.canApprove || !!CFG.canReject);
        const detailsSequence = ++reviewDetailsSequence;
        let histories = [];
        let schedules = null;
        let scheduleMeta = null;
        let scheduleError = '';
        const refreshDetails = () => {
            if (detailsSequence === reviewDetailsSequence) {
                $('#companyLoanViewBody .company-loan-review-content').html(renderReviewDetails(row, histories, schedules, scheduleMeta, scheduleError));
            }
        };
        const loadProjectedAmortization = (page = 1) => {
            $.get(ROUTES.projectedAmortization.replace('__ID__', row.id), { page }).done(function (response) {
                if (detailsSequence !== reviewDetailsSequence) return;
                schedules = response.data || [];
                scheduleMeta = response.meta || null;
                scheduleError = '';
                refreshDetails();
            }).fail(function (xhr) {
                if (detailsSequence !== reviewDetailsSequence) return;
                schedules = [];
                scheduleMeta = null;
                scheduleError = xhr.responseJSON?.message || 'Unable to load projected payroll amortization.';
                refreshDetails();
            });
        };
        $('#companyLoanViewTitle').text(pending ? 'Company Loan Review' : 'Company Loan Details');
        $('#companyLoanViewSubtitle').text(pending
            ? 'Review request information, approval status, and set the payroll repayment.'
            : 'Review request information, approval status, and payroll repayment.');
        refreshDetails();
        $.get(ROUTES.histories.replace('__ID__', row.id)).done(function (response) {
            if (detailsSequence !== reviewDetailsSequence) return;
            histories = response.data || [];
            refreshDetails();
        });
        $('#companyLoanViewBody').off('click.companyLoanSchedulePage').on('click.companyLoanSchedulePage', '.company-loan-schedule-page', function () {
            loadProjectedAmortization(Number($(this).data('page')) || 1);
        });
        loadProjectedAmortization(1);

        const $form = $('#companyLoanApprovalForm');
        $form.toggle(canReview);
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
        $('#approvedTermMonths').val(String(row.approved_term_months || row.requested_term_months || '')).prop('disabled', false).trigger('input');
        updateAmortization();
        calculateSchedule();
        if (pending) refreshTermOptions();
        if (!canReview) {
            $form.find('input, select, textarea').prop('disabled', true);
            $('#approvalRequestId').prop('disabled', false);
        }

        const footer = ['<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i>Close</button>'];
        if (pending && CFG.canReject) {
            footer.push('<button type="button" class="btn btn-outline-danger" id="companyLoanViewReject"><i class="fas fa-ban me-1" aria-hidden="true"></i>Disapprove</button>');
        }
        if (pending && CFG.canApprove) {
            footer.push('<button type="button" class="btn btn-success" id="companyLoanViewApprove"><i class="fas fa-check me-1" aria-hidden="true"></i>Approve</button>');
        }
        $('#companyLoanViewFooter').html(footer.join(''));
        bootstrap.Modal.getOrCreateInstance(document.getElementById('companyLoanViewModal')).show();
    }

    function loadRows() {
        $.get(ROUTES.list, {
            status: $('#companyLoanFilterStatus').val() || 'all',
            branch_id: $('#companyLoanFilterBranch').val() || '',
            department_id: $('#companyLoanFilterDepartment').val() || ''
        })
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

    function normalizedFilterState(saved) {
        const requests = saved.requests || {};
        const additional = saved.additional || {};

        return {
            active_tab: saved.active_tab === 'additional' ? 'additional' : 'requests',
            requests: {
                status: requests.status ?? saved.status ?? 'all',
                branch_id: requests.branch_id ?? saved.branch_id ?? '',
                department_id: requests.department_id ?? saved.department_id ?? ''
            },
            additional: {
                status: additional.status ?? saved.additional_status ?? 'pending',
                branch_id: additional.branch_id ?? saved.additional_branch_id ?? '',
                department_id: additional.department_id ?? saved.additional_department_id ?? ''
            }
        };
    }

    function saveFilterState(activeTab) {
        const saved = normalizedFilterState(FILTER_STATE?.load() || {});
        const tab = activeTab || ($('#companyLoanAdditionalView').hasClass('d-none') ? 'requests' : 'additional');

        saved.active_tab = tab;
        if (tab === 'additional') {
            saved.additional = {
                status: $('#companyLoanAdditionalStatus').val() || 'pending',
                branch_id: $('#companyLoanAdditionalBranch').val() || '',
                department_id: $('#companyLoanAdditionalDepartment').val() || ''
            };
        } else {
            saved.requests = {
                status: $('#companyLoanFilterStatus').val() || 'all',
                branch_id: $('#companyLoanFilterBranch').val() || '',
                department_id: $('#companyLoanFilterDepartment').val() || ''
            };
        }

        FILTER_STATE?.save(saved);
    }

    function restoreFilterState() {
        const saved = normalizedFilterState(FILTER_STATE?.load() || {});
        window.HrmisFilterState?.restoreSelectValue('#companyLoanFilterStatus', saved.requests.status);
        window.HrmisFilterState?.restoreSelectValue('#companyLoanFilterBranch', saved.requests.branch_id);
        window.HrmisFilterState?.restoreSelectValue('#companyLoanFilterDepartment', saved.requests.department_id);
        window.HrmisFilterState?.restoreSelectValue('#companyLoanAdditionalStatus', saved.additional.status);
        window.HrmisFilterState?.restoreSelectValue('#companyLoanAdditionalBranch', saved.additional.branch_id);
        window.HrmisFilterState?.restoreSelectValue('#companyLoanAdditionalDepartment', saved.additional.department_id);
        $('#companyLoanFilterStatus, #companyLoanFilterBranch, #companyLoanFilterDepartment, #companyLoanAdditionalStatus, #companyLoanAdditionalBranch, #companyLoanAdditionalDepartment').trigger('change.select2');
        return saved.active_tab;
    }

    $(function () {
        const $statusFilter = $('#companyLoanFilterStatus');
        if ($.fn.select2) {
            $statusFilter.add('#companyLoanFilterBranch, #companyLoanFilterDepartment, #companyLoanAdditionalStatus, #companyLoanAdditionalBranch, #companyLoanAdditionalDepartment').each(function () {
                if ($(this).hasClass('select2-hidden-accessible')) return;
                $(this).select2({
                    width: '100%',
                    minimumResultsForSearch: Infinity,
                    allowClear: true,
                    placeholder: this.id === 'companyLoanFilterStatus' ? 'All requests' : undefined
                });
            });
        }

        initTable();
        initAdditionalTable();
        const initialTab = restoreFilterState();
        const scheduleLoad = window.HrmisFilterState?.createReloadScheduler
            ? window.HrmisFilterState.createReloadScheduler(function () {
                const activeTab = $('#companyLoanAdditionalView').hasClass('d-none') ? 'requests' : 'additional';
                saveFilterState(activeTab);
                activeTab === 'additional' ? loadAdditionalRequests() : loadRows();
            })
            : function () {
                const activeTab = $('#companyLoanAdditionalView').hasClass('d-none') ? 'requests' : 'additional';
                saveFilterState(activeTab);
                activeTab === 'additional' ? loadAdditionalRequests() : loadRows();
            };
        $statusFilter.add('#companyLoanFilterBranch, #companyLoanFilterDepartment, #companyLoanAdditionalStatus, #companyLoanAdditionalBranch, #companyLoanAdditionalDepartment').on('change', scheduleLoad);
        $('#companyLoanFilterStatus, #companyLoanFilterBranch, #companyLoanFilterDepartment, #companyLoanAdditionalStatus, #companyLoanAdditionalBranch, #companyLoanAdditionalDepartment').on('select2:clear', function () {
            const defaultValue = this.id === 'companyLoanAdditionalStatus' ? 'pending' :
                this.id === 'companyLoanFilterStatus' ? 'all' : '';
            $(this).val(defaultValue).trigger('change.select2');
            scheduleLoad();
        });
        $('#companyLoanResetFilters, #companyLoanAdditionalResetFilters').on('click', function () {
            const isAdditional = this.id === 'companyLoanAdditionalResetFilters';
            if (isAdditional) {
                $('#companyLoanAdditionalStatus').val('pending');
                $('#companyLoanAdditionalBranch, #companyLoanAdditionalDepartment').val('');
                $('#companyLoanAdditionalStatus, #companyLoanAdditionalBranch, #companyLoanAdditionalDepartment').trigger('change.select2');
            } else {
                $('#companyLoanFilterStatus').val('all');
                $('#companyLoanFilterBranch, #companyLoanFilterDepartment').val('');
                $('#companyLoanFilterStatus, #companyLoanFilterBranch, #companyLoanFilterDepartment').trigger('change.select2');
            }
            saveFilterState(isAdditional ? 'additional' : 'requests');
            scheduleLoad();
        });
        $('#companyLoanRequestsTab').on('click', function () {
            $('#companyLoanRequestsTab').addClass('active').attr('aria-selected', 'true');
            $('#companyLoanAdditionalTab').removeClass('active').attr('aria-selected', 'false');
            $('#companyLoanRequestsView').removeClass('d-none').attr('aria-hidden', 'false');
            $('#companyLoanAdditionalView').addClass('d-none').attr('aria-hidden', 'true');
            $('#companyLoanMainControls, #companyLoanMainFilters').removeClass('d-none').attr('aria-hidden', 'false');
            $('#companyLoanAdditionalControls, #companyLoanAdditionalFilters').addClass('d-none').attr('aria-hidden', 'true');
            $('#companyLoanPageSubtitle').text('Review employee requests and set the payroll repayment schedule when approving.');
            if (table) table.columns.adjust().draw(false);
            $('#companyLoanSearch').attr('placeholder', 'Search company loan requests...');
            saveFilterState('requests');
            loadRows();
        });
        $('#companyLoanAdditionalTab').on('click', function () {
            $('#companyLoanAdditionalTab').addClass('active').attr('aria-selected', 'true');
            $('#companyLoanRequestsTab').removeClass('active').attr('aria-selected', 'false');
            $('#companyLoanAdditionalView').removeClass('d-none').attr('aria-hidden', 'false');
            $('#companyLoanRequestsView').addClass('d-none').attr('aria-hidden', 'true');
            $('#companyLoanMainControls, #companyLoanMainFilters').addClass('d-none').attr('aria-hidden', 'true');
            $('#companyLoanAdditionalControls, #companyLoanAdditionalFilters').removeClass('d-none').attr('aria-hidden', 'false');
            $('#companyLoanPageSubtitle').text('Review and process employee requests for increased recurring deductions.');
            saveFilterState('additional');
            if (additionalTable) additionalTable.columns.adjust().draw(false);
            loadAdditionalRequests();
            if (ROUTES.additionalRead) {
                $.ajax({ method: 'POST', url: ROUTES.additionalRead, headers: { 'X-CSRF-TOKEN': CSRF } }).always(function () {
                    if (typeof window.refreshNotifications === 'function') window.refreshNotifications();
                });
            }
        });
        if (initialTab === 'additional') {
            $('#companyLoanAdditionalTab').trigger('click');
        } else {
            loadRows();
        }
        if (CFG.canApprove) loadDeductions();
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
        $('#companyLoanAdditionalTable tbody').on('click', '.btn-review-company-loan-additional', function () { openAdditionalReview($(this).data('id')); });
        $('#companyLoanAdditionalReviewForm').on('submit', submitAdditionalApproval);
        $('#companyLoanAdditionalRejectButton').on('click', function () {
            if (!CFG.canRejectAdditional) return;
            $('#companyLoanAdditionalRejectId').val($('#companyLoanAdditionalReviewId').val());
            bootstrap.Modal.getInstance(document.getElementById('companyLoanAdditionalReviewModal'))?.hide();
            document.getElementById('companyLoanAdditionalReviewModal')?.addEventListener('hidden.bs.modal', function showReject() {
                document.getElementById('companyLoanAdditionalReviewModal')?.removeEventListener('hidden.bs.modal', showReject);
                bootstrap.Modal.getOrCreateInstance(document.getElementById('companyLoanAdditionalRejectModal')).show();
            }, { once: true });
        });
        $('#companyLoanAdditionalRejectForm').on('submit', submitAdditionalRejection);
        $(document).on('click', '#companyLoanViewApprove', function () {
            $('#companyLoanApprovalForm').trigger('submit');
        });
        $(document).on('click', '#companyLoanViewReject', submitRejection);
    });
})(jQuery);
