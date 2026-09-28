const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const CSRF = CFG.csrfToken || '';
let retentionApprovalsTable = null;
let selectedRequest = null;

function money(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escapeHtml(value) {
    return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
}

function badge(status) {
    const normalized = String(status || '').toLowerCase();
    const aliases = { pending_employee_authorization: 'pending', authorized: 'approved', declined: 'rejected' };
    const state = aliases[normalized] || normalized;
    const colors = { pending: 'warning', approved: 'success', rejected: 'danger', cancelled: 'secondary', completed: 'success' };
    const rawLabel = state === 'rejected' ? 'Declined / Disapproved' : state === 'approved' && normalized === 'authorized' ? 'Authorized' : String(state || '').replaceAll('_', ' ');
    const label = rawLabel ? rawLabel.charAt(0).toUpperCase() + rawLabel.slice(1) : '';
    return `<span class="badge bg-${colors[state] || 'secondary'}">${escapeHtml(label)}</span>`;
}

function monthName(month) {
    const names = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    return names[Number(month || 0)] || '-';
}

function payPeriodLabel(period) {
    const value = Number(period || 0);
    if (value >= 4 && value <= 8) {
        return `${value - 3}${value - 3 === 1 ? 'st' : value - 3 === 2 ? 'nd' : value - 3 === 3 ? 'rd' : 'th'} Week`;
    }

    return value === 1 ? '15th Payroll' : value === 2 ? '30th Payroll' : '-';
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
    if ($.fn.select2 && !$('#retentionApprovalStatus').hasClass('select2-hidden-accessible')) {
        $('#retentionApprovalStatus').select2({ width: '100%', minimumResultsForSearch: Infinity });
    }

    retentionApprovalsTable = $('#retentionApprovalsTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        autoWidth: false,
        scrollX: true,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: { emptyTable: 'No retention authorization requests found.' }
    });

    $('#retentionApprovalSearch').on('keyup', function () {
        retentionApprovalsTable.search(this.value).draw();
    });
}

function actionButtons(row) {
    const id = escapeHtml(row.id);
    const isGeneral = row.source_type === 'general_charge';
    const printUrl = isGeneral ? ROUTES.generalPrint.replace('__ID__', row.id) : ROUTES.print.replace('__ID__', row.id);
    const buttons = [
        `<button type="button" class="btn btn-sm btn-outline-primary retention-approval-action-btn btn-view-retention-approval" data-source="${isGeneral ? 'general_charge' : 'retention'}" data-id="${id}" title="View details" aria-label="View details"><i class="bi bi-eye"></i></button>`,
        `<a class="btn btn-sm btn-outline-secondary retention-approval-action-btn" href="${printUrl}" target="_blank" rel="noopener noreferrer" title="Print" aria-label="Print"><i class="bi bi-printer"></i></a>`
    ];

    return `<div class="retention-approval-actions">${buttons.join('')}</div>`;
}

function loadRows() {
    request({
        method: 'GET',
        url: ROUTES.list,
        data: { status: $('#retentionApprovalStatus').val() || 'all' },
        successCallback: function (response) {
            request({
                method: 'GET', url: ROUTES.generalList,
                data: { status: $('#retentionApprovalStatus').val() || 'all' },
                successCallback: function (generalResponse) {
                    drawRows([...(response.data || []), ...(generalResponse.data || [])]);
                },
                errorCallback: function () { drawRows(response.data || []); }
            });
        },
        errorCallback: function (xhr) {
            validationError(xhr, 'Failed to load retention authorization requests.');
        }
    });
}

function drawRows(rows) {
    retentionApprovalsTable.clear();
    rows.forEach(function (row) {
        retentionApprovalsTable.row.add([
            escapeHtml(row.source_label || 'Retention'),
            escapeHtml(row.reference_no || ''),
            escapeHtml(row.deduction_display || ''),
            badge(row.status),
            escapeHtml(row.created_at || ''),
            escapeHtml(row.requested_by || ''),
            actionButtons(row)
        ]);
    });
    retentionApprovalsTable.draw();
}

function readable(value) {
    return String(value || '')
        .replaceAll('_', ' ')
        .replace(/\b\w/g, character => character.toUpperCase());
}

