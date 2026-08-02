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
    return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(String(status || '').replaceAll('_', ' '))}</span>`;
}

function monthName(month) {
    const names = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    return names[Number(month || 0)] || '-';
}

function payPeriodLabel(period) {
    return String(period || '') === '1' ? '15th Payroll' : '30th Payroll';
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

function initTable() {
    retentionReportTable = $('#retentionReportTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        scrollX: true,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: { emptyTable: 'No retention authorization requests found.' }
    });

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
                    money(row.deduction_amount),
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
                    { label: 'Deduction Amount', value: money(row.deduction_amount) },
                    { label: 'Total Amount', value: row.total_amount ? money(row.total_amount) : 'Open-ended' },
                    { label: 'Schedule', value: row.payment_schedule || 'Every payroll period' },
                    { label: 'Start Period', value: `${monthName(row.start_month)} ${row.start_year || '-'} / ${payPeriodLabel(row.start_pay_period)}` },
                    { label: 'Purpose', value: row.purpose, w: 12 },
                    { label: 'Rejection Reason', value: row.rejection_reason, w: 6 },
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
                const projected = (data.projected || []).map(item => `<tr><td>${item.installment}</td><td>${escapeHtml(item.scheduled_date)}</td><td>${escapeHtml(item.payroll_cutoff)}</td><td>${money(item.amount)}</td><td>${money(item.projected_remaining)}</td></tr>`).join('') || '<tr><td colspan="5">No projected deductions available.</td></tr>';
                const actual = (data.actual || []).map(item => `<tr><td>${escapeHtml(item.date)}</td><td>${escapeHtml(item.type)}</td><td>${money(item.amount)}</td><td>${money(item.running_balance)}</td><td>${escapeHtml(item.payroll_run_key || item.reference_no || '')}</td></tr>`).join('') || '<tr><td colspan="5">No actual retention deductions have been posted.</td></tr>';
                $('#retentionBreakdownBody').html(`<div class="row g-2 mb-3">${[['Authorized',balances.authorized_amount],['Actual Saved',balances.actual_saved],['Withdrawn',balances.withdrawn],['Available',balances.current_available],['Remaining Authorized',balances.remaining_authorized]].map(item => `<div class="col-md-2"><small class="text-muted">${item[0]}</small><div class="fw-semibold">${money(item[1])}</div></div>`).join('')}</div><h6>Projected Plan</h6><div class="table-responsive"><table class="table table-sm"><thead><tr><th>No.</th><th>Payroll Date</th><th>Cutoff</th><th>Amount</th><th>Remaining</th></tr></thead><tbody>${projected}</tbody></table></div><h6 class="mt-3">Actual Payroll Deduction History</h6><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Date</th><th>Type</th><th>Amount</th><th>Balance</th><th>Payroll Run</th></tr></thead><tbody>${actual}</tbody></table></div>`);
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
            $('#printDefaultNotedBy').val(row.default_noted_by || '');
            $('#printEmployeeSignatureLabel').val(row.employee_signature_label || 'Employee Signature over Printed Name');
            $('#printNotedBySignatureLabel').val(row.noted_by_signature_label || 'Signature over Printed Name');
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

    $('#retentionReportStatus, #retentionReportDateFrom, #retentionReportDateTo').on('change', loadRows);

    $(document).on('click', '.btn-view-retention-request', function () {
        showDetails($(this).data('id'));
    });

    if (PERMISSIONS.managePrintSettings) {
        $('#btnRetentionPrintSettings').on('click', openPrintSettings);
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
                $('#retentionPrintSettingsModal').modal('hide');
                Swal.fire('Saved', response.message || 'Print settings saved.', 'success');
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
