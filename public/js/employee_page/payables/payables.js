const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
let payablesTable = null;
let payablesRecords = [];

function money(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escapeHtml(value) {
    return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
}

function badge(status) {
    const colors = { approved: 'info', active: 'primary', ongoing: 'primary', fully_paid: 'success', 'fully paid': 'success', rejected: 'danger', cancelled: 'secondary', pending: 'warning' };
    const label = status === 'rejected' ? 'disapproved' : String(status || '').replaceAll('_', ' ');
    return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(label.replace(/\b\w/g, (char) => char.toUpperCase()))}</span>`;
}

function sourceLabel(sourceType) {
    const labels = {
        cash_advance: 'Cash Advance',
        general_charge: 'General Employee Charge',
        government_loan: 'Government Loan',
        loan: 'Company Loans',
        company_loan: 'Company Loans',
        other: 'Other Charge'
    };

    return labels[sourceType] || String(sourceType || '').replaceAll('_', ' ');
}

function setupPayablesTableControls(table) {
    const $lengthHost = $('[data-payables-table-length="payablesTable"]');
    const $info = $('[data-payables-table-info="payablesTable"]');
    const $pagination = $('[data-payables-table-pagination="payablesTable"]');
    const lengthValues = [10, 25, 50, 100];

    const $lengthSelect = $('<select>', {
        class: 'form-select form-select-sm payables-table-length-select',
        'aria-label': 'Entries per page'
    });

    lengthValues.forEach(function (value) {
        $lengthSelect.append($('<option>', { value: value, text: value }));
    });

    $lengthHost.empty().append(
        $('<label>', { class: 'mb-0 d-inline-flex align-items-center gap-2' })
            .append($lengthSelect)
            .append($('<span>', { text: 'entries per page' }))
    );

    $lengthSelect.on('change', function () {
        table.page.len(Number(this.value)).draw();
    });

    function pageButton(label, page, disabled, active, ariaLabel) {
        const $button = $('<button>', {
            type: 'button',
            class: active ? 'active' : '',
            text: label,
            'aria-label': ariaLabel || label,
            disabled: disabled
        });

        if (!disabled && !active) {
            $button.on('click', function () {
                table.page(page).draw('page');
            });
        }

        return $button;
    }

    function drawControls() {
        const info = table.page.info();
        const total = Number(info.recordsDisplay || 0);
        const start = total ? info.start + 1 : 0;
        const end = total ? info.end : 0;

        $info.text(`Showing ${start} to ${end} of ${total} entries`);
        $lengthSelect.val(String(info.length));

        $pagination.empty();
        const currentPage = Number(info.page || 0);
        const pageCount = Number(info.pages || 0);

        $pagination
            .append(pageButton('\u00ab', 0, pageCount === 0 || currentPage === 0, false, 'First page'))
            .append(pageButton('\u2039', currentPage - 1, pageCount === 0 || currentPage === 0, false, 'Previous page'));

        if (pageCount > 0) {
            const pages = [];
            if (pageCount <= 5) {
                for (let page = 0; page < pageCount; page += 1) pages.push(page);
            } else {
                pages.push(0);
                if (currentPage > 2) pages.push('ellipsis-start');
                for (let page = Math.max(1, currentPage - 1); page <= Math.min(pageCount - 2, currentPage + 1); page += 1) {
                    pages.push(page);
                }
                if (currentPage < pageCount - 3) pages.push('ellipsis-end');
                pages.push(pageCount - 1);
            }

            pages.forEach(function (page) {
                if (typeof page !== 'number') {
                    $pagination.append($('<span>', { class: 'px-1 text-muted', text: '\u2026' }));
                    return;
                }

                $pagination.append(pageButton(String(page + 1), page, false, page === currentPage, `Page ${page + 1}`));
            });
        }

        $pagination
            .append(pageButton('\u203a', currentPage + 1, pageCount === 0 || currentPage >= pageCount - 1, false, 'Next page'))
            .append(pageButton('\u00bb', pageCount - 1, pageCount === 0 || currentPage >= pageCount - 1, false, 'Last page'));
    }

    table.on('draw', drawControls);
    drawControls();
}

function initTable() {
    payablesTable = $('#payablesTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        lengthMenu: [10, 25, 50, 100],
        pageLength: 10,
        autoWidth: false,
        dom: "<'dt-scroll'tr>",
        language: { emptyTable: 'No payables found.' },
        columnDefs: [
            { targets: [2, 3, 4, 5], className: 'text-end' },
            { targets: [7, 8], className: 'text-center' }
        ]
    });
    window.LeaveCreditDataTableFooter?.bind(payablesTable);

    $('#payablesSearch').on('keyup', function () {
        payablesTable.search(this.value).draw();
    });

    initPayablesSelect2();
}

function initPayablesSelect2() {
    if (!$.fn.select2) {
        return;
    }

    $('#payableAdditionalEffectiveCutoff').select2({
        width: '100%',
        dropdownParent: $('#payableAdditionalDeductionModal'),
        placeholder: 'Select an available cutoff',
        allowClear: true
    });

    $('#payableCompanyLoanAdditionalPeriod').select2({
        width: '100%',
        dropdownParent: $('#payableCompanyLoanAdditionalModal'),
        placeholder: 'Select a payroll period',
        allowClear: true
    });
}

function detailTable(title, rows, columns) {
    const emptyMessage = title.includes('Actual Payroll') ? 'No payroll deduction has been posted yet.' : 'No records found.';
    const cellValue = (column, row) => {
        const value = row[column.key];
        if (value === null || value === undefined || value === '') return '-';
        if (typeof column.format === 'function') return column.format(value, row);
        if (column.numeric) return money(value);
        if (column.key === 'status' && value === 'rejected') return 'Disapproved';
        return escapeHtml(value);
    };

    return `
        <div class="payable-detail-table">
            <div class="payable-detail-table-heading">
                <h6>${title}</h6>
                <i class="bi bi-table" aria-hidden="true"></i>
            </div>
            <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-0">
                <thead><tr>${columns.map(col => `<th class="${col.numeric ? 'text-end' : ''}">${col.label}</th>`).join('')}</tr></thead>
                <tbody>
                    ${(rows || []).map(row => `<tr>${columns.map(col => `<td class="${col.numeric ? 'text-end' : ''}">${cellValue(col, row)}</td>`).join('')}</tr>`).join('') || `<tr><td colspan="${columns.length}" class="text-muted">${emptyMessage}</td></tr>`}
                </tbody>
            </table>
            </div>
        </div>`;
}

function detailValue(label, value, modifier = '') {
    return `
        <div class="payable-detail-value ${modifier}">
            <div class="payable-detail-label">${escapeHtml(label)}</div>
            <div class="payable-detail-text">${value}</div>
        </div>`;
}

function detailPanel(title, subtitle, icon, content) {
    return `
        <section class="payable-detail-panel">
            <div class="payable-detail-panel-header">
                <span class="payable-detail-panel-icon"><i class="bi ${icon}" aria-hidden="true"></i></span>
                <div>
                    <h6>${escapeHtml(title)}</h6>
                    <p>${escapeHtml(subtitle)}</p>
                </div>
            </div>
            <div class="payable-detail-panel-body">${content}</div>
        </section>`;
}

function detailHero(row, type, subtitle) {
    return `
        <div class="payable-detail-hero">
            <div class="payable-detail-hero-main">
                <span class="payable-detail-hero-icon"><i class="bi ${row.source_type === 'government_loan' ? 'bi-building' : ['loan', 'company_loan'].includes(row.source_type) ? 'bi-bank' : 'bi-cash-stack'}" aria-hidden="true"></i></span>
                <div>
                    <div class="payable-detail-eyebrow">${escapeHtml(type)}</div>
                    <h4>${escapeHtml(row.deduction_name || subtitle || type)}</h4>
                    <p>${escapeHtml(subtitle || 'Employee payable account')}</p>
                </div>
            </div>
            <div class="payable-detail-hero-amount">
                <span>Remaining balance</span>
                <strong>PHP ${money(row.remaining_balance)}</strong>
            </div>
        </div>`;
}

function actionButtonsMarkup(row) {
    const buttons = [`<button type="button" class="btn btn-sm btn-outline-primary retention-table-action-btn btn-view-payable" data-id="${row.id}" data-type="${escapeHtml(row.record_type || 'account_charge')}" title="View payable details" aria-label="View payable details"><i class="fas fa-eye" aria-hidden="true"></i></button>`];

    if (row.source_type === 'cash_advance' && ['approved', 'active', 'ongoing'].includes(row.status) && Number(row.remaining_balance) > 0) {
        buttons.push(`<button type="button" class="btn btn-sm btn-outline-warning retention-table-action-btn btn-payable-additional" data-id="${row.id}" data-additional-type="cash_advance" title="Request additional recurring deduction" aria-label="Request additional recurring deduction"><i class="fas fa-plus-circle" aria-hidden="true"></i></button>`);
    }
    if (row.record_type === 'loan' && row.company_loan_request_id && CFG.canRequestCompanyLoanAdditionalDeduction && row.company_loan_additional_eligible) {
        buttons.push(`<button type="button" class="btn btn-sm btn-outline-warning retention-table-action-btn btn-payable-additional" data-id="${row.company_loan_request_id}" data-additional-type="company_loan" title="Request additional recurring deduction" aria-label="Request additional recurring deduction"><i class="fas fa-plus-circle" aria-hidden="true"></i></button>`);
    }

    return `<div class="retention-table-actions">${buttons.join('')}</div>`;
}

function payableTypeMarkup(row) {
    const type = sourceLabel(row.source_type);
    const iconMap = {
        loan: 'bi-bank',
        company_loan: 'bi-bank',
        cash_advance: 'bi-cash-stack',
        general_charge: 'bi-receipt',
        government_loan: 'bi-building',
        other: 'bi-receipt'
    };

    return `
        <div class="d-flex align-items-center gap-2">
            <span class="d-inline-flex align-items-center justify-content-center rounded-circle text-primary bg-primary-subtle" style="width:34px;height:34px;">
                <i class="bi ${iconMap[row.source_type] || 'bi-receipt'}"></i>
            </span>
            <div class="fw-semibold">${escapeHtml(type)}</div>
        </div>
    `;
}

function payableNameMarkup(row) {
    return `
        <div class="fw-semibold">${escapeHtml(row.deduction_name || '-')}</div>
        <small class="d-block text-muted mt-1">${escapeHtml(row.record_type === 'government_loan' ? 'Official government-agency obligation' : (row.record_type === 'loan' ? (row.company_loan_request_id ? 'Company Loan payroll deduction' : 'Legacy loan deduction record') : 'Employee account charge'))}</small>
    `;
}

function renderSummary(records) {
    const totals = records.reduce((summary, row) => {
        const amount = Number(row.approved_amount || 0);
        const paid = Number(row.paid_amount || 0);
        const balance = Number(row.remaining_balance || 0);

        summary.total += amount;
        summary.paid += paid;
        summary.balance += balance;
        if (['loan', 'company_loan'].includes(row.source_type)) summary.loan += amount;
        if (row.source_type === 'cash_advance') summary.cashAdvance += amount;
        if (row.source_type === 'general_charge') summary.accountCharge += amount;
        if (row.source_type === 'government_loan') summary.governmentLoan += amount;
        return summary;
    }, { loan: 0, cashAdvance: 0, accountCharge: 0, governmentLoan: 0, total: 0, paid: 0, balance: 0 });

    $('#sumLoan').text(money(totals.loan));
    $('#sumCashAdvance').text(money(totals.cashAdvance));
    $('#sumAccountCharge').text(money(totals.accountCharge));
    $('#sumGovernmentLoan').text(money(totals.governmentLoan));
    $('#sumTotalPayable').text(money(totals.total));
    $('#sumPaid').text(money(totals.paid));
    $('#sumBalance').text(money(totals.balance));
}

function renderPayables() {
    const records = payablesRecords;
    renderSummary(records);

    payablesTable.clear();

    records.forEach(function (row) {
        payablesTable.row.add([
            payableTypeMarkup(row),
            payableNameMarkup(row),
            money(row.approved_amount),
            money(row.paid_amount),
            money(row.remaining_balance),
            money(row.deduction_per_payroll),
            escapeHtml(row.next_deduction_period || '-'),
            badge(row.status),
            actionButtonsMarkup(row)
        ]);
    });

    payablesTable.draw();
}

function loadPayables() {
    $.get(ROUTES.list, function (response) {
        payablesRecords = response.data || [];
        renderPayables();
    }).fail(function (xhr) {
        payablesRecords = [];
        renderPayables();
        if (window.Swal) {
            Swal.fire('Unable to load payables', xhr.responseJSON?.message || 'The payable records could not be loaded.', 'error');
        }
    });
}

function showPayable(id, type) {
    const route = type === 'government_loan' ? ROUTES.showGovernmentLoan : (type === 'loan' ? ROUTES.showLoan : ROUTES.show);

    $.get(route.replace('__ID__', id), function (response) {
        const row = response.data || {};
        const typeLabel = sourceLabel(row.source_type);
        const subtitle = row.record_type === 'government_loan'
            ? `${row.agency || ''} / ${row.loan_type || ''}`.replace(/^\s*\/\s*|\s*\/\s*$/g, '')
            : row.deduction_name || 'Employee payable account';

        if (type === 'government_loan') {
            $('#payableDetailsBody').html(`
                ${detailHero(row, typeLabel, subtitle)}
                <div class="payable-detail-panels">
                    ${detailPanel('Payable summary', 'Official government loan information.', 'bi-building', `<div class="payable-detail-grid">
                        ${detailValue('Agency / loan type', escapeHtml(subtitle))}
                        ${detailValue('Official total', `PHP ${money(row.approved_amount)}`, 'payable-detail-value--amount')}
                        ${detailValue('Amount paid', `PHP ${money(row.paid_amount)}`)}
                        ${detailValue('Outstanding', `PHP ${money(row.remaining_balance)}`, 'payable-detail-value--amount')}
                        ${detailValue('Status', badge(row.status))}
                    </div>`)}
                    ${detailPanel('Deduction schedule', 'Review the planned payment timeline.', 'bi-calendar3', `<div class="payable-detail-grid">
                        ${detailValue('Monthly amortization', `PHP ${money(row.official_monthly_amortization)}`)}
                        ${detailValue('Frequency', escapeHtml(String(row.frequency || '').replaceAll('_', ' ')))}
                        ${detailValue('Start', escapeHtml(row.next_deduction_period || '-'))}
                        ${detailValue('Planned end', escapeHtml(row.projected_completion_date || '-'))}
                    </div>`)}
                </div>
                <div class="payable-detail-note"><i class="bi bi-info-circle"></i> Government Loan payroll deductions are not enabled in Phase 3. Paid remains based only on effective Government Loan transactions.</div>
                ${detailTable('Official Amortization Schedule', row.schedules, [
                    { key: 'installment_sequence', label: 'No.' },
                    { key: 'period', label: 'Payroll Period' },
                    { key: 'base_amount', label: 'Scheduled Amount', numeric: true },
                    { key: 'deferred_amount', label: 'Skipped Amount', numeric: true },
                    { key: 'carryover_amount', label: 'Skipped Amount Added', numeric: true },
                    { key: 'projected_total', label: 'Projected Total', numeric: true },
                    { key: 'remaining_after', label: 'Remaining After', numeric: true },
                    { key: 'status_display', label: 'Status' }
                ])}
            `);
            $('#payableDetailsModal').modal('show');
            return;
        }
        const isLoan = ['loan', 'company_loan'].includes(row.source_type);
        const summaryTitle = isLoan ? 'Company Loan summary' : 'Payable summary';
        const summarySubtitle = isLoan ? 'Current Company Loan information.' : 'Current account charge information.';
        const scheduleSubtitle = isLoan ? 'Review the scheduled payroll repayment.' : 'Review the recurring payroll deduction.';
        $('#payableDetailsBody').html(`
            ${detailHero(row, typeLabel, subtitle)}
            <div class="payable-detail-panels">
                ${detailPanel(summaryTitle, summarySubtitle, isLoan ? 'bi-bank' : 'bi-receipt-cutoff', `<div class="payable-detail-grid">
                    ${detailValue('Approved', `PHP ${money(row.approved_amount)}`, 'payable-detail-value--amount')}
                    ${detailValue('Paid', `PHP ${money(row.paid_amount)}`)}
                    ${detailValue('Balance', `PHP ${money(row.remaining_balance)}`, 'payable-detail-value--amount')}
                    ${detailValue('Status', badge(row.status))}
                </div>`)}
                ${detailPanel('Deduction schedule', scheduleSubtitle, 'bi-calendar3', `<div class="payable-detail-grid">
                    ${detailValue('Effective recurring deduction', `PHP ${money(row.effective_recurring_deduction)}`)}
                    ${detailValue('Projected payments', escapeHtml(row.projected_remaining_payment_count ?? 0))}
                    ${detailValue('Next deduction', escapeHtml(row.next_deduction_period || '-'))}
                    ${detailValue('Projected completion', escapeHtml(row.projected_completion_date || '-'))}
                </div><div class="payable-detail-frequency">Deduction frequency: <strong>${escapeHtml(row.deduction_frequency_label || 'Legacy')}</strong></div>`)}
            </div>
            ${detailTable('Projected Amortization Plan', row.schedules, [
                { key: 'installment_sequence', label: 'No.' },
                { key: 'period', label: 'Schedule Period' },
                { key: 'base_amount', label: 'Base Amount', numeric: true },
                { key: 'additional_amount', label: 'Additional Amount', numeric: true },
                { key: 'carryover_amount', label: 'Skipped Amount Added', numeric: true },
                { key: 'projected_total', label: 'Projected Total', numeric: true },
                { key: 'remaining_after', label: 'Projected Remaining', numeric: true },
                { key: 'status_display', label: 'Status' }
            ])}
            ${detailTable('Actual Payroll Deduction History', row.deductions, [
                { key: 'coverage', label: 'Payroll Coverage' },
                { key: 'scheduled_date', label: 'Scheduled Installment' },
                { key: 'base_due_amount', label: 'Base Due', numeric: true },
                { key: 'additional_due_amount', label: 'Additional Due', numeric: true },
                { key: 'carryover_amount', label: 'Carryover', numeric: true },
                { key: 'attempted_amount', label: 'Attempted', numeric: true },
                { key: 'amount', label: 'Deducted', numeric: true },
                { key: 'status', label: 'Status' },
                { key: 'posted_at', label: 'Posted At' }
            ])}
            ${detailTable('Audit History', row.histories, [
                { key: 'created_at', label: 'Date' },
                { key: 'action', label: 'Action' },
                { key: 'description', label: 'Description' },
                { key: 'actor', label: 'Actor' }
            ])}
            ${detailTable('Additional Deduction Request History', row.additional_deduction_requests, [
                { key: 'requested_effective_cutoff_label', label: 'Effective Cutoff' }, { key: 'requested_amount', label: 'Requested' }, { key: 'approved_amount', label: 'Approved' }, { key: 'status', label: 'Status' }, { key: 'rejection_reason', label: 'Review Notes' }
            ])}
        `);
        $('#payableDetailsModal').modal('show');
    });
}

function showCompanyLoanAdditionalRequest(id) {
    const row = payablesRecords.find(item => String(item.company_loan_request_id) === String(id));
    if (!row) {
        Swal.fire('Unable to load request', 'The Company Loan record is no longer available.', 'error');
        return;
    }

    const form = document.getElementById('payableCompanyLoanAdditionalForm');
    form.reset();
    $('#payableCompanyLoanAdditionalId').val(id);
    $('#payableCompanyLoanAdditionalBalance').text(`PHP ${money(row.remaining_balance)}`);
    $('#payableCompanyLoanAdditionalBase').text(`PHP ${money(row.base_deduction ?? row.deduction_per_payroll)}`);
    $('#payableCompanyLoanAdditionalCurrent').text(`PHP ${money(row.current_additional_deduction)}`);

    const $period = $('#payableCompanyLoanAdditionalPeriod');
    $period.html('<option value="">Loading available payroll periods...</option>').prop('disabled', true).trigger('change');
    $.get(ROUTES.companyLoanAdditionalDeductionCutoffs.replace('__ID__', id)).done(function (response) {
        const periods = response.data || [];
        if (!periods.length) {
            $period.html('<option value="">No available payroll periods</option>').prop('disabled', true).trigger('change');
            Swal.fire('No payroll periods available', 'There are no future unposted payroll periods available for this Company Loan.', 'info');
            return;
        }
        $period.html('<option value="">Select a payroll period</option>' + periods.map(period => `<option value="${escapeHtml(period.key)}">${escapeHtml(period.label)}</option>`).join('')).prop('disabled', false).val('').trigger('change');
        $('#payableCompanyLoanAdditionalModal').modal('show');
    }).fail(function (xhr) {
        Swal.fire('Unable to load periods', xhr.responseJSON?.message || 'Unable to load available payroll periods.', 'error');
    });
}

$(function () {
    initTable();
    loadPayables();

    $(document).on('click', '.btn-view-payable', function () {
        showPayable($(this).data('id'), $(this).data('type'));
    });
    $(document).on('click', '.btn-payable-additional', function () {
        const id = $(this).data('id');
        const additionalType = $(this).data('additional-type') || 'cash_advance';
        const isCompanyLoan = additionalType === 'company_loan';
        if (isCompanyLoan) {
            showCompanyLoanAdditionalRequest(id);
            return;
        }
        $.get(ROUTES.additionalDeductionCutoffs.replace('__ID__', id)).done(function (response) {
            const cutoffs = response.data || [];
            if (!cutoffs.length) {
                Swal.fire('No Available Cutoff', 'This Cash Advance has no unposted, unreleased scheduled cutoff available.', 'warning');
                return;
            }
            $('#payableAdditionalDeductionForm')[0].reset();
            $('#payableAdditionalId').val(id);
            $('#payableAdditionalType').val(additionalType);
            $('#payableAdditionalModalTitle').text('Request Additional Recurring Deduction');
            $('#payableAdditionalModalDescription').text('Submit an adjustment to a future recurring payroll deduction.');
            $('#payableAdditionalModalAlert').text('The approved amount replaces the recurring addition from the selected scheduled cutoff forward.');
            $('#payableAdditionalEffectiveLabel').text('Effective cutoff');
            $('#payableAdditionalEffectiveCutoff').attr('name', 'requested_effective_cutoff');
            $('#payableAdditionalReason').attr('placeholder', 'Explain why this additional deduction is needed');
            $('#payableAdditionalEffectiveCutoff').html('<option value="">Select an available cutoff</option>' + cutoffs.map(cutoff => `<option value="${escapeHtml(cutoff.key)}">${escapeHtml(cutoff.label)}</option>`).join('')).trigger('change');
            $('#payableAdditionalDeductionModal').modal('show');
        }).fail(function (xhr) { Swal.fire('Error', xhr.responseJSON?.message || `Failed to load available ${isCompanyLoan ? 'Company Loan payroll periods' : 'Cash Advance cutoffs'}.`, 'error'); });
    });
    $('#payableAdditionalDeductionForm').on('submit', function (event) {
        event.preventDefault();
        const id = $('#payableAdditionalId').val();
        $.ajax({ type: 'POST', url: ROUTES.additionalDeduction.replace('__ID__', id), data: $(this).serialize(), headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }, success: function (response) { $('#payableAdditionalDeductionModal').modal('hide'); Swal.fire('Submitted', response.message || 'Request submitted.', 'success'); loadPayables(); }, error: function (xhr) { Swal.fire('Error', xhr.responseJSON?.message || 'Failed to submit request.', 'error'); } });
    });
    $('#payableCompanyLoanAdditionalForm').on('submit', function (event) {
        event.preventDefault();
        const form = this;
        if (!form.reportValidity()) return;
        const id = $('#payableCompanyLoanAdditionalId').val();
        $('#payableCompanyLoanAdditionalSubmit').prop('disabled', true);
        $.ajax({
            type: 'POST',
            url: ROUTES.companyLoanAdditionalDeduction.replace('__ID__', id),
            data: $(form).serialize(),
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            success: function (response) {
                $('#payableCompanyLoanAdditionalModal').modal('hide');
                Swal.fire('Submitted', response.message || 'Additional Company Loan deduction request submitted to HR.', 'success');
                loadPayables();
            },
            error: function (xhr) {
                const errors = xhr.responseJSON?.errors || {};
                const message = Object.values(errors).map(items => items?.[0]).filter(Boolean).join('<br>') || xhr.responseJSON?.message || 'Unable to submit the request.';
                Swal.fire('Unable to submit', message, 'error');
            }
        }).always(() => $('#payableCompanyLoanAdditionalSubmit').prop('disabled', false));
    });
});
