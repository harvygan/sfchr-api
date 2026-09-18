const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let complianceTable = null;
let compliancePreviewRequest = null;
let complianceCoverageRequest = null;
let complianceDepartments = [];
let complianceCoverageRuns = [];

const DETAILED_COLUMN_GROUPS = [
    { label: 'Employee Information', count: 4, key: 'employee' },
    { label: 'Salary, Attendance & Leave', count: 16, key: 'attendance' },
    { label: 'Premiums & Earnings', count: 24, key: 'earnings' },
    { label: 'Deductions & Loans', count: 12, key: 'deductions' },
    { label: 'Net Pay', count: 5, key: 'net' }
];

const DETAILED_GROUP_STARTS = new Set([0, 4, 20, 44, 56]);

const DETAILED_COLUMNS = [
    { key: 'employee_id', label: 'ID No.', type: 'text' },
    { key: 'employee_name', label: 'Name', type: 'text' },
    { key: 'department', label: 'Department', type: 'text' },
    { key: 'position', label: 'Position', type: 'text' },
    { key: 'monthly_salary', label: 'Monthly', type: 'money' },
    { key: 'semi_monthly_salary', label: 'Semi Monthly', type: 'money' },
    { key: 'daily_rate', label: 'Daily Rate', type: 'money' },
    { key: 'expected_days', label: 'Expected R-Days', type: 'number' },
    { key: 'days_present', label: 'Days Worked', type: 'number' },
    { key: 'late_minutes', label: 'Late', type: 'number' },
    { key: 'late_deduction', label: 'Late (-)', type: 'money' },
    { key: 'undertime_minutes', label: 'Undertime', type: 'number' },
    { key: 'undertime_deduction', label: 'Undertime (-)', type: 'money' },
    { key: 'paid_leave_days', label: 'Paid Leaves Used in Days', type: 'number' },
    { key: 'paid_leave_amount', label: 'Paid Leaves (+)', type: 'money' },
    { key: 'total_paid_leaves', label: 'Earned Leave Credits', type: 'number' },
    { key: 'remaining_leaves', label: 'Remaining Leave Credits', type: 'number' },
    { key: 'days_worked_adjustment', label: 'Days Worked Adjustment', type: 'number' },
    { key: 'days_worked_adjustment_amount', label: 'Days Worked Adjustment (+)', type: 'money' },
    { key: 'semi_net_monthly_basic_pay', label: 'Semi Net Monthly Basic Pay', type: 'money' },
    { key: 'overtime_hours', label: 'Regular Day Overtime', type: 'number' },
    { key: 'regular_overtime', label: 'Regular Day Overtime (+)', type: 'money' },
    { key: 'rest_day_overtime_hours', label: 'RD Overtime', type: 'number' },
    { key: 'rest_day_overtime', label: 'RD Overtime (+)', type: 'money' },
    { key: 'regular_holiday_days', label: 'RH Holiday', type: 'number' },
    { key: 'regular_holiday', label: 'RH Holiday (+)', type: 'money' },
    { key: 'regular_holiday_overtime_hours', label: 'RH Overtime', type: 'number' },
    { key: 'regular_holiday_overtime', label: 'RH Overtime (+)', type: 'money' },
    { key: 'special_holiday_days', label: 'SNW Holiday', type: 'number' },
    { key: 'special_holiday', label: 'SNW Holiday (+)', type: 'money' },
    { key: 'special_holiday_overtime_hours', label: 'SNW Overtime', type: 'number' },
    { key: 'special_holiday_overtime', label: 'SNW Overtime (+)', type: 'money' },
    { key: 'regular_holiday_rest_day_days', label: 'RH × Rest Day', type: 'number' },
    { key: 'regular_holiday_rest_day', label: 'RH × Rest Day (+)', type: 'money' },
    { key: 'special_holiday_rest_day_days', label: 'SNW × Rest Day', type: 'number' },
    { key: 'special_holiday_rest_day', label: 'SNW × Rest Day (+)', type: 'money' },
    { key: 'night_shift_hours', label: 'Night Shift', type: 'number' },
    { key: 'night_shift', label: 'Night Shift (+)', type: 'money' },
    { key: 'night_shift_overtime_hours', label: 'Night Shift Overtime', type: 'number' },
    { key: 'night_shift_overtime', label: 'Night Shift Overtime (+)', type: 'money' },
    { key: 'service_charge', label: 'Service Charge', type: 'money' },
    { key: 'meal_allowance', label: 'Meal Allowance', type: 'money' },
    { key: 'adjustment', label: 'Adjustment (+)', type: 'money' },
    { key: 'gross_pay', label: 'Gross', type: 'money' },
    { key: 'sss', label: 'SSS (-)', type: 'money' },
    { key: 'philhealth', label: 'PHIC (-)', type: 'money' },
    { key: 'pagibig', label: 'HDMF (-)', type: 'money' },
    { key: 'sss_salary_loan', label: 'SSS Salary Loan', type: 'money' },
    { key: 'sss_calamity_loan', label: 'SSS Calamity Loan', type: 'money' },
    { key: 'hdmf_salary_loan', label: 'HDMF Salary Loan', type: 'money' },
    { key: 'hdmf_calamity_loan', label: 'HDMF Calamity Loan', type: 'money' },
    { key: 'jewelry', label: 'Jewelry (-)', type: 'money' },
    { key: 'vale', label: 'Vale (-)', type: 'money' },
    { key: 'retention', label: 'Retention (-)', type: 'money' },
    { key: 'charges', label: 'Charges (-)', type: 'money' },
    { key: 'improper_uniform', label: 'Improper Uniform (-)', type: 'money' },
    { key: 'net_pay_before_allowance', label: 'Net Pay', type: 'money' },
    { key: 'allowance', label: 'Allowance (+)', type: 'money' },
    { key: 'special_vale', label: 'Vale (Ate Alyssa) (-)', type: 'money' },
    { key: 'net_pay', label: 'Net Pay (For UB)', type: 'money' },
    { key: 'thirteenth_month', label: '13th Month Pay', type: 'money' }
];

