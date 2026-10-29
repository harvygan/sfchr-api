// /public/js/transaction/payroll/salary.js
const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';
const SALARY_FILTER_STATE_KEY = 'hrmis.payroll-salary.filter-state.v1';
const SALARY_GENERATION_CHUNK_SIZE = 5;

let salaryGenerateModal = null;
let salaryDetailModal = null;
let salaryDT = null;
let salaryLoadTimer = null;
let salaryRequestCounter = 0;
let salaryColumns = [];
let salaryGenerationTimer = null;
let salaryGenerationStartedAt = 0;
let salaryGenerationActive = false;
let salaryGenerationPlanning = false;
let salaryGenerationProgressOverride = '';
let payrollPeriodAutoUpdating = false;
const TABLE_IDS = ['salaryTable'];
const stickySyncFrames = {};
const SALARY_GENERATE_BUTTON_HTML = '<i class="bi bi-lightning-charge"></i> Generate';
const REGULAR_PAYROLL_PERIOD_OPTIONS = [
    { value: '1', label: '15th of the Month' },
    { value: '2', label: '30th of the Month' },
    { value: '3', label: '15th & 30th of the Month' }
];
const WEEKLY_PAYROLL_PERIOD_OPTIONS = [
    { value: '1', label: '1st Week' },
    { value: '2', label: '2nd Week' },
    { value: '3', label: '3rd Week' },
    { value: '4', label: '4th Week' },
    { value: '5', label: '5th Week' }
];
const SALARY_GENERATION_STEPS = [
    { after: 0, message: 'Preparing employee payroll records…' },
    { after: 4, message: 'Calculating attendance and basic salary…' },
    { after: 9, message: 'Applying benefits and deductions…' },
    { after: 15, message: 'Finalizing payroll totals…' },
    { after: 25, message: 'Still working… Large payroll batches can take a little longer.' }
];

$(document).ready(function () {
    salaryGenerateModal = new bootstrap.Modal(document.getElementById('salaryGenerateModal'));
    salaryDetailModal = new bootstrap.Modal(document.getElementById('salaryDetailModal'));

    initSelect2();
    restoreSalaryFilterState();
    syncSalaryAccountFilterVisibility();
    initEvents();
    bindResizeEvents();
    applyPermissionControls();
    adjustVisibleTables();
    queueAllTableSync();
    syncPayrollPeriodOptions();
    syncMainCoverageDates();
    autoDetectPayrollPeriodFromCoverage();
    syncGenerateModalWithMainFilters();
    syncSalaryAccountFilterVisibility();
    saveSalaryFilterState();

    if (PERMISSIONS.view) {
        viewPayrollSalary();
    } else {
        renderSalaryRows([], []);
    }
});

function dtDom() {
    return "<'dt-scroll'tr>";
}

function initSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const s2Base = { width: '100%', dropdownAutoWidth: false };

    $('#payBranch').select2({ ...s2Base, placeholder: 'All Branch', allowClear: true });
    $('#payDept').select2({ ...s2Base, placeholder: 'All Department', allowClear: true });
    $('#payAccountGroup').select2({ ...s2Base, placeholder: 'Select All', allowClear: false });
    $('#payMonth, #payYear, #payCutoff, #payCoverageType').select2({ ...s2Base, minimumResultsForSearch: Infinity });

    $('#genPayBranch').select2({
        ...s2Base,
        dropdownParent: $('#salaryGenerateModal'),
        placeholder: 'All Branch',
        allowClear: true
    });

    $('#genPayDept').select2({
        ...s2Base,
        dropdownParent: $('#salaryGenerateModal'),
        placeholder: 'All Department',
        allowClear: true
    });

    $('#genPayAccountGroup').select2({
        ...s2Base,
        dropdownParent: $('#salaryGenerateModal'),
        placeholder: 'Select All',
        allowClear: false
    });

    $('#genPayMonth, #genPayYear, #genPayCutoff, #genPayCoverageType').select2({
        ...s2Base,
        dropdownParent: $('#salaryGenerateModal'),
        minimumResultsForSearch: Infinity
    });
}

function initEvents() {
    $('#paySalarySearch').on('keyup', function () {
        if (salaryDT) {
            salaryDT.search(this.value).draw();
        }
    });

    $('#payBranch, #payDept, #payAccountGroup, #payMonth, #payYear, #payCutoff, #payCoverageType, #payCoverageFrom, #payCoverageTo, #payOnHold').on('change', function () {
        if (['payMonth', 'payYear', 'payCutoff', 'payCoverageType'].includes(this.id)) {
            syncPayrollPeriodOptions();
            syncMainCoverageDates();
        }
        if (['payCoverageType', 'payCoverageFrom', 'payCoverageTo'].includes(this.id)) {
            autoDetectPayrollPeriodFromCoverage();
        }
        if (this.id === 'payBranch') {
            $('#payAccountGroup, #genPayAccountGroup').val('').trigger('change.select2');
            syncSalaryAccountFilterVisibility();
            setSelectUiValue('#genPayBranch', $('#payBranch').val());
            syncSalaryAccountFilterVisibility();
        }
        saveSalaryFilterState();
        autoLoadPayrollSalary();
    });

    $('#genPayMonth, #genPayYear, #genPayCutoff, #genPayCoverageType').on('change', function () {
        if (['genPayMonth', 'genPayYear', 'genPayCoverageType'].includes(this.id)) {
            syncPayrollPeriodOptions();
        }
        syncBaseDates();
    });

    $('#genPayBranch').on('change', function () {
        $('#genPayAccountGroup').val('').trigger('change.select2');
        syncSalaryAccountFilterVisibility();
    });

    $('#btnOpenSalaryGenerateModal').on('click', function () {
        openSalaryGenerateModal();
    });

    $('#btnStorePayrollSalary').on('click', function () {
        confirmPayrollGeneration();
    });

    $('#btnSalaryPrint').on('click', function () {
        printPayroll();
    });

    $(document).on('click', '.btn-salary-download', function () {
        downloadPayroll($(this).data('type'));
    });

    $(document).on('click', '.btn-open-salary-generate', function () {
        openSalaryGenerateModal($(this).data('employeeId'), $(this).data('employeeName'));
    });

    $(document).on('click', '.btn-open-salary-detail', function () {
        openSalaryDetail($(this).data('employeeId'), $(this).data('columnKey'));
    });

    $('#salaryGenerateModal').on('shown.bs.modal', function () {
        $('#baseDateFrom').val($('#baseDateFrom').val() || $('#payCoverageFrom').val() || '');
        $('#baseDateTo').val($('#baseDateTo').val() || $('#payCoverageTo').val() || '');
    });

    $('#salaryGenerateModal').on('hide.bs.modal', function (event) {
        if (salaryGenerationActive || salaryGenerationPlanning) {
            event.preventDefault();
        }
    });

    $('#salaryGenerateModal').on('hidden.bs.modal', function () {
        resetSalaryGenerationProgress();
    });
}