function retentionDetailsInfo(label, value, options = {}) {
    const displayValue = options.html ? value : escapeHtml(value === null || value === undefined || String(value).trim() === '' ? '-' : value);
    const wideClass = options.wide ? ' retention-details-info-item--wide' : '';

    return `
        <div class="retention-details-info-item${wideClass}">
            <div class="retention-details-info-label">${escapeHtml(label)}</div>
            <div class="retention-details-info-value">${displayValue}</div>
        </div>
    `;
}

function retentionDetailsCard(title, subtitle, icon, body) {
    return `
        <section class="retention-details-card">
            <div class="retention-details-card-header">
                <div class="retention-details-card-icon"><i class="fas ${escapeHtml(icon)}" aria-hidden="true"></i></div>
                <div>
                    <h6 class="retention-details-card-title">${escapeHtml(title)}</h6>
                    <small class="retention-details-card-subtitle">${escapeHtml(subtitle)}</small>
                </div>
            </div>
            <div class="retention-details-card-body">${body}</div>
        </section>
    `;
}

function historyTable(rows) {
    return `
        <div class="table-responsive retention-details-history-wrap">
            <table class="table align-middle retention-details-history-table">
                <thead>
                    <tr><th>Date</th><th>Action</th><th>Description</th><th>Actor</th></tr>
                </thead>
                <tbody>
                    ${(rows || []).map(history => `
                        <tr>
                            <td>${escapeHtml(history.created_at || '')}</td>
                            <td>${escapeHtml(history.action || '')}</td>
                            <td>${escapeHtml(history.description || '')}</td>
                            <td>${escapeHtml(history.actor || '')}</td>
                        </tr>
                    `).join('') || '<tr><td colspan="4" class="text-muted">No history records found.</td></tr>'}
                </tbody>
            </table>
        </div>
    `;
}

