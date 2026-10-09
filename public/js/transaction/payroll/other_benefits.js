const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';
const OTHER_BENEFITS_FILTER_STATE_KEY = 'hrmis.other-benefits.filter-state.v1';
const REGULAR_OTHER_BENEFIT_PERIODS = [
    { value: '1', label: '15th of the Month' },
    { value: '2', label: '30th of the Month' },
    { value: '3', label: '15th & 30th of the Month' }
];
const WEEKLY_OTHER_BENEFIT_PERIODS = [
    { value: '1', label: '1st Week' },
    { value: '2', label: '2nd Week' },
    { value: '3', label: '3rd Week' },
    { value: '4', label: '4th Week' },
    { value: '5', label: '5th Week' }
];

let obDT = null;
let obGenerateModal = null;
let obColumns = [];
let obRows = [];
let obLoadTimer = null;
let obAmountPreviewRequest = 0;
let obAmountPreviewReady = true;
const TABLE_IDS = ['obTable'];
const stickySyncFrames = {};

$(document).ready(function () {
    obGenerateModal = document.getElementById('otherBenefitsGenerateModal')
        ? new bootstrap.Modal(document.getElementById('otherBenefitsGenerateModal'))
        : null;

    bindOtherBenefitsEvents();
    initOtherBenefitsSelect2();
    bindResizeEvents();
    adjustVisibleTables();
    queueAllTableSync();

    if (!PERMISSIONS.view) {
        renderOtherBenefitsTable([], []);
        return;
    }

    Promise.all([loadObBranches(), loadObDepartments()]).finally(function () {
        initOtherBenefitsSelect2();
        restoreOtherBenefitsFilterState();
        saveOtherBenefitsFilterState();
        syncOtherBenefitsGenerateFilters();
        bindFilterChangeEvents();
        loadOtherBenefits();
    });
});

function dtDom() {
    return "<'dt-scroll'tr>";
}

function bindOtherBenefitsEvents() {
    $('#obSearch').on('keyup', function () {
        if (obDT) {
            obDT.search(this.value).draw();
        }
    });

    $('#obGenType').on('change', syncOtherBenefitsTypeFields);
    $('input[name="obBaseOn"]').on('change', refreshOtherBenefitsAmountPreview);
    $('#obGenMonth, #obGenYear, #obGenCoverageType, #obGenCutoff').on('change', syncOtherBenefitsTypeFields);

    $('#btnOpenOtherBenefitsGenerate').on('click', function () {
        if (!PERMISSIONS.create) {
            return;
        }

        openOtherBenefitsGenerateModal();
    });

    $('#btnStoreOtherBenefits').on('click', function () {
        if (!PERMISSIONS.create) {
            return;
        }

        storeOtherBenefits();
    });

    $(document).on('click', '.btnObDownload', function () {
        if (!PERMISSIONS.download) {
            return;
        }

        const type = $(this).data('type') || '';
        if (!type) {
            return;
        }

        obDownload(type);
    });

    $('#btnObPrint').on('click', function () {
        obPrint();
    });

    $(document).on('click', '.btnOpenSingleGenerate', function () {
        if (!PERMISSIONS.create) {
            return;
        }

        const employeeId = $(this).data('employee-id') || '';
        const employeeName = $(this).data('employee-name') || '';
        openOtherBenefitsGenerateModal(employeeId, employeeName);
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

function bindFilterChangeEvents() {
    $('#obBranch, #obDept, #obMonth, #obYear, #obType, #obOnHold, #obCutoff').on('change', autoLoadOtherBenefits);
    $('#obCoverageType').on('change', function () {
        syncOtherBenefitsPeriodOptions('#obCutoff', '#obCoverageType');
        autoLoadOtherBenefits();
    });
    $('#obMonth, #obYear').on('change', function () {
        syncOtherBenefitsPeriodOptions('#obCutoff', '#obCoverageType');
    });
    $('#obGenCoverageType, #obGenMonth, #obGenYear').on('change', function () {
        syncOtherBenefitsPeriodOptions('#obGenCutoff', '#obGenCoverageType');
    });
}

function initOtherBenefitsSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const s2Base = { width: '100%', dropdownAutoWidth: false };

    $('#obBranch').select2({
        ...s2Base,
        placeholder: 'All Branch',
        allowClear: true
    });

    $('#obDept').select2({
        ...s2Base,
        placeholder: 'All Department',
        allowClear: true
    });

    $('#obMonth, #obYear, #obType, #obCoverageType, #obCutoff').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity
    });

    $('#obGenBranch').select2({
        ...s2Base,
        dropdownParent: $('#otherBenefitsGenerateModal'),
        placeholder: 'All Branch',
        allowClear: true
    });

    $('#obGenDept').select2({
        ...s2Base,
        dropdownParent: $('#otherBenefitsGenerateModal'),
        placeholder: 'All Department',
        allowClear: true
    });

    $('#obGenMonth, #obGenYear, #obGenType, #obGenCoverageType, #obGenCutoff').select2({
        ...s2Base,
        dropdownParent: $('#otherBenefitsGenerateModal'),
        minimumResultsForSearch: Infinity
    });
}