function bindResizeEvents() {
    const onResize = debounce(function () {
        adjustVisibleTables();
        queueAllTableSync();
    }, 120);

    $(window).on('resize orientationchange', onResize);
}

function debounce(fn, wait) {
    let timer = null;

    return function (...args) {
        clearTimeout(timer);
        timer = setTimeout(() => fn.apply(this, args), wait);
    };
}

function applyPermissionControls() {
    if (!PERMISSIONS.create) {
        $('#btnOpenSalaryGenerateModal').prop('disabled', true).addClass('disabled');
        $('#btnStorePayrollSalary').prop('disabled', true).addClass('disabled');
    }

    if (!PERMISSIONS.download) {
        $('#btnSalaryDownload').prop('disabled', true).addClass('disabled');
        $('#btnSalaryPrint').prop('disabled', true).addClass('disabled');
        $('.btn-salary-download').prop('disabled', true).addClass('disabled');
    }
}

function autoLoadPayrollSalary() {
    clearTimeout(salaryLoadTimer);
    salaryLoadTimer = setTimeout(function () {
        viewPayrollSalary();
    }, 180);
}

function getPayrollFilters() {
    return {
        branch: $('#payBranch').val() || '',
        department: $('#payDept').val() || '',
        account_group: $('#payAccountGroup').val() || '',
        month: $('#payMonth').val() || '',
        year: $('#payYear').val() || '',
        cutoff: $('#payCutoff').val() || '',
        payroll_coverage_type: $('#payCoverageType').val() || 'cutoff',
        base_date_from: $('#payCoverageFrom').val() || '',
        base_date_to: $('#payCoverageTo').val() || '',
        on_hold: $('#payOnHold').is(':checked') ? 1 : 0
    };
}

function getGenerateFilters() {
    return {
        generate_branch: $('#genPayBranch').val() || '',
        generate_department: $('#genPayDept').val() || '',
        account_group: $('#genPayAccountGroup').val() || '',
        generate_employee_id: $('#genEmployeeId').val() || '',
        month: $('#genPayMonth').val() || '',
        year: $('#genPayYear').val() || '',
        cutoff: $('#genPayCutoff').val() || '',
        payroll_coverage_type: $('#genPayCoverageType').val() || 'cutoff',
        on_hold: $('#payOnHold').is(':checked') ? 1 : 0,
        base_date_from: $('#baseDateFrom').val() || '',
        base_date_to: $('#baseDateTo').val() || ''
    };
}

function restoreSalaryFilterState() {
    let saved;

    try {
        saved = JSON.parse(window.localStorage.getItem(SALARY_FILTER_STATE_KEY) || 'null');
    } catch (error) {
        return false;
    }

    if (!saved || typeof saved !== 'object') {
        return false;
    }

    const selectValues = {
        '#payBranch': saved.branch,
        '#payDept': saved.department,
        '#payAccountGroup': saved.account_group,
        '#payMonth': saved.month,
        '#payYear': saved.year,
        '#payCoverageType': saved.coverageType
    };

    Object.entries(selectValues).forEach(function ([selector, value]) {
        const $select = $(selector);
        const hasOption = value !== undefined && value !== null && $select.find('option').filter(function () {
            return String(this.value) === String(value);
        }).length > 0;

        if (hasOption) {
            setSelectUiValue(selector, value);
        }
    });

    syncPayrollPeriodOptions();

    const $savedCutoff = $('#payCutoff');
    const hasSavedCutoff = saved.cutoff !== undefined && saved.cutoff !== null
        && $savedCutoff.find('option').filter(function () {
            return String(this.value) === String(saved.cutoff) && !this.disabled;
        }).length > 0;

    if (hasSavedCutoff) {
        setSelectUiValue('#payCutoff', saved.cutoff);
    }

    if (typeof saved.coverageFrom === 'string' && (!saved.coverageFrom || parseCoverageDate(saved.coverageFrom))) {
        $('#payCoverageFrom').val(saved.coverageFrom);
    }

    if (typeof saved.coverageTo === 'string' && (!saved.coverageTo || parseCoverageDate(saved.coverageTo))) {
        $('#payCoverageTo').val(saved.coverageTo);
    }

    if (saved.onHold !== undefined) {
        $('#payOnHold').prop('checked', saved.onHold === true || saved.onHold === 1 || saved.onHold === '1');
    }

    return true;
}

function saveSalaryFilterState() {
    try {
        window.localStorage.setItem(SALARY_FILTER_STATE_KEY, JSON.stringify({
            branch: String($('#payBranch').val() || ''),
            department: String($('#payDept').val() || ''),
            account_group: String($('#payAccountGroup').val() || ''),
            month: String($('#payMonth').val() || ''),
            year: String($('#payYear').val() || ''),
            cutoff: String($('#payCutoff').val() || ''),
            coverageType: String($('#payCoverageType').val() || 'cutoff'),
            coverageFrom: String($('#payCoverageFrom').val() || ''),
            coverageTo: String($('#payCoverageTo').val() || ''),
            onHold: $('#payOnHold').is(':checked')
        }));
    } catch (error) {
        // The Salary page remains usable when browser storage is unavailable.
    }
}

function syncGenerateModalWithMainFilters() {
    setSelectValue('#genPayBranch', $('#payBranch').val());
    setSelectValue('#genPayDept', $('#payDept').val());
    setSelectValue('#genPayAccountGroup', $('#payAccountGroup').val());
    setSelectValue('#genPayMonth', $('#payMonth').val());
    setSelectValue('#genPayYear', $('#payYear').val());
    setSelectValue('#genPayCoverageType', $('#payCoverageType').val() || 'cutoff');
    syncPayrollPeriodOptions();
    setSelectUiValue('#genPayCutoff', $('#payCutoff').val());
    $('#baseDateFrom').val($('#payCoverageFrom').val() || '');
    $('#baseDateTo').val($('#payCoverageTo').val() || '');
}

