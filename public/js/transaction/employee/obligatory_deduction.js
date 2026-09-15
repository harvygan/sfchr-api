const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

if (window.location.pathname.includes('/transaction/employee/per_employee_deduction')) {
    const basePath = window.location.pathname.replace(/\/$/, '');

    ROUTES.personalOptions = ROUTES.personalOptions || `${basePath}/options`;
    ROUTES.personalList = ROUTES.personalList || `${basePath}/list`;
    ROUTES.personalSave = ROUTES.personalSave || `${basePath}/save`;
    ROUTES.personalDeactivate = ROUTES.personalDeactivate || `${basePath}/__ID__/deactivate`;
}

let obligDT = null;
let addDT = null;
let exemptDT = null;
let personalDT = null;
let currentColumns = [];
let currentAdditionalColumns = [];
let currentExemptionColumns = [];
let additionalModal = null;
let exemptionModal = null;
let personalDeductionModal = null;
let personalEmployeeModal = null;
let personalEmployeeTable = null;
let personalEmployeeRowsCache = [];

const TABLE_IDS = ['obligTable', 'additionalTable', 'exemptionTable', 'personalDeductionTable'];
const stickySyncFrames = {};

function ajaxRequestCompat(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
    }

    return $.ajax({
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

function setStatus(message, type = 'idle') {
    const $status = $('#odStatus');
    $status.text(message);

    if (type === 'loading') {
        $status.css('color', '#2563eb');
    } else if (type === 'success') {
        $status.css('color', '#16a34a');
    } else if (type === 'error') {
        $status.css('color', '#dc2626');
    } else {
        $status.css('color', '#64748b');
    }
}

function money(value) {
    const number = Number(String(value ?? 0).replace(/,/g, ''));
    const finalValue = Number.isNaN(number) ? 0 : number;

    return finalValue.toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function toNumber(value) {
    const number = Number(String(value ?? 0).replace(/,/g, ''));
    return Number.isNaN(number) ? 0 : number;
}

const PERSONAL_PERIOD_OPTIONS = {
    regular: [
        { value: '1', label: '15th of the Month' },
        { value: '2', label: '30th of the Month' },
        { value: '3', label: '15th & 30th of the Month' }
    ],
    weekly: [
        { value: '1', label: '1st Week' },
        { value: '2', label: '2nd Week' },
        { value: '3', label: '3rd Week' },
        { value: '4', label: '4th Week' },
        { value: '5', label: '5th Week' }
    ]
};

function syncPersonalPeriodOptions(selector, scheduleType, selectedValue = null, includeAll = false) {
    const $period = $(selector);
    if (!$period.length) {
        return;
    }

    const type = scheduleType === 'weekly' ? 'weekly' : 'regular';
    const options = PERSONAL_PERIOD_OPTIONS[type] || PERSONAL_PERIOD_OPTIONS.regular;
    const previousValue = selectedValue === null ? $period.val() : String(selectedValue);
    const fallbackValue = includeAll ? '' : (type === 'weekly' ? '1' : '3');

    $period.empty();
    if (includeAll) {
        $period.append('<option value="">All Post Periods</option>');
    }

    options.forEach(function (option) {
        $period.append(`<option value="${option.value}">${escapeHtml(option.label)}</option>`);
    });

    const nextValue = options.some(option => option.value === previousValue)
        ? previousValue
        : fallbackValue;

    $period.val(nextValue);
    if ($.fn.select2) {
        $period.trigger('change.select2');
    }
}

function obligatoryScheduleData(scheduleTypeSelector = '#filterScheduleType', periodSelector = '#filterPeriod') {
    return {
        schedule_type: $(scheduleTypeSelector).val() || 'regular',
        period: $(periodSelector).val() || '1'
    };
}

function escapeHtml(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function dtDom() {
    return "<'dt-scroll'tr>";
}

function buildMainHead(columns) {
    let html = `
      <tr id="obligHeadRow">
        <th class="col-no text-center">No.</th>
        <th class="col-name">Name</th>
        <th class="col-bs text-center">BS</th>
    `;

    columns.forEach(function (col) {
        html += `<th class="col-dynamic text-center">${escapeHtml(col.code ?? '')}</th>`;
    });

    html += `</tr>`;
    $('#obligHeadRow').replaceWith(html);
}

function exemptionLabel(column) {
    return column?.code || column?.name || 'Contribution';
}

function uniqueExemptionColumns(columns) {
    const seen = {};
    const mainColumns = (currentColumns || []).reduce(function (map, column) {
        map[String(column?.id)] = column;
        return map;
    }, {});
    const sourceColumns = columns && columns.length ? columns : currentColumns;

    return (sourceColumns || []).map(function (column) {
        // Keep the modal tied to the same dynamic column metadata as the
        // obligatory table, even if an older cached response omits the key.
        return {
            ...(mainColumns[String(column?.id)] || {}),
            ...column
        };
    }).filter(function (column) {
        const id = String(column?.id ?? '');
        if (!id || seen[id]) {
            return false;
        }

        seen[id] = true;
        return true;
    });
}

function buildExemptionHead(columns) {
    let html = `
      <tr id="exemptionHeadRow">
        <th class="col-no text-center">No.</th>
        <th class="col-name">Name</th>
        <th class="col-bs text-center">BS</th>
    `;

    columns.forEach(function (column) {
        html += `<th class="col-dynamic text-center">${escapeHtml(column.code ?? '')}</th>`;
    });

    html += `</tr>`;
    if ($('#exemptionHeadRow').length) {
        $('#exemptionHeadRow').replaceWith(html);
    } else {
        $('#exemptionTable thead').html(html);
    }
}

function buildAdditionalHead(columns) {
    let html = `
      <tr id="additionalHeadRow">
        <th class="col-no text-center">No.</th>
        <th class="col-name">Name</th>
    `;

    columns.forEach(function (col) {
        html += `<th class="col-dynamic text-center">${escapeHtml(col.code ?? '')}</th>`;
    });

    html += `</tr>`;
    $('#additionalHeadRow').replaceWith(html);
}

function rowContributionIsExempt(row, contribution) {
    const value = row?.[`${contribution}_exempt`];

    return value === true || value === 1 || String(value ?? '') === '1';
}

function makeExemptionCheckbox(row, contribution, label) {
    const disabled = PERMISSIONS.edit ? '' : 'disabled';
    const checked = rowContributionIsExempt(row, contribution) ? 'checked' : '';

    return `
      <input
        type="checkbox"
        class="form-check-input obligatory-exemption"
        data-employee-id="${row.employee_id}"
        data-contribution="${contribution}"
        aria-label="Exempt ${escapeHtml(row.employee_name ?? '')} from ${label} contribution"
        title="Skip automatic ${label} contribution; additional amount still applies"
        ${checked}
        ${disabled}
      >
    `;
}

function initMainTable() {
    if (!$('#obligTable').length) {
        return;
    }

    if ($.fn.DataTable.isDataTable('#obligTable')) {
        $('#obligTable').DataTable().destroy();
    }

    $('#obligTable tbody').empty();
    obligDT = null;

    obligDT = $('#obligTable').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom(),
        language: {
            emptyTable: 'No obligatory deduction records found.'
        },
        columnDefs: [
            { targets: [0], className: 'text-center' },
            { targets: '_all', defaultContent: '' }
        ],
        drawCallback: function () {
            queueTableSync('obligTable');
        },
        initComplete: function () {
            queueTableSync('obligTable');
        }
    });
}

function initAdditionalTable() {
    if (!$('#additionalTable').length) {
        return;
    }

    if ($.fn.DataTable.isDataTable('#additionalTable')) {
        $('#additionalTable').DataTable().destroy();
    }

    $('#additionalTable tbody').empty();
    addDT = null;

    addDT = $('#additionalTable').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom(),
        language: {
            emptyTable: 'No additional entries found.'
        },
        columnDefs: [
            { targets: [0], className: 'text-center' },
            { targets: '_all', defaultContent: '' }
        ],
        drawCallback: function () {
            queueTableSync('additionalTable');
        },
        initComplete: function () {
            queueTableSync('additionalTable');
        }
    });
}