function ajaxRequestSafe(options) {
    if (typeof ajaxRequest === 'function') {
        ajaxRequest(options);
        return;
    }

    $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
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

function escapeHtml(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function showSwal(icon, title, text) {
    if (typeof Swal !== 'undefined') {
        Swal.fire({ icon, title, text });
        return;
    }

    alert(text || title);
}

function loadObBranches() {
    return new Promise(function (resolve) {
        ajaxRequestSafe({
            method: 'GET',
            url: ROUTES.branches,
            data: {},
            successCallback: function (res) {
                const rows = res?.data || [];
                const $branch = $('#obBranch');
                const $genBranch = $('#obGenBranch');

                $branch.empty().append('<option value="">All Branch</option>');
                $genBranch.empty().append('<option value="">All Branch</option>');

                rows.forEach(function (row) {
                    const option = `<option value="${row.id}">${escapeHtml(row.name ?? '')}</option>`;
                    $branch.append(option);
                    $genBranch.append(option);
                });

                if ($.fn.select2) {
                    $branch.trigger('change.select2');
                    $genBranch.trigger('change.select2');
                }

                resolve();
            },
            errorCallback: function () {
                resolve();
            }
        });
    });
}

function loadObDepartments() {
    return new Promise(function (resolve) {
        ajaxRequestSafe({
            method: 'GET',
            url: ROUTES.departments,
            data: {},
            successCallback: function (res) {
                const rows = res?.data || [];
                const $dept = $('#obDept');
                const $genDept = $('#obGenDept');

                $dept.empty().append('<option value="">All Department</option>');
                $genDept.empty().append('<option value="">All Department</option>');

                rows.forEach(function (row) {
                    const option = `<option value="${row.id}">${escapeHtml(row.name ?? '')}</option>`;
                    $dept.append(option);
                    $genDept.append(option);
                });

                if ($.fn.select2) {
                    $dept.trigger('change.select2');
                    $genDept.trigger('change.select2');
                }

                resolve();
            },
            errorCallback: function () {
                resolve();
            }
        });
    });
}

function getOtherBenefitsFilters() {
    const coverage = otherBenefitsCoverageDates(
        $('#obYear').val(),
        $('#obMonth').val(),
        $('#obCoverageType').val(),
        $('#obCutoff').val()
    );

    return {
        branch: $('#obBranch').val() || '',
        department: $('#obDept').val() || '',
        month: $('#obMonth').val() || '',
        year: $('#obYear').val() || '',
        type: $('#obType').val() || '',
        payroll_coverage_type: $('#obCoverageType').val() || 'cutoff',
        cutoff: $('#obCutoff').val() || '1',
        base_date_from: coverage.fromDate,
        base_date_to: coverage.toDate,
        on_hold: $('#obOnHold').is(':checked') ? 1 : 0
    };
}

function restoreOtherBenefitsFilterState() {
    let saved;

    try {
        saved = JSON.parse(window.localStorage.getItem(OTHER_BENEFITS_FILTER_STATE_KEY) || 'null');
    } catch (error) {
        return false;
    }

    if (!saved || typeof saved !== 'object') {
        return false;
    }

    const selectValues = {
        '#obBranch': saved.branch,
        '#obDept': saved.department,
        '#obMonth': saved.month,
        '#obYear': saved.year,
        '#obType': saved.type,
        '#obCoverageType': saved.coverageType
    };

    Object.entries(selectValues).forEach(function ([selector, value]) {
        const $select = $(selector);
        const hasOption = value !== undefined && value !== null && $select.find('option').filter(function () {
            return String(this.value) === String(value);
        }).length > 0;

        if (hasOption) {
            $select.val(value).trigger('change.select2');
        }
    });

    syncOtherBenefitsPeriodOptions('#obCutoff', '#obCoverageType');

    const $savedCutoff = $('#obCutoff');
    const hasSavedCutoff = saved.cutoff !== undefined && saved.cutoff !== null
        && $savedCutoff.find('option').filter(function () {
            return String(this.value) === String(saved.cutoff);
        }).length > 0;

    if (hasSavedCutoff) {
        $savedCutoff.val(saved.cutoff).trigger('change.select2');
    }

    if (saved.onHold !== undefined) {
        $('#obOnHold').prop('checked', saved.onHold === true || saved.onHold === 1 || saved.onHold === '1');
    }

    return true;
}

function saveOtherBenefitsFilterState() {
    try {
        window.localStorage.setItem(OTHER_BENEFITS_FILTER_STATE_KEY, JSON.stringify({
            branch: String($('#obBranch').val() || ''),
            department: String($('#obDept').val() || ''),
            month: String($('#obMonth').val() || ''),
            year: String($('#obYear').val() || ''),
            type: String($('#obType').val() || 'bonus'),
            coverageType: String($('#obCoverageType').val() || 'cutoff'),
            cutoff: String($('#obCutoff').val() || '1'),
            onHold: $('#obOnHold').is(':checked')
        }));
    } catch (error) {
        // Keep the page usable if browser storage is unavailable.
    }
}

function syncOtherBenefitsGenerateFilters() {
    $('#obGenBranch').val($('#obBranch').val()).trigger('change');
    $('#obGenDept').val($('#obDept').val()).trigger('change');
    $('#obGenMonth').val($('#obMonth').val()).trigger('change');
    $('#obGenYear').val($('#obYear').val()).trigger('change');
    $('#obGenType').val($('#obType').val()).trigger('change');
    $('#obGenCoverageType').val($('#obCoverageType').val()).trigger('change.select2');
    syncOtherBenefitsPeriodOptions('#obGenCutoff', '#obGenCoverageType');
    $('#obGenCutoff').val($('#obCutoff').val()).trigger('change.select2');
    syncOtherBenefitsPeriodOptions('#obGenCutoff', '#obGenCoverageType');
}

function syncOtherBenefitsPeriodOptions(periodSelector, scheduleSelector) {
    const $period = $(periodSelector);
    if (!$period.length) {
        return;
    }

    const isWeekly = String($(scheduleSelector).val() || 'cutoff') === 'weekly';
    const options = isWeekly ? WEEKLY_OTHER_BENEFIT_PERIODS : REGULAR_OTHER_BENEFIT_PERIODS;
    const currentValue = String($period.val() || '1');
    const selectedValue = options.some(option => option.value === currentValue)
        ? currentValue
        : '1';
    const optionSignature = options.map(option => `${option.value}:${option.label}`).join('|');

    if ($period.data('period-options') !== optionSignature) {
        $period.empty();
        options.forEach(function (option) {
            $('<option>', { value: option.value, text: option.label }).appendTo($period);
        });
        $period.data('period-options', optionSignature);
    }

    $period.val(selectedValue);
    if ($period.hasClass('select2-hidden-accessible')) {
        $period.trigger('change.select2');
    }
}

function otherBenefitsCoverageDates(yearValue, monthValue, scheduleValue, periodValue) {
    const year = parseInt(yearValue, 10);
    const month = parseInt(monthValue, 10);
    const period = parseInt(periodValue, 10) || 1;
    const schedule = String(scheduleValue || 'cutoff');

    if (!year || !month) {
        return { fromDate: '', toDate: '' };
    }

    const monthPadded = String(month).padStart(2, '0');
    const daysInMonth = new Date(year, month, 0).getDate();
    let startDay = 1;
    let endDay = daysInMonth;

    if (schedule === 'weekly') {
        startDay = ((Math.min(Math.max(period, 1), 5) - 1) * 7) + 1;
        endDay = Math.min(startDay + 6, daysInMonth);
        if (startDay > daysInMonth) {
            return { fromDate: '', toDate: '' };
        }
    } else if (period === 1) {
        endDay = 15;
    } else if (period === 2) {
        startDay = 16;
    }

    return {
        fromDate: `${year}-${monthPadded}-${String(startDay).padStart(2, '0')}`,
        toDate: `${year}-${monthPadded}-${String(endDay).padStart(2, '0')}`
    };
}

function autoLoadOtherBenefits() {
    clearTimeout(obLoadTimer);

    obLoadTimer = setTimeout(function () {
        saveOtherBenefitsFilterState();
        loadOtherBenefits();
    }, 180);
}

function normalizeOtherBenefitsColumns(columns) {
    const normalized = [];
    const seen = new Set();

    (columns || []).forEach(function (column) {
        const key = String(column?.key || '').trim();
        if (!key || seen.has(key)) {
            return;
        }

        seen.add(key);
        normalized.push(column);
    });

    return normalized;
}

function openOtherBenefitsGenerateModal(employeeId = '', employeeName = '') {
    syncOtherBenefitsGenerateFilters();

    $('#obGenerateEmployeeId').val(employeeId || '');
    $('#obBonusAmount').val('0.00');
    $('#obSalaryBenefitAmount').val('0.00');
    obAmountPreviewReady = !employeeId;
    $('#obWithTax').prop('checked', false);
    $('#obForRegular').prop('checked', true);
    $('#obForProbationary').prop('checked', false);
    $('#obBaseFull').prop('checked', true);
    syncOtherBenefitsTypeFields();

    if (employeeId) {
        $('#otherBenefitsGenerateModalTitle').text('Generate Benefits');
        $('#obSingleEmployeeWrap').show();
        $('#obSingleEmployeeName').text(employeeName || 'Employee');
        $('#obBatchScopeWrap').hide();
        $('#obStatusScopeWrap').hide();
    } else {
        $('#otherBenefitsGenerateModalTitle').text('Generate Other Benefits');
        $('#obSingleEmployeeWrap').hide();
        $('#obSingleEmployeeName').text('');
        $('#obBatchScopeWrap').show();
        $('#obStatusScopeWrap').show();
    }

    obGenerateModal?.show();
}

function syncOtherBenefitsTypeFields() {
    const type = String($('#obGenType').val() || 'bonus');
    const isBonus = type === 'bonus';
    const usesSalaryBase = type === '13th' || type === '14th';
    const isSingleEmployee = Boolean($('#obGenerateEmployeeId').val());

    $('#obBaseOnWrap').toggle(usesSalaryBase);
    $('#obBonusAmountWrap').toggle(isBonus);
    $('#obSalaryBenefitAmountWrap').toggle(usesSalaryBase && isSingleEmployee);

    const note = isBonus
        ? 'Enter the approved bonus amount per employee. The system will not add a salary amount to it.'
        : (usesSalaryBase && !isSingleEmployee
            ? 'Full or Half is calculated separately for each employee.'
            : '');
    $('#obBenefitCalculationNote').text(note).toggle(Boolean(note));

    if (usesSalaryBase && isSingleEmployee) {
        refreshOtherBenefitsAmountPreview();
    } else {
        obAmountPreviewRequest++;
        obAmountPreviewReady = true;
        $('#btnStoreOtherBenefits').prop('disabled', false);
    }
}

function refreshOtherBenefitsAmountPreview() {
    const type = String($('#obGenType').val() || 'bonus');
    const employeeId = $('#obGenerateEmployeeId').val() || '';
    if (!employeeId || !['13th', '14th'].includes(type)) {
        return;
    }

    const requestId = ++obAmountPreviewRequest;
    const payload = otherBenefitsGeneratePayload();
    delete payload.benefit_amount_override;
    obAmountPreviewReady = false;
    $('#obSalaryBenefitAmount').prop('disabled', true).val('');
    $('#btnStoreOtherBenefits').prop('disabled', true);
    $('#obBenefitCalculationNote').text('Calculating amount...').show();

    ajaxRequestSafe({
        method: 'GET',
        url: ROUTES.previewAmount,
        data: payload,
        successCallback: function (res) {
            if (requestId !== obAmountPreviewRequest) {
                return;
            }

            const amount = Number(res?.data?.amount);
            if (!Number.isFinite(amount)) {
                $('#obBenefitCalculationNote').text('Could not calculate the amount.').show();
                $('#obSalaryBenefitAmount').prop('disabled', false);
                obAmountPreviewReady = true;
                $('#btnStoreOtherBenefits').prop('disabled', false);
                return;
            }

            $('#obSalaryBenefitAmount').val(amount.toFixed(2)).prop('disabled', false);
            $('#obBenefitCalculationNote').text('').hide();
            obAmountPreviewReady = true;
            $('#btnStoreOtherBenefits').prop('disabled', false);
        },
        errorCallback: function (xhr) {
            if (requestId !== obAmountPreviewRequest) {
                return;
            }

            $('#obBenefitCalculationNote').text(xhr?.responseJSON?.message || 'Could not calculate the amount.').show();
            $('#obSalaryBenefitAmount').prop('disabled', false);
            obAmountPreviewReady = true;
            $('#btnStoreOtherBenefits').prop('disabled', false);
        }
    });
}

function otherBenefitsGeneratePayload() {
    const singleEmployeeId = $('#obGenerateEmployeeId').val() || '';
    const coverage = otherBenefitsCoverageDates(
        $('#obGenYear').val(),
        $('#obGenMonth').val(),
        $('#obGenCoverageType').val(),
        $('#obGenCutoff').val()
    );

    const payload = {
        employee_id: singleEmployeeId,
        branch: singleEmployeeId ? '' : ($('#obGenBranch').val() || ''),
        department: singleEmployeeId ? '' : ($('#obGenDept').val() || ''),
        month: $('#obGenMonth').val(),
        year: $('#obGenYear').val(),
        type: $('#obGenType').val(),
        payroll_coverage_type: $('#obGenCoverageType').val() || 'cutoff',
        cutoff: $('#obGenCutoff').val() || '1',
        base_date_from: coverage.fromDate,
        base_date_to: coverage.toDate,
        on_hold: $('#obOnHold').is(':checked') ? 1 : 0,
        generate_employee_id: singleEmployeeId,
        for_regular: singleEmployeeId ? 1 : ($('#obForRegular').is(':checked') ? 1 : 0),
        for_probationary: singleEmployeeId ? 0 : ($('#obForProbationary').is(':checked') ? 1 : 0),
        base_on: $('input[name="obBaseOn"]:checked').val() || 'full',
        bonus_enabled: $('#obGenType').val() === 'bonus' ? 1 : 0,
        bonus_amount: $('#obGenType').val() === 'bonus' ? ($('#obBonusAmount').val() || 0) : 0,
        with_tax: $('#obWithTax').is(':checked') ? 1 : 0
    };

    if (singleEmployeeId && ['13th', '14th'].includes(String($('#obGenType').val() || ''))) {
        payload.benefit_amount_override = $('#obSalaryBenefitAmount').val();
    }

    return payload;
}

function loadOtherBenefits() {
    ajaxRequestSafe({
        method: 'GET',
        url: ROUTES.load,
        data: getOtherBenefitsFilters(),
        successCallback: function (res) {
            const payload = res?.data || {};
            obColumns = normalizeOtherBenefitsColumns(payload.columns || []);
            obRows = payload.rows || [];
            renderOtherBenefitsTable(obColumns, obRows);
        },
        errorCallback: function (xhr) {
            renderOtherBenefitsTable([], []);
            showSwal('error', 'Error', xhr?.responseJSON?.message || 'Unable to load other benefits.');
        }
    });
}

function renderOtherBenefitsEmployeeCell(row, type) {
    const employeeName = String(row?.employee_name || '');

    if (type !== 'display') {
        return employeeName;
    }

    return `
        <button
            type="button"
            class="employee-pill btnOpenSingleGenerate"
            data-employee-id="${escapeHtml(row?.employee_id || '')}"
            data-employee-name="${escapeHtml(employeeName)}"
            ${!PERMISSIONS.create ? 'disabled' : ''}
        >
            ${escapeHtml(employeeName)}
        </button>
    `;
}

function renderOtherBenefitsAmountCell(text, type) {
    const valueText = String(text || '0.00');

    if (type !== 'display') {
        return valueText;
    }

    return `<span class="value-pill">${escapeHtml(valueText)}</span>`;
}

function buildOtherBenefitsTableColumns(columns) {
    const tableColumns = [
        {
            data: null,
            title: 'No.',
            className: 'col-no text-center',
            width: '70px',
            searchable: false,
            render: function (_, type, __, meta) {
                const rowNumber = meta.row + meta.settings._iDisplayStart + 1;
                return type === 'display' ? String(rowNumber) : rowNumber;
            }
        },
        {
            data: null,
            title: 'Name',
            className: 'col-name',
            width: '240px',
            render: function (_, type, row) {
                return renderOtherBenefitsEmployeeCell(row, type);
            }
        }
    ];

    (columns || []).forEach(function (column) {
        tableColumns.push({
            data: null,
            title: escapeHtml(column?.label || ''),
            className: 'col-amount text-end',
            width: '160px',
            render: function (_, type, row) {
                const cell = row?.cells?.[column.key];
                return renderOtherBenefitsAmountCell(cell?.text || '0.00', type);
            }
        });
    });

    tableColumns.push({
        data: null,
        title: 'Total',
        className: 'col-total text-end',
        width: '160px',
        render: function (_, type, row) {
            return renderOtherBenefitsAmountCell(row?.total_text || '0.00', type);
        }
    });

    return tableColumns;
}

function renderOtherBenefitsTable(columns, rows) {
    if (obDT) {
        obDT.destroy();
        obDT = null;
    }

    const $table = $('#obTable');
    $table.find('colgroup').remove();
    $table.children('thead').remove();
    $table.children('tbody').remove();
    $table.append('<thead></thead><tbody></tbody>');

    obDT = $('#obTable').DataTable({
        destroy: true,
        deferRender: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        pageLength: 10,
        dom: dtDom(),
        data: rows || [],
        columns: buildOtherBenefitsTableColumns(columns),
        language: { emptyTable: 'No employees found.' },
        drawCallback: function () {
            queueTableSync('obTable');
        },
        initComplete: function () {
            queueTableSync('obTable');
        }
    });

    if ($('#obSearch').val()) {
        obDT.search($('#obSearch').val()).draw();
    }

    obDT.columns.adjust().draw(false);
    adjustVisibleTables();
    queueTableSync('obTable');
}

function storeOtherBenefits() {
    const isEditableSalaryBenefit = Boolean($('#obGenerateEmployeeId').val())
        && ['13th', '14th'].includes(String($('#obGenType').val() || ''));
    if (isEditableSalaryBenefit && !obAmountPreviewReady) {
        return;
    }

    ajaxRequestSafe({
        method: 'POST',
        url: ROUTES.store,
        data: otherBenefitsGeneratePayload(),
        successCallback: function (res) {
            showSwal('success', 'Generated', res?.message || 'Other benefits generated.');
            obGenerateModal?.hide();

            $('#obMonth').val($('#obGenMonth').val()).trigger('change');
            $('#obYear').val($('#obGenYear').val()).trigger('change');
            $('#obType').val($('#obGenType').val()).trigger('change');
            $('#obCoverageType').val($('#obGenCoverageType').val()).trigger('change.select2');
            syncOtherBenefitsPeriodOptions('#obCutoff', '#obCoverageType');
            $('#obCutoff').val($('#obGenCutoff').val()).trigger('change.select2');

            saveOtherBenefitsFilterState();
            loadOtherBenefits();
        },
        errorCallback: function (xhr) {
            showSwal('error', 'Error', xhr?.responseJSON?.error || xhr?.responseJSON?.message || 'Generate failed.');
        }
    });
}

function obDownload(type) {
    const qs = new URLSearchParams(getOtherBenefitsFilters()).toString();
    const url = String(ROUTES.downloadBase || '').replace('TYPE', type) + '?' + qs;
    window.location.href = url;
}

function obPrint() {
    const qs = new URLSearchParams(getOtherBenefitsFilters()).toString();
    window.open(`${ROUTES.print}?${qs}`, '_blank');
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
    if (tableId === 'obTable') {
        return obDT;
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