function branchAllowsSalaryAccountFilter(selector) {
    return Boolean($(selector).val())
        && String($(`${selector} option:selected`).data('account-filter-enabled') || '0') === '1';
}

function syncSalaryAccountFilterVisibility() {
    const mainEnabled = branchAllowsSalaryAccountFilter('#payBranch');
    $('#payAccountFilter').toggleClass('d-none', !mainEnabled);
    if (!mainEnabled && $('#payAccountGroup').val()) {
        $('#payAccountGroup').val('').trigger('change.select2');
    }

    const generateEnabled = branchAllowsSalaryAccountFilter('#genPayBranch');
    $('#genPayAccountFilter').toggleClass('d-none', !generateEnabled);
    if (!generateEnabled && $('#genPayAccountGroup').val()) {
        $('#genPayAccountGroup').val('').trigger('change.select2');
    }
}

function syncPayrollPeriodOptions() {
    [
        { selector: '#payCutoff', coverageSelector: '#payCoverageType' },
        { selector: '#genPayCutoff', coverageSelector: '#genPayCoverageType' }
    ].forEach(function (config) {
        const $select = $(config.selector);
        if (!$select.length) {
            return;
        }

        const isWeekly = String($(config.coverageSelector).val() || 'cutoff') === 'weekly';
        const options = isWeekly ? WEEKLY_PAYROLL_PERIOD_OPTIONS : REGULAR_PAYROLL_PERIOD_OPTIONS;
        const currentValue = String($select.val() || '1');
        const selectedValue = options.some(option => option.value === currentValue)
            ? currentValue
            : '1';
        const optionSignature = options.map(option => `${option.value}:${option.label}`).join('|');
        const needsRebuild = $select.data('period-options') !== optionSignature;

        if (needsRebuild) {
            $select.empty();
            options.forEach(function (option) {
                $('<option>', {
                    value: option.value,
                    text: option.label
                }).appendTo($select);
            });
            $select.data('period-options', optionSignature);
        }

        $select.val(selectedValue);
        if ($select.hasClass('select2-hidden-accessible')) {
            $select.trigger('change.select2');
        }
    });
}

function computeCoverageDates(month, year, cutoff, coverageType) {
    month = parseInt(month, 10);
    year = parseInt(year, 10);
    cutoff = String(cutoff || '1');
    coverageType = String(coverageType || 'cutoff');

    if (!month || !year) {
        return { fromDate: '', toDate: '' };
    }

    const monthPadded = String(month).padStart(2, '0');
    const daysInMonth = new Date(year, month, 0).getDate();

    let fromDate = '';
    let toDate = '';

    if (coverageType === 'weekly') {
        const week = Math.min(Math.max(parseInt(cutoff, 10) || 1, 1), 5);
        const startDay = ((week - 1) * 7) + 1;
        const endDay = Math.min(startDay + 6, daysInMonth);

        if (startDay > daysInMonth) {
            return { fromDate: '', toDate: '' };
        }

        fromDate = `${year}-${monthPadded}-${String(startDay).padStart(2, '0')}`;
        toDate = `${year}-${monthPadded}-${String(endDay).padStart(2, '0')}`;
    } else if (cutoff === '1') {
        fromDate = `${year}-${monthPadded}-01`;
        toDate = `${year}-${monthPadded}-15`;
    } else if (cutoff === '2') {
        fromDate = `${year}-${monthPadded}-16`;
        toDate = `${year}-${monthPadded}-${String(daysInMonth).padStart(2, '0')}`;
    } else {
        fromDate = `${year}-${monthPadded}-01`;
        toDate = `${year}-${monthPadded}-${String(daysInMonth).padStart(2, '0')}`;
    }

    return { fromDate, toDate };
}

function syncBaseDates() {
    if (($('#genPayCoverageType').val() || 'cutoff') === 'custom') {
        return;
    }

    const hasFromDate = Boolean($('#baseDateFrom').val());
    const hasToDate = Boolean($('#baseDateTo').val());

    if (hasFromDate && hasToDate) {
        return;
    }

    const dates = computeCoverageDates(
        $('#genPayMonth').val() || $('#payMonth').val(),
        $('#genPayYear').val() || $('#payYear').val(),
        $('#genPayCutoff').val() || $('#payCutoff').val() || '1',
        $('#genPayCoverageType').val() || $('#payCoverageType').val() || 'cutoff'
    );

    if (!hasFromDate) {
        $('#baseDateFrom').val(dates.fromDate);
    }

    if (!hasToDate) {
        $('#baseDateTo').val(dates.toDate);
    }
}

function syncMainCoverageDates() {
    const coverageType = $('#payCoverageType').val() || 'cutoff';

    $('.pay-coverage-range').show();

    if (coverageType === 'custom') {
        return;
    }

    const hasFromDate = Boolean($('#payCoverageFrom').val());
    const hasToDate = Boolean($('#payCoverageTo').val());

    if (hasFromDate && hasToDate) {
        return;
    }

    const dates = computeCoverageDates(
        $('#payMonth').val(),
        $('#payYear').val(),
        $('#payCutoff').val(),
        coverageType
    );

    if (!hasFromDate) {
        $('#payCoverageFrom').val(dates.fromDate);
    }

    if (!hasToDate) {
        $('#payCoverageTo').val(dates.toDate);
    }
}

/**
 * Parse an HTML date input as a local calendar date. Using the local
 * constructor avoids the UTC conversion that can move a date by one day.
 */
function parseCoverageDate(value) {
    const match = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (!match) {
        return null;
    }

    const year = Number(match[1]);
    const month = Number(match[2]);
    const day = Number(match[3]);
    const date = new Date(year, month - 1, day);

    if (
        date.getFullYear() !== year ||
        date.getMonth() !== month - 1 ||
        date.getDate() !== day
    ) {
        return null;
    }

    return date;
}

/**
 * Infer the payroll period from a custom coverage range:
 * - a range ending on the 12th (including the usual previous-month start)
 *   belongs to the 15th payroll;
 * - a same-month range from the 13th through the 27th belongs to the 30th;
 * - a complete calendar month belongs to the combined 15th & 30th period.
 *
 * Ambiguous custom ranges intentionally return an empty value so a user's
 * explicit period choice is not unexpectedly replaced.
 */