function initPersonalTable() {
    if (!$('#personalDeductionTable').length) {
        return;
    }

    if ($.fn.DataTable.isDataTable('#personalDeductionTable')) {
        $('#personalDeductionTable').DataTable().destroy();
    }

    personalDT = $('#personalDeductionTable').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom(),
        language: {
            emptyTable: 'No per-employee deductions found.'
        },
        columnDefs: [
            { targets: [3, 9], className: 'text-end' },
            { targets: [10, 13], className: 'text-center' },
            { targets: '_all', defaultContent: '' }
        ],
        drawCallback: function () {
            queueTableSync('personalDeductionTable');
        },
        initComplete: function () {
            queueTableSync('personalDeductionTable');
        }
    });
}

function initPersonalEmployeeTable() {
    if (!$('#personalEmployeeTable').length) {
        return;
    }

    if ($.fn.DataTable.isDataTable('#personalEmployeeTable')) {
        $('#personalEmployeeTable').DataTable().destroy();
    }

    personalEmployeeTable = $('#personalEmployeeTable').DataTable({
        processing: false,
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        language: {
            emptyTable: 'No employees found.'
        },
        columnDefs: [
            { targets: -1, orderable: false, searchable: false, className: 'text-center' },
            { targets: '_all', defaultContent: '' }
        ]
    });
}

function initExemptionTable() {
    if (!$('#exemptionTable').length) {
        return;
    }

    if ($.fn.DataTable.isDataTable('#exemptionTable')) {
        $('#exemptionTable').DataTable().destroy();
    }

    $('#exemptionTable tbody').empty();
    exemptDT = null;

    exemptDT = $('#exemptionTable').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom(),
        language: {
            emptyTable: 'No employees or contributions found for this period.'
        },
        columnDefs: [
            { targets: [0], className: 'text-center' },
            { targets: '_all', defaultContent: '' }
        ],
        drawCallback: function () {
            queueTableSync('exemptionTable');
        },
        initComplete: function () {
            queueTableSync('exemptionTable');
        }
    });
}

function initSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const s2Base = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    $('#filterBranch').select2({
        ...s2Base,
        placeholder: 'All Branch',
        allowClear: true
    });

    $('#filterDepartment').select2({
        ...s2Base,
        placeholder: 'All Department',
        allowClear: true
    });

    syncPersonalPeriodOptions(
        '#filterPeriod',
        $('#filterScheduleType').val() || 'regular',
        $('#filterPeriod').val(),
        false
    );

    $('#filterScheduleType, #filterPeriod').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity
    });

    // The modal uses the same period options as the main table. Copy them
    // before Select2 initializes so the modal control is never empty/native.
    syncExemptionFilters();
    $('#exemptionBranch').select2({
        ...s2Base,
        placeholder: 'All Branch',
        allowClear: true,
        dropdownParent: $('#exemptionModal').length ? $('#exemptionModal') : $(document.body)
    });

    $('#exemptionDepartment').select2({
        ...s2Base,
        placeholder: 'All Department',
        allowClear: true,
        dropdownParent: $('#exemptionModal').length ? $('#exemptionModal') : $(document.body)
    });

    $('#exemptionScheduleType').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity,
        dropdownParent: $('#exemptionModal').length ? $('#exemptionModal') : $(document.body)
    });

    $('#exemptionPeriod').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity,
        dropdownParent: $('#exemptionModal').length ? $('#exemptionModal') : $(document.body)
    });

    syncPersonalPeriodOptions(
        '#personalPeriodFilter',
        $('#personalScheduleTypeFilter').val() || 'regular',
        $('#personalPeriodFilter').val(),
        true
    );
    syncPersonalPeriodOptions(
        '#personalPeriod',
        $('#personalScheduleType').val() || 'regular',
        $('#personalPeriod').val(),
        false
    );

    $('#personalStatusFilter, #personalModeFilter, #personalScheduleTypeFilter, #personalPeriodFilter').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity
    });

    $('#personalEmployeeBranchFilter, #personalEmployeeDepartmentFilter').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity,
        dropdownParent: $('#personalEmployeeModal').length ? $('#personalEmployeeModal') : $(document.body)
    });

    $('#personalDeductionType, #personalMode, #personalScheduleType, #personalPeriod, #personalStatus').select2({
        ...s2Base,
        dropdownParent: $('#personalDeductionModal').length ? $('#personalDeductionModal') : $(document.body)
    });
}

function loadBranches() {
    if (!ROUTES.branches || !$('#filterBranch').length) {
        return;
    }

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.branches,
        data: {},
        successCallback: function (res) {
            const rows = res.data || [];
            const $branch = $('#filterBranch');
            const current = $branch.val();

            $branch.empty().append('<option value="">All Branch</option>');

            rows.forEach(function (row) {
                $branch.append(`<option value="${row.id}">${escapeHtml(row.name)}</option>`);
            });

            if (current && $branch.find(`option[value="${current}"]`).length) {
                $branch.val(current);
            } else {
                $branch.val('');
            }

            if ($.fn.select2) {
                $branch.trigger('change.select2');
            }

            loadDepartments($branch.val(), function () {
                autoUpdateAndLoad();
            });
        },
        errorCallback: function () {
            $('#filterBranch').html('<option value="">All Branch</option>');
            if ($.fn.select2) {
                $('#filterBranch').trigger('change.select2');
            }
        }
    });
}

function loadDepartments(branchId, callback = null) {
    if (!ROUTES.departments || !$('#filterDepartment').length) {
        if (typeof callback === 'function') {
            callback();
        }
        return;
    }

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.departments,
        data: {
            branch_id: branchId || ''
        },
        successCallback: function (res) {
            const rows = res.data || [];
            const $department = $('#filterDepartment');
            const current = $department.val();

            $department.empty().append('<option value="">All Department</option>');

            rows.forEach(function (row) {
                $department.append(`<option value="${row.id}">${escapeHtml(row.name)}</option>`);
            });

            if (current && $department.find(`option[value="${current}"]`).length) {
                $department.val(current);
            } else {
                $department.val('');
            }

            if ($.fn.select2) {
                $department.trigger('change.select2');
            }

            if (typeof callback === 'function') {
                callback();
            }
        },
        errorCallback: function () {
            $('#filterDepartment').html('<option value="">All Department</option>');
            if ($.fn.select2) {
                $('#filterDepartment').trigger('change.select2');
            }

            if (typeof callback === 'function') {
                callback();
            }
        }
    });
}

function loadExemptionDepartments(branchId, callback = null) {
    const $department = $('#exemptionDepartment');

    if (!ROUTES.departments || !$department.length) {
        if (typeof callback === 'function') {
            callback();
        }
        return;
    }

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.departments,
        data: {
            branch_id: branchId || ''
        },
        successCallback: function (res) {
            const rows = res.data || [];

            $department.empty().append('<option value="">All Department</option>');

            rows.forEach(function (row) {
                $department.append(`<option value="${row.id}">${escapeHtml(row.name)}</option>`);
            });

            $department.val('');

            if ($.fn.select2) {
                $department.trigger('change.select2');
            }

            if (typeof callback === 'function') {
                callback();
            }
        },
        errorCallback: function () {
            $department.html('<option value="">All Department</option>').val('');

            if ($.fn.select2) {
                $department.trigger('change.select2');
            }

            if (typeof callback === 'function') {
                callback();
            }
        }
    });
}

function autoUpdateAndLoad(afterLoad = null) {
    if (!ROUTES.update || !$('#obligTable').length) {
        loadObligatory(afterLoad);
        return;
    }

    if (!PERMISSIONS.edit) {
        loadObligatory(afterLoad);
        return;
    }

    setStatus('Updating…', 'loading');

    ajaxRequestCompat({
        method: 'POST',
        url: ROUTES.update,
        data: {
            branch_id: $('#filterBranch').val(),
            department_id: $('#filterDepartment').val(),
            ...obligatoryScheduleData(),
            _token: CSRF
        },
        successCallback: function () {
            loadObligatory(afterLoad);
        },
        errorCallback: function (xhr) {
            $('#obligTable .obligatory-exemption, #exemptionTable .obligatory-exemption').prop('disabled', false);
            setStatus('Update failed', 'error');

            Swal.fire({
                icon: 'error',
                title: 'Failed',
                text: xhr?.responseJSON?.message || 'Unable to update obligatory deductions.'
            });
        }
    });
}