function renderDetails(row) {
    if (row.source_type === 'general_charge') {
        renderGeneralChargeDetails(row);
        return;
    }
    const snapshots = row.snapshots || {};
    const approval = row.approval || {};
    const setting = row.setting || {};
    const statement = row.approval_statement || 'I confirm that I reviewed this Authorization to Deduct request and voluntarily authorize the company to deduct the specified retention amount from my salary according to the approved schedule.';
    const employeeName = snapshots.employee_name || row.requested_by || 'Employee';
    const employeeMeta = [snapshots.department, snapshots.position].filter(Boolean).join(' • ') || snapshots.employee_code || '';
    const deductionMethod = row.deduction_method === 'percentage'
        ? 'Percentage of Gross Income'
        : row.deduction_method === 'fixed_amount'
            ? 'Fixed Amount per Cut-off'
            : readable(row.deduction_method || row.deduction_type || row.deduction_display);
    const startPeriod = row.deduction_start_label || `${monthName(row.start_month)} ${row.start_year || '-'} / ${payPeriodLabel(row.start_pay_period)}`;
    const endPeriod = row.deduction_end_label || '-';
    const payrollSetting = setting?.id ? `#${setting.id} • ${readable(setting.status)}` : 'Not yet active';
    const approvalManager = approval.department_approver || snapshots.operations_manager || '-';
    const acknowledgment = approval.acknowledgment_status || row.employee_acknowledgment_status || '-';
    const managerReview = row.operations_manager_status || '-';
    const employeeAcknowledgment = row.employee_acknowledgment_status || acknowledgment;
    const decisionDate = approval.approved_at || approval.rejected_at || '-';

    $('#retentionApprovalDetailsBody').html(`
        <div class="retention-details-hero">
            <div class="retention-details-hero-main">
                <div class="retention-details-avatar"><i class="fas fa-file-signature" aria-hidden="true"></i></div>
                <div>
                    <div class="retention-details-eyebrow">Authorization to Deduct</div>
                    <div class="retention-details-person-name">${escapeHtml(employeeName)}</div>
                    <h3 class="retention-details-reference">${escapeHtml(row.reference_no || '-')}</h3>
                    <div class="retention-details-meta">${escapeHtml([snapshots.department, snapshots.position].filter(Boolean).join(' / ') || snapshots.employee_code || '')}</div>
                </div>
            </div>
            <div class="retention-details-hero-status">
                ${badge(row.status)}
                <small>Current request status</small>
            </div>
        </div>

        <div class="retention-details-content-grid">
            ${retentionDetailsCard('Request information', 'The request submitted for payroll retention.', 'fa-file-alt', `
                <div class="retention-details-info-grid">
                    ${retentionDetailsInfo('Reference number', row.reference_no)}
                    ${retentionDetailsInfo('Filed date', row.created_at)}
                    ${retentionDetailsInfo('Filed by', row.requested_by)}
                    ${retentionDetailsInfo('Request source', row.request_source)}
                    ${retentionDetailsInfo('Deduction', row.deduction_display)}
                    ${retentionDetailsInfo('Status', badge(row.status), { html: true })}
                    ${retentionDetailsInfo('Purpose / remarks', row.purpose, { wide: true })}
                </div>
            `)}
            ${retentionDetailsCard('Employee snapshot', 'Information captured when the request was filed.', 'fa-user', `
                <div class="retention-details-info-grid">
                    ${retentionDetailsInfo('Employee', snapshots.employee_name)}
                    ${retentionDetailsInfo('Employee code', snapshots.employee_code)}
                    ${retentionDetailsInfo('Department', snapshots.department)}
                    ${retentionDetailsInfo('Position', snapshots.position)}
                    ${retentionDetailsInfo('Company', snapshots.company_name)}
                    ${retentionDetailsInfo('Date hired', snapshots.date_hired)}
                </div>
            `)}
        </div>

        <div class="retention-details-content-grid">
            ${retentionDetailsCard('Payroll setup', 'How the deduction is scheduled and applied.', 'fa-calendar-check', `
                <div class="retention-details-info-grid">
                    ${retentionDetailsInfo('Deduction method', deductionMethod)}
                    ${retentionDetailsInfo('Amount / percentage', row.deduction_display)}
                    ${retentionDetailsInfo('Coverage', row.coverage_label)}
                    ${retentionDetailsInfo('Deduction schedule', row.payment_schedule || row.deduction_period_label || row.deduction_weeks)}
                    ${retentionDetailsInfo('Start period', startPeriod)}
                    ${retentionDetailsInfo('End period', endPeriod)}
                    ${retentionDetailsInfo('Total amount', row.total_amount !== null && row.total_amount !== undefined ? money(row.total_amount) : 'Open-ended')}
                </div>
            `)}
            ${retentionDetailsCard('Approval status', 'Current ownership and acknowledgment history.', 'fa-user-check', `
                <div class="retention-details-info-grid">
                    ${retentionDetailsInfo('Department approver', approvalManager)}
                    ${retentionDetailsInfo('Manager review', badge(managerReview), { html: true })}
                    ${retentionDetailsInfo('Employee acknowledgement', badge(employeeAcknowledgment), { html: true })}
                    ${retentionDetailsInfo('Approved by', approval.approved_by)}
                    ${retentionDetailsInfo('Decision date', decisionDate)}
                    ${retentionDetailsInfo('Payroll setting', setting?.id ? `#${setting.id} - ${readable(setting.status)}` : 'Not yet active')}
                </div>
            `)}
        </div>

        ${retentionDetailsCard('Authorization Statement', 'The acknowledgment required before this request is accepted.', 'fa-shield-alt', `
            <div class="retention-approval-statement-card">
                ${row.can_approve ? `
                    <label class="approval-confirmation mb-0" for="retentionApprovalConfirmed">
                        <input class="form-check-input" type="checkbox" value="1" id="retentionApprovalConfirmed">
                        <span>${escapeHtml(statement)}</span>
                    </label>
                ` : `<div>${escapeHtml(statement)}</div>`}
            </div>
        `)}

        ${retentionDetailsCard('Activity history', 'Important events for this request.', 'fa-history', historyTable(row.histories))}
    `);

    const footerButtons = [];
    if (row.can_approve) {
        footerButtons.push(`<button type="button" class="btn btn-success btn-acknowledge-retention" data-id="${escapeHtml(row.id)}"><i class="fas fa-check-circle me-1" aria-hidden="true"></i>Acknowledge</button>`);
    }
    if (row.can_reject) {
        footerButtons.push(`<button type="button" class="btn btn-outline-danger btn-open-reject-retention" data-id="${escapeHtml(row.id)}"><i class="fas fa-times-circle me-1" aria-hidden="true"></i>Disapprove</button>`);
    }
    footerButtons.push('<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i>Close</button>');
    $('#retentionApprovalDetailsFooter').html(footerButtons.join(''));
}