function inferPayrollPeriodFromCoverageDates(fromValue, toValue) {
    const from = parseCoverageDate(fromValue);
    const to = parseCoverageDate(toValue);

    if (!from || !to || to < from) {
        return '';
    }

    const fromDay = from.getDate();
    const toDay = to.getDate();
    const sameMonth = from.getFullYear() === to.getFullYear() && from.getMonth() === to.getMonth();
    const lastDayOfToMonth = new Date(to.getFullYear(), to.getMonth() + 1, 0).getDate();

    if (sameMonth && fromDay === 1 && toDay === lastDayOfToMonth) {
        return '3';
    }

    if (toDay <= 12) {
        return '1';
    }

    if (sameMonth && fromDay >= 13 && fromDay <= 27 && toDay >= 13 && toDay <= 27) {
        return '2';
    }

    return '';
}

function autoDetectPayrollPeriodFromCoverage() {
    if (payrollPeriodAutoUpdating || ($('#payCoverageType').val() || 'cutoff') !== 'custom') {
        return;
    }

    const inferredCutoff = inferPayrollPeriodFromCoverageDates(
        $('#payCoverageFrom').val(),
        $('#payCoverageTo').val()
    );

    if (!inferredCutoff || String($('#payCutoff').val() || '') === inferredCutoff) {
        return;
    }

    payrollPeriodAutoUpdating = true;
    try {
        // Update the visible Select2 controls without firing another filter
        // change event; the date-change handler will perform one reload.
        setSelectUiValue('#payCutoff', inferredCutoff);
        setSelectUiValue('#genPayCutoff', inferredCutoff);
    } finally {
        payrollPeriodAutoUpdating = false;
    }
}

function openSalaryGenerateModal(employeeId = '', employeeName = '') {
    if (!PERMISSIONS.create) {
        showAlert('Error', 'You do not have permission to generate payroll.', 'error');
        return;
    }

    resetSalaryGenerationProgress();
    syncGenerateModalWithMainFilters();

    $('#genEmployeeId').val(employeeId || '');

    if (employeeId) {
        $('#salaryGenerateModalTitle').text('Generate Payroll');
        $('#generateSingleEmployeeWrap').show();
        $('#generateSingleEmployeeName').text(employeeName || 'Employee');
        $('#generateScopeFilters').hide();
    } else {
        $('#salaryGenerateModalTitle').text('Generate Payroll');
        $('#generateSingleEmployeeWrap').hide();
        $('#generateSingleEmployeeName').text('');
        $('#generateScopeFilters').show();
    }

    salaryGenerateModal.show();
}

function renderSalaryHead(columns) {
    salaryColumns = columns || [];

    let html = '<tr id="salaryHeadRow">';
    html += '<th class="col-no text-center">No.</th>';
    html += '<th class="col-name">Name</th>';

    salaryColumns.forEach(function (column, index) {
        const columnClass = index === 0 ? 'col-salary' : 'col-amount';
        html += `<th class="${columnClass} text-end">${escapeHtml(column.label || '')}</th>`;
    });

    html += '<th class="col-total text-end">Total</th>';
    html += '</tr>';

    $('#salaryTable thead').html(html);
}

function rebuildSalaryTable(columns) {
    if ($.fn.DataTable.isDataTable('#salaryTable')) {
        $('#salaryTable').DataTable().destroy();
    }

    salaryDT = null;

    renderSalaryHead(columns || []);
    $('#salaryTable tbody').empty();

    const defs = [
        { targets: 0, className: 'text-center', width: '70px' },
        { targets: 1, width: '240px' }
    ];

    (columns || []).forEach(function (_column, index) {
        defs.push({
            targets: index + 2,
            className: 'num',
            width: index === 0 ? '150px' : '130px'
        });
    });

    defs.push({
        targets: (columns || []).length + 2,
        className: 'num fw-semibold',
        width: '150px'
    });

    defs.push({
        targets: '_all',
        defaultContent: ''
    });

    salaryDT = $('#salaryTable').DataTable({
        destroy: true,
        deferRender: true,
        paging: true,
        searching: true,
        lengthChange: true,
        ordering: false,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        pageLength: 10,
        dom: dtDom(),
        language: {
            emptyTable: 'No employee salary rows found.'
        },
        columnDefs: defs,
        drawCallback: function () {
            queueTableSync('salaryTable');
        },
        initComplete: function () {
            queueTableSync('salaryTable');
        }
    });
}

function renderSalaryRows(columns, list) {
    rebuildSalaryTable(columns || []);
    salaryDT.clear();

    (list || []).forEach(function (row, idx) {
        salaryDT.row.add(buildSalaryRow(row, idx, columns || []));
    });

    salaryDT.draw(false);
    salaryDT.columns.adjust().draw(false);
    adjustVisibleTables();
    queueTableSync('salaryTable');

    if ($('#paySalarySearch').val()) {
        salaryDT.search($('#paySalarySearch').val()).draw();
    }
}

function buildSalaryRow(row, idx, columns) {
    const cells = [];

    cells.push(escapeHtml(String(row.no ?? (idx + 1))));
    cells.push(buildEmployeeButton(row));

    (columns || []).forEach(function (column) {
        cells.push(renderAmountCell(row, column));
    });

    cells.push(`<span class="value-text">${escapeHtml(formatMoney(row.total ?? 0))}</span>`);

    return cells;
}

function buildEmployeeButton(row) {
    const employeeId = escapeHtml(String(row.employee_id ?? ''));
    const employeeName = escapeHtml(row.employee_name ?? '');

    if (!PERMISSIONS.create) {
        return `<span class="employee-pill">${employeeName}</span>`;
    }

    return `
        <button
            type="button"
            class="employee-pill btn-open-salary-generate"
            data-employee-id="${employeeId}"
            data-employee-name="${employeeName}"
        >
            ${employeeName}
        </button>
    `;
}

function renderAmountCell(row, column) {
    const cell = row.cells?.[column.key] || {};
    const amount = Number(cell.amount ?? row.amounts?.[column.key] ?? 0);
    const text = cell.text || formatMoney(amount);

    if (amount <= 0) {
        return `<span class="value-zero">${escapeHtml(text)}</span>`;
    }

    if (cell.clickable && PERMISSIONS.view) {
        return `
            <button
                type="button"
                class="value-pill btn-open-salary-detail"
                data-employee-id="${escapeHtml(String(row.employee_id || 0))}"
                data-column-key="${escapeHtml(column.key || '')}"
            >
                ${escapeHtml(text)}
            </button>
        `;
    }

    return `<span class="value-text">${escapeHtml(text)}</span>`;
}

