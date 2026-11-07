const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';
const RETENTION_REQUEST_FILTER_STATE = window.HrmisFilterState?.create(CFG.filterState || {});
let retentionRequestsTable = null;
let retentionStopTable = null;
let selectedEmployee = null;
let retentionEmployeeOptions = Object.create(null);
let directStopSubmitting = false;
let retentionDetailsRequestToken = 0;
let directStopLoadToken = 0;
let directStopDetailsHiddenHandler = null;

function money(value) {
    return Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function escapeHtml(value) {
    return String(value ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;').replaceAll("'", '&#039;');
}

function statusBadge(status) {
    const colors = {
        pending: 'warning',
        approved: 'success',
        rejected: 'danger',
        cancelled: 'secondary',
        stopped: 'secondary',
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
        date_to: $('#retentionRequestDateTo').val(),
        branch_id: $('#retentionRequestBranch').val() || '',
        department_id: $('#retentionRequestDepartment').val() || ''
    };
}

function saveRetentionRequestFilterState() {
    RETENTION_REQUEST_FILTER_STATE?.save({
        status: $('#retentionRequestStatus').val() || 'all',
        date_from: $('#retentionRequestDateFrom').val() || '',
        date_to: $('#retentionRequestDateTo').val() || '',
        branch_id: $('#retentionRequestBranch').val() || '',
        department_id: $('#retentionRequestDepartment').val() || '',
        active_tab: $('#retentionStopView').hasClass('d-none') ? 'requests' : 'stop_requests'
    });
}

function restoreRetentionRequestFilterState() {
    const saved = RETENTION_REQUEST_FILTER_STATE?.load() || {};
    if (saved.date_from !== undefined) $('#retentionRequestDateFrom').val(saved.date_from);
    if (saved.date_to !== undefined) $('#retentionRequestDateTo').val(saved.date_to);
    window.HrmisFilterState?.restoreSelectValue('#retentionRequestStatus', saved.status || 'all');
    window.HrmisFilterState?.restoreSelectValue('#retentionRequestBranch', saved.branch_id);
    window.HrmisFilterState?.restoreSelectValue('#retentionRequestDepartment', saved.department_id);
    $('#retentionRequestStatus, #retentionRequestBranch, #retentionRequestDepartment').trigger('change.select2');
    return saved.active_tab === 'stop_requests' ? 'stop_requests' : 'requests';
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

    if (PERMISSIONS.print) {
        buttons.push(`
            <a class="btn btn-sm btn-outline-secondary" href="${ROUTES.print.replace('__ID__', row.id)}" target="_blank" rel="noopener" title="Print Retention Request">
                <i class="fas fa-print"></i>
            </a>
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
    request({ method:'GET', url: ROUTES.stopList, data: {
        branch_id: $('#retentionRequestBranch').val() || '',
        department_id: $('#retentionRequestDepartment').val() || ''
    }, successCallback: function(response) {
        const rows = response.data || [];
        retentionStopTable.clear();
        rows.forEach(row => retentionStopTable.row.add([escapeHtml(row.reference_no),escapeHtml(row.employee),escapeHtml(row.retention_reference),money(row.authorized_amount),money(row.deduction_amount),escapeHtml(row.stop_reason),escapeHtml(row.requested_at),`<button type="button" class="btn btn-sm btn-outline-success btn-hr-stop-approve" data-id="${row.id}">Approve</button> <button type="button" class="btn btn-sm btn-outline-danger btn-hr-stop-reject" data-id="${row.id}">Disapprove</button>`]));
        retentionStopTable.draw();
        $('#retentionStopDot').toggleClass('d-none', rows.length === 0);
    }});
}

function updateEmployeePreview(employee) {
    selectedEmployee = employee ? normalizeEmployeeOption(employee) : null;
    $('#employeeCodePreview').text(selectedEmployee?.employee_code || '-');
    $('#employeeNamePreview').text(selectedEmployee?.employee_name || '-');
    $('#departmentPreview').text(selectedEmployee?.department || '-');
    $('#positionPreview').text(selectedEmployee?.position || '-');
    $('#dateHiredPreview').text(selectedEmployee?.date_hired || '-');
    updatePreview();
}

function normalizeEmployeeOption(employee) {
    const $select = $('#retentionEmployeeSelect');
    const id = String(employee?.id || $select.val() || '');
    const cached = retentionEmployeeOptions[id] || {};
    let selected = {};

    if ($select.hasClass('select2-hidden-accessible')) {
        selected = $select.select2('data')[0] || {};
    }

    const label = employee?.text || selected.text || cached.text || '';
    const labelParts = label.split(' - ');
    const fallbackCode = labelParts.length > 1 ? labelParts.shift() : '';
    const fallbackName = labelParts.join(' - ') || label;

    return {
        id: employee?.id || selected.id || cached.id || id,
        employee_code: employee?.employee_code || selected.employee_code || cached.employee_code || fallbackCode,
        employee_name: employee?.employee_name || selected.employee_name || cached.employee_name || fallbackName,
        department: employee?.department || selected.department || cached.department || '',
        position: employee?.position || selected.position || cached.position || '',
        date_hired: employee?.date_hired || selected.date_hired || cached.date_hired || ''
    };
}

function updatePreview() {
    const weekly = $('#retentionCoverageType').val() === 'weekly';
    const frequency = weekly
        ? `Deduction Weeks: ${selectedWeeklyWeekLabels('#retentionRequestForm') || 'None selected'}`
        : ($('#deductionFrequency').val() === 'monthly_first_cutoff' ? '15th Cut-off'
            : $('#deductionFrequency').val() === 'monthly_month_end' ? '30th Cut-off'
            : '15th and 30th Cut-off');
    const amount = $('#deductionMethod').val() === 'percentage'
        ? `${$('#deductionPercentage').val() || 0}%`
        : money($('#deductionAmount').val());
    const employeeName = selectedEmployee?.employee_name || '-';
    const employeeMeta = [
        selectedEmployee?.employee_code ? `Code: ${selectedEmployee.employee_code}` : '',
        selectedEmployee?.department || '',
        selectedEmployee?.position || ''
    ].filter(Boolean).join(' • ') || 'Select an employee to view details';
    const summaryLine = (label, value) => `
        <div class="retention-summary-line">
            <span>${escapeHtml(label)}</span>
            <strong class="text-end">${escapeHtml(value || '-')}</strong>
        </div>
    `;

    $('#retentionRequestPreview').html(`
        <div class="retention-summary-employee">
            <span class="retention-summary-avatar"><i class="fas fa-user"></i></span>
            <div class="min-w-0">
                <span class="retention-summary-employee-label">Employee</span>
                <span class="retention-summary-employee-name text-truncate">${escapeHtml(employeeName)}</span>
                <span class="retention-summary-employee-meta">${escapeHtml(employeeMeta)}</span>
            </div>
        </div>
        <div class="retention-summary-group">
            <div class="retention-summary-group-title">Request details</div>
            ${summaryLine('Method', $('#deductionMethod option:selected').text() || '-')}
            ${summaryLine('Amount / Percentage', amount)}
            ${summaryLine('Retention type', retentionTypeLabel($('#retentionType').val()))}
            ${summaryLine('Mode', 'Payroll Deduction')}
        </div>
        <div class="retention-summary-group">
            <div class="retention-summary-group-title">Payroll schedule</div>
            ${summaryLine('Start period', $('#adminRetentionStartCutoff').val() || '-')}
            ${summaryLine(weekly ? 'Coverage' : 'Deduction period', frequency)}
        </div>
    `);
}

function selectedWeeklyPeriods(selector) {
    return $(`${selector} .weekly-period-checkbox:checked`).map(function () {
        return Number(this.value);
    }).get().sort((a, b) => a - b);
}

function syncWeeklySelectAllState() {
    const $weeks = $('#weeklyDeductionWeeksPanel .weekly-period-checkbox');
    const selectedCount = $weeks.filter(':checked').length;
    const allSelected = $weeks.length > 0 && selectedCount === $weeks.length;

    $('#adminSelectAllWeeklyPeriods')
        .prop('checked', allSelected)
        .prop('indeterminate', selectedCount > 0 && !allSelected);
}

function selectedWeeklyWeekLabels(selector) {
    const labels = ['', '1st Week', '2nd Week', '3rd Week', '4th Week', '5th Week'];
    return selectedWeeklyPeriods(selector).map(period => labels[period]).join(', ');
}

function syncAdminManualStartFields() {
    const manual = !$('#adminRetentionAutoStartPeriod').prop('checked');
    const weekly = $('#retentionCoverageType').val() === 'weekly';
    const $period = $('#adminRetentionStartPayPeriod');
    const current = String($period.val() || '');
    const options = weekly
        ? [[1, '1st Week'], [2, '2nd Week'], [3, '3rd Week'], [4, '4th Week']]
        : [[1, '15th of the Month'], [2, '30th of the Month']];

    $period.empty();
    options.forEach(option => $period.append(new Option(option[1], option[0])));
    $period.val(options.some(option => String(option[0]) === current) ? current : String(options[0][0]));
    $('#adminRetentionStartPeriodLabel').text(weekly ? 'Start Week' : 'Start Cut-off');
    $('#adminRetentionManualStartFields').toggleClass('d-none', !manual);
    $('#adminRetentionStartMonth, #adminRetentionStartPayPeriod').prop('disabled', !manual).prop('required', manual);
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
    $('#deductionMethod option[value="fixed_amount"]').text(weekly ? 'Amount per Selected Week' : 'Amount per Cut-off');
    $('#deductionMethod option[value="percentage"]').text(weekly ? 'Percentage of Gross Income per Selected Week' : 'Percentage of Gross Income per Cut-off');
    $('#adminRetentionFixedLabel').text(weekly ? 'Amount per Selected Week' : 'Amount per Cut-off');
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
    $period.trigger('change.select2');
    if (weekly) {
        syncWeeklySelectAllState();
    } else {
        $('#adminSelectAllWeeklyPeriods').prop('checked', false).prop('indeterminate', false);
    }
    syncAdminManualStartFields();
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
    }
    $('#mandatoryRetentionNotice').toggleClass('d-none', !mandatory);
    $('#retentionWorkflowNotice').text(mandatory
        ? 'Mandatory Retention activates immediately and bypasses Department approval and employee acknowledgment.'
        : 'Discretionary Retention remains pending for Department approval and employee acknowledgment.');
    $('#saveRetentionRequestBtn').text(mandatory ? 'Create and Activate' : 'Submit');
    const month = String($('#adminRetentionEndMonth').val() || '').split('-');
    $('#adminRetentionEndYearValue').val(month[0] || '');
    $('#adminRetentionEndMonthValue').val(month[1] ? Number(month[1]) : '');
    updatePreview();
}

function retentionPreviewReady() {
    const coverageType = $('#retentionCoverageType').val();
    const hasEmployee = Boolean($('#retentionEmployeeSelect').val());
    const hasEndMonth = Boolean($('#adminRetentionEndMonth').val());
    const hasPeriods = coverageType === 'weekly'
        ? selectedWeeklyPeriods('#retentionRequestForm').length > 0
        : $('.retention-regular-frequency:checked').length > 0;
    const manualStartReady = $('#adminRetentionAutoStartPeriod').prop('checked')
        || (Boolean($('#adminRetentionStartMonth').val()) && Boolean($('#adminRetentionStartPayPeriod').val()));
    return hasEmployee && hasEndMonth && hasPeriods && manualStartReady;
}

function clearRetentionSchedulePreview() {
    $('#adminRetentionSchedulePreview').addClass('d-none').empty();
    $('#adminRetentionStartCutoff').val('Calculated from employee payroll state');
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
        const items = pct
            ? [
                ['Reference gross', money(pct.reference_gross)],
                [`Estimated per ${unit}`, money(pct.estimated_deduction)],
                ['Payroll periods', String(data.schedule_count || 0)],
                ['Estimated total', money(pct.estimated_total)]
            ]
            : [
                ['Payroll periods', String(data.schedule_count || 0)],
                ['Calculated total', money(data.calculated_total)]
            ];
        const source = pct
            ? `Based on ${escapeHtml(pct.source || 'the selected payroll basis')}.`
            : 'Calculated from the selected payroll periods and deduction settings.';
        $('#adminRetentionSchedulePreview').removeClass('d-none').html(`
            <div class="retention-calculation-heading">
                <i class="fas fa-chart-line"></i>
                <div>
                    <strong>Schedule calculation</strong>
                    <small>Preview only — nothing has been posted.</small>
                </div>
            </div>
            <div class="retention-calculation-grid">
                ${items.map(item => `
                    <div class="retention-calculation-item">
                        <span>${escapeHtml(item[0])}</span>
                        <strong>${escapeHtml(item[1])}</strong>
                    </div>
                `).join('')}
            </div>
            <p class="retention-calculation-source">${source}</p>
        `);
        updatePreview();
    }, errorCallback: xhr => { if (showErrors) validationError(xhr, 'Unable to calculate the Retention schedule.'); } });
}

function initSelects() {
    $('#retentionCoverageType').on('change', function () { syncRetentionControls(true); });
    $('.retention-regular-frequency').on('change', function () {
        $('#retentionCoverageType').val('cutoff').trigger('change.select2');
        syncRetentionControls();
    });
    $('#adminSelectAllWeeklyPeriods').on('change', function () {
        $('#weeklyDeductionWeeksPanel .weekly-period-checkbox').prop('checked', this.checked);
        syncWeeklySelectAllState();
        syncRetentionControls();
    });
    $('#weeklyDeductionWeeksPanel .weekly-period-checkbox').on('change', function () { syncRetentionControls(); });

    if (!$.fn.select2) {
        return;
    }

    $('#retentionRequestStatus').select2({
        width: 'resolve',
        minimumResultsForSearch: Infinity,
        allowClear: true,
        placeholder: 'All'
    });

    $('#retentionRequestBranch, #retentionRequestDepartment').select2({
        width: '100%',
        minimumResultsForSearch: Infinity,
        allowClear: true,
        placeholder: function () { return $(this).find('option:first').text(); }
    });

    const $requestModal = $('#retentionRequestModal');
    $requestModal.find('select.form-select').not('#retentionEmployeeSelect').select2({
        width: '100%',
        dropdownParent: $requestModal,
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
            processResults: function (data) {
                const results = Array.isArray(data?.results) ? data.results : [];
                results.forEach(function (employee) {
                    retentionEmployeeOptions[String(employee.id)] = employee;
                });
                return { ...data, results };
            }
        }
    }).on('select2:select', function (event) {
        updateEmployeePreview(event.params?.data || null);
    }).on('change', function () {
        const employeeId = $(this).val();
        updateEmployeePreview(employeeId ? (retentionEmployeeOptions[String(employeeId)] || $('#retentionEmployeeSelect').select2('data')[0] || null) : null);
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
        // Departments are currently shared across branches (comoffice.combranch = 0).
        // Do not disable them when a branch is selected; the policy still stores
        // the selected Branch + Department pair.
        $department.find('option').prop('disabled', false).show();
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
    $('#retentionRequestForm select').trigger('change.select2');
    $('#retentionType').val('');
    $('.retention-regular-frequency').prop('checked', false);
    updateEmployeePreview(null);
    $('#deductionFrequency').val('semi_monthly');
    $('#adminRetentionAutoStartPeriod').prop('checked', true);
    $('#adminRetentionStartMonth').val('');
    $('#adminRetentionStartPayPeriod').empty();
    $('#weeklyDeductionFrequency').prop('disabled', true);
    $('#adminSelectAllWeeklyPeriods').prop('checked', false).prop('indeterminate', false);
    $('#weeklyDeductionWeeksPanel .weekly-period-checkbox').prop('checked', false);
    $('#deductionMethod').val('fixed_amount');
    $('#adminRetentionSchedulePreview').addClass('d-none').empty();
    syncRetentionControls();
    updatePreview();
}

function detailBlock(title, items) {
    const slug = String(title || '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
    const icons = {
        'request-summary': 'fa-file-invoice',
        'employee-snapshot': 'fa-user',
        'schedule-and-approval-metadata': 'fa-calendar-check'
    };

    return `
        <section class="retention-details-card retention-details-card--${slug}">
            <div class="retention-details-card-header">
                <div class="retention-details-card-icon"><i class="fas ${icons[slug] || 'fa-info-circle'}" aria-hidden="true"></i></div>
                <h6 class="retention-details-card-title">${escapeHtml(title)}</h6>
            </div>
            <div class="retention-details-grid">
                ${items.map(item => `
                    <div class="retention-details-item ${item.w === 12 ? 'retention-details-item--wide' : ''}">
                        <span class="retention-details-item-label">${escapeHtml(item.label)}</span>
                        <div class="retention-details-item-value">${item.html ? item.value : escapeHtml(item.value || '-')}</div>
                    </div>
                `).join('')}
            </div>
        </section>
    `;
}

function historyTable(rows) {
    return `
        <div class="table-responsive retention-request-history">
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

function detailHumanize(value, fallback = '-') {
    const text = String(value ?? '').trim();
    if (!text) return fallback;

    return text
        .replaceAll('_', ' ')
        .replace(/\s+/g, ' ')
        .replace(/\b\w/g, letter => letter.toUpperCase());
}

function detailPill(value, fallback = 'Pending') {
    const raw = String(value || '').toLowerCase();
    const tone = raw.includes('approved') || raw.includes('complete') || raw.includes('acknowledged')
        ? 'success'
        : raw.includes('reject') || raw.includes('cancel') || raw.includes('disapprov')
            ? 'danger'
            : raw.includes('pending') || raw.includes('review')
                ? 'warning'
                : 'secondary';

    return `<span class="retention-detail-pill retention-detail-pill--${tone}">${escapeHtml(detailHumanize(value, fallback))}</span>`;
}

function detailField(label, value, options = {}) {
    const empty = value === null || value === undefined || value === '';
    const rendered = options.html
        ? (empty ? '<span class="retention-detail-field-value--muted">-</span>' : value)
        : `<span class="${empty ? 'retention-detail-field-value--muted' : ''}">${escapeHtml(empty ? '-' : value)}</span>`;

    return `
        <div class="retention-detail-field ${options.wide ? 'retention-detail-field--wide' : ''}">
            <span class="retention-detail-field-label">${escapeHtml(label)}</span>
            <div class="retention-detail-field-value">${rendered}</div>
        </div>
    `;
}

function detailPanel(title, subtitle, icon, fields, extraClass = '') {
    return `
        <section class="retention-detail-panel ${extraClass}">
            <div class="retention-detail-panel-header">
                <i class="fas ${icon}" aria-hidden="true"></i>
                <div>
                    <strong>${escapeHtml(title)}</strong>
                    <small>${escapeHtml(subtitle)}</small>
                </div>
            </div>
            <div class="retention-detail-panel-body">
                <div class="retention-detail-fields">
                    ${fields.join('')}
                </div>
            </div>
        </section>
    `;
}

function detailPeriod(row, end = false) {
    const month = end ? row.end_month : row.start_month;
    const year = end ? row.end_year : row.start_year;
    const period = end ? row.end_pay_period : row.start_pay_period;
    if (!month || !year) {
        return end ? '-' : row.deduction_start_date || 'Calculated from payroll state';
    }

    const coverage = String(row.payroll_coverage_type || '').toLowerCase() === 'weekly'
        ? `${['', '1st', '2nd', '3rd', '4th', '5th'][Number(period)] || period} Week`
        : (Number(period) === 1 ? '15th Cut-off' : Number(period) === 2 ? '30th Cut-off' : 'Payroll Cut-off');

    return `${monthName(month)} ${year} — ${coverage}`;
}

function detailFrequency(row) {
    if (String(row.payroll_coverage_type || '').toLowerCase() === 'weekly' || row.deduction_frequency === 'weekly') {
        return 'Weekly payroll periods';
    }

    return {
        semi_monthly: '15th and 30th Cut-off',
        monthly_first_cutoff: '15th Cut-off',
        monthly_month_end: '30th Cut-off'
    }[row.deduction_frequency] || 'Payroll deduction';
}

function detailStartMode(row) {
    return row.start_period_mode === 'manual'
        ? 'Manual selection'
        : 'Automatic from payroll state';
}

function detailTimelineItem(title, date, meta, state) {
    return `
        <div class="retention-detail-timeline-item">
            <span class="retention-detail-timeline-dot"></span>
            <div>
                <div class="retention-detail-timeline-title">
                    <span>${escapeHtml(title)}</span>
                    ${state ? detailPill(state) : ''}
                </div>
                <div class="retention-detail-timeline-meta">${escapeHtml(date || meta || '-')}</div>
                ${date && meta ? `<div class="retention-detail-timeline-meta">${escapeHtml(meta)}</div>` : ''}
            </div>
        </div>
    `;
}

function showDetails(id) {
    const requestedId = String(id || '').trim();
    const requestToken = ++retentionDetailsRequestToken;
    directStopLoadToken += 1;
    const $stopButton = $('#retentionRequestDetailsStopButton');

    $stopButton.addClass('d-none').removeAttr('data-id').prop('disabled', false);

    request({
        method: 'GET',
        url: ROUTES.show.replace('__ID__', requestedId),
        successCallback: function (response) {
            if (requestToken !== retentionDetailsRequestToken) {
                return;
            }

            const row = response.data || {};
            const snapshots = row.snapshots || {};
            const approval = row.approval || {};
            const setting = row.setting || {};
            const directStopEligible = Boolean(PERMISSIONS.directStop && row.direct_stop_eligible);

            if (directStopEligible) {
                $stopButton.attr('data-id', String(row.id));
            }
            $stopButton.toggleClass('d-none', !directStopEligible);

            const employeeMeta = [row.employee_code, snapshots.department, snapshots.position]
                .filter(Boolean)
                .join(' • ') || 'Employee information';
            const totalAmount = row.total_amount === null || row.total_amount === undefined
                ? 'Open-ended'
                : money(row.total_amount);
            const managerState = approval.operations_manager_rejected_at
                ? 'rejected'
                : approval.operations_manager_approved_at
                    ? 'approved'
                    : row.operations_manager_status || 'pending';
            const finalStateDate = approval.completed_at || approval.cancelled_at || approval.approved_at || row.approval_date;
            const isEmployeeFiled = row.request_origin === 'employee_filed';
            const isHrDiscretionary = row.request_origin === 'admin_created' && row.retention_type === 'discretionary';
            const needsDepartmentApproval = isEmployeeFiled || isHrDiscretionary;
            const needsEmployeeAcknowledgement = isHrDiscretionary;
            const approvalStatusFields = [];

            if (needsDepartmentApproval) {
                approvalStatusFields.push(
                    detailField('Department approver', approval.operations_manager),
                    detailField('Manager review', detailPill(managerState), { html: true })
                );
            } else {
                approvalStatusFields.push(detailField('Approval route', 'Automatic activation'));
            }

            if (needsEmployeeAcknowledgement) {
                approvalStatusFields.push(
                    detailField('Employee acknowledgement', detailPill(row.employee_acknowledgment_status), { html: true })
                );
            }

            approvalStatusFields.push(
                detailField('Approved by', approval.approved_by || (!needsDepartmentApproval ? row.created_by : '')),
                detailField('Decision date', finalStateDate),
                detailField('Payroll setting', setting.id ? `#${setting.id} · ${detailHumanize(setting.status)}` : 'Not active yet')
            );
            // Payroll setting remains the final fixed field in the panel below.
            approvalStatusFields.pop();
            const departmentReviewTimeline = needsDepartmentApproval
                ? detailTimelineItem('Department review', approval.operations_manager_approved_at || approval.operations_manager_rejected_at, approval.operations_manager || 'Assigned department approver', managerState)
                : '';

            $('#retentionRequestDetailsBody').html(`
                <div class="retention-detail-hero">
                    <div class="retention-detail-identity">
                        <span class="retention-detail-avatar"><i class="fas fa-user" aria-hidden="true"></i></span>
                        <div class="min-w-0">
                            <span class="retention-detail-eyebrow">Retention request</span>
                            <h4 class="retention-detail-name">${escapeHtml(row.employee_name || '-')}</h4>
                            <span class="retention-detail-meta">${escapeHtml(employeeMeta)}</span>
                        </div>
                    </div>
                    <div class="retention-detail-status">
                        ${detailPill(row.status || 'pending')}
                        <span class="retention-detail-reference">${escapeHtml(row.reference_no || '-')}</span>
                    </div>
                </div>

                <div class="retention-detail-highlights">
                    <div class="retention-detail-highlight">
                        <span>Deduction</span>
                        <strong>${escapeHtml(row.deduction_display || money(row.deduction_amount))}</strong>
                        <small>${escapeHtml(detailHumanize(row.deduction_method, 'Payroll deduction'))}</small>
                    </div>
                    <div class="retention-detail-highlight">
                        <span>Total amount</span>
                        <strong>${escapeHtml(totalAmount)}</strong>
                        <small>${escapeHtml(row.retention_type_label || retentionTypeLabel(row.retention_type))}</small>
                    </div>
                    <div class="retention-detail-highlight">
                        <span>Payroll schedule</span>
                        <strong>${escapeHtml(detailFrequency(row))}</strong>
                        <small>${escapeHtml(row.payment_schedule || 'Every payroll period')}</small>
                    </div>
                    <div class="retention-detail-highlight">
                        <span>Filed</span>
                        <strong>${escapeHtml(row.created_at || '-')}</strong>
                        <small>${escapeHtml(row.created_by || 'System user')}</small>
                    </div>
                </div>

                <div class="retention-detail-layout">
                    <div>
                        ${detailPanel('Request details', 'The request submitted for payroll retention.', 'fa-file-invoice', [
                            detailField('Filed date', row.created_at),
                            detailField('Retention type', row.retention_type_label || retentionTypeLabel(row.retention_type)),
                            detailField('Created by', row.created_by),
                            detailField('Request source', detailHumanize(row.request_origin)),
                            detailField('Purpose / remarks', row.purpose, { wide: true })
                        ])}
                        ${detailPanel('Payroll setup', 'How the deduction is scheduled and applied.', 'fa-calendar-check', [
                            detailField('Deduction method', row.deduction_method === 'percentage' ? 'Percentage of gross income' : 'Fixed amount per payroll period'),
                            detailField('Amount / percentage', row.deduction_display || money(row.deduction_amount)),
                            detailField('Coverage', row.payroll_coverage_type === 'weekly' ? 'Weekly' : 'Regular cut-off'),
                            detailField('Deduction frequency', detailFrequency(row)),
                            detailField('Start period', detailPeriod(row)),
                            detailField('Start mode', detailStartMode(row)),
                            detailField('End period', detailPeriod(row, true)),
                            detailField('Planned payroll periods', row.scheduled_installment_count || '-'),
                            detailField('Mode of payment', detailHumanize(row.mode_of_payment, 'Payroll deduction')),
                            detailField('Policy minimum', row.policy_minimum_percentage ? `${row.policy_minimum_percentage}% (${detailHumanize(row.policy_source)})` : 'Not specified')
                        ])}
                    </div>

                    <aside>
                        ${detailPanel('Employee snapshot', 'Information captured when the request was filed.', 'fa-user', [
                            detailField('Employee code', row.employee_code),
                            detailField('Department', snapshots.department),
                            detailField('Position', snapshots.position),
                            detailField('Company / branch', snapshots.company_name),
                            detailField('Date hired', snapshots.date_hired)
                        ])}
                        ${detailPanel('Approval status', 'Current ownership and decision history.', 'fa-user-check', [
                            ...approvalStatusFields,
                            detailField('Payroll setting', setting.id ? `#${setting.id} · ${detailHumanize(setting.status)}` : 'Not active yet')
                        ])}
                        <section class="retention-detail-panel">
                            <div class="retention-detail-panel-header">
                                <i class="fas fa-route" aria-hidden="true"></i>
                                <div>
                                    <strong>Activity</strong>
                                    <small>Important events for this request.</small>
                                </div>
                            </div>
                            <div class="retention-detail-timeline">
                                ${detailTimelineItem('Request created', row.created_at, row.created_by ? `Filed by ${row.created_by}` : '')}
                                ${departmentReviewTimeline}
                                ${detailTimelineItem('Final request status', finalStateDate, row.status ? `Request is ${detailHumanize(row.status)}` : '', row.status || 'pending')}
                            </div>
                            ${(approval.rejection_reason || approval.operations_manager_rejection_reason || approval.cancelled_reason || approval.approval_statement) ? `
                                <div class="retention-detail-note">
                                    <strong>Notes:</strong> ${escapeHtml(approval.rejection_reason || approval.operations_manager_rejection_reason || approval.cancelled_reason || approval.approval_statement)}
                                </div>
                            ` : ''}
                        </section>
                    </aside>
                </div>

                <details class="retention-detail-audit">
                    <summary>View audit history (${(row.histories || []).length} record${(row.histories || []).length === 1 ? '' : 's'})</summary>
                    ${historyTable(row.histories)}
                </details>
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

function directStopFrequency(row) {
    if (String(row.payroll_coverage_type || '').toLowerCase() === 'weekly' || row.deduction_frequency === 'weekly') {
        return 'Weekly payroll periods';
    }

    return {
        semi_monthly: '15th and 30th Cut-off',
        monthly_first_cutoff: '15th Cut-off',
        monthly_month_end: '30th Cut-off'
    }[row.deduction_frequency] || 'Payroll deduction';
}

function openDirectStop(rowId) {
    const requestedId = String(rowId || '').trim();
    if (!requestedId) {
        return;
    }

    const loadToken = ++directStopLoadToken;
    $('#retentionDirectStopRequestId').val('');

    request({
        method: 'GET',
        url: ROUTES.show.replace('__ID__', requestedId),
        successCallback: function (response) {
            if (loadToken !== directStopLoadToken) {
                return;
            }

            const row = response.data || {};
            const setting = row.setting || {};

            if (String(row.id || '') !== requestedId) {
                validationError({ status: 422, responseJSON: { errors: { setting: ['The selected Retention authorization could not be verified.'] } } }, 'The selected Retention authorization could not be verified.');
                return;
            }

            if (!row.direct_stop_eligible || setting.status !== 'active') {
                validationError({ status: 422, responseJSON: { errors: { setting: ['This Retention authorization is no longer eligible for Direct Stop Retention.'] } } }, 'This Retention authorization is no longer eligible for Direct Stop Retention.');
                loadRows();
                return;
            }

            $('#retentionDirectStopRequestId').val(row.id);
            $('#retentionDirectStopEmployee').text(row.employee_name || '-');
            $('#retentionDirectStopReference').text(row.reference_no || '-');
            $('#retentionDirectStopMethod').text(row.deduction_method === 'percentage' ? 'Percentage of gross income' : 'Fixed amount');
            $('#retentionDirectStopAmount').text(row.deduction_display || money(row.deduction_amount));
            $('#retentionDirectStopFrequency').text(directStopFrequency(row));
            $('#retentionDirectStopStatus').html(statusBadge(setting.status || row.status));
            $('#retentionDirectStopReason').val('').removeClass('is-invalid');
            $('#retentionDirectStopConfirmed').prop('checked', false).removeClass('is-invalid');
            $('#retentionDirectStopReasonError, #retentionDirectStopConfirmedError').text('');
            $('#retentionDirectStopError').addClass('d-none').text('');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('retentionDirectStopModal')).show();
        },
        errorCallback: function (xhr) {
            validationError(xhr, 'Unable to load this Retention authorization.');
        }
    });
}

function openDirectStopFromDetails(rowId) {
    const requestedId = String(rowId || '').trim();
    if (!requestedId) {
        return;
    }

    const detailsElement = document.getElementById('retentionRequestDetailsModal');
    if (!detailsElement?.classList.contains('show')) {
        openDirectStop(requestedId);
        return;
    }

    const detailsModal = bootstrap.Modal.getOrCreateInstance(detailsElement);
    if (directStopDetailsHiddenHandler) {
        $(detailsElement).off('hidden.bs.modal', directStopDetailsHiddenHandler);
    }

    directStopDetailsHiddenHandler = function () {
        directStopDetailsHiddenHandler = null;
        openDirectStop(requestedId);
    };
    $(detailsElement).one('hidden.bs.modal', directStopDetailsHiddenHandler);
    detailsModal.hide();
}

function submitDirectStop(event) {
    event.preventDefault();
    if (directStopSubmitting) {
        return;
    }

    const form = event.currentTarget;
    const $reason = $('#retentionDirectStopReason');
    const $confirmed = $('#retentionDirectStopConfirmed');
    const $button = $('#retentionDirectStopSubmitButton');
    const $error = $('#retentionDirectStopError');

    $reason.removeClass('is-invalid');
    $confirmed.removeClass('is-invalid');
    $('#retentionDirectStopReasonError, #retentionDirectStopConfirmedError').text('');
    $error.addClass('d-none').text('');

    const reasonValue = String($reason.val() || '').trim();
    if (!form.checkValidity() || !reasonValue) {
        if (!reasonValue) {
            $reason.addClass('is-invalid');
            $('#retentionDirectStopReasonError').text('A stop reason is required.');
        }
        if (!$confirmed.prop('checked')) {
            $confirmed.addClass('is-invalid');
            $('#retentionDirectStopConfirmedError').text('Please confirm the direct stop.');
        }
        return;
    }

    const originalHtml = $button.html();
    directStopSubmitting = true;
    $button.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>Stopping...');
    request({
        method: 'POST',
        url: ROUTES.directStop.replace('__ID__', $('#retentionDirectStopRequestId').val()),
        data: { stop_reason: reasonValue, confirmed: 1 },
        successCallback: function (response) {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('retentionDirectStopModal')).hide();
            Swal.fire('Stopped', response.message || 'Retention stopped successfully.', 'success');
            loadRows();
            if (retentionStopTable) {
                loadStopRows();
            }
        },
        errorCallback: function (xhr) {
            const errors = xhr.responseJSON?.errors || {};
            if (errors.stop_reason?.[0]) {
                $reason.addClass('is-invalid');
                $('#retentionDirectStopReasonError').text(errors.stop_reason[0]);
            }
            if (errors.confirmed?.[0]) {
                $confirmed.addClass('is-invalid');
                $('#retentionDirectStopConfirmedError').text(errors.confirmed[0]);
            }
            if (errors.setting?.[0]) {
                $error.removeClass('d-none').text(errors.setting[0]);
            }
            if (xhr.status !== 422) {
                validationError(xhr, 'Unable to stop this Retention authorization.');
            }
        },
        complete: function () {
            directStopSubmitting = false;
            $button.prop('disabled', false).html(originalHtml);
        }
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
    const defaultRetentionRequestDateFrom = $('#retentionRequestDateFrom').val() || '';
    const defaultRetentionRequestDateTo = $('#retentionRequestDateTo').val() || '';
    const restoredRetentionTab = restoreRetentionRequestFilterState();
    loadRows();
    function setActiveRetentionTable(showStopRequests) {
        $('#retentionRequestsTableShell').toggleClass('d-none', showStopRequests);
        $('#retentionStopView').toggleClass('d-none', !showStopRequests);
        $('#retentionRequestsTab')
            .toggleClass('active', !showStopRequests)
            .attr('aria-selected', String(!showStopRequests));
        $('#retentionStopTab')
            .toggleClass('active', showStopRequests)
            .attr('aria-selected', String(showStopRequests));

        if (showStopRequests) {
            loadStopRows();
            retentionStopTable.columns.adjust().draw(false);
        } else {
            retentionRequestsTable.columns.adjust().draw(false);
        }
    }

    $('#retentionRequestsTab').on('click', function () { setActiveRetentionTable(false); });
    $('#retentionStopTab').on('click', function () { setActiveRetentionTable(true); });
    setActiveRetentionTable(restoredRetentionTab === 'stop_requests' && $('#retentionStopTab').length > 0);
    $(document).on('click','.btn-hr-stop-approve',function(){request({method:'POST',url:ROUTES.stopApprove.replace('__ID__',$(this).data('id')),successCallback:function(){Swal.fire('Approved','Retention stopped.','success');loadStopRows();},errorCallback:function(xhr){validationError(xhr,'Unable to approve stop request.');}});});
    $(document).on('click','.btn-hr-stop-reject',function(){const id=$(this).data('id');Swal.fire({title:'Disapprove stop request',input:'textarea',inputLabel:'Disapproval Reason',showCancelButton:true,confirmButtonText:'Disapprove'}).then(result=>{if(!result.isConfirmed||!result.value)return;request({method:'POST',url:ROUTES.stopReject.replace('__ID__',id),data:{rejection_reason:result.value},successCallback:function(){Swal.fire('Disapproved','Stop request disapproved.','success');loadStopRows();},errorCallback:function(xhr){validationError(xhr,'Unable to disapprove stop request.');}});});});

    const scheduleRetentionRequestLoad = window.HrmisFilterState?.createReloadScheduler
        ? window.HrmisFilterState.createReloadScheduler(function () {
            saveRetentionRequestFilterState();
            loadRows();
            if (!$('#retentionStopView').hasClass('d-none')) loadStopRows();
        })
        : function () {
            saveRetentionRequestFilterState();
            loadRows();
            if (!$('#retentionStopView').hasClass('d-none')) loadStopRows();
        };
    $('#retentionRequestStatus, #retentionRequestDateFrom, #retentionRequestDateTo, #retentionRequestBranch, #retentionRequestDepartment').on('change', scheduleRetentionRequestLoad);
    $('#retentionRequestStatus, #retentionRequestBranch, #retentionRequestDepartment').on('select2:clear', function () {
        $(this).val(this.id === 'retentionRequestStatus' ? 'all' : '').trigger('change.select2');
        scheduleRetentionRequestLoad();
    });
    $('#retentionRequestResetFilters').on('click', function () {
        $('#retentionRequestStatus').val('all');
        $('#retentionRequestDateFrom').val(defaultRetentionRequestDateFrom);
        $('#retentionRequestDateTo').val(defaultRetentionRequestDateTo);
        $('#retentionRequestBranch, #retentionRequestDepartment').val('');
        $('#retentionRequestStatus, #retentionRequestBranch, #retentionRequestDepartment').trigger('change.select2');
        RETENTION_REQUEST_FILTER_STATE?.clear();
        scheduleRetentionRequestLoad();
    });
    $('#retentionRequestSearch').on('keyup', function () {
        clearTimeout(this.searchTimer);
        this.searchTimer = setTimeout(loadRows, 300);
    });

    $('#retentionRequestForm input, #retentionRequestForm textarea, #retentionRequestForm select').on('input change', function () {
        updatePreview();
        syncRetentionControls();
        clearRetentionSchedulePreview();
    });
    $('#deductionMethod, #retentionType, #adminRetentionEndMonth').on('change', function () {
        syncRetentionControls();
        clearRetentionSchedulePreview();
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

    $(document).on('click', '#retentionRequestDetailsStopButton', function () {
        openDirectStopFromDetails($(this).attr('data-id'));
    });

    $('#retentionDirectStopForm').on('submit', submitDirectStop);
    $('#retentionDirectStopModal').on('hidden.bs.modal', function () {
        $('#retentionDirectStopForm')[0]?.reset();
        $('#retentionDirectStopRequestId').val('');
        $('#retentionDirectStopReason, #retentionDirectStopConfirmed').removeClass('is-invalid');
        $('#retentionDirectStopReasonError, #retentionDirectStopConfirmedError').text('');
        $('#retentionDirectStopError').addClass('d-none').text('');
    });
});
