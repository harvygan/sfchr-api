const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';
let retentionReportTable = null;

function money(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escapeHtml(value) {
    return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
}

function badge(status) {
    const colors = { pending: 'warning', approved: 'info', rejected: 'danger', cancelled: 'secondary', completed: 'success' };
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
}

function authorizationParams() { return new URLSearchParams(filters()).toString(); }

function currentRetentionMode() {
    return $('#retentionReportTabs .nav-link.active').data('retention-mode') || 'authorization';
}

function activeExportParams() { return currentRetentionMode() === 'summary' ? retentionSummaryParams() : authorizationParams(); }

function loadRetentionPayrollSummary() {
    request({method: 'GET', url: ROUTES.payrollSummary, data: Object.fromEntries(new URLSearchParams(retentionSummaryParams())), successCallback: function (response) {
        const body = $('#retentionPayrollSummaryTable tbody').empty();
        (response.data?.rows || []).forEach(row => body.append(`<tr><td>${escapeHtml(row.employee_no)}</td><td>${escapeHtml(row.employee_name)}</td><td>${escapeHtml(row.retention_type)}</td><td class="text-end">${money(row.amount)}</td></tr>`));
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

function retentionFooterHost() {
    return document.querySelector('.dt-bottom-host[data-table-host="retentionReportTable"]');
}

function retentionFooterInfoText(info) {
    if (!info || info.recordsDisplay === 0) {
        return 'Showing 0 to 0 of 0 entries';
    }

    return `Showing ${info.start + 1} to ${info.end} of ${info.recordsDisplay} entries`;
}

function retentionFooterPages(currentPage, totalPages) {
    const pages = [];
    const start = Math.max(0, currentPage - 1);
    const end = Math.min(totalPages - 1, currentPage + 1);

    for (let page = start; page <= end; page += 1) {
        pages.push(page);
    }

    return pages;
}

function renderRetentionFooter() {
    const host = retentionFooterHost();
    if (!host || !retentionReportTable) return;

    const info = retentionReportTable.page.info();
    const currentPage = info.page;
    const totalPages = Math.max(info.pages, 1);
    const currentLength = retentionReportTable.page.len();
    const pages = retentionFooterPages(currentPage, totalPages).map(page => `
        <button type="button" class="dt-page-btn${page === currentPage ? ' is-active' : ''}" data-page="${page}">${page + 1}</button>
    `).join('');

    host.innerHTML = `
        <div class="dt-bottom">
            <div class="dt-footer__length">
                <label class="dt-footer__label">
                    <select class="dt-footer__select form-select form-select-sm" data-role="length">
                        <option value="10" ${currentLength === 10 ? 'selected' : ''}>10</option>
                        <option value="25" ${currentLength === 25 ? 'selected' : ''}>25</option>
                        <option value="50" ${currentLength === 50 ? 'selected' : ''}>50</option>
                        <option value="100" ${currentLength === 100 ? 'selected' : ''}>100</option>
                    </select>
                    <span>entries per page</span>
                </label>
            </div>
            <div class="dt-footer__info">${retentionFooterInfoText(info)}</div>
            <div class="dt-footer__paginate">
                <button type="button" class="dt-page-btn${currentPage <= 0 ? ' is-disabled' : ''}" data-page="first" ${currentPage <= 0 ? 'disabled' : ''}>&laquo;</button>
                <button type="button" class="dt-page-btn${currentPage <= 0 ? ' is-disabled' : ''}" data-page="prev" ${currentPage <= 0 ? 'disabled' : ''}>&lsaquo;</button>
                ${pages}
                <button type="button" class="dt-page-btn${currentPage >= totalPages - 1 ? ' is-disabled' : ''}" data-page="next" ${currentPage >= totalPages - 1 ? 'disabled' : ''}>&rsaquo;</button>
                <button type="button" class="dt-page-btn${currentPage >= totalPages - 1 ? ' is-disabled' : ''}" data-page="last" ${currentPage >= totalPages - 1 ? 'disabled' : ''}>&raquo;</button>
            </div>
        </div>
    `;

    host.querySelector('[data-role="length"]').addEventListener('change', function () {
        retentionReportTable.page.len(Number(this.value)).draw();
    });

    host.querySelectorAll('[data-page]').forEach(button => {
        button.addEventListener('click', function () {
            const target = this.getAttribute('data-page');

            if (target === 'first') return retentionReportTable.page('first').draw('page');
            if (target === 'prev') return retentionReportTable.page('previous').draw('page');
            if (target === 'next') return retentionReportTable.page('next').draw('page');
            if (target === 'last') return retentionReportTable.page('last').draw('page');

            return retentionReportTable.page(Number(target)).draw('page');
        });
    });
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
        drawCallback: renderRetentionFooter,
        language: { emptyTable: 'No retention authorization requests found.' }
    });

    renderRetentionFooter();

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
        date_to: $('#retentionReportDateTo').val()
    };
}

function actionButtons(row) {
    const buttons = [
        `<button type="button" class="btn btn-sm btn-outline-primary btn-view-retention-request" data-id="${row.id}">View</button>`
    ];

    if (PERMISSIONS.print) {
        buttons.push(`<a class="btn btn-sm btn-outline-secondary" href="${ROUTES.print.replace('__ID__', row.id)}" target="_blank" rel="noopener">Print</a>`);
    }

    return `
        <div class="d-flex justify-content-end gap-1">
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

function detailBlock(title, items) {
    return `
        <div class="retention-detail-panel mb-3">
            <h6 class="fw-semibold mb-3">${escapeHtml(title)}</h6>
            <div class="row g-3">
                ${items.map(item => `
                    <div class="col-md-${item.w || 4}">
                        <small class="text-muted">${escapeHtml(item.label)}</small>
                        <div class="fw-semibold">${item.html ? item.value : escapeHtml(item.value || '-')}</div>
                    </div>
                `).join('')}
            </div>
        </div>
    `;
}

function historyTable(rows) {
    return `
        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle">
                <thead class="table-light"><tr><th>Date</th><th>Action</th><th>Description</th><th>Actor</th><th>IP</th></tr></thead>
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

function showDetails(id) {
    request({
        method: 'GET',
        url: ROUTES.show.replace('__ID__', id),
        successCallback: function (response) {
            const row = response.data || {};
            const snapshots = row.snapshots || {};
            const setting = row.payroll_setting || {};

            $('#retentionReportDetailsBody').html(`
                ${detailBlock('Request and Print Metadata', [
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
                ${detailBlock('Employee Snapshot', [
                    { label: 'Employee', value: `${row.employee_code || ''} ${row.employee_name || ''}` },
                    { label: 'Department', value: snapshots.department },
                    { label: 'Position', value: snapshots.position },
                    { label: 'Date Hired', value: snapshots.date_hired },
                    { label: 'Noted By', value: snapshots.noted_by },
                    { label: 'Operations Manager', value: snapshots.operations_manager }
                ])}
                ${detailBlock('Deduction Details', [
                    { label: 'Deduction', value: row.deduction_display || money(row.deduction_amount) },
                    { label: 'Total Amount', value: row.total_amount ? money(row.total_amount) : 'Open-ended' },
                    { label: 'Schedule', value: row.payment_schedule || 'Every payroll period' },
                    { label: 'Start Period', value: `${monthName(row.start_month)} ${row.start_year || '-'} / ${payPeriodLabel(row.start_pay_period)}` },
                    { label: 'Purpose', value: row.purpose, w: 12 },
                    { label: 'Disapproval Reason', value: row.rejection_reason, w: 6 },
                    { label: 'Cancellation Reason', value: row.cancelled_reason, w: 6 }
                ])}
                <div class="retention-detail-panel">
                    <h6 class="fw-semibold mb-3">Audit History</h6>
                    ${historyTable(row.histories)}
                </div>
                <div class="retention-detail-panel"><h6 class="fw-semibold mb-3">Projected and Actual Breakdown</h6><div id="retentionBreakdownBody">Loading breakdown...</div></div>
            `);
            $('#retentionReportDetailsModal').modal('show');
            request({ method: 'GET', url: ROUTES.breakdown.replace('__ID__', id), successCallback: function (breakdownResponse) {
                const data = breakdownResponse.data || {};
                const balances = data.balances || {};
                const projected = (data.projected || []).map(item => { const percentage = item.deduction_method === 'percentage'; const method = percentage ? `${item.deduction_percentage}% of Gross Income` : 'Fixed amount per cutoff'; const amount = item.actual_amount !== null && item.actual_amount !== undefined ? money(item.actual_amount) : (percentage ? 'Calculated at payroll' : money(item.amount)); return `<tr><td>${item.installment}</td><td>${escapeHtml(item.scheduled_date)}</td><td>${escapeHtml(item.payroll_cutoff)}</td><td>${escapeHtml(method)}</td><td>${escapeHtml(amount)}</td><td>${escapeHtml(item.status_display || item.status)}</td></tr>`; }).join('') || '<tr><td colspan="6">No deduction schedule is available.</td></tr>';
                const actual = (data.actual || []).map(item => `<tr><td>${escapeHtml(item.date)}</td><td>${escapeHtml(item.type)}</td><td>${money(item.amount)}</td><td>${money(item.running_balance)}</td><td>${escapeHtml(item.payroll_run_key || item.reference_no || '')}</td></tr>`).join('') || '<tr><td colspan="5">No actual retention deductions have been posted.</td></tr>';
                $('#retentionBreakdownBody').html(`<div class="row g-2 mb-3">${[['Authorized',balances.authorized_amount],['Actual Saved',balances.actual_saved],['Withdrawn',balances.withdrawn],['Available',balances.current_available],['Remaining Authorized',balances.remaining_authorized]].map(item => `<div class="col-md-2"><small class="text-muted">${item[0]}</small><div class="fw-semibold">${money(item[1])}</div></div>`).join('')}</div><h6>Deduction Schedule</h6><div class="table-responsive"><table class="table table-sm"><thead><tr><th>No.</th><th>Payroll Date</th><th>Cutoff</th><th>Method</th><th>Actual Amount</th><th>Status</th></tr></thead><tbody>${projected}</tbody></table></div><h6 class="mt-3">Actual Payroll Deduction History</h6><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Date</th><th>Type</th><th>Amount</th><th>Balance</th><th>Payroll Run</th></tr></thead><tbody>${actual}</tbody></table></div>`);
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
    loadRows();

    function setRetentionMode(mode) {
        const summary = mode === 'summary';
        $('#retentionAuthorizationPanel').toggleClass('d-none', summary);
        $('#retentionPayrollSummaryPanel').toggleClass('d-none', !summary);
        $('#retentionAuthorizationFilters').toggleClass('d-none', summary);
        $('#btnRetentionPrintSettings').toggleClass('d-none', summary);
        $('#retentionReportSearch').toggleClass('d-none', summary);
        $('#retentionReportTabs .nav-link').each(function () {
            const active = $(this).data('retention-mode') === mode;
            $(this).toggleClass('active', active).attr('aria-selected', active ? 'true' : 'false');
        });
        $('#retentionReportTitle').text(summary ? 'Retention Payroll Deduction Summary' : 'Retention Authorization Report');
        $('#retentionReportSubtitle').text(summary ? 'Actual posted retention payroll deductions only.' : 'Monitor Authorization to Deduct requests and print historical Authorization to Deduct forms from snapshots.');
        if (retentionReportTable) retentionReportTable.columns.adjust().draw(false);
        if (summary) loadRetentionPayrollSummary();
    }
    $('#retentionReportTabs').on('click', '[data-retention-mode]', function () {
        setRetentionMode($(this).data('retention-mode'));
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
    $('#retentionSummaryMonth, #retentionSummaryYear, #retentionSummaryPeriod').on('change', function () { if (!$('#retentionPayrollSummaryPanel').hasClass('d-none')) loadRetentionPayrollSummary(); });
    syncRetentionSummaryPeriods();

    $('#retentionReportStatus, #retentionReportDateFrom, #retentionReportDateTo').on('change', loadRows);

    $(document).on('click', '.btn-view-retention-request', function () {
        showDetails($(this).data('id'));
    });

    if (PERMISSIONS.managePrintSettings) {
        $('#btnRetentionPrintSettings').on('click', openPrintSettings);
    }
    setRetentionMode(currentRetentionMode());

    if (PERMISSIONS.manageReportSettings) {
        $('#btnRetentionReportSettings').on('click', function () {
            request({method: 'GET', url: ROUTES.reportSettings, successCallback: function (response) {
                const s = response.data || {};
                const signature = (prefix, label) => `<div class="col-md-6"><label class="form-label">${label} Label</label><input class="form-control mb-1" name="${prefix}_label" value="${escapeHtml(s[`${prefix}_label`] || label + ' by:')}"><input class="form-control mb-1" name="${prefix}_name" placeholder="Name" value="${escapeHtml(s[`${prefix}_name`] || '')}"><input class="form-control" name="${prefix}_position" placeholder="Position / Title" value="${escapeHtml(s[`${prefix}_position`] || '')}"></div>`;
                const html = `<div class="modal fade" id="retentionReportSettingsModal" tabindex="-1"><div class="modal-dialog modal-lg"><form class="modal-content" id="retentionReportSettingsForm"><div class="modal-header"><h5 class="modal-title">Retention Report Settings</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><div class="row g-3"><div class="col-md-6"><label class="form-label">Company Name</label><input class="form-control" name="company_name" value="${escapeHtml(s.company_name || '')}"></div><div class="col-md-6"><label class="form-label">Report Title</label><input class="form-control" name="report_title" value="${escapeHtml(s.report_title || '')}"></div><div class="col-md-12"><label class="form-label">Subtitle</label><input class="form-control" name="subtitle" value="${escapeHtml(s.subtitle || '')}"></div>${signature('prepared', 'Prepared')}${signature('checked', 'Checked')}${signature('reviewed', 'Reviewed')}${signature('approved', 'Approved')}<input type="hidden" name="settings_scope" value="global"></div></div><div class="modal-footer"><button class="btn btn-primary">Save</button></div></form></div></div>`;
                $('#retentionReportSettingsModal').remove(); $('body').append(html); const modal = new bootstrap.Modal(document.getElementById('retentionReportSettingsModal')); modal.show(); $('#retentionReportSettingsForm').on('submit', function (event) { event.preventDefault(); request({method: 'POST', url: ROUTES.saveReportSettings, data: $(this).serialize(), successCallback: () => { modal.hide(); Swal.fire('Saved', 'Retention report settings saved.', 'success'); }, errorCallback: xhr => validationError(xhr, 'Unable to save Retention report settings.')}); });
            }, errorCallback: function (xhr) { validationError(xhr, 'Failed to load Retention report settings.'); }});
        });
    }

    $('#retentionPrintSettingsForm').on('submit', function (event) {
        event.preventDefault();
        const button = $('#btnSavePrintSettings');
        button.prop('disabled', true).text('Saving...');

        request({
            method: 'POST',
            url: ROUTES.savePrintSettings,
            data: $(this).serialize(),
            successCallback: function (response) {
                button.prop('disabled', false).text('Save Settings');
                window.location.reload();
            },
            errorCallback: function (xhr) {
                validationError(xhr, 'Unable to save print settings.');
            },
            complete: function () {
                button.prop('disabled', false).text('Save Settings');
            }
        });
    });
});