function viewPayrollSalary() {
    if (!PERMISSIONS.view) {
        renderSalaryRows([], []);
        return;
    }

    const requestId = ++salaryRequestCounter;

    doAjaxRequest({
        method: 'GET',
        url: ROUTES.load,
        data: getPayrollFilters(),
        successCallback: function (res) {
            if (requestId !== salaryRequestCounter) {
                return;
            }

            renderSalaryRows(res?.data?.columns || [], res?.data?.list || []);
        },
        errorCallback: function (xhr) {
            if (requestId !== salaryRequestCounter) {
                return;
            }

            renderSalaryRows([], []);
            showAlert('Error', xhr?.responseJSON?.message || 'Failed to load salary rows.', 'error');
        }
    });
}

function storePayrollSalary() {
    if (!PERMISSIONS.create) {
        showAlert('Error', 'You do not have permission to generate payroll.', 'error');
        return;
    }

    if (salaryGenerationPlanning || salaryGenerationActive) {
        return;
    }

    const generateFilters = getGenerateFilters();
    setSalaryGenerationPlanning(true);

    doAjaxRequest({
        method: 'POST',
        url: ROUTES.plan,
        timeout: 120000,
        suppressGlobalError: true,
        data: {
            _token: CSRF,
            ...generateFilters
        },
        successCallback: function (res) {
            setSalaryGenerationPlanning(false);

            const plan = res?.data || {};
            const eligibleIds = Array.isArray(plan.eligible_employee_ids)
                ? plan.eligible_employee_ids
                : [];

            if (eligibleIds.length === 0) {
                const message = Number(plan.released_count || 0) > 0
                    ? 'All selected employees already have released payroll for this cutoff. Nothing can be generated.'
                    : 'No eligible employees were found for these payroll filters.';
                showAlert('Cannot generate payroll', message, 'warning');
                return;
            }

            const startGeneration = function () {
                runPayrollSalaryChunks(generateFilters, plan, Number(plan.released_count || 0) > 0);
            };

            if (Number(plan.released_count || 0) > 0) {
                confirmUnreleasedPayrollGeneration(plan).then(function (confirmed) {
                    if (confirmed) {
                        startGeneration();
                    }
                });
                return;
            }

            startGeneration();
        },
        errorCallback: function (xhr) {
            setSalaryGenerationPlanning(false);
            const serverMessage = payrollGenerationErrorMessage(xhr, 'The payroll release check');
            showAlert('Error', serverMessage, 'error');
        }
    });
}

function setSalaryGenerationPlanning(isPlanning) {
    salaryGenerationPlanning = isPlanning;
    const $modal = $('#salaryGenerateModal');
    const $button = $('#btnStorePayrollSalary');
    $modal.attr('aria-busy', isPlanning ? 'true' : 'false');
    $modal.find('input, select, button').not('#btnStorePayrollSalary').prop('disabled', isPlanning);
    $button.prop('disabled', isPlanning || !PERMISSIONS.create);
    $button.html(isPlanning
        ? '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Checking cutoff…'
        : SALARY_GENERATE_BUTTON_HTML);
}

function confirmUnreleasedPayrollGeneration(plan) {
    const releasedCount = Number(plan.released_count || 0);
    const eligibleCount = Number(plan.eligible_count || 0);
    const names = (plan.released_preview || []).map(function (employee) {
        return employee.name;
    }).filter(Boolean);
    const moreCount = Number(plan.released_more_count || 0);
    let message = `${releasedCount} selected employee(s) already have released payroll for this cutoff. Their released payroll will be left unchanged. Continue generating for the ${eligibleCount} unreleased employee(s)?`;

    if (names.length > 0) {
        message += ` Released: ${names.join(', ')}${moreCount > 0 ? `, and ${moreCount} more` : ''}.`;
    }

    if (typeof Swal !== 'undefined' && Swal.fire) {
        return Swal.fire({
            title: 'Released payroll found',
            text: message,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Continue with unreleased',
            cancelButtonText: 'Cancel'
        }).then(function (result) {
            return result.isConfirmed;
        });
    }

    return Promise.resolve(window.confirm(message));
}

function runPayrollSalaryChunks(generateFilters, plan, skipReleased) {
    const employeeIds = plan.eligible_employee_ids || [];
    const totalEmployees = employeeIds.length;
    let nextIndex = 0;
    let generatedCount = 0;
    let additionallySkippedCount = 0;

    startSalaryGenerationProgress();

    function finishSuccessfully() {
        const skippedCount = Number(plan.released_count || 0) + additionallySkippedCount;
        let successMessage = `Generated payroll for ${generatedCount} employee(s).`;
        if (skippedCount > 0) {
            successMessage += ` Skipped ${skippedCount} employee(s) because payroll for this cutoff was already released.`;
        }

        finishSalaryGenerationProgress(true, '', successMessage);
        window.setTimeout(function () {
            salaryGenerateModal.hide();
            showAlert(skippedCount > 0 ? 'Generated with released employees skipped' : 'Generated', successMessage, 'success');

            if (!generateFilters.generate_employee_id) {
                setSelectUiValue('#payBranch', generateFilters.generate_branch);
                setSelectUiValue('#payDept', generateFilters.generate_department);
                setSelectUiValue('#payAccountGroup', generateFilters.account_group);
            }

            syncSalaryAccountFilterVisibility();

            setSelectUiValue('#payMonth', generateFilters.month);
            setSelectUiValue('#payYear', generateFilters.year);
            setSelectUiValue('#payCutoff', generateFilters.cutoff);
            setSelectUiValue('#payCoverageType', generateFilters.payroll_coverage_type || 'cutoff');
            $('#payCoverageFrom').val(generateFilters.base_date_from || '');
            $('#payCoverageTo').val(generateFilters.base_date_to || '');
            autoDetectPayrollPeriodFromCoverage();
            saveSalaryFilterState();
            $('.pay-coverage-range').show();

            clearTimeout(salaryLoadTimer);
            viewPayrollSalary();
        }, 500);
    }

    function generateNextChunk() {
        if (nextIndex >= totalEmployees) {
            finishSuccessfully();
            return;
        }

        const chunk = employeeIds.slice(nextIndex, nextIndex + SALARY_GENERATION_CHUNK_SIZE);
        const chunkStart = nextIndex + 1;
        const chunkEnd = nextIndex + chunk.length;
        salaryGenerationProgressOverride = `Generating employees ${chunkStart}–${chunkEnd} of ${totalEmployees}…`;
        $('#salaryGenerationProgressMessage').text(salaryGenerationProgressOverride);

        doAjaxRequest({
            method: 'POST',
            url: ROUTES.store,
            timeout: 120000,
            suppressGlobalError: true,
            data: {
                _token: CSRF,
                ...generateFilters,
                generate_employee_ids: chunk,
                skip_released: skipReleased ? 1 : 0
            },
            successCallback: function (res) {
                const generatedThisChunk = Number(res?.generated_count ?? chunk.length);
                generatedCount += generatedThisChunk;
                additionallySkippedCount += Number(res?.skipped_count || 0);
                nextIndex = chunkEnd;
                generateNextChunk();
            },
            errorCallback: function (xhr) {
                const serverMessage = payrollGenerationErrorMessage(xhr, 'Payroll generation');
                const partialMessage = `Payroll generation stopped at employees ${chunkStart}–${chunkEnd}, after ${generatedCount} of ${totalEmployees} unreleased employee(s). Cause: ${serverMessage} Completed batches remain as drafts and will be replaced if you retry.`;
                finishSalaryGenerationProgress(false, partialMessage);
                showAlert('Payroll generation stopped', partialMessage, 'error');
            }
        });
    }

    generateNextChunk();
}