$(document).ready(function () {
    cacheComplianceFilterOptions();
    initComplianceSelect2();
    initComplianceTable();
    toggleComplianceCoverageRange();
    bindComplianceEvents();
    applyCompliancePermissions();
    bindComplianceResize();

    if (PERMISSIONS.view) {
        loadComplianceCoverageRuns();
    }
});

function initComplianceSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const config = {
        width: '100%',
        dropdownAutoWidth: false
    };

    $('#pcMonth, #pcYear, #pcPeriod, #pcCoverageType, #pcCoverageRun, #pcBranch, #pcDepartment').select2(config);
}

function cacheComplianceFilterOptions() {
    complianceDepartments = $('#pcDepartment option[value!=""]').map(function () {
        return {
            value: String(this.value),
            text: $(this).text().trim(),
            branch: String($(this).data('branch') || '')
        };
    }).get();

}

function initComplianceTable() {
    renderDetailedTableHead();

    const numericTargets = DETAILED_COLUMNS
        .map((column, index) => column.type === 'text' ? null : index)
        .filter(index => index !== null);

    complianceTable = $('#payrollComplianceTable').DataTable({
        processing: false,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        deferRender: true,
        pageLength: 10,
        dom: "<'dt-scroll'tr>",
        language: {
            emptyTable: 'No generated payroll compliance records found.'
        },
        columnDefs: [
            { targets: numericTargets, className: 'text-end' }
        ],
        drawCallback: function () {
            renderComplianceFooter(this.api());
        },
        initComplete: function () {
            renderComplianceFooter(this.api());
        }
    });
}

function renderDetailedTableHead() {
    const groupCells = DETAILED_COLUMN_GROUPS
        .map(group => `
            <th colspan="${group.count}" class="pc-group pc-group--${group.key}" data-dt-order="disable">
                <span class="pc-group-title">${escapeComplianceHtml(group.label)}</span>
            </th>
        `)
        .join('');
    const columnCells = DETAILED_COLUMNS
        .map((column, index) => {
            const groupStart = DETAILED_GROUP_STARTS.has(index) ? ' pc-group-start' : '';
            return `<th class="pc-detail-heading${groupStart}" title="${escapeComplianceHtml(column.label)}"><span>${escapeComplianceHtml(column.label)}</span></th>`;
        })
        .join('');

    $('#payrollComplianceTable thead').html(
        `<tr class="pc-column-groups">${groupCells}</tr><tr class="pc-column-labels">${columnCells}</tr>`
    );
}

function compliancePageButtons(currentPage, totalPages) {
    const pages = [];
    const start = Math.max(0, currentPage - 1);
    const end = Math.min(totalPages - 1, currentPage + 1);

    for (let page = start; page <= end; page++) {
        pages.push(page);
    }

    return pages;
}

