const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';
const DETAILED_TEMPLATE_SETTINGS = CFG.detailedTemplate || {};
const PAYROLL_COMPLIANCE_FILTER_STATE_KEY = 'hrmis.payroll-compliance.filter-state.v1';

let complianceTable = null;
let compliancePreviewRequest = null;
let complianceCoverageRequest = null;
let complianceDepartments = [];
let complianceCoverageRuns = [];
let complianceRestoredFilterState = null;
let complianceHorizontalScrollResizeObserver = null;

const REGULAR_COMPLIANCE_PERIOD_OPTIONS = [
    { value: '1', label: '15th of the Month' },
    { value: '2', label: '30th of the Month' },
    { value: '3', label: '15th & 30th of the Month' }
];

const WEEKLY_COMPLIANCE_PERIOD_OPTIONS = [
    { value: '1', label: '1st Week' },
    { value: '2', label: '2nd Week' },
    { value: '3', label: '3rd Week' },
    { value: '4', label: '4th Week' },
    { value: '5', label: '5th Week' }
];

const DETAILED_COLUMN_GROUPS = [
    { label: 'Employee Information', count: 6, key: 'employee' },
    { label: 'Salary, Attendance & Leave', count: 16, key: 'attendance' },
    { label: 'Premiums & Earnings', count: 24, key: 'earnings' },
    { label: 'Deductions & Loans', count: 12, key: 'deductions' },
    { label: 'Net Pay', count: 3, key: 'net' }
];

const DETAILED_GROUP_STARTS = new Set([0, 6, 22, 46, 58]);
const UNRECORDED_UNIT_COLUMNS = new Set([
    'expected_days',
    'late_minutes',
    'undertime_minutes',
    'days_worked_adjustment',
    'overtime_hours',
    'rest_day_overtime_hours',
    'regular_holiday_days',
    'regular_holiday_overtime_hours',
    'special_holiday_days',
    'special_holiday_overtime_hours',
    'regular_holiday_rest_day_days',
    'special_holiday_rest_day_days',
    'night_shift_hours',
    'night_shift_overtime_hours'
]);

const DETAILED_COLUMNS = [
    { key: 'employee_id', label: 'ID No.', type: 'text' },
    { key: 'employee_name', label: 'Name', type: 'text' },
    { key: 'account_no', label: 'Account No', type: 'text', setting: 'showAccountNumber' },
    { key: 'department', label: 'Department', type: 'text' },
    { key: 'position', label: 'Position', type: 'text' },
    { key: 'tagging', label: 'Tagging', type: 'text', setting: 'showTagging' },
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
    { key: 'gross_pay', label: 'Gross Compensation', type: 'money' },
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
    { key: 'thirteenth_month', label: '13th Month Pay', type: 'money' }
];

$(document).ready(function () {
    cacheComplianceFilterOptions();
    initComplianceSelect2();
    restoreComplianceFilterState();
    syncComplianceAccountFilterVisibility();
    syncCompliancePeriodOptions();
    initComplianceTable();
    syncComplianceCoverageDates();
    toggleComplianceCoverageRange();
    saveComplianceFilterState();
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

    $('#pcMonth, #pcYear, #pcPeriod, #pcCoverageType, #pcCoverageRun, #pcBranch, #pcDepartment, #pcAccountGroup').select2(config);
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
    const hiddenTargets = DETAILED_COLUMNS
        .map((column, index) => isDetailedColumnVisible(column) ? null : index)
        .filter(index => index !== null);
    const columnDefs = [
        { targets: numericTargets, className: 'text-end' }
    ];

    if (hiddenTargets.length > 0) {
        columnDefs.push({ targets: hiddenTargets, visible: false });
    }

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
        columnDefs,
        drawCallback: function () {
            renderComplianceFooter(this.api());
            syncComplianceHorizontalScroll();
        },
        initComplete: function () {
            renderComplianceFooter(this.api());
            bindComplianceHorizontalScroll();
            syncComplianceHorizontalScroll();
        }
    });
}

function isDetailedColumnVisible(column) {
    return !column.setting || Boolean(DETAILED_TEMPLATE_SETTINGS[column.setting]);
}

function applyDetailedTemplateVisibility() {
    if (!complianceTable) {
        return;
    }

    DETAILED_COLUMNS.forEach(function (column, index) {
        if (column.setting) {
            complianceTable.column(index).visible(isDetailedColumnVisible(column), false);
        }
    });

    complianceTable.columns.adjust().draw(false);
    syncComplianceHorizontalScroll();
}

function getComplianceHorizontalScrollElements() {
    const root = document.querySelector('#payrollComplianceExport');

    return {
        tableScroll: root?.querySelector('.table-scroll'),
        table: root?.querySelector('#payrollComplianceTable'),
        scrollbar: root?.querySelector('[data-pc-horizontal-scrollbar]'),
        content: root?.querySelector('[data-pc-horizontal-scrollbar-content]')
    };
}