function payrollGenerationErrorMessage(xhr, operation) {
    const serverMessage = String(xhr?.responseJSON?.message || '').trim();
    const generationStarted = operation === 'Payroll generation';

    if (serverMessage && serverMessage !== 'Payroll generation failed.') {
        return serverMessage;
    }

    if (xhr?.statusText === 'timeout') {
        return generationStarted
            ? `${operation} timed out while the server was processing the request. Completed payroll batches remain as drafts; retry with a smaller employee selection if this repeats.`
            : `${operation} timed out. No payroll batches were started; retry the release check.`;
    }

    if (Number(xhr?.status) === 0) {
        return generationStarted
            ? `${operation} did not receive a response from the server. Check the connection and retry; completed payroll batches remain as drafts.`
            : `${operation} did not receive a response from the server. No payroll batches were started; check the connection and retry.`;
    }

    if (Number(xhr?.status) > 0) {
        return `The server returned HTTP ${xhr.status} without a specific payroll error message. Refresh this page and retry. If it continues, check the latest Laravel log for the cause.`;
    }

    return `${operation} stopped before the server returned an error message. Refresh this page and retry; if it continues, check the latest Laravel log.`;
}

function startSalaryGenerationProgress() {
    salaryGenerationActive = true;
    salaryGenerationStartedAt = Date.now();
    salaryGenerationProgressOverride = '';

    const $modal = $('#salaryGenerateModal');
    const $progress = $('#salaryGenerationProgress');

    $modal.attr('aria-busy', 'true');
    $modal.find('input, select, button').prop('disabled', true);
    $('#btnStorePayrollSalary').html('<span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Generating…');

    $progress
        .prop('hidden', false)
        .removeClass('is-complete is-error');
    $progress.find('.salary-generation-progress__visual .bi')
        .attr('class', 'bi bi-calculator-fill');
    $('#salaryGenerationProgressTitle').text('Generating payroll');
    $('#salaryGenerationProgressMessage').text(SALARY_GENERATION_STEPS[0].message);
    $('#salaryGenerationElapsed').text('0:00');

    updateSalaryGenerationProgress();
    clearInterval(salaryGenerationTimer);
    salaryGenerationTimer = window.setInterval(updateSalaryGenerationProgress, 1000);
}

function updateSalaryGenerationProgress() {
    if (!salaryGenerationActive) {
        return;
    }

    const elapsedSeconds = Math.max(0, Math.floor((Date.now() - salaryGenerationStartedAt) / 1000));
    const minutes = Math.floor(elapsedSeconds / 60);
    const seconds = String(elapsedSeconds % 60).padStart(2, '0');
    let currentStep = SALARY_GENERATION_STEPS[0];

    SALARY_GENERATION_STEPS.forEach(function (step) {
        if (elapsedSeconds >= step.after) {
            currentStep = step;
        }
    });

    $('#salaryGenerationElapsed').text(`${minutes}:${seconds}`);
    $('#salaryGenerationProgressMessage').text(salaryGenerationProgressOverride || currentStep.message);
}

function finishSalaryGenerationProgress(success, errorMessage = '', successMessage = '') {
    salaryGenerationActive = false;
    clearInterval(salaryGenerationTimer);
    salaryGenerationTimer = null;

    const $modal = $('#salaryGenerateModal');
    const $progress = $('#salaryGenerationProgress');
    const elapsedText = $('#salaryGenerationElapsed').text();

    $modal.attr('aria-busy', 'false');
    $progress.toggleClass('is-complete', success).toggleClass('is-error', !success);

    if (success) {
        $progress.find('.salary-generation-progress__visual .bi').attr('class', 'bi bi-check-lg');
        $('#salaryGenerationProgressTitle').text('Payroll generated');
        $('#salaryGenerationProgressMessage').text(successMessage || 'The draft payroll totals are ready.');
        $('#salaryGenerationElapsed').text(elapsedText);
        return;
    }

    $progress.find('.salary-generation-progress__visual .bi').attr('class', 'bi bi-exclamation-lg');
    $('#salaryGenerationProgressTitle').text('Generation stopped');
    $('#salaryGenerationProgressMessage').text(errorMessage || 'Payroll generation could not be completed.');
    $modal.find('input, select, button').prop('disabled', false);
    $('#btnStorePayrollSalary').html(SALARY_GENERATE_BUTTON_HTML);
}