function loadObligatory(afterLoad = null) {
    if (!ROUTES.list || !$('#obligTable').length) {
        return;
    }

    setStatus('Loading…', 'loading');

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.list,
        data: {
            branch_id: $('#filterBranch').val(),
            department_id: $('#filterDepartment').val(),
            ...obligatoryScheduleData()
        },
        successCallback: function (res) {
            currentColumns = res.columns || [];
            buildMainHead(currentColumns);
            initMainTable();
            renderObligatory(res.data || []);
            setStatus('Loaded', 'success');
            if (typeof afterLoad === 'function') {
                afterLoad();
            }
        },
        errorCallback: function () {
            buildMainHead([]);
            initMainTable();
            renderObligatory([]);
            setStatus('Failed to load', 'error');
            if (typeof afterLoad === 'function') {
                afterLoad();
            }
        }
    });
}

function syncExemptionSelect(sourceSelector, targetSelector) {
    const $source = $(sourceSelector);
    const $target = $(targetSelector);

    if (!$source.length || !$target.length) {
        return;
    }

    // Build clean option HTML from the source (strips any Select2-added data-select2-id
    // attributes so they don't corrupt the target's own Select2 instance).
    const cleanOptions = $source.find('option').map(function () {
        const selected = this.selected ? ' selected' : '';
        return `<option value="${escapeHtml(this.value)}"${selected}>${escapeHtml(this.text)}</option>`;
    }).get().join('');

    const currentOptions = $target.find('option').map(function () {
        return `<option value="${escapeHtml(this.value)}">${escapeHtml(this.text)}</option>`;
    }).get().join('');

    if (cleanOptions.replace(/\s*selected/g, '') !== currentOptions.replace(/\s*selected/g, '')) {
        $target.html(cleanOptions);
    }

    $target.val($source.val());

    if ($.fn.select2 && $target.hasClass('select2-hidden-accessible')) {
        $target.trigger('change.select2');
    }
}

function syncExemptionFilters() {
    // The modal has the same filter choices as the main obligatory table.
    syncExemptionSelect('#filterBranch', '#exemptionBranch');
    syncExemptionSelect('#filterDepartment', '#exemptionDepartment');
    const scheduleType = $('#filterScheduleType').val() || 'regular';
    $('#exemptionScheduleType').val(scheduleType).trigger('change.select2');
    syncPersonalPeriodOptions('#exemptionPeriod', scheduleType, $('#filterPeriod').val(), false);
}

function syncExemptionPeriod() {
    syncPersonalPeriodOptions(
        '#exemptionPeriod',
        $('#exemptionScheduleType').val() || 'regular',
        $('#exemptionPeriod').val(),
        false
    );
}

function refreshOpenExemptionModal() {
    if ($('#exemptionModal').hasClass('show')) {
        syncExemptionFilters();
        loadExemptions();
    }
}

function renderObligatory(rows) {
    if (!obligDT) {
        return;
    }

    obligDT.clear();

    rows.forEach(function (row) {
        const line = [
            row.no ?? '',
            escapeHtml(row.employee_name ?? ''),
            `<div class="od-money">${money(row.bs ?? 0)}</div>`
        ];

        currentColumns.forEach(function (col) {
            line.push(`<div class="od-money">${money((row.values || {})[col.id] ?? 0)}</div>`);
        });

        obligDT.row.add(line);
    });

    obligDT.draw(false);
    obligDT.columns.adjust().draw(false);

    if ($('#odSearch').val()) {
        obligDT.search($('#odSearch').val()).draw();
    }

    queueTableSync('obligTable');
}

function loadExemptions() {
    if (!ROUTES.list || !$('#exemptionTable').length) {
        return;
    }

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.list,
        data: {
            branch_id: $('#exemptionBranch').val(),
            department_id: $('#exemptionDepartment').val(),
            schedule_type: $('#exemptionScheduleType').val() || 'regular',
            period: $('#exemptionPeriod').val() || $('#filterPeriod').val()
        },
        successCallback: function (res) {
            if ($.fn.DataTable.isDataTable('#exemptionTable')) {
                $('#exemptionTable').DataTable().destroy();
                $('#exemptionTable tbody').empty();
                exemptDT = null;
            }
            currentExemptionColumns = uniqueExemptionColumns(res.columns || []);
            buildExemptionHead(currentExemptionColumns);
            initExemptionTable();
            renderExemptions(res.data || []);
        },
        errorCallback: function () {
            if ($.fn.DataTable.isDataTable('#exemptionTable')) {
                $('#exemptionTable').DataTable().destroy();
                $('#exemptionTable tbody').empty();
                exemptDT = null;
            }
            currentExemptionColumns = [];
            buildExemptionHead([]);
            initExemptionTable();
            renderExemptions([]);
        }
    });
}

function renderExemptions(rows) {
    if (!exemptDT) {
        return;
    }

    exemptDT.clear();

    rows.forEach(function (row) {
        const line = [
            row.no ?? '',
            escapeHtml(row.employee_name ?? ''),
            `<div class="od-money">${money(row.bs ?? 0)}</div>`
        ];

        currentExemptionColumns.forEach(function (column) {
            const key = column.exemption_key;
            line.push(key
                ? makeExemptionCheckbox(row, key, exemptionLabel(column))
                : `<div class="od-money">${money((row.values || {})[column.id] ?? 0)}</div>`);
        });

        exemptDT.row.add(line);
    });

    exemptDT.draw(false);
    exemptDT.columns.adjust().draw(false);

    if ($('#exemptionSearch').val()) {
        exemptDT.search($('#exemptionSearch').val()).draw();
    }

    queueTableSync('exemptionTable');
}

