const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
let accountChargesReportTable = null;

function money(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function badge(status) {
    const colors = {
        approved: 'info',
        active: 'primary',
        ongoing: 'primary',
        fully_paid: 'success',
        'fully paid': 'success',
        rejected: 'danger',
        cancelled: 'secondary',
        pending: 'warning',
        reversed: 'dark'
    };
    const label = status === 'rejected' ? 'Disapproved' : String(status || '').replaceAll('_', ' ');
    const display = label ? label.charAt(0).toUpperCase() + label.slice(1) : '-';
    return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(display)}</span>`;
}

function sourceLabel(sourceType) {
    const labels = {
        cash_advance: 'Cash Advance',
        loan: 'Loan',
        government_loan: 'Government Loan'
    };

    return labels[sourceType] || String(sourceType || '').replaceAll('_', ' ');
}

function renderAccountChargesFooter() {
    const $lengthHost = $('[data-account-table-length="accountChargesTable"]');
    const $info = $('[data-account-table-info="accountChargesTable"]');
    const $pagination = $('[data-account-table-pagination="accountChargesTable"]');
    if (!$lengthHost.length || !accountChargesReportTable) return;

    if (!$lengthHost.find('select').length) {
        const $lengthSelect = $('<select>', {
            class: 'form-select form-select-sm account-charges-table-length-select',
            'aria-label': 'Entries per page'
        });

        [10, 25, 50, 100].forEach(value => $lengthSelect.append($('<option>', { value, text: value })));
        $lengthHost.empty().append(
            $('<label>', { class: 'mb-0 d-inline-flex align-items-center gap-2' })
                .append($lengthSelect)
                .append($('<span>', { text: 'entries per page' }))
        );
        $lengthSelect.on('change', function () {
            accountChargesReportTable.page.len(Number(this.value)).draw();
        });
    }

    const info = accountChargesReportTable.page.info();
    const total = Number(info.recordsDisplay || 0);
    const start = total ? info.start + 1 : 0;
    const end = total ? info.end : 0;
    const currentPage = Number(info.page || 0);
    const pageCount = Number(info.pages || 0);

    $info.text(`Showing ${start} to ${end} of ${total} entries`);
    $lengthHost.find('select').val(String(info.length));
    $pagination.empty();

    function pageButton(label, page, disabled, active, ariaLabel) {
        const $button = $('<button>', {
            type: 'button',
            class: active ? 'active' : '',
            text: label,
            'aria-label': ariaLabel || label,
            disabled
        });
        if (!disabled && !active) $button.on('click', () => accountChargesReportTable.page(page).draw('page'));
        return $button;
    }

    $pagination
        .append(pageButton(String.fromCharCode(171), 0, pageCount === 0 || currentPage === 0, false, 'First page'))
        .append(pageButton(String.fromCharCode(8249), currentPage - 1, pageCount === 0 || currentPage === 0, false, 'Previous page'));

    if (pageCount > 0) {
        const pages = pageCount <= 5
            ? Array.from({ length: pageCount }, (_, page) => page)
            : [0, ...(currentPage > 2 ? ['ellipsis-start'] : []), ...Array.from({ length: Math.max(0, Math.min(pageCount - 2, currentPage + 1) - Math.max(1, currentPage - 1) + 1) }, (_, index) => Math.max(1, currentPage - 1) + index), ...(currentPage < pageCount - 3 ? ['ellipsis-end'] : []), pageCount - 1];

        pages.forEach(page => {
            if (typeof page !== 'number') {
                $pagination.append($('<span>', { class: 'px-1 text-muted', text: '…' }));
                return;
            }
            $pagination.append(pageButton(String(page + 1), page, false, page === currentPage, `Page ${page + 1}`));
        });
    }

    $pagination
        .append(pageButton(String.fromCharCode(8250), currentPage + 1, pageCount === 0 || currentPage >= pageCount - 1, false, 'Next page'))
        .append(pageButton(String.fromCharCode(187), pageCount - 1, pageCount === 0 || currentPage >= pageCount - 1, false, 'Last page'));
}

function initAccountChargesReportSelects() {
    if (!$.fn.select2) return;

    const select2Options = {
        width: '100%',
        minimumResultsForSearch: Infinity
    };

    $('#accountChargeSource, #accountChargeStatus').each(function () {
        const $select = $(this);
        if (!$select.hasClass('select2-hidden-accessible')) $select.select2(select2Options);
    });
}

function initAccountChargesReportTable() {
    accountChargesReportTable = $('#accountChargesTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        pageLength: 10,
        dom: "<'dt-scroll'tr>",
        columnDefs: [{ targets: [-1], orderable: false, searchable: false, className: 'text-end' }],
        drawCallback: renderAccountChargesFooter,
        language: { emptyTable: 'No employee account charges or loans found.' }
    });

    renderAccountChargesFooter();

    $('#accountChargesSearch').on('keyup', function () {
        accountChargesReportTable.search(this.value).draw();
        clearTimeout(this.searchTimer);
        this.searchTimer = setTimeout(loadAccountChargesReportRows, 300);
    });
}

function accountChargesReportFilters() {
    return {
        employee: $('#accountChargesSearch').val(),
        status: $('#accountChargeStatus').val(),
        source_type: $('#accountChargeSource').val(),
        date_from: $('#accountChargeDateFrom').val(),
        date_to: $('#accountChargeDateTo').val()
    };
}

function accountChargeActionButtons(row) {
    return `
        <div class="account-charges-report-actions">
            <button type="button" class="btn btn-sm btn-outline-primary account-charges-report-action-btn btn-view-account-charge"
                data-id="${row.id}"
                data-type="${escapeHtml(row.record_type || 'account_charge')}"
                title="View account charge details"
                aria-label="View account charge details">
                <i class="fas fa-eye" aria-hidden="true"></i>
            </button>
        </div>
    `;
}

function loadAccountChargesReportRows() {
    $.get(ROUTES.list, accountChargesReportFilters())
        .done(function (response) {
            accountChargesReportTable.clear();
            (response.data || []).forEach(function (row) {
                accountChargesReportTable.row.add([
                    `${escapeHtml(row.employee_code || '')} ${escapeHtml(row.employee_name || '')}`.trim(),
                    escapeHtml(sourceLabel(row.source_type)),
                    escapeHtml(row.deduction_name || sourceLabel(row.source_type)),
                    money(row.approved_amount),
                    money(row.paid_amount),
                    money(row.remaining_balance),
                    money(row.deduction_per_payroll),
                    escapeHtml(row.start_period || ''),
                    escapeHtml(row.end_period || ''),
                    badge(row.status),
                    accountChargeActionButtons(row)
                ]);
            });
            accountChargesReportTable.draw();
        })
        .fail(function (xhr) {
            if (window.Swal) Swal.fire('Error', xhr.responseJSON?.message || 'Failed to load account charges.', 'error');
        });
}

function accountChargeDetailValue(label, value, modifier = '') {
    return `
        <div class="account-charge-details-value-block">
            <div class="account-charge-details-label">${escapeHtml(label)}</div>
            <div class="account-charge-details-value ${modifier}">${value}</div>
        </div>
    `;
}

function accountChargeDetailPanel(title, subtitle, icon, content) {
    return `
        <section class="account-charge-details-panel">
            <div class="account-charge-details-panel-header">
                <span class="account-charge-details-panel-icon"><i class="fas ${icon}" aria-hidden="true"></i></span>
                <div>
                    <h6>${escapeHtml(title)}</h6>
                    <p>${escapeHtml(subtitle)}</p>
                </div>
            </div>
            <div class="account-charge-details-panel-body">${content}</div>
        </section>
    `;
}

function accountChargeDetailHero(row, typeLabel, subtitle) {
    const employee = `${row.employee_code || ''} ${row.employee_name || ''}`.trim() || '-';
    const icon = row.source_type === 'government_loan' ? 'fa-building' : row.source_type === 'loan' ? 'fa-landmark' : 'fa-money-bill-wave';

    return `
        <div class="account-charge-details-hero">
            <div class="account-charge-details-hero-main">
                <span class="account-charge-details-hero-icon"><i class="fas ${icon}" aria-hidden="true"></i></span>
                <div>
                    <div class="account-charge-details-eyebrow">${escapeHtml(typeLabel)}</div>
                    <h4>${escapeHtml(employee)}</h4>
                    <p>${escapeHtml(subtitle || 'Employee payable account')}</p>
                </div>
            </div>
            <div class="account-charge-details-hero-amount">
                <span>Remaining balance</span>
                <strong>PHP ${money(row.remaining_balance)}</strong>
            </div>
        </div>
    `;
}

function accountChargeDetailTable(title, subtitle, icon, rows, columns) {
    const emptyMessage = title.includes('Actual')
        ? 'No payroll deduction has been posted yet.'
        : 'No records found.';

    return `
        <section class="account-charge-details-section">
            <div class="account-charge-details-section-header">
                <span class="account-charge-details-panel-icon"><i class="fas ${icon}" aria-hidden="true"></i></span>
                <div>
                    <h6>${escapeHtml(title)}</h6>
                    <p>${escapeHtml(subtitle)}</p>
                </div>
            </div>
            <div class="account-charge-details-section-body">
                <div class="account-charge-details-table-wrap">
                    <table class="table table-hover account-charge-details-table">
                        <thead><tr>${columns.map(column => `<th>${escapeHtml(column.label)}</th>`).join('')}</tr></thead>
                        <tbody>
                            ${(rows || []).map(row => `<tr>${columns.map(column => `<td>${escapeHtml(row[column.key] ?? '')}</td>`).join('')}</tr>`).join('') || `<tr><td colspan="${columns.length}" class="text-muted">${emptyMessage}</td></tr>`}
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    `;
}

function showAccountCharge(id, type) {
    const route = type === 'loan' && ROUTES.showLoan ? ROUTES.showLoan : ROUTES.show;

    $.get(route.replace('__ID__', id))
        .done(function (response) {
            const row = response.data || {};
            const typeLabel = sourceLabel(row.source_type);
            const subtitle = row.record_type === 'government_loan'
                ? `${row.agency || ''} / ${row.loan_type || ''}`.replace(/^\s*\/\s*|\s*\/\s*$/g, '')
                : row.deduction_name || 'Employee payable account';

            const summaryTitle = row.record_type === 'government_loan' ? 'Payable summary' : 'Account summary';
            const summarySubtitle = row.record_type === 'government_loan'
                ? 'Official government loan information.'
                : 'Current account charge information.';
            const scheduleTitle = row.record_type === 'government_loan' ? 'Deduction schedule' : 'Payroll schedule';
            const scheduleSubtitle = row.record_type === 'government_loan'
                ? 'Review the planned payment timeline.'
                : 'Review the recurring payroll deduction.';

            $('#accountChargeDetailsBody').html(`
                ${accountChargeDetailHero(row, typeLabel, subtitle)}
                <div class="account-charge-details-panels">
                    ${accountChargeDetailPanel(summaryTitle, summarySubtitle, 'fa-file-invoice-dollar', `<div class="account-charge-details-grid">
                        ${accountChargeDetailValue(row.record_type === 'government_loan' ? 'Official total' : 'Approved', `PHP ${money(row.approved_amount)}`, 'is-amount')}
                        ${accountChargeDetailValue('Paid', `PHP ${money(row.paid_amount)}`)}
                        ${accountChargeDetailValue('Balance', `PHP ${money(row.remaining_balance)}`, 'is-amount')}
                        ${accountChargeDetailValue('Status', badge(row.status))}
                    </div>`)}
                    ${accountChargeDetailPanel(scheduleTitle, scheduleSubtitle, 'fa-calendar-alt', `<div class="account-charge-details-grid">
                        ${accountChargeDetailValue(row.record_type === 'government_loan' ? 'Monthly amortization' : 'Recurring deduction', `PHP ${money(row.effective_recurring_deduction || row.deduction_per_payroll)}`)}
                        ${accountChargeDetailValue('Projected payments', escapeHtml(row.projected_remaining_payment_count ?? 0))}
                        ${accountChargeDetailValue('Start', escapeHtml(row.start_period || row.start_deduction_date || '-'))}
                        ${accountChargeDetailValue('Projected completion', escapeHtml(row.projected_completion_date || row.end_period || '-'))}
                    </div>`)}
                </div>
                ${accountChargeDetailTable('Projected amortization plan', 'Scheduled payroll deductions for this payable.', 'fa-calendar-check', row.schedules, [
                    { key: 'installment_sequence', label: 'No.' },
                    { key: 'period', label: 'Schedule Period' },
                    { key: 'base_amount', label: 'Base Amount' },
                    { key: 'additional_amount', label: 'Additional Amount' },
                    { key: 'projected_total', label: 'Projected Total' },
                    { key: 'remaining_after', label: 'Remaining After' },
                    { key: 'status', label: 'Status' }
                ])}
                ${accountChargeDetailTable('Actual payroll deduction history', 'Posted payroll activity for this account.', 'fa-money-check-alt', row.deductions, [
                    { key: 'coverage', label: 'Payroll Coverage' },
                    { key: 'scheduled_date', label: 'Scheduled Installment' },
                    { key: 'base_due_amount', label: 'Base Due' },
                    { key: 'additional_due_amount', label: 'Additional Due' },
                    { key: 'carryover_amount', label: 'Carryover' },
                    { key: 'attempted_amount', label: 'Attempted' },
                    { key: 'amount', label: 'Deducted' },
                    { key: 'status', label: 'Status' },
                    { key: 'posted_at', label: 'Posted At' },
                    { key: 'reversed_at', label: 'Reversed At' }
                ])}
                ${accountChargeDetailTable('Audit history', 'Changes recorded against this payable account.', 'fa-history', row.histories, [
                    { key: 'created_at', label: 'Date' },
                    { key: 'action', label: 'Action' },
                    { key: 'description', label: 'Description' },
                    { key: 'actor', label: 'Actor' }
                ])}
            `);
            $('#accountChargeDetailsModal').modal('show');
        })
        .fail(function (xhr) {
            if (window.Swal) Swal.fire('Error', xhr.responseJSON?.message || 'Failed to load account charge details.', 'error');
        });
}

$(function () {
    initAccountChargesReportSelects();
    initAccountChargesReportTable();
    loadAccountChargesReportRows();

    $('#accountChargeStatus, #accountChargeSource, #accountChargeDateFrom, #accountChargeDateTo').on('change', loadAccountChargesReportRows);
    $(document).on('click', '.btn-view-account-charge', function () {
        showAccountCharge($(this).data('id'), $(this).data('type'));
    });
});