function resetSalaryGenerationProgress() {
    salaryGenerationActive = false;
    salaryGenerationPlanning = false;
    salaryGenerationProgressOverride = '';
    clearInterval(salaryGenerationTimer);
    salaryGenerationTimer = null;

    const $modal = $('#salaryGenerateModal');
    $modal.attr('aria-busy', 'false');
    $modal.find('input, select, button').prop('disabled', false);

    $('#salaryGenerationProgress')
        .prop('hidden', true)
        .removeClass('is-complete is-error');
    $('#salaryGenerationProgressTitle').text('Generating payroll');
    $('#salaryGenerationProgressMessage').text(SALARY_GENERATION_STEPS[0].message);
    $('#salaryGenerationElapsed').text('0:00');
    $('#btnStorePayrollSalary').html(SALARY_GENERATE_BUTTON_HTML);
}

function confirmPayrollGeneration() {
    const message = 'Matching draft payroll rows will be recalculated and replaced. Released payroll remains locked.';

    if (typeof Swal !== 'undefined' && Swal.fire) {
        Swal.fire({
            title: 'Generate draft payroll?',
            text: message,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, generate',
            cancelButtonText: 'Cancel'
        }).then(function (result) {
            if (result.isConfirmed) {
                storePayrollSalary();
            }
        });
        return;
    }

    if (window.confirm(message)) {
        storePayrollSalary();
    }
}

function openSalaryDetail(employeeId, columnKey) {
    if (!PERMISSIONS.view) {
        showAlert('Error', 'You do not have permission to view payroll detail.', 'error');
        return;
    }

    doAjaxRequest({
        method: 'GET',
        url: ROUTES.detail,
        data: {
            ...getPayrollFilters(),
            employee_id: employeeId,
            column: columnKey
        },
        successCallback: function (res) {
            const data = res?.data || {};
            const list = data.list || [];
            const isTaxBase = data.kind === 'tax_base';

            $('#salaryDetailTitle').text((data.label || 'Salary') + ' Breakdown');
            $('#salaryDetailEmployee').text(data.employee_name || 'Employee');
            $('#salaryDetailTotal').text(data.total_text || '0.00');
            $('#salaryDetailAmountHeader').text(isTaxBase ? 'Taxable-base effect' : 'Amount');
            $('#salaryDetailTotalLabel').text(isTaxBase ? 'Taxable compensation base' : 'Total');
            if (isTaxBase && data.summary_text) {
                $('#salaryDetailSummary').text(data.summary_text).removeClass('d-none');
            } else {
                $('#salaryDetailSummary').text('').addClass('d-none');
            }

            const taxCalculation = isTaxBase && data.tax_calculation ? data.tax_calculation : null;
            const pesoValue = function (value) {
                return '\u20B1' + formatMoney(value);
            };
            const precisePesoValue = function (value) {
                return '\u20B1' + Number(value || 0).toLocaleString(undefined, {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 4
                });
            };
            let calculationText = '';
            let taxNote = '';
            if (taxCalculation?.method === 'tax_table') {
                const peso = pesoValue;
                const rangeText = taxCalculation.bracket_min === null
                    ? 'no matching configured bracket'
                    : taxCalculation.bracket_max === null
                        ? `${peso(taxCalculation.bracket_min)} and above`
                        : `${peso(taxCalculation.bracket_min)} to ${peso(taxCalculation.bracket_max)}`;
                const bracketText = taxCalculation.bracket_noh
                    ? `NOH ${taxCalculation.bracket_noh} (${rangeText})`
                    : rangeText;

                calculationText = `Table: ${taxCalculation.tax_table_title || 'Configured tax table'} (#${taxCalculation.tax_table_id}); period: ${taxCalculation.payroll_period || 'Not specified'}; selected bracket: ${bracketText}. Bracket input: ${peso(taxCalculation.taxable_compensation)}. Formula: ${peso(taxCalculation.fixed_tax)} + (${peso(taxCalculation.excess_amount)} × ${formatMoney(taxCalculation.rate_percent)}%) = ${precisePesoValue(taxCalculation.tax_before_employee_share)} before employee share; ${formatMoney(taxCalculation.employee_share_percent)}% share gives ${peso(taxCalculation.tax)} after cent rounding.`;
                taxNote = data.tax_calculation_note || '';
            } else if (taxCalculation?.method === 'scheduled_deduction') {
                calculationText = `Method: scheduled employee tax deduction, ${pesoValue(taxCalculation.tax)}. ${taxCalculation.explanation || ''}`;
            } else if (taxCalculation?.method === 'exempt') {
                calculationText = taxCalculation.explanation || 'No withholding tax was calculated.';
            }

            if (calculationText) {
                $('#salaryDetailCalculation').text(calculationText).removeClass('d-none');
            } else {
                $('#salaryDetailCalculation').text('').addClass('d-none');
            }
            if (taxNote) {
                $('#salaryDetailTaxNoteText').text(taxNote + ' ');
                $('#salaryDetailTaxNote').removeClass('d-none');
            } else {
                $('#salaryDetailTaxNoteText').text('');
                $('#salaryDetailTaxNote').addClass('d-none');
            }

            if (!list.length) {
                $('#salaryDetailTbody').html(`
                    <tr>
                        <td colspan="3" class="text-center text-muted">${escapeHtml(data.empty_message || 'No detail available.')}</td>
                    </tr>
                `);
            } else {
                let html = '';

                list.forEach(function (row) {
                    const description = isTaxBase && row.detail_text
                        ? `<div class="small text-muted mt-1">${escapeHtml(row.detail_text)}</div>`
                        : '';
                    html += `
                        <tr>
                            <td>${escapeHtml(String(row.no ?? ''))}</td>
                            <td><div>${escapeHtml(row.title ?? '')}</div>${description}</td>
                            <td class="text-end">${escapeHtml(row.amount_text ?? '0.00')}</td>
                        </tr>
                    `;
                });

                $('#salaryDetailTbody').html(html);
            }

            salaryDetailModal.show();
        },
        errorCallback: function (xhr) {
            showAlert('Error', xhr?.responseJSON?.message || 'Failed to load salary detail.', 'error');
        }
    });
}

function downloadPayroll(type) {
    if (!PERMISSIONS.download) {
        showAlert('Error', 'You do not have permission to download payroll.', 'error');
        return;
    }

    const query = new URLSearchParams(getPayrollFilters()).toString();
    const url = String(ROUTES.download || '').replace('__TYPE__', type);

    window.location.href = `${url}?${query}`;
}