function loadAdditional() {
    if (!ROUTES.additionalList || !$('#additionalTable').length) {
        return;
    }

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.additionalList,
        data: {
            branch_id: $('#filterBranch').val(),
            department_id: $('#filterDepartment').val(),
            ...obligatoryScheduleData()
        },
        successCallback: function (res) {
            currentAdditionalColumns = res.columns || [];
            buildAdditionalHead(currentAdditionalColumns);
            initAdditionalTable();
            renderAdditional(res.data || []);
        },
        errorCallback: function () {
            buildAdditionalHead([]);
            initAdditionalTable();
            renderAdditional([]);
        }
    });
}

function makeAdditionalInput(employeeId, deductionId, value) {
    const readonly = PERMISSIONS.edit ? '' : 'readonly';

    return `
      <input
        type="number"
        step="0.01"
        min="0"
        class="form-control form-control-sm od-input additional-field"
        data-emp-id="${employeeId}"
        data-deduction-id="${deductionId}"
        value="${toNumber(value)}"
        ${readonly}
      >
    `;
}

function renderAdditional(rows) {
    if (!addDT) {
        return;
    }

    addDT.clear();

    rows.forEach(function (row) {
        const line = [
            row.no ?? '',
            escapeHtml(row.employee_name ?? '')
        ];

        currentAdditionalColumns.forEach(function (col) {
            line.push(
                makeAdditionalInput(
                    row.employee_id,
                    col.id,
                    (row.values || {})[col.id] ?? 0
                )
            );
        });

        addDT.row.add(line);
    });

    addDT.draw(false);
    addDT.columns.adjust().draw(false);

    if ($('#additionalSearch').val()) {
        addDT.search($('#additionalSearch').val()).draw();
    }

    queueTableSync('additionalTable');
}

function loadPersonalOptions(callback = null) {
    if (!ROUTES.personalOptions || !$('#personalEmployee').length || !$('#personalDeductionType').length) {
        if (typeof callback === 'function') {
            callback();
        }
        return;
    }

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.personalOptions,
        data: {},
        successCallback: function (res) {
            const $deduction = $('#personalDeductionType');

            personalEmployeeRowsCache = res.employees || [];
            populatePersonalEmployeeFilters(personalEmployeeRowsCache);
            renderPersonalEmployeeRows(personalEmployeeRowsCache);

            $deduction.empty().append('<option value="">Select Deduction</option>');
            (res.deductions || []).forEach(function (row) {
                $deduction.append(`<option value="${row.id}">${escapeHtml(row.text)}</option>`);
            });

            if ($.fn.select2) {
                $deduction.trigger('change.select2');
            }

            if (typeof callback === 'function') {
                callback();
            }
        }
    });
}

function populatePersonalEmployeeFilters(rows) {
    const branchValues = new Map();
    const departmentValues = new Map();

    rows.forEach(function (row) {
        const branchId = String(row.branch_id ?? '');
        const departmentId = String(row.department_id ?? '');

        if (branchId && !branchValues.has(branchId)) {
            branchValues.set(branchId, row.branch || branchId);
        }
        if (departmentId && !departmentValues.has(departmentId)) {
            departmentValues.set(departmentId, row.department || departmentId);
        }
    });

    const $branch = $('#personalEmployeeBranchFilter');
    const $department = $('#personalEmployeeDepartmentFilter');
    const currentBranch = $branch.val() || '';
    const currentDepartment = $department.val() || '';

    $branch.empty().append('<option value="">All Branch</option>');
    [...branchValues.entries()]
        .sort((a, b) => String(a[1]).localeCompare(String(b[1])))
        .forEach(([id, name]) => {
            $branch.append(`<option value="${escapeHtml(id)}">${escapeHtml(name)}</option>`);
        });

    $department.empty().append('<option value="">All Department</option>');
    [...departmentValues.entries()]
        .sort((a, b) => String(a[1]).localeCompare(String(b[1])))
        .forEach(([id, name]) => {
            $department.append(`<option value="${escapeHtml(id)}">${escapeHtml(name)}</option>`);
        });

    $branch.val($branch.find(`option[value="${currentBranch}"]`).length ? currentBranch : '');
    $department.val($department.find(`option[value="${currentDepartment}"]`).length ? currentDepartment : '');

    if ($.fn.select2) {
        $branch.trigger('change.select2');
        $department.trigger('change.select2');
    }
}

function renderPersonalEmployeeRows(rows = []) {
    if (!personalEmployeeTable) {
        return;
    }

    const branchFilter = String($('#personalEmployeeBranchFilter').val() || '');
    const departmentFilter = String($('#personalEmployeeDepartmentFilter').val() || '');

    personalEmployeeTable.clear();

    rows
        .filter(function (row) {
            if (branchFilter && String(row.branch_id ?? '') !== branchFilter) return false;
            if (departmentFilter && String(row.department_id ?? '') !== departmentFilter) return false;
            return true;
        })
        .forEach(function (row, index) {
            const id = row.id ?? '';
            const name = row.employee_name || row.text || '';

            personalEmployeeTable.row.add([
                index + 1,
                escapeHtml(row.code || ''),
                escapeHtml(name),
                escapeHtml(row.designation || ''),
                escapeHtml(row.department || ''),
                escapeHtml(row.branch || ''),
                `<button type="button" class="btn btn-sm btn-outline-primary fw-semibold btn-pick-personal-employee" data-id="${escapeHtml(id)}" data-name="${escapeHtml(name)}">Select</button>`
            ]);
        });

    personalEmployeeTable.draw(false);
    personalEmployeeTable.columns.adjust().draw(false);
}

