const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';
let retentionRequestsTable = null;
let retentionStopTable = null;
let selectedEmployee = null;

function money(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escapeHtml(value) {
    return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
}

function statusBadge(status) {
    const colors = {
        pending: 'warning',
        approved: 'info',
        rejected: 'danger',
        cancelled: 'secondary',
        completed: 'success'
    };

    const label = status === 'rejected' ? 'Disapproved' : String(status || '').replaceAll('_', ' ');
    return `<span class="badge bg-${colors[status] || 'secondary'}">${escapeHtml(label ? label.charAt(0).toUpperCase() + label.slice(1) : '')}</span>`;
}

function monthName(month) {
    const names = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    return names[Number(month || 0)] || '-';
}

function payPeriodLabel(period, coverageType = '') {
    if (coverageType === 'whole_month') return '15th & 30th of the Month';
    return String(period || '') === '1' ? '15th Payroll' : '30th Payroll';
}

function retentionTypeLabel(value) {
    const labels = { mandatory: 'Mandatory', discretionary: 'Discretionary' };
    return labels[String(value || '').toLowerCase()] || 'Unspecified';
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
    retentionRequestsTable = $('#retentionRequestsTable').DataTable({
        paging: true,
        searching: false,
        ordering: false,
        autoWidth: false,
        responsive: false,
        scrollX: true,
        scrollY: '430px',
        scrollCollapse: true,
        layout: { topStart: null, topEnd: null, bottomStart: null, bottomEnd: null },
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        dom: "<'dt-scroll'tr>",
        language: {
            emptyTable: 'No retention authorization requests found.',
            info: 'Showing _START_ to _END_ of _TOTAL_ entries',
            infoEmpty: 'Showing 0 to 0 of 0 entries',
            lengthMenu: '_MENU_ entries per page'
        },
        columnDefs: [
            { targets: 2, className: 'text-end' },
            { targets: 7, orderable: false, searchable: false, className: 'text-end' }
        ]
    });

    window.LeaveCreditDataTableFooter?.bind(retentionRequestsTable);
}

function filters() {
    return {
        status: $('#retentionRequestStatus').val() || 'all',
        employee: $('#retentionRequestSearch').val(),
        date_from: $('#retentionRequestDateFrom').val(),
        date_to: $('#retentionRequestDateTo').val()
    };
}

function actionButtons(row) {
    const buttons = [`
        <button type="button" class="btn btn-sm btn-outline-primary btn-view-retention-request" data-id="${row.id}" title="View">
            <i class="fas fa-eye"></i>
        </button>
    `];

    if (PERMISSIONS.cancel && (row.status === 'pending' || row.status === 'approved')) {
        buttons.push(`
            <button type="button" class="btn btn-sm btn-outline-danger btn-cancel-retention-request" data-id="${row.id}" title="Cancel">
                <i class="fas fa-ban"></i>
            </button>
        `);
    }

    return `<div class="d-flex justify-content-end gap-1">${buttons.join('')}</div>`;
}

function loadRows() {
    request({
        method: 'GET',
        url: ROUTES.list,
        data: filters(),
        successCallback: function (response) {
            retentionRequestsTable.clear();
            (response.data || []).forEach(function (row) {
                retentionRequestsTable.row.add([
                    escapeHtml(row.reference_no || ''),
                    `${escapeHtml(row.employee_code || '')} ${escapeHtml(row.employee_name || '')}`,
                    escapeHtml(row.deduction_display || money(row.deduction_amount)),
                    statusBadge(row.status),
                    escapeHtml(row.created_at || ''),
                    escapeHtml(row.approval_date || ''),
                    escapeHtml(row.created_by || ''),
                    actionButtons(row)
                ]);
            });
            retentionRequestsTable.draw();
        },
        errorCallback: function (xhr) {
            validationError(xhr, 'Failed to load retention authorization requests.');
        }
    });
}

function loadStopRows() {
    request({ method:'GET', url: ROUTES.stopList, successCallback: function(response) {
        retentionStopTable.clear();
        (response.data||[]).forEach(row => retentionStopTable.row.add([escapeHtml(row.reference_no),escapeHtml(row.employee),escapeHtml(row.retention_reference),money(row.authorized_amount),money(row.deduction_amount),escapeHtml(row.stop_reason),escapeHtml(row.requested_at),`<button type="button" class="btn btn-sm btn-outline-success btn-hr-stop-approve" data-id="${row.id}">Approve</button> <button type="button" class="btn btn-sm btn-outline-danger btn-hr-stop-reject" data-id="${row.id}">Disapprove</button>`]));
        retentionStopTable.draw(); $('#retentionStopCount').text((response.data||[]).length);
    }});
}

function updateEmployeePreview(employee) {
    selectedEmployee = employee || null;
    $('#employeeCodePreview').text(employee?.employee_code || '-');
    $('#employeeNamePreview').text(employee?.employee_name || '-');
    $('#departmentPreview').text(employee?.department || '-');
    $('#positionPreview').text(employee?.position || '-');
    $('#dateHiredPreview').text(employee?.date_hired || '-');
    updatePreview();
    queueRetentionSchedulePreview();
}

function updatePreview() {
    const weekly = $('#retentionCoverageType').val() === 'weekly';
    const frequency = weekly
        ? `Deduction Weeks: ${selectedWeeklyWeekLabels('#retentionRequestForm') || 'None selected'}`
        : ($('#deductionFrequency').val() === 'monthly_first_cutoff' ? '15th Cut-off'
            : $('#deductionFrequency').val() === 'monthly_month_end' ? '30th Cut-off'
            : '15th and 30th Cut-off');
    const lines = [
        ['Employee', selectedEmployee?.employee_name || '-'],
        ['Employee Code', selectedEmployee?.employee_code || '-'],
        ['Method', $('#deductionMethod option:selected').text() || '-'],
        ['Amount / Percentage', $('#deductionMethod').val() === 'percentage' ? `${$('#deductionPercentage').val() || 0}%` : money($('#deductionAmount').val())],
        ['Retention Type', retentionTypeLabel($('#retentionType').val())],
        ['Mode', 'Payroll Deduction'],
        ['Start Period', $('#adminRetentionStartCutoff').val() || '-'],
        [weekly ? 'Coverage' : 'Deduction Period', frequency]
    ];

    $('#retentionRequestPreview').html(lines.map(item => `
        <div class="retention-summary-line">
            <span>${escapeHtml(item[0])}</span>
            <strong class="text-end">${escapeHtml(item[1])}</strong>
        </div>
    `).join(''));
}

function selectedWeeklyPeriods(selector) {
    return $(`${selector} .weekly-period-checkbox:checked`).map(function () {
        return Number(this.value);
    }).get().sort((a, b) => a - b);
}

function selectedWeeklyWeekLabels(selector) {
    const labels = ['', '1st Week', '2nd Week', '3rd Week', '4th Week', '5th Week'];
    return selectedWeeklyPeriods(selector).map(period => labels[period]).join(', ');
}

function rebuildAdminEndWeeks(preferHighest = false) {
    const $period = $('#adminRetentionEndCutoff');
    const current = preferHighest ? 0 : Number($period.val() || 0);
    const selected = selectedWeeklyPeriods('#retentionRequestForm');
    $period.empty();
    selected.forEach(period => $period.append(new Option(['', '1st Week', '2nd Week', '3rd Week', '4th Week', '5th Week'][period], period)));
    $period.prop('disabled', selected.length === 0).prop('required', selected.length > 0);
    if (selected.includes(current)) {
        $period.val(String(current));
    } else if (selected.length) {
        $period.val(String(selected[selected.length - 1]));
    }
}

function syncRetentionControls(preferHighest = false) {
    const weekly = $('#retentionCoverageType').val() === 'weekly';
    const $atomicInputs = $('.retention-regular-frequency');
    $('#retentionAtomicFrequencyOptions').toggleClass('d-none', weekly);
    $atomicInputs
        .prop('disabled', weekly)
        .closest('label')
        .toggleClass('d-none', weekly);
    if (!weekly) {
        const selected = $('.retention-regular-frequency:checked').map(function () { return Number(this.value); }).get().sort();
        $('#deductionFrequency').val(selected.length === 2 ? 'semi_monthly' : selected[0] === 1 ? 'monthly_first_cutoff' : selected[0] === 2 ? 'monthly_month_end' : 'semi_monthly');
    }
    $('#deductionMethod option[value="fixed_amount"]').text(weekly ? 'Amount per Selected Week' : 'Amount per Month');
    $('#deductionMethod option[value="percentage"]').text(weekly ? 'Percentage of Gross Income per Selected Week' : 'Percentage of Gross Income per Cut-off');
    $('#adminRetentionFixedLabel').text(weekly ? 'Amount per Selected Week' : 'Amount per Month');
    $('#adminRetentionPercentageLabel').text(weekly ? 'Percentage of Gross Income per Selected Week' : 'Percentage of Gross Income per Cut-off');
    $('#deductionFrequency').prop('disabled', weekly);
    $('#weeklyDeductionFrequency').prop('disabled', !weekly);
    $('#weeklyDeductionWeeksPanel').toggleClass('d-none', !weekly);
    const $period = $('#adminRetentionEndCutoff');
    if (weekly) {
        rebuildAdminEndWeeks(preferHighest);
        $('#adminRetentionEndPeriodLabel').text('End Week');
    } else {
        const current = $period.val();
        $period.empty();
        $period.append(new Option('15th of the Month', 1)).append(new Option('30th of the Month', 2));
        $period.prop('disabled', false).prop('required', true);
        $('#adminRetentionEndPeriodLabel').text('End Cut-off');
        if (current === '1' || current === '2') $period.val(current);
    }
    $('#adminSelectAllWeeklyPeriods').prop('checked', weekly && selectedWeeklyPeriods('#retentionRequestForm').length === 4);
    const percentage = $('#deductionMethod').val() === 'percentage';
    const mandatory = $('#retentionType').val() === 'mandatory';
    const $approverHidden = $('#departmentApproverEmployeeId');
    $('#adminRetentionFixedGroup').toggleClass('d-none', percentage);
    $('#adminRetentionPercentageGroup').toggleClass('d-none', !percentage);
    $('#deductionAmount').prop('required', !percentage);
    $('#deductionPercentage').prop('required', percentage);
    $('#adminRetentionApproverGroup').toggleClass('d-none', mandatory);
    $approverHidden.prop('disabled', mandatory);
    if (mandatory) {
        $approverHidden.val('');
    } else {
        $('#retentionEmployeeSelect').trigger('change');
    }
    $('#mandatoryRetentionNotice').toggleClass('d-none', !mandatory);
    $('#retentionWorkflowNotice').text(mandatory
        ? 'Mandatory Retention activates immediately and bypasses Department approval and employee acknowledgment.'
        : 'Discretionary Retention remains pending for Department approval and employee acknowledgment.');
    $('#saveRetentionRequestBtn').text(mandatory ? 'Create and Activate' : 'Create Pending Request');
    const month = String($('#adminRetentionEndMonth').val() || '').split('-');
    $('#adminRetentionEndYearValue').val(month[0] || '');
    $('#adminRetentionEndMonthValue').val(month[1] ? Number(month[1]) : '');
    updatePreview();
}

let retentionPreviewTimer = null;

function retentionPreviewReady() {
    const coverageType = $('#retentionCoverageType').val();
    const hasEmployee = Boolean($('#retentionEmployeeSelect').val());
    const hasEndMonth = Boolean($('#adminRetentionEndMonth').val());
    const hasPeriods = coverageType === 'weekly'
        ? selectedWeeklyPeriods('#retentionRequestForm').length > 0
        : $('.retention-regular-frequency:checked').length > 0;
    return hasEmployee && hasEndMonth && hasPeriods;
}

function calculateRetentionSchedule(showErrors = false) {
    syncRetentionControls();
    if (!retentionPreviewReady()) {
        return;
    }
    request({ method: 'POST', url: ROUTES.preview, data: $('#retentionRequestForm').serialize(), successCallback: function(response) {
        const data = response.data || {}; const pct = data.percentage_preview;
        $('#adminRetentionStartCutoff').val(data.start?.label || '-');
        const coverageType = $('#retentionCoverageType').val();
        const unit = coverageType === 'weekly' ? 'selected week' : 'Cut-off';
        $('#adminRetentionSchedulePreview').removeClass('d-none').html(pct
            ? `<strong>Preview only:</strong> ${money(pct.reference_gross)} reference gross (${escapeHtml(pct.source)}), estimated ${money(pct.estimated_deduction)} per ${unit}, ${data.schedule_count} payroll period(s), estimated total ${money(pct.estimated_total)}.`
            : `<strong>${data.schedule_count} payroll period(s)</strong> — calculated total ${money(data.calculated_total)}.`);
        updatePreview();
    }, errorCallback: xhr => { if (showErrors) validationError(xhr, 'Unable to calculate the Retention schedule.'); } });
}

function queueRetentionSchedulePreview(showErrors = false) {
    clearTimeout(retentionPreviewTimer);
    retentionPreviewTimer = setTimeout(() => calculateRetentionSchedule(showErrors), showErrors ? 0 : 250);
}

function initSelects() {
    $('#retentionCoverageType').on('change', function () { syncRetentionControls(true); queueRetentionSchedulePreview(); });
    $('.retention-regular-frequency').on('change', function () {
        $('#retentionCoverageType').val('cutoff');
        syncRetentionControls();
        queueRetentionSchedulePreview();
    });
    $('#adminSelectAllWeeklyPeriods').on('change', function () {
        $('#weeklyDeductionWeeksPanel .weekly-period-checkbox').prop('checked', this.checked);
        syncRetentionControls();
        queueRetentionSchedulePreview();
    });
    $('#weeklyDeductionWeeksPanel .weekly-period-checkbox').on('change', function () { syncRetentionControls(); queueRetentionSchedulePreview(); });

    if (!$.fn.select2) {
        return;
    }

    $('#retentionRequestStatus').select2({
        width: 'resolve',
        minimumResultsForSearch: Infinity
    });

    $('#retentionEmployeeSelect').select2({
        width: '100%',
        dropdownParent: $('#retentionRequestModal'),
        placeholder: 'Search employee by code or name...',
        ajax: {
            url: ROUTES.employees,
            dataType: 'json',
            delay: 250,
            data: params => ({ q: params.term || '' }),
            processResults: data => data
        }
    }).on('select2:select', function (event) {
        updateEmployeePreview(event.params.data || null);
    }).on('select2:clear', function () {
        updateEmployeePreview(null);
    });

}

function resetRetentionMinimumOverrideForm() {
    const $form = $('#retentionMinimumOverrideForm');
    if (!$form.length) {
        return;
    }

    $form[0].reset();
    $('#retentionMinimumBranch, #retentionMinimumDepartment').val(null).trigger('change');
}

function saveRetentionMinimumPolicy(form, url, button, errorMessage) {
    const $button = $(button);
    const originalText = $button.html();

    $button.prop('disabled', true).text('Saving...');

    $.ajax({
        method: 'POST',
        url: url,
        data: new FormData(form),
        processData: false,
        contentType: false,
        headers: { 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' },
        success: function (response) {
            Swal.fire('Saved', response.message || 'Retention minimum saved.', 'success').then(() => window.location.reload());
        },
        error: function (xhr) {
            validationError(xhr, errorMessage);
        },
        complete: function () {
            $button.prop('disabled', false).html(originalText);
        }
    });
}

function initRetentionMinimumModal() {
    const $modal = $('#retentionMinimumModal');
    if (!$modal.length) {
        return;
    }

    const $branch = $('#retentionMinimumBranch');
    const $department = $('#retentionMinimumDepartment');
    const filterDepartments = function () {
        const selectedBranch = String($branch.val() || '');
        const currentDepartment = String($department.val() || '');
        let currentAllowed = !currentDepartment;

        $department.find('option').each(function () {
            if (!this.value) {
                $(this).prop('disabled', false).show();
                return;
            }

            const allowed = !selectedBranch || String($(this).data('branch')) === selectedBranch;
            $(this).prop('disabled', !allowed).toggle(allowed);
            if (this.value === currentDepartment) {
                currentAllowed = allowed;
            }
        });

        if (!currentAllowed) {
            $department.val(null);
        }
        $department.trigger('change.select2');
    };

    if ($.fn.select2) {
        $branch.select2({
            width: '100%',
            dropdownParent: $modal,
            placeholder: 'Select branch',
            allowClear: true
        });
        $department.select2({
            width: '100%',
            dropdownParent: $modal,
            placeholder: 'Select department',
            allowClear: true
        });
    }

    $branch.on('change', filterDepartments);
    filterDepartments();

    $('#retentionMinimumFallbackForm').on('submit', function (event) {
        event.preventDefault();
        saveRetentionMinimumPolicy(this, ROUTES.retentionMinimumFallback, '#retentionMinimumFallbackSave', 'Unable to save the default retention minimum.');
    });

    $('#retentionMinimumOverrideForm').on('submit', function (event) {
        event.preventDefault();
        saveRetentionMinimumPolicy(this, ROUTES.retentionMinimumOverride, '#retentionMinimumOverrideSave', 'Unable to save the retention minimum override.');
    });

    $('#retentionMinimumOverrideNew').on('click', resetRetentionMinimumOverrideForm);

    $(document).on('click', '.js-delete-retention-minimum', function () {
        const button = this;
        const id = $(button).data('id');

        Swal.fire({
            title: 'Remove this override?',
            text: 'The default retention minimum will apply to this Branch and Department again.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Remove Override',
            confirmButtonColor: '#dc3545'
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            $(button).prop('disabled', true);
            $.ajax({
                method: 'DELETE',
                url: `${ROUTES.retentionMinimumDeleteOverride}/${id}`,
                headers: { 'X-CSRF-TOKEN': CSRF, Accept: 'application/json' },
                success: function (response) {
                    Swal.fire('Removed', response.message || 'Retention minimum override removed.', 'success').then(() => window.location.reload());
                },
                error: function (xhr) {
                    validationError(xhr, 'Unable to remove the retention minimum override.');
                    $(button).prop('disabled', false);
                }
            });
        });
    });
}

function resetForm() {
    $('#retentionRequestForm')[0].reset();
    $('#retentionEmployeeSelect').val(null).trigger('change');
    $('#retentionType').val('');
    $('.retention-regular-frequency').prop('checked', false);
    updateEmployeePreview(null);
    $('#deductionFrequency').val('semi_monthly');
    $('#weeklyDeductionFrequency').prop('disabled', true);
    $('#adminSelectAllWeeklyPeriods').prop('checked', false);
    $('#weeklyDeductionWeeksPanel .weekly-period-checkbox').prop('checked', false);
    $('#deductionMethod').val('fixed_amount');
    $('#adminRetentionSchedulePreview').addClass('d-none').empty();
    syncRetentionControls();
    updatePreview();
}

function detailBlock(title, items) {
    return `
        <div class="retention-request-panel mb-3">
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
                <thead class="table-light">
                    <tr>
                        <th>Date</th>
                        <th>Action</th>
                        <th>Description</th>
                        <th>Actor</th>
                        <th>IP</th>
                    </tr>
                </thead>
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
            const approval = row.approval || {};
            const setting = row.setting || {};

            $('#retentionRequestDetailsBody').html(`
                ${detailBlock('Request Summary', [
                    { label: 'Reference No.', value: row.reference_no },
                    { label: 'Status', value: statusBadge(row.status), html: true },
                    { label: 'Created Date', value: row.created_at },
                    { label: 'Created By', value: row.created_by },
                    { label: 'Deduction', value: row.deduction_display || money(row.deduction_amount) },
                    { label: 'Total Amount', value: row.total_amount ? money(row.total_amount) : 'Open-ended' },
                    { label: 'Retention Type', value: row.retention_type_label || retentionTypeLabel(row.retention_type) },
                    { label: 'Purpose', value: row.purpose, w: 12 }
                ])}
                ${detailBlock('Employee Snapshot', [
                    { label: 'Employee', value: row.employee_name },
                    { label: 'Employee Code', value: row.employee_code },
                    { label: 'Department', value: snapshots.department },
                    { label: 'Position', value: snapshots.position },
                    { label: 'Date Hired', value: snapshots.date_hired },
                    { label: 'Company', value: snapshots.company_name }
                ])}
                ${detailBlock('Schedule and Approval Metadata', [
                    { label: 'Mode of Payment', value: String(row.mode_of_payment || '').replaceAll('_', ' ') },
                    { label: 'Payment Schedule', value: row.payment_schedule || 'Every payroll period' },
                    { label: 'Start Period', value: row.deduction_start_label || `${monthName(row.start_month)} ${row.start_year || '-'} / ${payPeriodLabel(row.start_pay_period, row.payroll_coverage_type)}` },
                    { label: 'Employee Approved At', value: approval.approved_at },
                    { label: 'Employee Approved By', value: approval.approved_by },
                    { label: 'Approval IP', value: approval.approval_ip },
                    { label: 'Employee Disapproved At', value: approval.rejected_at },
                    { label: 'Disapproval Reason', value: approval.rejection_reason },
                    { label: 'Operations Manager', value: approval.operations_manager },
                    { label: 'Operations Manager Approved At', value: approval.operations_manager_approved_at },
                    { label: 'Operations Manager Disapproved At', value: approval.operations_manager_rejected_at },
                    { label: 'Operations Manager Action By', value: approval.operations_manager_action_by },
                    { label: 'Operations Manager Action IP', value: approval.operations_manager_action_ip },
                    { label: 'Operations Manager Disapproval Reason', value: approval.operations_manager_rejection_reason },
                    { label: 'Cancelled At', value: approval.cancelled_at },
                    { label: 'Cancelled By', value: approval.cancelled_by },
                    { label: 'Cancelled Reason', value: approval.cancelled_reason, w: 8 },
                    { label: 'Payroll Setting', value: setting.id ? `#${setting.id} - ${setting.status}` : 'Not yet active', w: 4 }
                ])}
                <div class="retention-request-panel">
                    <h6 class="fw-semibold mb-3">Audit History</h6>
                    ${historyTable(row.histories)}
                </div>
            `);
            $('#retentionRequestDetailsModal').modal('show');
        },
        errorCallback: function (xhr) {
            validationError(xhr, 'Failed to load retention request details.');
        }
    });
}

function cancelRequest(id) {
    Swal.fire({
        title: 'Cancel retention request?',
        input: 'textarea',
        inputLabel: 'Cancellation reason',
        inputPlaceholder: 'Enter a clear reason for audit history...',
        inputAttributes: { maxlength: 2000 },
        showCancelButton: true,
        confirmButtonText: 'Cancel Request',
        confirmButtonColor: '#dc3545',
        inputValidator: value => !value ? 'Cancellation reason is required.' : undefined
    }).then(result => {
        if (!result.isConfirmed) {
            return;
        }

        request({
            method: 'POST',
            url: ROUTES.cancel.replace('__ID__', id),
            data: { cancelled_reason: result.value },
            successCallback: function (response) {
                Swal.fire('Cancelled', response.message || 'Retention request cancelled.', 'success');
                loadRows();
            },
            errorCallback: function (xhr) {
                validationError(xhr, 'Unable to cancel retention request.');
            }
        });
    });
}

$(function () {
    initTable();
    retentionStopTable = $('#retentionStopTable').DataTable({
        paging: true,
        searching: false,
        ordering: false,
        autoWidth: false,
        responsive: false,
        scrollX: true,
        scrollY: '430px',
        scrollCollapse: true,
        layout: { topStart: null, topEnd: null, bottomStart: null, bottomEnd: null },
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        dom: "<'dt-scroll'tr>",
        language: {
            emptyTable: 'No manager-approved stop requests.',
            info: 'Showing _START_ to _END_ of _TOTAL_ entries',
            infoEmpty: 'Showing 0 to 0 of 0 entries',
            lengthMenu: '_MENU_ entries per page'
        },
        columnDefs: [{ targets: 7, orderable: false, searchable: false, className: 'text-end' }]
    });
    window.LeaveCreditDataTableFooter?.bind(retentionStopTable);
    initSelects();
    initRetentionMinimumModal();
    resetForm();
    loadRows();
    $('#retentionStopToggle').on('click',function(){const stop=$('#retentionStopView').hasClass('d-none');$('#retentionStopView').toggleClass('d-none',!stop);$('#retentionRequestsTableShell').toggleClass('d-none',stop);if(stop){loadStopRows();retentionStopTable.columns.adjust();}});
    $(document).on('click','.btn-hr-stop-approve',function(){request({method:'POST',url:ROUTES.stopApprove.replace('__ID__',$(this).data('id')),successCallback:function(){Swal.fire('Approved','Retention stopped.','success');loadStopRows();},errorCallback:function(xhr){validationError(xhr,'Unable to approve stop request.');}});});
    $(document).on('click','.btn-hr-stop-reject',function(){const id=$(this).data('id');Swal.fire({title:'Disapprove stop request',input:'textarea',inputLabel:'Disapproval Reason',showCancelButton:true,confirmButtonText:'Disapprove'}).then(result=>{if(!result.isConfirmed||!result.value)return;request({method:'POST',url:ROUTES.stopReject.replace('__ID__',id),data:{rejection_reason:result.value},successCallback:function(){Swal.fire('Disapproved','Stop request disapproved.','success');loadStopRows();},errorCallback:function(xhr){validationError(xhr,'Unable to disapprove stop request.');}});});});

    $('#retentionRequestStatus, #retentionRequestDateFrom, #retentionRequestDateTo').on('change', loadRows);
    $('#retentionRequestSearch').on('keyup', function () {
        clearTimeout(this.searchTimer);
        this.searchTimer = setTimeout(loadRows, 300);
    });

    $('#retentionRequestForm input, #retentionRequestForm textarea, #retentionRequestForm select').on('input change', function () {
        updatePreview();
        syncRetentionControls();
        queueRetentionSchedulePreview();
    });
    $('#deductionMethod, #retentionType, #adminRetentionEndMonth').on('change', function () {
        syncRetentionControls();
        queueRetentionSchedulePreview();
    });
    $('#btnAdminRetentionCalculate').on('click', function () { calculateRetentionSchedule(true); });

    $('#retentionRequestModal').on('hidden.bs.modal', resetForm);

    $('#retentionRequestForm').on('submit', function (event) {
        event.preventDefault();
        syncRetentionControls();
        if ($('#retentionCoverageType').val() === 'weekly' && selectedWeeklyPeriods('#retentionRequestForm').length === 0) {
            Swal.fire('Weekly periods required', 'Select at least one weekly deduction period.', 'error');
            return;
        }
        const button = $('#saveRetentionRequestBtn');
        const resetButton = function () {
            button.prop('disabled', false);
            syncRetentionControls();
        };

        button.prop('disabled', true).text('Creating...');

        request({
            method: 'POST',
            url: ROUTES.store,
            data: $(this).serialize(),
            successCallback: function (response) {
                $('#retentionRequestModal').modal('hide');
                Swal.fire('Created', response.message || 'Retention request created.', 'success');
                loadRows();
                resetButton();
            },
            errorCallback: function (xhr) {
                validationError(xhr, 'Unable to create retention request.');
                resetButton();
            },
            complete: resetButton
        });
    });

    $(document).on('click', '.btn-view-retention-request', function () {
        showDetails($(this).data('id'));
    });

    $(document).on('click', '.btn-cancel-retention-request', function () {
        cancelRequest($(this).data('id'));
    });
});