function renderGeneralChargeDetails(row) {
    const scheduleRows = (row.schedule || []).map(item => `<tr><td>${escapeHtml(item.period)}</td><td>${money(item.amount)}</td><td>${escapeHtml(item.status || 'Preview')}</td></tr>`).join('');
    $('#retentionApprovalDetailsBody').html(`
        <div class="retention-details-hero"><div class="retention-details-hero-main"><div class="retention-details-avatar"><i class="fas fa-file-signature" aria-hidden="true"></i></div><div><div class="retention-details-eyebrow">General Charge Authorization to Deduct</div><h3 class="retention-details-reference">${escapeHtml(row.reference_no || '-')}</h3><div>${escapeHtml(row.category_label || '')}</div></div></div><div class="retention-details-hero-status">${badge(row.status)}<small>Request status</small></div></div>
        <div class="retention-details-content-grid">
            ${retentionDetailsCard('Charge request', 'Frozen terms filed by HR/Admin.', 'fa-file-alt', `<div class="retention-details-info-grid">${retentionDetailsInfo('Category', row.category_label)}${retentionDetailsInfo('Reason', row.description, { wide: true })}${retentionDetailsInfo('Incident date', row.incident_date)}${retentionDetailsInfo('Total amount', money(row.total_amount))}${retentionDetailsInfo('Deduction method', row.deduction_method_label)}${retentionDetailsInfo('Installment', money(row.installment_amount))}${retentionDetailsInfo('Frequency', row.frequency_label)}${retentionDetailsInfo('First deduction period', row.start_period)}${retentionDetailsInfo('Filed date', row.filed_at)}${retentionDetailsInfo('Filed by', row.filed_by)}${retentionDetailsInfo('Remarks', row.filing_remarks, { wide: true })}</div>`)}
            ${retentionDetailsCard('Schedule preview', 'No financial charge is active unless you authorize these terms.', 'fa-calendar-check', `<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Payroll period</th><th>Amount</th><th>Status</th></tr></thead><tbody>${scheduleRows || '<tr><td colspan="3">No schedule rows</td></tr>'}</tbody></table></div>`)}
        </div>
        ${retentionDetailsCard('Authorization statement', 'This statement applies to the exact terms shown above.', 'fa-shield-alt', `<div class="retention-approval-statement-card">${row.can_approve ? `<label class="approval-confirmation mb-0" for="retentionApprovalConfirmed"><input class="form-check-input" type="checkbox" value="1" id="retentionApprovalConfirmed"><span>${escapeHtml(row.authorization_statement || '')}</span></label>` : `<div>${escapeHtml(row.authorization_statement || '')}</div>`}</div>`)}
        ${retentionDetailsCard('Decision / balance', 'The financial balance changes only after released payroll deductions.', 'fa-user-check', `<div class="retention-details-info-grid">${retentionDetailsInfo('Employee decision', row.employee_decision || 'Pending')}${retentionDetailsInfo('Decision date', row.employee_decided_at)}${retentionDetailsInfo('Employee remarks', row.employee_remarks, { wide: true })}${retentionDetailsInfo('Paid', money(row.paid_amount))}${retentionDetailsInfo('Remaining', money(row.remaining_balance))}</div>`)}
        ${retentionDetailsCard('Activity history', 'Request events recorded for audit.', 'fa-history', historyTable(row.histories))}
    `);
    if (row.can_approve) {
        $('#retentionApprovalDetailsBody').append(`<div class="mt-3"><label class="form-label" for="generalChargeEmployeeRemarks">Optional remarks</label><textarea class="form-control" id="generalChargeEmployeeRemarks" rows="2" maxlength="2000"></textarea></div>`);
    }
    const footer = [];
    if (row.can_approve) footer.push(`<button type="button" class="btn btn-success btn-acknowledge-retention" data-source="general_charge" data-id="${escapeHtml(row.id)}"><i class="fas fa-check-circle me-1"></i>Authorize Deduction</button>`);
    if (row.can_reject) footer.push(`<button type="button" class="btn btn-outline-danger btn-open-reject-retention" data-source="general_charge" data-id="${escapeHtml(row.id)}">Decline / Disagree</button>`);
    footer.push('<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>');
    $('#retentionApprovalDetailsFooter').html(footer.join(''));
}