function openPersonalEmployeePicker() {
    if (!personalEmployeeModal) {
        return;
    }

    $('#personalEmployeeSearch').val('');
    $('#personalEmployeeBranchFilter').val('').trigger('change.select2');
    $('#personalEmployeeDepartmentFilter').val('').trigger('change.select2');
    personalEmployeeTable.search('').draw();
    renderPersonalEmployeeRows(personalEmployeeRowsCache);
    personalEmployeeModal.show();
}

function loadPersonalDeductions() {
    if (!ROUTES.personalList || !$('#personalDeductionTable').length) {
        return;
    }

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.personalList,
        data: {
            status: $('#personalStatusFilter').val(),
            deduction_mode: $('#personalModeFilter').val(),
            schedule_type: $('#personalScheduleTypeFilter').val(),
            period: $('#personalPeriodFilter').val()
        },
        successCallback: function (res) {
            renderPersonalDeductions(res.data || []);
        },
        errorCallback: function () {
            renderPersonalDeductions([]);
        }
    });
}

function renderPersonalDeductions(rows) {
    if (!personalDT) {
        return;
    }

    personalDT.clear();

    rows.forEach(function (row) {
        const status = String(row.status || 'active');
        const badgeClass = status === 'active' ? 'bg-success' : (status === 'completed' ? 'bg-primary' : 'bg-secondary');
        const actions = PERMISSIONS.edit
            ? `
                <button type="button" class="btn btn-outline-success btn-sm btn-personal-edit" data-row='${escapeHtml(JSON.stringify(row))}'>
                    <i class="bi bi-pencil-square"></i>
                </button>
                <button type="button" class="btn btn-outline-danger btn-sm btn-personal-deactivate" data-id="${row.id}">
                    <i class="bi bi-trash"></i>
                </button>
            `
            : '';

        personalDT.row.add([
            escapeHtml(row.employee_code || row.employee_id || ''),
            escapeHtml(row.employee_name || ''),
            escapeHtml(row.deduction_name || ''),
            `<div class="od-money">${money(row.amount || 0)}</div>`,
            escapeHtml(row.deduction_mode_label || ''),
            escapeHtml(row.schedule_type_label || ''),
            escapeHtml(row.period_label || ''),
            escapeHtml(row.start_date || ''),
            escapeHtml(row.end_date || ''),
            `<div class="od-money">${money(row.remaining_balance || 0)}</div>`,
            escapeHtml(row.remaining_payments ?? ''),
            `<span class="badge ${badgeClass}">${escapeHtml(status)}</span>`,
            escapeHtml(row.remarks || ''),
            `<div class="d-flex justify-content-center gap-1">${actions}</div>`
        ]);
    });

    personalDT.draw(false);
    personalDT.columns.adjust().draw(false);

    if ($('#personalSearch').val()) {
        personalDT.search($('#personalSearch').val()).draw();
    }

    queueTableSync('personalDeductionTable');
}

function resetPersonalForm() {
    $('#personalDeductionId').val('');
    $('#personalEmployee').val('');
    $('#personalEmployeeName').val('');
    $('#personalDeductionType').val('').trigger('change');
    $('#personalAmount').val('');
    $('#personalMode').val('every_cutoff').trigger('change');
    $('#personalScheduleType').val('regular').trigger('change');
    syncPersonalPeriodOptions('#personalPeriod', 'regular', '3', false);
    $('#personalStartDate').val('');
    $('#personalEndDate').val('');
    $('#personalNumberOfPayments').val('');
    $('#personalStatus').val('active').trigger('change');
    $('#personalRemarks').val('');
}

function fillPersonalForm(row) {
    $('#personalDeductionId').val(row.id || '');
    $('#personalEmployee').val(row.employee_id || '');
    $('#personalEmployeeName').val(row.employee_name || '');
    $('#personalDeductionType').val(row.deduction_id || '').trigger('change');
    $('#personalAmount').val(row.amount || 0);
    $('#personalMode').val(row.deduction_mode || 'every_cutoff').trigger('change');
    const storedPeriod = Number(row.stored_period || 0);
    const scheduleType = row.schedule_type || (storedPeriod >= 4 ? 'weekly' : 'regular');
    $('#personalScheduleType').val(scheduleType).trigger('change');
    syncPersonalPeriodOptions('#personalPeriod', scheduleType, row.post_period || row.period || '3', false);
    $('#personalStartDate').val(row.start_date || '');
    $('#personalEndDate').val(row.end_date || '');
    $('#personalNumberOfPayments').val(row.number_of_payments || '');
    $('#personalStatus').val(row.status || 'active').trigger('change');
    $('#personalRemarks').val(row.remarks || '');
}

function savePersonalDeduction() {
    if (!PERMISSIONS.edit) {
        return;
    }

    if (!ROUTES.personalSave) {
        Swal.fire({
            icon: 'error',
            title: 'Missing Route',
            text: 'Per-employee deduction save route is not configured. Please clear cache and reload.'
        });
        return;
    }

    ajaxRequestCompat({
        method: 'POST',
        url: ROUTES.personalSave,
        data: {
            id: $('#personalDeductionId').val(),
            employee_id: $('#personalEmployee').val(),
            deduction_id: $('#personalDeductionType').val(),
            amount: $('#personalAmount').val(),
            deduction_mode: $('#personalMode').val(),
            schedule_type: $('#personalScheduleType').val(),
            period: $('#personalPeriod').val(),
            start_date: $('#personalStartDate').val(),
            end_date: $('#personalEndDate').val(),
            number_of_payments: $('#personalNumberOfPayments').val(),
            status: $('#personalStatus').val(),
            remarks: $('#personalRemarks').val(),
            _token: CSRF
        },
        successCallback: function (res) {
            Swal.fire({
                icon: 'success',
                title: 'Saved!',
                text: res.message || 'Per-employee deduction saved.',
                timer: 1400,
                showConfirmButton: false
            });

            if (personalDeductionModal) {
                personalDeductionModal.hide();
            }

            loadPersonalDeductions();
        },
        errorCallback: function (xhr) {
            Swal.fire({
                icon: 'error',
                title: 'Failed',
                text: xhr?.responseJSON?.message || 'Unable to save per-employee deduction.'
            });
        }
    });
}