function syncComplianceHorizontalScroll() {
    const {
        tableScroll,
        table,
        scrollbar,
        content
    } = getComplianceHorizontalScrollElements();

    if (!tableScroll || !table || !scrollbar || !content) {
        return;
    }

    const viewportWidth = tableScroll.clientWidth;
    const contentWidth = Math.max(
        viewportWidth,
        tableScroll.scrollWidth,
        table.scrollWidth,
        table.offsetWidth
    );
    const maxScroll = Math.max(contentWidth - viewportWidth, 0);

    content.style.width = `${contentWidth}px`;
    scrollbar.setAttribute('aria-valuemin', '0');
    scrollbar.setAttribute('aria-valuemax', String(maxScroll));
    scrollbar.setAttribute('aria-valuenow', String(Math.min(tableScroll.scrollLeft, maxScroll)));

    if (maxScroll === 0) {
        scrollbar.scrollLeft = 0;
        tableScroll.scrollLeft = 0;
        return;
    }

    if (Math.abs(scrollbar.scrollLeft - tableScroll.scrollLeft) > 1) {
        scrollbar.scrollLeft = tableScroll.scrollLeft;
    }
}

function bindComplianceHorizontalScroll() {
    const {
        tableScroll,
        scrollbar
    } = getComplianceHorizontalScrollElements();

    if (!tableScroll || !scrollbar || scrollbar.dataset.bound === 'true') {
        return;
    }

    let syncing = false;

    tableScroll.addEventListener('scroll', function () {
        if (syncing) {
            return;
        }

        syncing = true;
        scrollbar.scrollLeft = tableScroll.scrollLeft;
        scrollbar.setAttribute('aria-valuenow', String(Math.round(tableScroll.scrollLeft)));
        syncing = false;
    }, { passive: true });

    scrollbar.addEventListener('scroll', function () {
        if (syncing) {
            return;
        }

        syncing = true;
        tableScroll.scrollLeft = scrollbar.scrollLeft;
        scrollbar.setAttribute('aria-valuenow', String(Math.round(scrollbar.scrollLeft)));
        syncing = false;
    }, { passive: true });

    scrollbar.addEventListener('keydown', function (event) {
        if (!['ArrowLeft', 'ArrowRight', 'PageUp', 'PageDown', 'Home', 'End'].includes(event.key)) {
            return;
        }

        event.preventDefault();

        if (event.key === 'Home') {
            scrollbar.scrollLeft = 0;
        } else if (event.key === 'End') {
            scrollbar.scrollLeft = scrollbar.scrollWidth;
        } else {
            const direction = event.key === 'ArrowLeft' || event.key === 'PageUp' ? -1 : 1;
            const distance = event.key === 'ArrowLeft' || event.key === 'ArrowRight' ? 120 : scrollbar.clientWidth;
            scrollbar.scrollLeft += direction * distance;
        }
    });

    scrollbar.dataset.bound = 'true';

    if (typeof ResizeObserver !== 'undefined') {
        complianceHorizontalScrollResizeObserver = new ResizeObserver(syncComplianceHorizontalScroll);
        const { table } = getComplianceHorizontalScrollElements();
        complianceHorizontalScrollResizeObserver.observe(tableScroll);
        if (table) {
            complianceHorizontalScrollResizeObserver.observe(table);
        }
    } else {
        window.addEventListener('resize', syncComplianceHorizontalScroll);
    }

    syncComplianceHorizontalScroll();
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
        syncCompliancePeriodOptions();
        syncComplianceCoverageDates();
        toggleComplianceCoverageRange();
        saveComplianceFilterState();

        if (PERMISSIONS.view) {
            loadComplianceCoverageRuns();
        }
    });

    $('#pcCoverageRun').on('change', function () {
        const run = complianceCoverageRuns.find(item => complianceCoverageRunKey(item) === String(this.value || ''));
        if (run) {
            $('#pcCoverageFrom').val(run.from || '');
            $('#pcCoverageTo').val(run.to || '');
        }

        saveComplianceFilterState();

        if (PERMISSIONS.view) {
            loadCompliancePreview();
        }
    });

    $('#pcCoverageFrom, #pcCoverageTo').on('change', function () {
        syncSelectedComplianceCoverageRun();
        saveComplianceFilterState();

        if (PERMISSIONS.view) {
            loadCompliancePreview();
        }
    });

    $('#pcBranch').on('change', function () {
        syncComplianceDepartments();
        syncComplianceAccountFilterVisibility(true);
        saveComplianceFilterState();

        if (!PERMISSIONS.view) {
            return;
        }

        loadCompliancePreview();
    });

    $('#pcDepartment').on('change', function () {
        saveComplianceFilterState();
        if (PERMISSIONS.view) {
            loadCompliancePreview();
        }
    });

    $('#pcAccountGroup').on('change', function () {
        saveComplianceFilterState();
        if (PERMISSIONS.view) {
            loadComplianceCoverageRuns();
        }
    });

    $('#pcMonth, #pcYear, #pcPeriod').on('change', function () {
        syncComplianceCoverageDates();
        saveComplianceFilterState();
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
        $('#pcMonth, #pcYear, #pcPeriod, #pcCoverageType, #pcCoverageRun, #pcCoverageFrom, #pcCoverageTo, #pcBranch, #pcDepartment, #pcAccountGroup')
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
            DETAILED_TEMPLATE_SETTINGS.showAccountNumber = !!data.show_account_number;
            DETAILED_TEMPLATE_SETTINGS.showTagging = !!data.show_tagging;
            applyDetailedTemplateVisibility();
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

            DETAILED_TEMPLATE_SETTINGS.showAccountNumber = $('#pcShowAccountNumber').is(':checked');
            DETAILED_TEMPLATE_SETTINGS.showTagging = $('#pcShowTagging').is(':checked');
            applyDetailedTemplateVisibility();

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
    const selectedRun = complianceCoverageRuns.find(item => complianceCoverageRunKey(item) === String($('#pcCoverageRun').val() || ''));

    return {
        month: $('#pcMonth').val(),
        year: $('#pcYear').val(),
        period_id: $('#pcPeriod').val(),
        payroll_coverage_type: $('#pcCoverageType').val(),
        coverage_run_legacy: selectedRun && !selectedRun.from && !selectedRun.to ? 1 : 0,
        base_date_from: $('#pcCoverageFrom').val(),
        base_date_to: $('#pcCoverageTo').val(),
        branch_id: $('#pcBranch').val(),
        department_id: $('#pcDepartment').val(),
        account_group: $('#pcAccountGroup').val() || ''
    };
}

function syncComplianceAccountFilterVisibility(resetSelection = false) {
    const branchSelected = Boolean($('#pcBranch').val());
    const enabled = branchSelected && String($('#pcBranch option:selected').data('account-filter-enabled') || '0') === '1';
    $('#pcAccountFilter').toggleClass('d-none', !enabled);

    if ((resetSelection || !enabled) && $('#pcAccountGroup').val()) {
        $('#pcAccountGroup').val('').trigger('change.select2');
    }
}

function restoreComplianceFilterState() {
    let saved;

    try {
        saved = JSON.parse(window.localStorage.getItem(PAYROLL_COMPLIANCE_FILTER_STATE_KEY) || 'null');
    } catch (error) {
        return false;
    }

    if (!saved || typeof saved !== 'object') {
        return false;
    }

    complianceRestoredFilterState = saved;

    const selectValues = {
        '#pcMonth': saved.month,
        '#pcYear': saved.year,
        '#pcPeriod': saved.period,
        '#pcCoverageType': saved.coverageType,
        '#pcBranch': saved.branch,
        '#pcDepartment': saved.department,
        '#pcAccountGroup': saved.account_group
    };

    Object.entries(selectValues).forEach(function ([selector, value]) {
        const $select = $(selector);
        if (value === undefined || value === null) {
            return;
        }

        const hasOption = $select.find('option').filter(function () {
            return String(this.value) === String(value);
        }).length > 0;

        if (hasOption) {
            $select.val(value).trigger('change.select2');
        }
    });

    if (typeof saved.coverageFrom === 'string') {
        $('#pcCoverageFrom').val(saved.coverageFrom);
    }

    if (typeof saved.coverageTo === 'string') {
        $('#pcCoverageTo').val(saved.coverageTo);
    }

    return true;
}

function saveComplianceFilterState() {
    const state = {
        month: String($('#pcMonth').val() || ''),
        year: String($('#pcYear').val() || ''),
        period: String($('#pcPeriod').val() || ''),
        coverageType: String($('#pcCoverageType').val() || 'cutoff'),
        coverageFrom: String($('#pcCoverageFrom').val() || ''),
        coverageTo: String($('#pcCoverageTo').val() || ''),
        branch: String($('#pcBranch').val() || ''),
        department: String($('#pcDepartment').val() || ''),
        account_group: String($('#pcAccountGroup').val() || '')
    };

    complianceRestoredFilterState = state;

    try {
        window.localStorage.setItem(PAYROLL_COMPLIANCE_FILTER_STATE_KEY, JSON.stringify(state));
    } catch (error) {
        // Compliance export remains usable when browser storage is unavailable.
    }
}

function syncCompliancePeriodOptions() {
    const $period = $('#pcPeriod');
    if (!$period.length) {
        return;
    }

    const options = String($('#pcCoverageType').val() || 'cutoff') === 'weekly'
        ? WEEKLY_COMPLIANCE_PERIOD_OPTIONS
        : REGULAR_COMPLIANCE_PERIOD_OPTIONS;
    const currentValue = String($period.val() || complianceRestoredFilterState?.period || '1');
    const selectedValue = options.some(option => option.value === currentValue) ? currentValue : '1';

    if ($period.hasClass('select2-hidden-accessible')) {
        $period.select2('destroy');
    }

    $period.empty();
    options.forEach(function (option) {
        $period.append($('<option>', {
            value: option.value,
            text: option.label,
            selected: option.value === selectedValue
        }));
    });

    $period.select2({
        width: '100%',
        // Keep the menu the same width as its filter control. Auto width can
        // expand this dropdown across the page when the options are rebuilt.
        dropdownAutoWidth: false,
        minimumResultsForSearch: Infinity
    });
}

function computeComplianceCoverageDates() {
    const month = parseInt($('#pcMonth').val(), 10);
    const year = parseInt($('#pcYear').val(), 10);
    const period = String($('#pcPeriod').val() || '1');
    const coverageType = String($('#pcCoverageType').val() || 'cutoff');

    if (!month || !year) {
        return { fromDate: '', toDate: '' };
    }

    const monthPadded = String(month).padStart(2, '0');
    const daysInMonth = new Date(year, month, 0).getDate();

    if (coverageType === 'weekly') {
        const week = Math.min(Math.max(parseInt(period, 10) || 1, 1), 5);
        const startDay = ((week - 1) * 7) + 1;
        const endDay = Math.min(startDay + 6, daysInMonth);

        if (startDay > daysInMonth) {
            return { fromDate: '', toDate: '' };
        }

        return {
            fromDate: `${year}-${monthPadded}-${String(startDay).padStart(2, '0')}`,
            toDate: `${year}-${monthPadded}-${String(endDay).padStart(2, '0')}`
        };
    }

    if (period === '1') {
        return { fromDate: `${year}-${monthPadded}-01`, toDate: `${year}-${monthPadded}-15` };
    }

    if (period === '2') {
        return { fromDate: `${year}-${monthPadded}-16`, toDate: `${year}-${monthPadded}-${String(daysInMonth).padStart(2, '0')}` };
    }

    return { fromDate: `${year}-${monthPadded}-01`, toDate: `${year}-${monthPadded}-${String(daysInMonth).padStart(2, '0')}` };
}

function syncComplianceCoverageDates() {
    const dates = computeComplianceCoverageDates();

    if (!$('#pcCoverageFrom').val()) {
        $('#pcCoverageFrom').val(dates.fromDate);
    }

    if (!$('#pcCoverageTo').val()) {
        $('#pcCoverageTo').val(dates.toDate);
    }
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
            period_id: $('#pcPeriod').val(),
            payroll_coverage_type: $('#pcCoverageType').val() || 'cutoff',
            branch_id: $('#pcBranch').val() || '',
            account_group: $('#pcAccountGroup').val() || ''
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
    const fallbackDates = computeComplianceCoverageDates();

    $('#pcCoverageType').val(selected.type).trigger('change.select2');
    $('#pcCoverageFrom').val(selected.from || fallbackDates.fromDate);
    $('#pcCoverageTo').val(selected.to || fallbackDates.toDate);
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
    const fallbackDates = computeComplianceCoverageDates();

    $select.val(complianceCoverageRunKey(selected)).trigger('change.select2');
    $('#pcCoverageFrom').val(selected.from || fallbackDates.fromDate);
    $('#pcCoverageTo').val(selected.to || fallbackDates.toDate);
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
        return 'Regular Cut-Off';
    }

    return 'Regular Cut-Off';
}

function toggleComplianceCoverageRange() {
    const coverageType = String($('#pcCoverageType').val() || 'cutoff');

    $('.pc-coverage-range').removeClass('d-none');
    $('#pcCoverageFrom, #pcCoverageTo').prop('required', true);

    $('#pcCoverageHelp').text(coverageType === 'weekly'
        ? 'Coverage dates are based on the selected weekly period and may be adjusted to match the payroll run.'
        : 'Coverage dates are based on the selected Regular Cut-Off and may be adjusted to match the payroll run.');
}

function complianceCoverageIsValid(showError) {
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

                if (value === null && UNRECORDED_UNIT_COLUMNS.has(column.key)) {
                    return '-';
                }

                return formatComplianceNumber(value);
            }

            return escapeComplianceHtml(value || '');
        }));
    });

    complianceTable.draw(false);
    complianceTable.columns.adjust();
    renderComplianceFooter();
    syncComplianceHorizontalScroll();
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