function loadDetails(id, callback) {
    request({
        method: 'GET',
        url: ROUTES.show.replace('__ID__', id),
        successCallback: function (response) {
            selectedRequest = response.data || {};
            if (typeof callback === 'function') {
                callback(selectedRequest);
            }
        },
        errorCallback: function (xhr) {
            validationError(xhr, 'Failed to load retention request details.');
        }
    });
}

function showDetails(id, source = 'retention') {
    loadDetails(id, function (row) {
        renderDetails(row);
        $('#retentionApprovalDetailsModal').modal('show');
    });
}

function loadGeneralDetails(id, callback) {
    request({ method: 'GET', url: ROUTES.generalShow.replace('__ID__', id), successCallback: response => { selectedRequest = response.data || {}; callback(selectedRequest); }, errorCallback: xhr => validationError(xhr, 'Failed to load General Charge authorization details.') });
}

function acknowledge(id) {
    const checkbox = $('#retentionApprovalConfirmed');
    if (!checkbox.is(':checked')) {
        checkbox.addClass('is-invalid');
        Swal.fire('Confirmation required', 'Please check the Authorization Statement before acknowledging this request.', 'warning');
        return;
    }

    const isGeneral = selectedRequest?.source_type === 'general_charge';
    const button = $('.btn-acknowledge-retention[data-id="' + id + '"]');
    button.prop('disabled', true).text(isGeneral ? 'Authorizing...' : 'Acknowledging...');

    request({
        method: 'POST',
        url: (isGeneral ? ROUTES.generalAuthorize : ROUTES.approve).replace('__ID__', id),
        data: isGeneral
            ? { _token: CSRF, approval_confirmed: 1, remarks: $('#generalChargeEmployeeRemarks').val() || '' }
            : { _token: CSRF, purpose: selectedRequest?.purpose || 'Authorization acknowledged.', approval_confirmed: 1 },
        successCallback: function (response) {
            $('#retentionApprovalDetailsModal').modal('hide');
            Swal.fire(isGeneral ? 'Authorized' : 'Acknowledged', response.message || 'Authorization to Deduct acknowledged successfully.', 'success');
            loadRows();
        },
        errorCallback: function (xhr) {
            validationError(xhr, 'Unable to acknowledge this authorization.');
        },
        complete: function () {
            button.prop('disabled', false).text(selectedRequest?.source_type === 'general_charge' ? 'Authorize Deduction' : 'Acknowledge');
        }
    });
}

function openReject(id, source = 'retention') {
    $('#retentionRejectForm')[0].reset();
    $('#rejectRequestId').val(id);
    $('#rejectRequestSource').val(source);
    $('#retentionRejectModal').modal('show');
}

$(function () {
    initTable();
    loadRows();

    $('#retentionApprovalStatus').on('change', loadRows);

    $(document).on('change', '#retentionApprovalConfirmed', function () {
        $(this).removeClass('is-invalid');
    });

    $(document).on('click', '.btn-view-retention-approval', function () {
        if ($(this).data('source') === 'general_charge') {
            loadGeneralDetails($(this).data('id'), row => { renderDetails(row); $('#retentionApprovalDetailsModal').modal('show'); });
        } else showDetails($(this).data('id'));
    });

    $(document).on('click', '.btn-acknowledge-retention', function () {
        acknowledge($(this).data('id'));
    });

    $(document).on('click', '.btn-open-reject-retention', function () {
        openReject($(this).data('id'), $(this).data('source') || 'retention');
    });

    $('#retentionRejectForm').on('submit', function (event) {
        event.preventDefault();
        const id = $('#rejectRequestId').val();
        const source = $('#rejectRequestSource').val();
        const button = $('#btnSubmitRejection');
        button.prop('disabled', true).text('Disapproving...');

        request({
            method: 'POST',
            url: (source === 'general_charge' ? ROUTES.generalDecline : ROUTES.reject).replace('__ID__', id),
            data: source === 'general_charge' ? { _token: CSRF, reason: $(this).find('[name="rejection_reason"]').val() } : $(this).serialize(),
            successCallback: function (response) {
                $('#retentionRejectModal').modal('hide');
                $('#retentionApprovalDetailsModal').modal('hide');
                Swal.fire('Disapproved', response.message || 'Retention authorization disapproved.', 'success');
                loadRows();
            },
            errorCallback: function (xhr) {
                validationError(xhr, 'Unable to disapprove this authorization.');
            },
            complete: function () {
                button.prop('disabled', false).text('Disapprove');
            }
        });
    });
});