function deactivatePersonalDeduction(id) {
    if (!PERMISSIONS.edit || !id || !ROUTES.personalDeactivate) {
        return;
    }

    Swal.fire({
        icon: 'warning',
        title: 'Deactivate deduction?',
        text: 'This deduction will no longer be included in payroll.',
        showCancelButton: true,
        confirmButtonText: 'Deactivate'
    }).then(function (result) {
        if (!result.isConfirmed) {
            return;
        }

        ajaxRequestCompat({
            method: 'POST',
            url: ROUTES.personalDeactivate.replace('__ID__', id),
            data: {
                _token: CSRF
            },
            successCallback: function (res) {
                Swal.fire({
                    icon: 'success',
                    title: 'Updated!',
                    text: res.message || 'Deduction deactivated.',
                    timer: 1200,
                    showConfirmButton: false
                });
                loadPersonalDeductions();
            },
            errorCallback: function (xhr) {
                Swal.fire({
                    icon: 'error',
                    title: 'Failed',
                    text: xhr?.responseJSON?.message || 'Unable to deactivate deduction.'
                });
            }
        });
    });
}

function saveAdditional() {
    if (!PERMISSIONS.edit || !ROUTES.additionalSave) {
        return;
    }

    const payload = [];

    $('#additionalTable tbody tr').each(function () {
        const $inputs = $(this).find('.additional-field');
        if (!$inputs.length) return;

        const employeeId = $inputs.first().data('emp-id');
        const row = {
            employee_id: employeeId,
            values: {}
        };

        $inputs.each(function () {
            const deductionId = $(this).data('deduction-id');
            row.values[deductionId] = toNumber($(this).val());
        });

        payload.push(row);
    });

    ajaxRequestCompat({
        method: 'POST',
        url: ROUTES.additionalSave,
        data: {
            ...obligatoryScheduleData(),
            items: payload,
            _token: CSRF
        },
        successCallback: function (res) {
            Swal.fire({
                icon: 'success',
                title: 'Saved!',
                text: res.message || 'Additional deduction saved.',
                timer: 1500,
                showConfirmButton: false
            });

            if (additionalModal) {
                additionalModal.hide();
            }

            autoUpdateAndLoad();
        },
        errorCallback: function (xhr) {
            Swal.fire({
                icon: 'error',
                title: 'Failed',
                text: xhr?.responseJSON?.message || 'Unable to save additional deduction.'
            });
        }
    });
}

