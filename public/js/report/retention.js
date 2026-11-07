const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';
let retentionReportTable = null;
let retentionPayrollSummaryTable = null;
const retentionFilterState = window.HrmisFilterState?.create((CFG && CFG.filterState) || {});

function money(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escapeHtml(value) {
    return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
}

function badge(status) {
    const colors = { pending: 'warning', approved: 'info', rejected: 'danger', cancelled: 'secondary', completed: 'success', stopped: 'dark' };
    const label = status === 'rejected' ? 'Disapproved' : String(status || '').replaceAll('_', ' ');
    return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(label ? label.charAt(0).toUpperCase() + label.slice(1) : '')}</span>`;
}

function monthName(month) {
    const names = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    return names[Number(month || 0)] || '-';
}

function payPeriodLabel(period) {
    return String(period || '') === '1' ? '15th Payroll' : '30th Payroll';
}

const retentionSummaryPeriodOptions = {
    regular: [
        { value: '1', label: '15th of the Month' },
        { value: '2', label: '30th of the Month' },
        { value: '3', label: '15th and 30th of the Month' }
    ],
    weekly: [1, 2, 3, 4, 5].map(period => ({ value: String(period), label: `${period}${period === 1 ? 'st' : period === 2 ? 'nd' : period === 3 ? 'rd' : 'th'} Week` }))
};

function retentionSummaryParams() {
    return new URLSearchParams({month: $('#retentionSummaryMonth').val() || '', year: $('#retentionSummaryYear').val() || '', schedule_type: $('#retentionSummaryScheduleType').val() || 'regular', period_id: $('#retentionSummaryPeriod').val() || '', branch_id: $('#retentionSummaryBranch').val() || '', department_id: $('#retentionSummaryDepartment').val() || ''}).toString();
}

function syncRetentionSummaryPeriods() {
    const scheduleType = $('#retentionSummaryScheduleType').val() || 'regular';
    const select = $('#retentionSummaryPeriod');
    const selected = select.val();
    select.empty();
    (retentionSummaryPeriodOptions[scheduleType] || retentionSummaryPeriodOptions.regular).forEach(option => {
        select.append(new Option(option.label, option.value));
    });
    select.val((retentionSummaryPeriodOptions[scheduleType] || []).some(option => option.value === selected) ? selected : '1');
    if ($.fn.select2) select.trigger('change.select2');
}

function initRetentionReportSelects() {
    if (!$.fn.select2) return;

    const select2Options = {
        width: '100%',
        minimumResultsForSearch: Infinity
    };

    $('#retentionReportStatus, #retentionReportBranch, #retentionReportDepartment, #retentionSummaryMonth, #retentionSummaryScheduleType, #retentionSummaryPeriod').each(function () {
        const $select = $(this);
        if (!$select.hasClass('select2-hidden-accessible')) $select.select2({ ...select2Options, allowClear: ['retentionReportStatus', 'retentionReportBranch', 'retentionReportDepartment'].includes(this.id), placeholder: this.id === 'retentionReportStatus' ? 'All' : undefined });
    });
}

function authorizationParams() { return new URLSearchParams(filters()).toString(); }

function currentRetentionMode() {
    return $('#retentionReportTabs .nav-link.active').data('retention-mode') || 'authorization';
}

function activeExportParams() { return currentRetentionMode() === 'summary' ? retentionSummaryParams() : authorizationParams(); }

function loadRetentionPayrollSummary() {
    request({method: 'GET', url: ROUTES.payrollSummary, data: Object.fromEntries(new URLSearchParams(retentionSummaryParams())), successCallback: function (response) {
        if (!retentionPayrollSummaryTable) return;
        retentionPayrollSummaryTable.clear();
        (response.data?.rows || []).forEach(row => retentionPayrollSummaryTable.row.add([
            escapeHtml(row.employee_no),
            escapeHtml(row.employee_name),
            escapeHtml(row.retention_type),
            `<span class="d-block text-end">${money(row.amount)}</span>`
        ]));
        retentionPayrollSummaryTable.draw();
        $('#retentionPayrollSummaryTotal').text(money(response.data?.total));
    }, errorCallback: function (xhr) { validationError(xhr, 'Failed to load retention payroll summary.'); }});
}

function request(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
    }

    return $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
        headers: { 'X-CSRF-TOKEN': CSRF },
        success: options.successCallback,
        error: options.errorCallback,
        complete: options.complete
    });
}

function validationError(xhr, fallback) {
    if (xhr?.status === 422) {
        const errors = xhr.responseJSON?.errors || {};
        const message = Object.values(errors).map(item => item?.[0]).filter(Boolean).join('<br>');
        Swal.fire('Validation Error', message || fallback, 'error');
        return;
    }

    Swal.fire('Error', xhr?.responseJSON?.message || fallback, 'error');
}

function renderRetentionFooter() {
    const $lengthHost = $('[data-retention-table-length="retentionReportTable"]');
    const $info = $('[data-retention-table-info="retentionReportTable"]');
    const $pagination = $('[data-retention-table-pagination="retentionReportTable"]');
    if (!$lengthHost.length || !retentionReportTable) return;

    if (!$lengthHost.find('select').length) {
        const $lengthSelect = $('<select>', {
            class: 'form-select form-select-sm retention-table-length-select',
            'aria-label': 'Entries per page'
        });

        [10, 25, 50, 100].forEach(value => $lengthSelect.append($('<option>', { value, text: value })));
        $lengthHost.empty().append(
            $('<label>', { class: 'mb-0 d-inline-flex align-items-center gap-2' })
                .append($lengthSelect)
                .append($('<span>', { text: 'entries per page' }))
        );
        $lengthSelect.on('change', function () {
            retentionReportTable.page.len(Number(this.value)).draw();
        });
    }

    const info = retentionReportTable.page.info();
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
        if (!disabled && !active) $button.on('click', () => retentionReportTable.page(page).draw('page'));
        return $button;
    }

    $pagination
        .append(pageButton('«', 0, pageCount === 0 || currentPage === 0, false, 'First page'))
        .append(pageButton('‹', currentPage - 1, pageCount === 0 || currentPage === 0, false, 'Previous page'));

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
        .append(pageButton('›', currentPage + 1, pageCount === 0 || currentPage >= pageCount - 1, false, 'Next page'))
        .append(pageButton('»', pageCount - 1, pageCount === 0 || currentPage >= pageCount - 1, false, 'Last page'));
}

function initTable() {
    retentionReportTable = $('#retentionReportTable').DataTable({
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
        language: { emptyTable: 'No retention authorization requests found.' }
    });

    window.LeaveCreditDataTableFooter?.bind(retentionReportTable);

    retentionPayrollSummaryTable = $('#retentionPayrollSummaryTable').DataTable({
        processing: true,
        paging: true,
        searching: false,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        pageLength: 10,
        dom: "<'dt-scroll'tr>",
        language: { emptyTable: 'No retention payroll deductions found.' }
    });

    window.LeaveCreditDataTableFooter?.bind(retentionPayrollSummaryTable);

    $('#retentionReportSearch').on('keyup', function () {
        retentionReportTable.search(this.value).draw();
        clearTimeout(this.searchTimer);
        this.searchTimer = setTimeout(loadRows, 300);
    });
}

function filters() {
    return {
        status: $('#retentionReportStatus').val(),
        employee: $('#retentionReportSearch').val(),
        date_from: $('#retentionReportDateFrom').val(),
        date_to: $('#retentionReportDateTo').val(),
        branch_id: $('#retentionReportBranch').val(),
        department_id: $('#retentionReportDepartment').val()
    };
}

function retentionStatePayload() {
    return {
        mode: currentRetentionMode(),
        authorization: {
            status: $('#retentionReportStatus').val(),
            date_from: $('#retentionReportDateFrom').val(),
            date_to: $('#retentionReportDateTo').val(),
            branch_id: $('#retentionReportBranch').val(),
            department_id: $('#retentionReportDepartment').val()
        },
        summary: {
            month: $('#retentionSummaryMonth').val(),
            year: $('#retentionSummaryYear').val(),
            schedule_type: $('#retentionSummaryScheduleType').val(),
            period_id: $('#retentionSummaryPeriod').val(),
            branch_id: $('#retentionSummaryBranch').val(),
            department_id: $('#retentionSummaryDepartment').val()
        }
    };
}

function saveRetentionFilterState() { retentionFilterState?.save(retentionStatePayload()); }

function restoreRetentionFilterState() {
    const saved = retentionFilterState?.load() || {};
    const auth = saved.authorization || {};
    const summary = saved.summary || {};
    window.HrmisFilterState?.restoreSelectValue('#retentionReportStatus', auth.status || 'all');
    window.HrmisFilterState?.restoreSelectValue('#retentionReportBranch', auth.branch_id || '');
    window.HrmisFilterState?.restoreSelectValue('#retentionReportDepartment', auth.department_id || '');
    $('#retentionReportDateFrom').val(auth.date_from || $('#retentionReportDateFrom').val());
    $('#retentionReportDateTo').val(auth.date_to || $('#retentionReportDateTo').val());
    if (summary.month) window.HrmisFilterState?.restoreSelectValue('#retentionSummaryMonth', summary.month);
    if (summary.year) $('#retentionSummaryYear').val(summary.year);
    if (summary.schedule_type) window.HrmisFilterState?.restoreSelectValue('#retentionSummaryScheduleType', summary.schedule_type);
    window.HrmisFilterState?.restoreSelectValue('#retentionSummaryBranch', summary.branch_id || '');
    window.HrmisFilterState?.restoreSelectValue('#retentionSummaryDepartment', summary.department_id || '');
    syncRetentionSummaryPeriods();
    if (summary.period_id) window.HrmisFilterState?.restoreSelectValue('#retentionSummaryPeriod', summary.period_id);
    $('#retentionReportStatus, #retentionReportBranch, #retentionReportDepartment, #retentionSummaryMonth, #retentionSummaryScheduleType, #retentionSummaryPeriod, #retentionSummaryBranch, #retentionSummaryDepartment').trigger('change.select2');
    return saved.mode === 'summary' ? 'summary' : 'authorization';
}

function actionButtons(row) {
    const buttons = [
        `<button type="button" class="btn btn-sm btn-outline-primary retention-report-action-btn btn-view-retention-request" data-id="${row.id}" title="View authorization details" aria-label="View authorization details"><i class="fas fa-eye" aria-hidden="true"></i></button>`
    ];

    if (PERMISSIONS.print) {
        buttons.push(`<a class="btn btn-sm btn-outline-secondary retention-report-action-btn" href="${ROUTES.print.replace('__ID__', row.id)}" target="_blank" rel="noopener" title="Print authorization" aria-label="Print authorization"><i class="fas fa-print" aria-hidden="true"></i></a>`);
    }

    return `
        <div class="retention-report-actions">
            ${buttons.join('')}
        </div>
    `;
}

function loadRows() {
    request({
        method: 'GET',
        url: ROUTES.list,
        data: filters(),
        successCallback: function (response) {
            retentionReportTable.clear();
            (response.data || []).forEach(function (row) {
                retentionReportTable.row.add([
                    escapeHtml(row.reference_no || ''),
                    `${escapeHtml(row.employee_code || '')} ${escapeHtml(row.employee_name || '')}`,
                    escapeHtml(row.deduction_display || money(row.deduction_amount)),
                    badge(row.status),
                    escapeHtml(row.approval_date || ''),
                    escapeHtml(row.created_by || ''),
                    actionButtons(row)
                ]);
            });
            retentionReportTable.draw();
        },
        errorCallback: function (xhr) {
            validationError(xhr, 'Failed to load retention report.');
        }
    });
}

function detailCard(title, subtitle, icon, items) {
    return `
        <section class="retention-details-card">
            <div class="retention-details-card-header">
                <div class="retention-details-card-icon"><i class="fas ${escapeHtml(icon)}" aria-hidden="true"></i></div>
                <div>
                    <h6 class="retention-details-card-title">${escapeHtml(title)}</h6>
                    <small class="retention-details-card-subtitle">${escapeHtml(subtitle)}</small>
                </div>
            </div>
            <div class="retention-details-card-body">
                <div class="retention-details-info-grid">
                ${items.map(item => {
                    const rawValue = item.value === null || item.value === undefined || String(item.value).trim() === '' ? '-' : item.value;
                    const className = item.w === 12 ? 'retention-details-info-item--wide' : '';
                    return `
                        <div class="retention-details-info-item ${className}">
                            <div class="retention-details-info-label">${escapeHtml(item.label)}</div>
                            <div class="retention-details-info-value">${item.html ? rawValue : escapeHtml(rawValue)}</div>
                        </div>
                    `;
                }).join('')}
                </div>
            </div>
        </section>
    `;
}

function historyTable(rows) {
    return `
        <div class="retention-details-table-wrap table-responsive">
            <table class="table table-hover retention-details-table">
                <thead><tr><th>Date</th><th>Action</th><th>Description</th><th>Actor</th><th>IP</th></tr></thead>
                <tbody>
                    ${(rows || []).map(row => `
                        <tr>
                            <td>${escapeHtml(row.created_at || '')}</td>
                            <td>${escapeHtml(row.action || '')}</td>
                            <td>${escapeHtml(row.description || '')}</td>
                            <td>${escapeHtml(row.actor || '')}</td>
                            <td>${escapeHtml(row.ip_address || '')}</td>
                        </tr>
                    `).join('') || '<tr><td colspan="5" class="text-muted">No history records found.</td></tr>'}
                </tbody>
            </table>
        </div>
    `;
}

function detailHero(row) {
    const employee = `${row.employee_code || ''} ${row.employee_name || ''}`.trim() || '-';
    const reference = row.reference_no || 'Authorization';
    const employeeMeta = [row.snapshots?.department, row.snapshots?.position].filter(Boolean).join(' • ');

    return `
        <div class="retention-details-hero">
            <div class="retention-details-hero-main">
                <div class="retention-details-avatar"><i class="fas fa-piggy-bank" aria-hidden="true"></i></div>
                <div>
                    <div class="retention-details-eyebrow">Retention Authorization</div>
                    <div class="retention-details-person-name">${escapeHtml(employee)}</div>
                    <h3 class="retention-details-reference">${escapeHtml(reference)}</h3>
                    <div class="retention-details-meta">${escapeHtml(employeeMeta || 'Payroll retention deduction')}</div>
                </div>
            </div>
            <div class="retention-details-hero-status">
                ${badge(row.status)}
                <small>Current authorization status</small>
            </div>
        </div>
    `;
}

function breakdownTable(title, columns, rows, emptyMessage) {
    return `
        <div class="retention-report-breakdown-section">
            <h6>${escapeHtml(title)}</h6>
            <div class="retention-report-detail-table-wrap table-responsive">
                <table class="table table-sm align-middle retention-report-detail-table">
                    <thead><tr>${columns.map(column => `<th>${escapeHtml(column)}</th>`).join('')}</tr></thead>
                    <tbody>${rows || `<tr><td colspan="${columns.length}" class="text-muted">${escapeHtml(emptyMessage)}</td></tr>`}</tbody>
                </table>
            </div>
        </div>
    `;
}

function showDetailsLegacy(id) {
    request({
        method: 'GET',
        url: ROUTES.show.replace('__ID__', id),
        successCallback: function (response) {
            const row = response.data || {};
            const snapshots = row.snapshots || {};
            const setting = row.payroll_setting || {};

            $('#retentionReportDetailsBody').html(`
                ${detailHero(row)}
                <div class="retention-report-detail-grid">
                ${detailCard('Authorization summary', 'Deduction setup and approval status.', 'fa-file-alt', [
                    { label: 'Reference No.', value: row.reference_no },
                    { label: 'Status', value: badge(row.status), html: true },
                    { label: 'Created Date', value: row.created_at },
                    { label: 'Created By', value: row.created_by },
                    { label: 'Approval Date', value: row.approval_date },
                    { label: 'Approved By', value: row.approved_by },
                    { label: 'Approval IP', value: row.approval_ip },
                    { label: 'Payroll Setting', value: setting.id ? `#${setting.id} - ${setting.status}` : 'Not active' },
                    { label: 'Print Snapshot Company', value: snapshots.company_name }
                ])}
                ${detailCard('Employee snapshot', 'Employee and approval context captured with the request.', 'fa-user-check', [
                    { label: 'Employee', value: `${row.employee_code || ''} ${row.employee_name || ''}` },
                    { label: 'Department', value: snapshots.department },
                    { label: 'Position', value: snapshots.position },
                    { label: 'Date Hired', value: snapshots.date_hired },
                    { label: 'Noted By', value: snapshots.noted_by },
                    { label: 'Operations Manager', value: snapshots.operations_manager }
                ])}
                </div>
                ${detailCard('Deduction details', 'Amounts and payroll schedule recorded for this authorization.', 'fa-calendar-alt', [
                    { label: 'Deduction', value: row.deduction_display || money(row.deduction_amount) },
                    { label: 'Total Amount', value: row.total_amount ? money(row.total_amount) : 'Open-ended' },
                    { label: 'Schedule', value: row.payment_schedule || 'Every payroll period' },
                    { label: 'Start Period', value: `${monthName(row.start_month)} ${row.start_year || '-'} / ${payPeriodLabel(row.start_pay_period)}` },
                    { label: 'Purpose', value: row.purpose, w: 12 },
                    { label: 'Disapproval Reason', value: row.rejection_reason, w: 6 },
                    { label: 'Cancellation Reason', value: row.cancelled_reason, w: 6 }
                ])}
                <section class="retention-report-detail-card">
                    <div class="retention-report-detail-card-header">
                        <span class="retention-report-detail-card-icon"><i class="fas fa-history" aria-hidden="true"></i></span>
                        <div><h6>Audit history</h6><small>Actions recorded against this report entry.</small></div>
                    </div>
                    <div class="retention-report-detail-card-body">
                    ${historyTable(row.histories)}
                    </div>
                </section>
                <section class="retention-report-detail-card">
                    <div class="retention-report-detail-card-header">
                        <span class="retention-report-detail-card-icon"><i class="fas fa-chart-line" aria-hidden="true"></i></span>
                        <div><h6>Projected and actual breakdown</h6><small>Scheduled deductions and posted payroll activity.</small></div>
                    </div>
                    <div class="retention-report-detail-card-body" id="retentionBreakdownBody">Loading breakdown...</div>
                </section>
            `);
            $('#btnRetentionReportDetailsPrint').attr('href', ROUTES.print.replace('__ID__', id)).toggleClass('d-none', !PERMISSIONS.print);
            $('#retentionReportDetailsModal').modal('show');
            request({ method: 'GET', url: ROUTES.breakdown.replace('__ID__', id), successCallback: function (breakdownResponse) {
                const data = breakdownResponse.data || {};
                const balances = data.balances || {};
                const projected = (data.projected || []).map(item => { const percentage = item.deduction_method === 'percentage'; const method = percentage ? `${item.deduction_percentage}% of Gross Income` : 'Fixed amount per cutoff'; const amount = item.actual_amount !== null && item.actual_amount !== undefined ? money(item.actual_amount) : (percentage ? 'Calculated at payroll' : money(item.amount)); return `<tr><td>${escapeHtml(item.installment)}</td><td>${escapeHtml(item.scheduled_date)}</td><td>${escapeHtml(item.payroll_cutoff)}</td><td>${escapeHtml(method)}</td><td>${escapeHtml(amount)}</td><td>${escapeHtml(item.status_display || item.status)}</td></tr>`; }).join('');
                const actual = (data.actual || []).map(item => `<tr><td>${escapeHtml(item.date)}</td><td>${escapeHtml(item.type)}</td><td>${money(item.amount)}</td><td>${money(item.running_balance)}</td><td>${escapeHtml(item.payroll_run_key || item.reference_no || '')}</td></tr>`).join('');
                const metrics = [['Authorized', balances.authorized_amount], ['Actual saved', balances.actual_saved], ['Withdrawn', balances.withdrawn], ['Available', balances.current_available], ['Remaining authorized', balances.remaining_authorized]].map(item => `<div class="retention-report-breakdown-metric"><span>${escapeHtml(item[0])}</span><strong>${money(item[1])}</strong></div>`).join('');
                $('#retentionBreakdownBody').html(`<div class="retention-report-breakdown-metrics">${metrics}</div>${breakdownTable('Deduction schedule', ['No.', 'Payroll date', 'Cutoff', 'Method', 'Actual amount', 'Status'], projected, 'No deduction schedule is available.')}${breakdownTable('Actual payroll deduction history', ['Date', 'Type', 'Amount', 'Balance', 'Payroll run'], actual, 'No actual retention deductions have been posted.')}`);
            }});
        },
        errorCallback: function (xhr) {
            validationError(xhr, 'Failed to load retention request details.');
        }
    });
}

function reportRetentionCardHeader(title, subtitle, icon) {
    return `
        <div class="retention-details-card-header">
            <div class="retention-details-card-icon"><i class="fas ${icon}" aria-hidden="true"></i></div>
            <div>
                <h6 class="retention-details-card-title">${escapeHtml(title)}</h6>
                <small class="retention-details-card-subtitle">${escapeHtml(subtitle)}</small>
            </div>
        </div>`;
}

function showDetails(id) {
    request({
        method: 'GET',
        url: ROUTES.show.replace('__ID__', id),
        successCallback: function (response) {
            const row = response.data || {};
            const snapshots = row.snapshots || {};
            const setting = row.payroll_setting || {};
            const startPeriod = `${monthName(row.start_month)} ${row.start_year || '-'} / ${payPeriodLabel(row.start_pay_period)}`;

            $('#retentionReportDetailsBody').html(`
                ${detailHero(row)}
                <div class="retention-details-content-grid">
                    ${detailCard('Authorization information', 'How this payroll deduction is configured.', 'fa-file-alt', [
                        { label: 'Reference', value: row.reference_no },
                        { label: 'Deduction method', value: row.deduction_display || money(row.deduction_amount) },
                        { label: 'Payroll schedule', value: row.payment_schedule || 'Every payroll period' },
                        { label: 'Total amount', value: row.total_amount ? money(row.total_amount) : 'Open-ended' },
                        { label: 'Start period', value: startPeriod },
                        { label: 'Purpose', value: row.purpose, w: 12 },
                        { label: 'Operations manager', value: snapshots.operations_manager, w: 12 }
                    ])}
                    ${detailCard('Payroll activity', 'Current deduction progress and approval context.', 'fa-chart-line', [
                        { label: 'Status', value: badge(row.status), html: true },
                        { label: 'Created date', value: row.created_at },
                        { label: 'Created by', value: row.created_by },
                        { label: 'Approval date', value: row.approval_date },
                        { label: 'Approved by', value: row.approved_by },
                        { label: 'Approval IP', value: row.approval_ip },
                        { label: 'Payroll setting', value: setting.id ? `#${setting.id} - ${setting.status}` : 'Not active' },
                        { label: 'Snapshot company', value: snapshots.company_name }
                    ])}
                </div>

                <section class="retention-details-card">
                    ${reportRetentionCardHeader('Deduction schedule', 'Scheduled payroll periods for this authorization.', 'fa-calendar-alt')}
                    <div class="retention-details-table-wrap retention-details-table-wrap--schedule table-responsive">
                        <table class="table table-hover retention-details-table">
                            <thead><tr><th>No.</th><th>Month / Cut-off</th><th>Cut-off</th><th>Method</th><th>Actual / Deferred Amount</th><th>Remaining</th><th>Status</th></tr></thead>
                            <tbody id="retentionReportScheduleBody"><tr><td colspan="7" class="retention-details-empty">Loading deduction schedule...</td></tr></tbody>
                        </table>
                    </div>
                </section>

                <section class="retention-details-card">
                    ${reportRetentionCardHeader('Actual payroll deductions', 'Posted deductions from completed payroll runs.', 'fa-money-check-alt')}
                    <div class="retention-details-table-wrap retention-details-table-wrap--actual table-responsive">
                        <table class="table table-hover retention-details-table" style="min-width: 620px;">
                            <thead><tr><th>Date</th><th>Amount</th><th>Payroll run</th><th>Running balance</th></tr></thead>
                            <tbody id="retentionReportActualBody"><tr><td colspan="4" class="retention-details-empty">Loading payroll deductions...</td></tr></tbody>
                        </table>
                    </div>
                </section>

                <section class="retention-details-card">
                    ${reportRetentionCardHeader('Audit history', 'Actions recorded against this report entry.', 'fa-history')}
                    <div class="retention-details-card-body">${historyTable(row.histories)}</div>
                </section>
            `);
            $('#btnRetentionReportDetailsPrint').attr('href', ROUTES.print.replace('__ID__', id)).toggleClass('d-none', !PERMISSIONS.print);
            $('#retentionReportDetailsModal').modal('show');
            request({ method: 'GET', url: ROUTES.breakdown.replace('__ID__', id), successCallback: function (breakdownResponse) {
                const data = breakdownResponse.data || {};
                const projected = (data.projected || []).map(item => {
                    const percentage = item.deduction_method === 'percentage';
                    const method = percentage ? `${item.deduction_percentage}% of Gross Income` : 'Fixed amount per Cut-off';
                    const amount = item.actual_amount !== null && item.actual_amount !== undefined ? money(item.actual_amount) : (Number(item.deferred_amount || 0) > 0 ? money(item.deferred_amount) : (percentage ? 'Calculated at payroll' : money(item.amount)));
                    const remaining = percentage ? 'No fixed target' : money(item.projected_remaining);
                    return `<tr><td>${escapeHtml(item.installment)}</td><td>${escapeHtml(item.scheduled_date)}</td><td>${escapeHtml(item.payroll_cutoff)}</td><td>${escapeHtml(method)}</td><td>${escapeHtml(amount)}</td><td>${escapeHtml(remaining)}</td><td>${escapeHtml(item.status_display || item.status)}</td></tr>`;
                }).join('') || '<tr><td colspan="7" class="retention-details-empty">No deduction schedule is available.</td></tr>';
                const actual = (data.actual || []).map(item => `<tr><td>${escapeHtml(item.date)}</td><td>${money(item.amount)}</td><td>${escapeHtml(item.payroll_run_key || item.reference_no || '')}</td><td>${money(item.running_balance)}</td></tr>`).join('') || '<tr><td colspan="4" class="retention-details-empty">No actual payroll deductions have been posted.</td></tr>';
                $('#retentionReportScheduleBody').html(projected);
                $('#retentionReportActualBody').html(actual);
            }});
        },
        errorCallback: function (xhr) {
            validationError(xhr, 'Failed to load retention request details.');
        }
    });
}

function setCheckbox(id, value) {
    $(id).prop('checked', value === true || value === 1 || value === '1');
}

function openPrintSettings() {
    request({
        method: 'GET',
        url: ROUTES.printSettings,
        successCallback: function (response) {
            const row = response.data || {};
            $('#printCompanyName').val(row.company_name || '');
            $('#printCompanyAddress').val(row.company_address || '');
            $('#printCompanyContact').val(row.company_contact || '');
            $('#printCompanyEmail').val(row.company_email || '');
            $('#printAtdEmployeeLabel').val(row.atd_employee_label || 'Employee');
            $('#printAtdEmployeeSignatureLabel').val(row.atd_employee_signature_label || 'Signature over Printed Name');
            $('#printAtdNotedByLabel').val(row.atd_noted_by_label || 'OPERATIONS MANAGER');
            $('#printAtdNotedBySignatureLabel').val(row.atd_noted_by_signature_label || 'Signature over Printed Name');
            $('#printRrfApprovedByLabel').val(row.rrf_approved_by_label || 'OPERATIONS MANAGER');
            $('#printRrfApprovedBySignatureLabel').val(row.rrf_approved_by_signature_label || 'Signature over Printed Name');
            $('#printRrfNotedByLabel').val(row.rrf_noted_by_label || 'PRESIDENT / VICE PRESIDENT');
            $('#printRrfNotedByName').val(row.rrf_noted_by_name || row.default_noted_by || 'AR. ARMANDO S. TAN / EDINA L. TAN');
            $('#printRrfNotedBySignatureLabel').val(row.rrf_noted_by_signature_label || 'Signature over Printed Name');
            setCheckbox('#printShowLogo', row.show_logo);
            setCheckbox('#printAutoPrint', row.auto_print);
            setCheckbox('#printShowSignatureLines', row.show_signature_lines);
            $('#printFooterNotes').val(row.footer_notes || '');
            $('#retentionPrintSettingsModal').modal('show');
        },
        errorCallback: function (xhr) {
            validationError(xhr, 'Failed to load print settings.');
        }
    });
}

$(function () {
    initTable();
    const defaultRetentionReportDateFrom = $('#retentionReportDateFrom').val() || '';
    const defaultRetentionReportDateTo = $('#retentionReportDateTo').val() || '';

    function setRetentionMode(mode) {
        const summary = mode === 'summary';
        $('#retentionAuthorizationPanel').toggleClass('d-none', summary);
        $('#retentionPayrollSummaryPanel').toggleClass('d-none', !summary);
        $('#retentionAuthorizationFilters').toggleClass('d-none', summary);
        $('#btnRetentionPrintSettings').toggleClass('d-none', summary);
        $('#retentionReportSearch').toggleClass('d-none', summary);
        const tabsHost = $(`[data-retention-tabs-host="${summary ? 'summary' : 'authorization'}"]`);
        tabsHost.append($('#retentionReportTabs'));
        $('#retentionReportTabs .nav-link').each(function () {
            const active = $(this).data('retention-mode') === mode;
            $(this).toggleClass('active', active).attr('aria-selected', active ? 'true' : 'false');
        });
        $('#retentionReportTitle').text(summary ? 'Retention Payroll Deduction Summary' : 'Retention Authorization Report');
        $('#retentionReportSubtitle').text(summary ? 'Actual posted retention payroll deductions only.' : 'Monitor Authorization to Deduct requests and print historical Authorization to Deduct forms from snapshots.');
        if (retentionReportTable) retentionReportTable.columns.adjust().draw(false);
        if (retentionPayrollSummaryTable) retentionPayrollSummaryTable.columns.adjust().draw(false);
        if (summary) loadRetentionPayrollSummary();
    }
    $('#retentionReportTabs').on('click', '[data-retention-mode]', function () {
        setRetentionMode($(this).data('retention-mode'));
        saveRetentionFilterState();
    });
    $('#btnRetentionExportExcel, #btnRetentionExportPdf').on('click', function () {
        const summary = currentRetentionMode() === 'summary';
        const pdf = this.id.endsWith('Pdf');
        const route = summary ? (pdf ? ROUTES.payrollSummaryPdf : ROUTES.payrollSummaryExcel) : (pdf ? ROUTES.authorizationPdf : ROUTES.authorizationExcel);
        window.location.href = route + '?' + activeExportParams();
    });
    $('#btnRetentionSummaryExcel, #btnRetentionSummaryPdf').on('click', function () { const route = this.id.endsWith('Excel') ? ROUTES.payrollSummaryExcel : ROUTES.payrollSummaryPdf; window.location.href = route + '?' + retentionSummaryParams(); });
    $('#retentionSummaryScheduleType').on('change', function () {
        syncRetentionSummaryPeriods();
        if (!$('#retentionPayrollSummaryPanel').hasClass('d-none')) loadRetentionPayrollSummary();
    });
    $('#retentionSummaryMonth, #retentionSummaryYear, #retentionSummaryPeriod, #retentionSummaryBranch, #retentionSummaryDepartment').on('change', function () { saveRetentionFilterState(); if (!$('#retentionPayrollSummaryPanel').hasClass('d-none')) loadRetentionPayrollSummary(); });
    $('#retentionSummaryBranch, #retentionSummaryDepartment').on('select2:clear', function () { saveRetentionFilterState(); if (!$('#retentionPayrollSummaryPanel').hasClass('d-none')) loadRetentionPayrollSummary(); });
    $('#retentionSummaryResetFilters').on('click', function () {
        retentionFilterState?.clear();
        $('#retentionSummaryMonth').val(String(new Date().getMonth() + 1)).trigger('change.select2');
        $('#retentionSummaryYear').val(new Date().getFullYear());
        $('#retentionSummaryScheduleType').val('regular').trigger('change.select2');
        syncRetentionSummaryPeriods();
        $('#retentionSummaryPeriod').val('1').trigger('change.select2');
        $('#retentionSummaryBranch, #retentionSummaryDepartment').val('').trigger('change.select2');
        saveRetentionFilterState();
        loadRetentionPayrollSummary();
    });
    syncRetentionSummaryPeriods();
    initRetentionReportSelects();

    $('#retentionReportStatus, #retentionReportDateFrom, #retentionReportDateTo, #retentionReportBranch, #retentionReportDepartment').on('change', function () { saveRetentionFilterState(); loadRows(); });
    $('#retentionReportStatus, #retentionReportBranch, #retentionReportDepartment').on('select2:clear', function () {
        if (this === document.getElementById('retentionReportStatus')) $('#retentionReportStatus').val('all').trigger('change.select2');
        saveRetentionFilterState();
        loadRows();
    });
    $('#retentionReportResetFilters').on('click', function () {
        retentionFilterState?.clear();
        $('#retentionReportStatus').val('all').trigger('change.select2');
        $('#retentionReportBranch, #retentionReportDepartment').val('').trigger('change.select2');
        $('#retentionReportDateFrom').val(defaultRetentionReportDateFrom);
        $('#retentionReportDateTo').val(defaultRetentionReportDateTo);
        loadRows();
    });

    $(document).on('click', '.btn-view-retention-request', function () {
        showDetails($(this).data('id'));
    });

    if (PERMISSIONS.managePrintSettings) {
        $('#btnRetentionPrintSettings').on('click', openPrintSettings);
    }
    const restoredMode = restoreRetentionFilterState();
    setRetentionMode(restoredMode);
    if (restoredMode === 'authorization') loadRows();

    if (PERMISSIONS.manageReportSettings) {
        $('#btnRetentionReportSettings').on('click', function () {
            request({method: 'GET', url: ROUTES.reportSettings, successCallback: function (response) {
                const s = response.data || {};
                const signature = (prefix, label) => `
                    <div class="retention-settings-signatory">
                        <div class="retention-settings-signatory-title">
                            <span class="retention-settings-signatory-icon"><i class="fas fa-signature" aria-hidden="true"></i></span>
                            <div><strong>${escapeHtml(label)} signatory</strong><small>Printed label, name, and position.</small></div>
                        </div>
                        <label class="form-label" for="retentionReportSetting${prefix}Label">${escapeHtml(label)} Label</label>
                        <input class="form-control mb-2" id="retentionReportSetting${prefix}Label" name="${prefix}_label" value="${escapeHtml(s[`${prefix}_label`] || label + ' by:')}">
                        <div class="row g-2">
                            <div class="col-md-6"><label class="form-label small" for="retentionReportSetting${prefix}Name">Name</label><input class="form-control" id="retentionReportSetting${prefix}Name" name="${prefix}_name" placeholder="Name" value="${escapeHtml(s[`${prefix}_name`] || '')}"></div>
                            <div class="col-md-6"><label class="form-label small" for="retentionReportSetting${prefix}Position">Position / Title</label><input class="form-control" id="retentionReportSetting${prefix}Position" name="${prefix}_position" placeholder="Position / Title" value="${escapeHtml(s[`${prefix}_position`] || '')}"></div>
                        </div>
                    </div>`;
                const html = `
                    <div class="modal fade" id="retentionReportSettingsModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                            <form class="modal-content" id="retentionReportSettingsForm">
                                <div class="modal-header retention-report-modal-header">
                                    <div class="retention-report-modal-title retention-details-modal-title">
                                        <div class="retention-report-modal-icon retention-details-modal-icon"><i class="fas fa-sliders-h" aria-hidden="true"></i></div>
                                        <div>
                                            <h4 class="modal-title">Retention Report Settings</h4>
                                            <small>Configure the title and signatories shown on generated reports.</small>
                                        </div>
                                    </div>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body retention-settings-modal-body">
                                    <div class="retention-settings-layout">
                                        <section class="retention-settings-card">
                                            <div class="retention-settings-card-header">
                                                <div class="retention-settings-card-icon"><i class="fas fa-heading" aria-hidden="true"></i></div>
                                                <div><h6>Report identity</h6><small>Title and wording shown at the top of generated reports.</small></div>
                                            </div>
                                            <div class="retention-settings-card-body">
                                                <div class="row g-3">
                                                    <div class="col-md-6"><label class="form-label fw-semibold" for="retentionReportSettingCompany">Company Name</label><input class="form-control" id="retentionReportSettingCompany" name="company_name" value="${escapeHtml(s.company_name || '')}"></div>
                                                    <div class="col-md-6"><label class="form-label fw-semibold" for="retentionReportSettingTitle">Report Title</label><input class="form-control" id="retentionReportSettingTitle" name="report_title" value="${escapeHtml(s.report_title || '')}"></div>
                                                    <div class="col-12"><label class="form-label fw-semibold" for="retentionReportSettingSubtitle">Subtitle</label><input class="form-control" id="retentionReportSettingSubtitle" name="subtitle" value="${escapeHtml(s.subtitle || '')}"></div>
                                                </div>
                                            </div>
                                        </section>
                                        <section class="retention-settings-card">
                                            <div class="retention-settings-card-header">
                                                <div class="retention-settings-card-icon"><i class="fas fa-users-cog" aria-hidden="true"></i></div>
                                                <div><h6>Report signatories</h6><small>Configure the labels and names shown in the report footer.</small></div>
                                            </div>
                                            <div class="retention-settings-card-body">
                                                <div class="retention-settings-signatory-grid">
                                                    ${signature('prepared', 'Prepared')}
                                                    ${signature('checked', 'Checked')}
                                                    ${signature('reviewed', 'Reviewed')}
                                                    ${signature('approved', 'Approved')}
                                                </div>
                                            </div>
                                        </section>
                                        <input type="hidden" name="settings_scope" value="global">
                                    </div>
                                </div>
                                <div class="modal-footer retention-report-modal-footer">
                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i>Close</button>
                                    <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1" aria-hidden="true"></i>Save Settings</button>
                                </div>
                            </form>
                        </div>
                    </div>`;
                $('#retentionReportSettingsModal').remove();
                $('body').append(html);
                const modal = new bootstrap.Modal(document.getElementById('retentionReportSettingsModal'));
                modal.show();
                $('#retentionReportSettingsForm').on('submit', function (event) {
                    event.preventDefault();
                    const form = this;
                    const button = form.querySelector('button[type="submit"]');
                    button.disabled = true;
                    button.innerHTML = '<i class="fas fa-spinner fa-spin me-1" aria-hidden="true"></i>Saving...';
                    request({method: 'POST', url: ROUTES.saveReportSettings, data: $(form).serialize(), successCallback: () => { modal.hide(); Swal.fire('Saved', 'Retention report settings saved.', 'success'); }, errorCallback: xhr => validationError(xhr, 'Unable to save Retention report settings.'), complete: () => { button.disabled = false; button.innerHTML = '<i class="fas fa-save me-1" aria-hidden="true"></i>Save Settings'; }});
                });
            }, errorCallback: function (xhr) { validationError(xhr, 'Failed to load Retention report settings.'); }});
        });
    }

    $('#retentionPrintSettingsForm').on('submit', function (event) {
        event.preventDefault();
        const button = $('#btnSavePrintSettings');
        button.prop('disabled', true).html('<i class="fas fa-spinner fa-spin me-1" aria-hidden="true"></i>Saving...');

        request({
            method: 'POST',
            url: ROUTES.savePrintSettings,
            data: $(this).serialize(),
            successCallback: function (response) {
                button.prop('disabled', false).html('<i class="fas fa-save me-1" aria-hidden="true"></i>Save Settings');
                window.location.reload();
            },
            errorCallback: function (xhr) {
                validationError(xhr, 'Unable to save print settings.');
            },
            complete: function () {
                button.prop('disabled', false).html('<i class="fas fa-save me-1" aria-hidden="true"></i>Save Settings');
            }
        });
    });
});