function complianceFooterInfo(info) {
    if (!info || info.recordsDisplay === 0) {
        return 'Showing 0 to 0 of 0 entries';
    }

    return `Showing ${info.start + 1} to ${info.end} of ${info.recordsDisplay} entries`;
}

function renderComplianceFooter(api = complianceTable) {
    const host = document.querySelector('.dt-bottom-host[data-table-host="payrollComplianceTable"]');
    if (!api || !host) {
        return;
    }

    const info = api.page.info();
    const currentLength = api.page.len();
    const currentPage = info.page;
    const totalPages = Math.max(info.pages, 1);
    const numberButtons = compliancePageButtons(currentPage, totalPages)
        .map(function (pageIndex) {
            const active = pageIndex === currentPage ? ' is-active' : '';
            return `<button type="button" class="dt-page-btn${active}" data-page="${pageIndex}">${pageIndex + 1}</button>`;
        })
        .join('');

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
            <div class="dt-footer__info">${complianceFooterInfo(info)}</div>
            <div class="dt-footer__paginate">
                <button type="button" class="dt-page-btn ${currentPage <= 0 ? 'is-disabled' : ''}" data-page="first" ${currentPage <= 0 ? 'disabled' : ''}>&laquo;</button>
                <button type="button" class="dt-page-btn ${currentPage <= 0 ? 'is-disabled' : ''}" data-page="prev" ${currentPage <= 0 ? 'disabled' : ''}>&lsaquo;</button>
                ${numberButtons}
                <button type="button" class="dt-page-btn ${currentPage >= totalPages - 1 ? 'is-disabled' : ''}" data-page="next" ${currentPage >= totalPages - 1 ? 'disabled' : ''}>&rsaquo;</button>
                <button type="button" class="dt-page-btn ${currentPage >= totalPages - 1 ? 'is-disabled' : ''}" data-page="last" ${currentPage >= totalPages - 1 ? 'disabled' : ''}>&raquo;</button>
            </div>
        </div>
    `;

    host.querySelector('[data-role="length"]')?.addEventListener('change', function () {
        api.page.len(Number(this.value)).draw();
    });

    host.querySelectorAll('[data-page]').forEach(function (button) {
        button.addEventListener('click', function () {
            const target = this.getAttribute('data-page');
            const actions = { first: 'first', prev: 'previous', next: 'next', last: 'last' };

            api.page(actions[target] || Number(target)).draw('page');
        });
    });
}

function bindComplianceEvents() {
    $('#payrollComplianceSearch').on('keyup', function () {
        complianceTable?.search(this.value).draw();
    });

    $('#btnPayrollComplianceSettings').on('click', function () {
        openComplianceSettings();
    });

    $('#payrollComplianceSettingsForm').on('submit', function (event) {
        event.preventDefault();
        saveComplianceSettings();
    });

    $('#payrollComplianceLogoFile').on('change', function () {
        previewComplianceLogo(this.files?.[0]);
    });

    $('#btnPayrollComplianceExport').on('click', function () {
        if (!PERMISSIONS.export) {
            return;
        }

        if (!complianceCoverageIsValid(true)) {
            return;
        }

        window.location.href = `${ROUTES.export}?${$.param(getComplianceFilters())}`;
    });

    $('#pcCoverageType').on('change', function () {
        toggleComplianceCoverageRange();
        populateComplianceCoverageRuns();

        if (PERMISSIONS.view) {
            loadCompliancePreview();
        }
    });

    $('#pcCoverageRun').on('change', function () {
        const run = complianceCoverageRuns.find(item => complianceCoverageRunKey(item) === String(this.value || ''));
        if (run) {
            $('#pcCoverageFrom').val(run.from || '');
            $('#pcCoverageTo').val(run.to || '');
        }

        if (PERMISSIONS.view) {
            loadCompliancePreview();
        }
    });

    $('#pcCoverageFrom, #pcCoverageTo').on('change', function () {
        syncSelectedComplianceCoverageRun();

        if (PERMISSIONS.view) {
            loadCompliancePreview();
        }
    });

    $('#pcBranch').on('change', function () {
        syncComplianceDepartments();

        if (!PERMISSIONS.view) {
            return;
        }

        loadCompliancePreview();
    });

    $('#pcDepartment').on('change', function () {
        if (PERMISSIONS.view) {
            loadCompliancePreview();
        }
    });

    $('#pcMonth, #pcYear, #pcPeriod').on('change', function () {
        if (PERMISSIONS.view) {
            loadComplianceCoverageRuns();
        }
    });
}

function bindComplianceResize() {
    let resizeTimer = null;

    $(window).on('resize orientationchange', function () {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(function () {
            complianceTable?.columns.adjust();
            renderComplianceFooter();
        }, 120);
    });
}

function syncComplianceDepartments() {
    const branch = String($('#pcBranch').val() || '');
    const current = String($('#pcDepartment').val() || '');
    const available = complianceDepartments.filter(item => !branch || item.branch === branch);
    const selected = available.some(item => item.value === current) ? current : '';

    replaceComplianceOptions('#pcDepartment', 'All Departments', available, selected);
}

function replaceComplianceOptions(selector, placeholder, options, selected) {
    const $select = $(selector);
    $select.empty().append($('<option>', { value: '', text: placeholder }));

    options.forEach(function (item) {
        $select.append($('<option>', { value: item.value, text: item.text }));
    });

    $select.val(selected).trigger('change.select2');
}

function applyCompliancePermissions() {
    if (!PERMISSIONS.view) {
        $('#payrollComplianceSearch').prop('disabled', true);
        $('#pcMonth, #pcYear, #pcPeriod, #pcCoverageType, #pcCoverageRun, #pcCoverageFrom, #pcCoverageTo, #pcBranch, #pcDepartment')
            .prop('disabled', true);
    }

    if (!PERMISSIONS.export) {
        $('#btnPayrollComplianceExport').hide();
    }

    if (!PERMISSIONS.manageSettings) {
        $('#btnPayrollComplianceSettings').hide();
    }
}

function openComplianceSettings() {
    if (!PERMISSIONS.manageSettings || !ROUTES.settings) {
        return;
    }

    $.ajax({
        method: 'GET',
        url: ROUTES.settings,
        headers: { Accept: 'application/json' },
        success: function (response) {
            const data = response?.data || {};
            const $form = $('#payrollComplianceSettingsForm');

            Object.keys(data).forEach(function (key) {
                if (['show_account_number', 'show_tagging', 'show_logo', 'logo_file', 'logo_url', 'logo_file_name'].includes(key)) {
                    return;
                }

                $form.find(`[name="${key}"]`).val(data[key] ?? '');
            });

            $('#pcShowAccountNumber').prop('checked', !!data.show_account_number);
            $('#pcShowTagging').prop('checked', !!data.show_tagging);
            $('#payrollComplianceShowLogo').prop('checked', !!data.show_logo);
            $('#payrollComplianceLogoFile').val('');
            $('#payrollComplianceLogoPreview').attr('src', data.logo_url || '');
            $('#payrollComplianceCurrentLogoName').text(data.logo_file_name ? `Current: ${data.logo_file_name}` : 'No logo selected');
            bootstrap.Modal.getOrCreateInstance(document.getElementById('payrollComplianceSettingsModal')).show();
        },
        error: function (xhr) {
            showComplianceError(xhr?.responseJSON?.message || 'Unable to load payroll compliance settings.');
        }
    });
}

function saveComplianceSettings() {
    if (!PERMISSIONS.manageSettings || !ROUTES.saveSettings) {
        return;
    }

    const $button = $('#btnSavePayrollComplianceSettings');
    const originalHtml = $button.html();
    const formData = new FormData(document.getElementById('payrollComplianceSettingsForm'));
    formData.set('show_account_number', $('#pcShowAccountNumber').is(':checked') ? 1 : 0);
    formData.set('show_tagging', $('#pcShowTagging').is(':checked') ? 1 : 0);
    formData.set('show_logo', $('#payrollComplianceShowLogo').is(':checked') ? 1 : 0);
    formData.set('_token', CSRF);

    $button.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span> Saving...');

    $.ajax({
        method: 'POST',
        url: ROUTES.saveSettings,
        data: formData,
        processData: false,
        contentType: false,
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': CSRF
        },
        success: function (response) {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('payrollComplianceSettingsModal')).hide();

            if (typeof Swal !== 'undefined') {
                Swal.fire('Saved', response?.message || 'Payroll compliance settings saved.', 'success');
            }
        },
        error: function (xhr) {
            const errors = xhr?.responseJSON?.errors;
            const firstError = errors ? Object.values(errors).flat()[0] : null;
            showComplianceError(firstError || xhr?.responseJSON?.message || 'Unable to save payroll compliance settings.');
        },
        complete: function () {
            $button.prop('disabled', false).html(originalHtml);
        }
    });
}

function previewComplianceLogo(file) {
    if (!file) {
        return;
    }

    const reader = new FileReader();
    reader.onload = function (event) {
        $('#payrollComplianceLogoPreview').attr('src', event.target?.result || '');
        $('#payrollComplianceCurrentLogoName').text(`Selected: ${file.name}`);
        $('#payrollComplianceShowLogo').prop('checked', true);
    };
    reader.readAsDataURL(file);
}

function getComplianceFilters() {
    return {
        month: $('#pcMonth').val(),
        year: $('#pcYear').val(),
        period_id: $('#pcPeriod').val(),
        payroll_coverage_type: $('#pcCoverageType').val(),
        base_date_from: $('#pcCoverageFrom').val(),
        base_date_to: $('#pcCoverageTo').val(),
        branch_id: $('#pcBranch').val(),
        department_id: $('#pcDepartment').val()
    };
}

function loadCompliancePreview() {
    if (!PERMISSIONS.view) {
        renderComplianceRows([]);
        return;
    }

    if (!complianceCoverageIsValid(false)) {
        compliancePreviewRequest?.abort();
        compliancePreviewRequest = null;
        renderComplianceRows([]);
        return;
    }

    if (compliancePreviewRequest) {
        compliancePreviewRequest.abort();
    }


    compliancePreviewRequest = $.ajax({
        method: 'GET',
        url: ROUTES.preview,
        data: getComplianceFilters(),
        headers: {
            Accept: 'application/json'
        },
        success: function (response) {
            renderComplianceRows(response?.data?.preview || []);
        },
        error: function (xhr) {
            if (xhr.statusText === 'abort') {
                return;
            }

            renderComplianceRows([]);
            showComplianceError(xhr?.responseJSON?.message || 'Failed to load compliance preview.');
        },
        complete: function () {
            compliancePreviewRequest = null;
        }
    });
}

function loadComplianceCoverageRuns() {
    if (!PERMISSIONS.view || !ROUTES.coverageRuns) {
        return;
    }

    complianceCoverageRequest?.abort();
    complianceCoverageRequest = $.ajax({
        method: 'GET',
        url: ROUTES.coverageRuns,
        data: {
            month: $('#pcMonth').val(),
            year: $('#pcYear').val(),
            period_id: $('#pcPeriod').val()
        },
        headers: { Accept: 'application/json' },
        success: function (response) {
            complianceCoverageRuns = Array.isArray(response?.data) ? response.data : [];
            selectBestComplianceCoverageRun();
            loadCompliancePreview();
        },
        error: function (xhr) {
            if (xhr.statusText === 'abort') {
                return;
            }

            complianceCoverageRuns = [];
            populateComplianceCoverageRuns();
            loadCompliancePreview();
        },
        complete: function () {
            complianceCoverageRequest = null;
        }
    });
}

function selectBestComplianceCoverageRun() {
    if (!complianceCoverageRuns.length) {
        populateComplianceCoverageRuns();
        return;
    }

    const currentType = String($('#pcCoverageType').val() || 'cutoff');
    const currentFrom = String($('#pcCoverageFrom').val() || '');
    const currentTo = String($('#pcCoverageTo').val() || '');
    const exact = complianceCoverageRuns.find(item => item.type === currentType
        && String(item.from || '') === currentFrom
        && String(item.to || '') === currentTo);
    const sameType = complianceCoverageRuns.find(item => item.type === currentType);
    const selected = exact || sameType || complianceCoverageRuns[0];

    $('#pcCoverageType').val(selected.type).trigger('change.select2');
    $('#pcCoverageFrom').val(selected.from || '');
    $('#pcCoverageTo').val(selected.to || '');
    toggleComplianceCoverageRange();
    populateComplianceCoverageRuns(selected);
}

function populateComplianceCoverageRuns(preferredRun = null) {
    const type = String($('#pcCoverageType').val() || 'cutoff');
    const available = complianceCoverageRuns.filter(item => item.type === type);
    const $select = $('#pcCoverageRun');

    $select.empty();
    if (!available.length) {
        $select.append($('<option>', { value: '', text: `No ${coverageTypeText(type)} payroll run available` }));
        $select.val('').trigger('change.select2');
        return;
    }

    available.forEach(function (run) {
        $select.append($('<option>', {
            value: complianceCoverageRunKey(run),
            text: run.label
        }));
    });

    const currentKey = preferredRun
        ? complianceCoverageRunKey(preferredRun)
        : `${type}|${$('#pcCoverageFrom').val() || ''}|${$('#pcCoverageTo').val() || ''}`;
    const selected = available.find(item => complianceCoverageRunKey(item) === currentKey) || available[0];

    $select.val(complianceCoverageRunKey(selected)).trigger('change.select2');
    $('#pcCoverageFrom').val(selected.from || '');
    $('#pcCoverageTo').val(selected.to || '');
}

function syncSelectedComplianceCoverageRun() {
    const key = `${$('#pcCoverageType').val() || 'cutoff'}|${$('#pcCoverageFrom').val() || ''}|${$('#pcCoverageTo').val() || ''}`;
    const exists = complianceCoverageRuns.some(item => complianceCoverageRunKey(item) === key);
    $('#pcCoverageRun').val(exists ? key : '').trigger('change.select2');
}

function complianceCoverageRunKey(run) {
    return `${run.type}|${run.from || ''}|${run.to || ''}`;
}

function coverageTypeText(type) {
    if (type === 'weekly') {
        return 'Weekly';
    }

    if (type === 'custom') {
        return 'Custom Date Range';
    }

    return 'Regular Cutoff';
}

function toggleComplianceCoverageRange() {
    const coverageType = String($('#pcCoverageType').val() || 'cutoff');
    const needsDates = coverageType === 'weekly' || coverageType === 'custom';

    $('.pc-coverage-range').toggleClass('d-none', !needsDates);
    $('#pcCoverageFrom, #pcCoverageTo').prop('required', needsDates);

    $('#pcCoverageHelp').text(needsDates
        ? `Select the exact ${coverageType === 'weekly' ? 'weekly' : 'custom'} coverage dates saved with this payroll run.`
        : 'Coverage dates are determined automatically by the selected payroll month and period.');
}

function complianceCoverageIsValid(showError) {
    const coverageType = String($('#pcCoverageType').val() || 'cutoff');
    if (coverageType === 'cutoff') {
        return true;
    }

    const from = String($('#pcCoverageFrom').val() || '');
    const to = String($('#pcCoverageTo').val() || '');
    let message = '';

    if (!from || !to) {
        message = 'Select both Coverage From and Coverage To.';
    } else if (to < from) {
        message = 'Coverage To must be the same as or later than Coverage From.';
    }

    if (message && showError) {
        showComplianceError(message);
    }

    return message === '';
}

function renderComplianceRows(rows) {
    complianceTable.clear();

        rows.forEach(function (row) {
            complianceTable.row.add(DETAILED_COLUMNS.map(function (column) {
                const value = row[column.key];

            if (column.type === 'money') {
                return formatComplianceMoney(value);
            }

                if (column.type === 'number') {
                    if (column.key === 'remaining_leaves') {
                        return formatComplianceLeaveBalance(value, row);
                    }

                    return formatComplianceNumber(value);
                }

            return escapeComplianceHtml(value || '');
        }));
    });

    complianceTable.draw(false);
    complianceTable.columns.adjust();
    renderComplianceFooter();
}

function formatComplianceMoney(value) {
    const numeric = Number(value || 0);
    if (numeric === 0) {
        return '-';
    }

    const formatted = Math.abs(numeric).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });

    return numeric < 0 ? `(${formatted})` : formatted;
}

function formatComplianceNumber(value) {
    if (value === null || value === undefined || value === '') {
        return 'Not Initialized';
    }

    const numeric = Number(value || 0);
    if (numeric === 0) {
        return '-';
    }

    return numeric.toLocaleString(undefined, {
        minimumFractionDigits: 0,
        maximumFractionDigits: 3
    });
}

function formatComplianceLeaveBalance(value, row) {
    const formatted = formatComplianceNumber(value);
    if (!row?.leave_balance_deficit || value === null || value === undefined || value === '') {
        return formatted;
    }

    return `<span class="text-danger" title="Leave-credit deficit">${escapeComplianceHtml(formatted)} &#9888;</span>`;
}

function escapeComplianceHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function showComplianceError(message) {
    if (typeof Swal !== 'undefined') {
        Swal.fire('Failed', message, 'error');
        return;
    }

    alert(message);
}