function bindEvents() {
    $('#odSearch').on('keyup', function () {
        if (obligDT) {
            obligDT.search(this.value).draw();
        }
    });

    $('#additionalSearch').on('keyup', function () {
        if (addDT) {
            addDT.search(this.value).draw();
        }
    });

    $('#exemptionSearch').on('keyup', function () {
        if (exemptDT) {
            exemptDT.search(this.value).draw();
        }
    });

    $('#personalSearch').on('keyup', function () {
        if (personalDT) {
            personalDT.search(this.value).draw();
        }
    });

    $('#obligTable, #exemptionTable').on('change', '.obligatory-exemption', function () {
        if (!PERMISSIONS.edit || !ROUTES.exemptionSave) {
            return;
        }

        const $checkbox = $(this);
        const employeeId = $checkbox.data('employee-id');
        const contribution = $checkbox.data('contribution');
        const exempt = $checkbox.is(':checked') ? 1 : 0;
        const previous = exempt === 1 ? 0 : 1;

        $checkbox.prop('disabled', true);
        setStatus('Saving exemption…', 'loading');

        ajaxRequestCompat({
            method: 'POST',
            url: ROUTES.exemptionSave,
            data: {
                employee_id: employeeId,
                contribution: contribution,
                exempt: exempt,
                _token: CSRF
            },
            successCallback: function () {
                setStatus('Updating…', 'loading');
                autoUpdateAndLoad(function () {
                    if ($('#exemptionModal').hasClass('show')) {
                        loadExemptions();
                    }
                });
            },
            errorCallback: function (xhr) {
                $checkbox.prop('checked', previous === 1);
                $checkbox.prop('disabled', false);
                setStatus('Update failed', 'error');

                Swal.fire({
                    icon: 'error',
                    title: 'Failed',
                    text: xhr?.responseJSON?.message || 'Unable to save employee exemption.'
                });
            }
        });
    });

    $('#filterBranch').on('change', function () {
        loadDepartments($(this).val(), function () {
            autoUpdateAndLoad(refreshOpenExemptionModal);
        });
    });

    $('#filterScheduleType').on('change', function () {
        syncPersonalPeriodOptions('#filterPeriod', $(this).val(), null, false);
        syncExemptionFilters();
        autoUpdateAndLoad(refreshOpenExemptionModal);
    });

    $('#filterDepartment, #filterPeriod').on('change', function () {
        syncExemptionFilters();
        autoUpdateAndLoad(refreshOpenExemptionModal);
    });

    $('#btnAdditional').on('click', function () {
        if (!PERMISSIONS.edit) {
            return;
        }

        $('#additionalSearch').val('');

        if (additionalModal) {
            additionalModal.show();
        }

        loadAdditional();
    });

    $('#btnExempt').on('click', function () {
        if (!PERMISSIONS.edit) {
            return;
        }

        $('#exemptionSearch').val('');
        syncExemptionFilters();

        if (exemptionModal) {
            exemptionModal.show();
        }

        loadExemptions();
    });

    $('#exemptionBranch').on('change', function () {
        loadExemptionDepartments($(this).val(), function () {
            loadExemptions();
        });
    });

    $('#exemptionDepartment').on('change', function () {
        loadExemptions();
    });

    $('#exemptionScheduleType').on('change', function () {
        syncPersonalPeriodOptions('#exemptionPeriod', $(this).val(), null, false);
        loadExemptions();
    });

    $('#exemptionPeriod').on('change', function () {
        loadExemptions();
    });

    $('#btnAdditionalSave').on('click', function () {
        saveAdditional();
    });

    $('#btnPersonalDeduction').on('click', function () {
        if (!PERMISSIONS.edit) {
            return;
        }

        resetPersonalForm();
        if (personalDeductionModal) {
            personalDeductionModal.show();
        }
    });

    $('#btnPickPersonalEmployee').on('click', function () {
        openPersonalEmployeePicker();
    });

    $('#personalEmployeeSearch').on('keyup', function () {
        if (personalEmployeeTable) {
            personalEmployeeTable.search(this.value).draw();
        }
    });

    $('#personalEmployeeBranchFilter, #personalEmployeeDepartmentFilter').on('change', function () {
        renderPersonalEmployeeRows(personalEmployeeRowsCache);
    });

    $('#btnPersonalSave').on('click', function () {
        savePersonalDeduction();
    });

    $('#personalScheduleTypeFilter').on('change', function () {
        syncPersonalPeriodOptions('#personalPeriodFilter', $(this).val(), null, true);
        loadPersonalDeductions();
    });

    $('#personalStatusFilter, #personalModeFilter, #personalPeriodFilter').on('change', function () {
        loadPersonalDeductions();
    });

    $('#personalScheduleType').on('change', function () {
        syncPersonalPeriodOptions('#personalPeriod', $(this).val(), null, false);
    });

    $('#personalDeductionTable tbody').on('click', '.btn-personal-edit', function () {
        const row = JSON.parse($(this).attr('data-row') || '{}');
        fillPersonalForm(row);
        if (personalDeductionModal) {
            personalDeductionModal.show();
        }
    });

    $('#personalDeductionTable tbody').on('click', '.btn-personal-deactivate', function () {
        deactivatePersonalDeduction($(this).data('id'));
    });

    $('#personalEmployeeTable tbody').on('click', '.btn-pick-personal-employee', function () {
        const id = $(this).attr('data-id') || '';
        const name = $('<div>').html($(this).attr('data-name') || '').text();

        $('#personalEmployee').val(id);
        $('#personalEmployeeName').val(name);

        if (personalEmployeeModal) {
            personalEmployeeModal.hide();
        }
    });

    $('#additionalModal').on('shown.bs.modal', function () {
        adjustVisibleTables();
        queueAllTableSync();

        if (addDT) {
            addDT.columns.adjust().draw(false);
        }
    });

    $('#exemptionModal').on('shown.bs.modal', function () {
        adjustVisibleTables();
        queueAllTableSync();

        if (exemptDT) {
            exemptDT.columns.adjust().draw(false);
        }
    });

    $('#personalDeductionModal').on('shown.bs.modal', function () {
        if ($.fn.select2) {
            $('#personalDeductionType, #personalMode, #personalScheduleType, #personalPeriod, #personalStatus').select2({
                width: 'resolve',
                dropdownParent: $('#personalDeductionModal')
            });
        }
    });

    $('#personalEmployeeModal').on('shown.bs.modal', function () {
        if ($.fn.select2) {
            $('#personalEmployeeBranchFilter, #personalEmployeeDepartmentFilter').select2({
                width: 'resolve',
                dropdownParent: $('#personalEmployeeModal')
            });
        }

        if (personalEmployeeTable) {
            personalEmployeeTable.columns.adjust().draw(false);
        }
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
    if (tableId === 'obligTable') return obligDT;
    if (tableId === 'additionalTable') return addDT;
    if (tableId === 'exemptionTable') return exemptDT;
    if (tableId === 'personalDeductionTable') return personalDT;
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
    if (!$table.length) return;

    const tableId = $table.attr('id');
    const dt = getTableApiById(tableId);
    const host = footerHost(tableId);

    if (!dt || !host) return;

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

$(document).ready(function () {
    initSelect2();
    adjustVisibleTables();
    queueAllTableSync();

    const additionalModalEl = document.getElementById('additionalModal');
    additionalModal = additionalModalEl ? new bootstrap.Modal(additionalModalEl) : null;
    const exemptionModalEl = document.getElementById('exemptionModal');
    exemptionModal = exemptionModalEl ? new bootstrap.Modal(exemptionModalEl) : null;
    const personalDeductionModalEl = document.getElementById('personalDeductionModal');
    personalDeductionModal = personalDeductionModalEl ? new bootstrap.Modal(personalDeductionModalEl) : null;
    const personalEmployeeModalEl = document.getElementById('personalEmployeeModal');
    personalEmployeeModal = personalEmployeeModalEl ? new bootstrap.Modal(personalEmployeeModalEl) : null;

    bindEvents();
    initMainTable();
    initPersonalTable();
    initPersonalEmployeeTable();

    if (PERMISSIONS.view && $('#obligTable').length) {
        loadBranches();
    }

    if (PERMISSIONS.view && $('#personalDeductionTable').length) {
        loadPersonalOptions(function () {
            loadPersonalDeductions();
        });
    }
});