function printPayroll() {
    if (!PERMISSIONS.download) {
        showAlert('Error', 'You do not have permission to print payroll.', 'error');
        return;
    }

    const query = new URLSearchParams(getPayrollFilters()).toString();
    window.open(`${ROUTES.print}?${query}`, '_blank');
}

function doAjaxRequest(options) {
    if (typeof ajaxRequest === 'function' && !options.suppressGlobalError) {
        ajaxRequest(options);
        return;
    }

    $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
        timeout: options.timeout || 0,
        headers: {
            'X-CSRF-TOKEN': CSRF,
            'Accept': 'application/json'
        },
        success: function (response) {
            if (typeof options.successCallback === 'function') {
                options.successCallback(response);
            }
        },
        error: function (xhr) {
            if (typeof options.errorCallback === 'function') {
                options.errorCallback(xhr);
            }
        }
    });
}

function showAlert(title, text, icon) {
    if (typeof Swal !== 'undefined' && Swal.fire) {
        Swal.fire(title, text, icon);
        return;
    }

    alert(text || title);
}

function setSelectValue(selector, value) {
    $(selector).val(value || '');

    if ($(selector).hasClass('select2-hidden-accessible')) {
        $(selector).trigger('change.select2');
    }

    $(selector).trigger('change');
}

function setSelectUiValue(selector, value) {
    $(selector).val(value || '');

    if ($(selector).hasClass('select2-hidden-accessible')) {
        $(selector).trigger('change.select2');
    }
}

function formatMoney(value) {
    return Number(value || 0).toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function adjustVisibleTables() {
    window.requestAnimationFrame(function () {
        if ($.fn.dataTable) {
            $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
        }

        syncVisibleStickyHeaders();
        renderAllFooters();
    });
}

function queueTableSync(tableIdOrSelector) {
    const selector = tableIdOrSelector.startsWith('#') ? tableIdOrSelector : `#${tableIdOrSelector}`;
    const key = selector;

    if (stickySyncFrames[key]) {
        cancelAnimationFrame(stickySyncFrames[key]);
    }

    stickySyncFrames[key] = requestAnimationFrame(function () {
        stickySyncFrames[key] = requestAnimationFrame(function () {
            syncStickyHeader(selector);
            renderFooter(selector);
        });
    });
}

function queueAllTableSync() {
    TABLE_IDS.forEach(function (id) {
        queueTableSync(id);
    });
}

function syncStickyHeader(selector) {
    const $table = $(selector);

    if (!$table.length || !$table.is(':visible')) {
        return;
    }

    const table = $table.get(0);
    const rows = Array.from(table.tHead?.rows || []);

    if (!rows.length) {
        return;
    }

    let topOffset = 0;
    const totalRows = rows.length;

    rows.forEach(function (row, index) {
        const rowHeight = Math.ceil(row.getBoundingClientRect().height || row.offsetHeight || 0);
        const baseZ = 40 + (totalRows - index);

        Array.from(row.cells).forEach(function (cell) {
            cell.style.top = `${topOffset}px`;
            cell.style.zIndex = String(baseZ);
        });

        topOffset += rowHeight;
    });
}

function syncVisibleStickyHeaders() {
    $('table:visible').each(function () {
        queueTableSync(this.id);
    });
}

function getTableApiById(tableId) {
    if (tableId === 'salaryTable') {
        return salaryDT;
    }

    return null;
}

function footerHost(tableId) {
    return document.querySelector(`.dt-bottom-host[data-table-host="${tableId}"]`);
}

function pageButtons(currentPage, totalPages) {
    const pages = [];
    const start = Math.max(0, currentPage - 1);
    const end = Math.min(totalPages - 1, currentPage + 1);

    for (let i = start; i <= end; i++) {
        pages.push(i);
    }

    return pages;
}

function footerInfoText(info) {
    if (!info || info.recordsDisplay === 0) {
        return 'Showing 0 to 0 of 0 entries';
    }

    return `Showing ${info.start + 1} to ${info.end} of ${info.recordsDisplay} entries`;
}

function renderFooter(selector) {
    const $table = $(selector);
    if (!$table.length) {
        return;
    }

    const tableId = $table.attr('id');
    const dt = getTableApiById(tableId);
    const host = footerHost(tableId);

    if (!dt || !host) {
        return;
    }

    const info = dt.page.info();
    const currentLength = dt.page.len();
    const currentPage = info.page;
    const totalPages = Math.max(info.pages, 1);

    const numberButtons = pageButtons(currentPage, totalPages)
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

            <div class="dt-footer__info">
                ${footerInfoText(info)}
            </div>

            <div class="dt-footer__paginate">
                <button type="button" class="dt-page-btn ${currentPage <= 0 ? 'is-disabled' : ''}" data-page="first" ${currentPage <= 0 ? 'disabled' : ''}>&laquo;</button>
                <button type="button" class="dt-page-btn ${currentPage <= 0 ? 'is-disabled' : ''}" data-page="prev" ${currentPage <= 0 ? 'disabled' : ''}>&lsaquo;</button>
                ${numberButtons}
                <button type="button" class="dt-page-btn ${currentPage >= totalPages - 1 ? 'is-disabled' : ''}" data-page="next" ${currentPage >= totalPages - 1 ? 'disabled' : ''}>&rsaquo;</button>
                <button type="button" class="dt-page-btn ${currentPage >= totalPages - 1 ? 'is-disabled' : ''}" data-page="last" ${currentPage >= totalPages - 1 ? 'disabled' : ''}>&raquo;</button>
            </div>
        </div>
    `;

    const lengthSelect = host.querySelector('[data-role="length"]');
    if (lengthSelect) {
        lengthSelect.addEventListener('change', function () {
            dt.page.len(Number(this.value)).draw();
        });
    }

    host.querySelectorAll('[data-page]').forEach(function (button) {
        button.addEventListener('click', function () {
            const target = this.getAttribute('data-page');

            if (target === 'first') {
                dt.page('first').draw('page');
                return;
            }

            if (target === 'prev') {
                dt.page('previous').draw('page');
                return;
            }

            if (target === 'next') {
                dt.page('next').draw('page');
                return;
            }

            if (target === 'last') {
                dt.page('last').draw('page');
                return;
            }

            dt.page(Number(target)).draw('page');
        });
    });
}

function renderAllFooters() {
    TABLE_IDS.forEach(function (id) {
        renderFooter(`#${id}`);
    });
}

function escapeHtml(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}
