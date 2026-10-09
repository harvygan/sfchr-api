const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let salaryTable = null;
let saveTimer = null;
let saving = false;
let pendingEmployeeId = null;

const TABLE_IDS = ['salaryTable'];
const stickySyncFrames = {};

$(document).ready(function () {
    salaryTable = $('#salaryTable').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom(),
        columnDefs: [
            { targets: [0, 4, 7, 8], className: 'text-center' },
            { targets: [9, 10, 11, 12, 13], className: 'text-end salary-num' },
            { targets: [4, 5, 6, 7, 8], orderable: false, searchable: false }
        ],
        language: {
            emptyTable: 'No salary setup records found.'
        },
        drawCallback: function () {
            initSalarySelect2();
            queueTableSync('salaryTable');
        },
        initComplete: function () {
            queueTableSync('salaryTable');
        }
    });

    initFilterSelect2();
    bindEvents();
    bindResizeEvents();
    applyPermissionUI();
    adjustVisibleTables();
    queueAllTableSync();

    if (PERMISSIONS.view) {
        loadBranches();
    } else {
        renderSalary([]);
        setStatus('No permission to view', 'error');
    }
});

function dtDom() {
    return "<'dt-scroll'tr>";
}

function bindEvents() {
    $('#salarySearch').on('keyup', function () {
        if (salaryTable) {
            salaryTable.search(this.value).draw();
        }
    });

    $('#filterBranch').on('change', function () {
        loadDepartments($(this).val(), function () {
            loadSalaryTable();
        });
    });

    $('#filterDepartment').on('change', function () {
        loadSalaryTable();
    });

    $('#filterEmployeeType, #filterWorkCategory').on('change', function () {
        loadSalaryTable();
    });

    $(document).on('change', '.salary-select, .salary-holiday-select, .salary-basis-select, .salary-check', function () {
        if (!PERMISSIONS.edit) {
            return;
        }

        const employeeId = $(this).data('employee-id');
        if (!employeeId) {
            return;
        }

        scheduleSave(employeeId);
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

function applyPermissionUI() {
    if (!PERMISSIONS.edit) {
        $('#salaryAutoSaveStatus').text('View only');
    }
}

function initFilterSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const baseOptions = {
        width: '100%',
        dropdownAutoWidth: false
    };

    $('#filterBranch').select2({
        ...baseOptions,
        placeholder: ' All Branch ',
        allowClear: true
    });

    $('#filterDepartment').select2({
        ...baseOptions,
        placeholder: ' All Department ',
        allowClear: true
    });

    $('#filterEmployeeType').select2({
        ...baseOptions,
        placeholder: ' All Employee Types ',
        allowClear: true,
        minimumResultsForSearch: Infinity
    });

    $('#filterWorkCategory').select2({
        ...baseOptions,
        placeholder: ' All Work Categories ',
        allowClear: true,
        minimumResultsForSearch: Infinity
    });
}

function initSalarySelect2() {
    if (!$.fn.select2) {
        return;
    }

    $('#salaryTable .salary-select, #salaryTable .salary-holiday-select, #salaryTable .salary-basis-select').each(function () {
        const $select = $(this);

        if ($select.hasClass('select2-hidden-accessible')) {
            return;
        }

        const options = {
            width: '100%',
            dropdownAutoWidth: false
        };

        if ($select.hasClass('salary-holiday-select') || $select.hasClass('salary-basis-select')) {
            options.minimumResultsForSearch = Infinity;
        }

        $select.select2(options);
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

function setStatus(message, type = 'idle') {
    const $status = $('#salaryAutoSaveStatus');
    $status.text(message);

    if (type === 'saving') {
        $status.css('color', '#2563eb');
    } else if (type === 'saved') {
        $status.css('color', '#16a34a');
    } else if (type === 'error') {
        $status.css('color', '#dc2626');
    } else {
        $status.css('color', '#64748b');
    }
}

function escapeHtml(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function formatMoney(value) {
    const numeric = Number(String(value ?? 0).replace(/,/g, ''));
    const finalValue = Number.isNaN(numeric) ? 0 : numeric;

    return finalValue.toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function showError(message) {
    if (typeof Swal !== 'undefined') {
        Swal.fire({
            icon: 'error',
            title: 'Error',
            text: message
        });
        return;
    }

    alert(message);
}

function loadBranches() {
    ajaxRequestSafe({
        method: 'GET',
        url: ROUTES.branches,
        data: {},
        successCallback: function (response) {
            const rows = response?.data || [];
            const $branch = $('#filterBranch');

            $branch.empty().append('<option value=""> All Branch </option>');

            rows.forEach(function (row) {
                $branch.append(
                    `<option value="${row.id ?? ''}">${escapeHtml(row.name ?? row.branchname ?? '')}</option>`
                );
            });

            if ($.fn.select2) {
                $branch.trigger('change.select2');
            }

            loadDepartments($branch.val(), function () {
                loadSalaryTable();
            });
        },
        errorCallback: function () {
            const $branch = $('#filterBranch');
            $branch.empty().append('<option value=""> All Branch </option>');

            if ($.fn.select2) {
                $branch.trigger('change.select2');
            }

            loadSalaryTable();
        }
    });
}

function loadDepartments(branchId, callback = null) {
    ajaxRequestSafe({
        method: 'GET',
        url: ROUTES.departments,
        data: {
            branch_id: branchId || ''
        },
        successCallback: function (response) {
            const rows = response?.data || [];
            const $department = $('#filterDepartment');

            $department.empty().append('<option value=""> All Department </option>');

            rows.forEach(function (row) {
                $department.append(
                    `<option value="${row.id ?? ''}">${escapeHtml(row.name ?? row.department_name ?? '')}</option>`
                );
            });

            if ($.fn.select2) {
                $department.trigger('change.select2');
            }

            if (typeof callback === 'function') {
                callback();
            }
        },
        errorCallback: function () {
            const $department = $('#filterDepartment');
            $department.empty().append('<option value=""> All Department </option>');

            if ($.fn.select2) {
                $department.trigger('change.select2');
            }

            if (typeof callback === 'function') {
                callback();
            }
        }
    });
}

function loadSalaryTable() {
    if (!PERMISSIONS.view) {
        renderSalary([]);
        return;
    }

    setStatus('Loading…', 'saving');

    ajaxRequestSafe({
        method: 'GET',
        url: ROUTES.list,
        data: {
            branch_id: $('#filterBranch').val(),
            department_id: $('#filterDepartment').val(),
            employee_type: $('#filterEmployeeType').val(),
            work_category: $('#filterWorkCategory').val()
        },
        successCallback: function (response) {
            renderSalary(response?.data || []);
            setStatus('Loaded', 'saved');
        },
        errorCallback: function () {
            renderSalary([]);
            setStatus('Failed to load', 'error');
        }
    });
}

function renderSalary(rows) {
    salaryTable.clear();

    rows.forEach(function (row, index) {
        salaryTable.row.add([
            index + 1,
            escapeHtml(row.employee_name ?? ''),
            escapeHtml(row.employee_type_label ?? 'Regular'),
            escapeHtml(row.work_category_label ?? 'Office'),
            makeHolidayPaySelect(row),
            makeSalaryBasisSelect(row),
            makeSalarySelect(row),
            makeCheckbox(row, 'on_hold'),
            makeCheckbox(row, 'probationary'),
            formatMoney(row.month ?? 0),
            formatMoney(row.half_month ?? 0),
            formatMoney(row.day ?? 0),
            formatMoney(row.hour ?? 0),
            formatMoney(row.minute ?? 0)
        ]);
    });

    salaryTable.draw(false);
    initSalarySelect2();
    applyRowPermissionState();

    if ($('#salarySearch').val()) {
        salaryTable.search($('#salarySearch').val()).draw();
    }

    queueTableSync('salaryTable');
}

function makeSalarySelect(row) {
    const employeeId = row.employee_id ?? '';
    const currentValue = row.salary_grade_id ?? '';
    const options = Array.isArray(row.salary_options) ? row.salary_options : [];
    const disabled = !PERMISSIONS.edit ? 'disabled' : '';

    let html = `<select class="form-select form-select-sm salary-select" data-employee-id="${employeeId}" ${disabled}>`;
    html += `<option value="0"> Select </option>`;

    options.forEach(function (option) {
        const value = option.id ?? '';
        const label = option.code ?? option.name ?? '';
        const selected = String(value) === String(currentValue) ? 'selected' : '';

        html += `<option value="${escapeHtml(value)}" ${selected}>${escapeHtml(label)}</option>`;
    });

    html += `</select>`;

    return html;
}

function makeHolidayPaySelect(row) {
    const employeeId = row.employee_id ?? '';
    const currentValue = Number(row.holiday_pay_eligible ?? 1) === 1 ? '1' : '0';
    const disabled = !PERMISSIONS.edit ? 'disabled' : '';

    return `
        <select class="form-select form-select-sm salary-holiday-select" data-employee-id="${employeeId}" ${disabled}>
            <option value="1" ${currentValue === '1' ? 'selected' : ''}>Yes</option>
            <option value="0" ${currentValue === '0' ? 'selected' : ''}>No</option>
        </select>
    `;
}

function makeSalaryBasisSelect(row) {
    const employeeId = row.employee_id ?? '';
    const currentValue = row.salary_basis === 'Fixed' ? 'Fixed' : 'Attendance-Based';
    const disabled = !PERMISSIONS.edit ? 'disabled' : '';

    return `
        <select class="form-select form-select-sm salary-basis-select" data-employee-id="${employeeId}" ${disabled}>
            <option value="Attendance-Based" ${currentValue === 'Attendance-Based' ? 'selected' : ''}>Attendance-Based</option>
            <option value="Fixed" ${currentValue === 'Fixed' ? 'selected' : ''}>Fixed</option>
        </select>
    `;
}

function makeCheckbox(row, field) {
    const employeeId = row.employee_id ?? '';
    const checked = Number(row[field] ?? 0) ? 'checked' : '';
    const disabled = !PERMISSIONS.edit ? 'disabled' : '';

    return `
        <input
            type="checkbox"
            class="form-check-input salary-check"
            data-employee-id="${employeeId}"
            data-check-type="${field}"
            ${checked}
            ${disabled}
        >
    `;
}

function applyRowPermissionState() {
    if (PERMISSIONS.edit) {
        return;
    }

    $('#salaryTable .salary-select').prop('disabled', true);
    $('#salaryTable .salary-holiday-select').prop('disabled', true);
    $('#salaryTable .salary-basis-select').prop('disabled', true);
    $('#salaryTable .salary-check').prop('disabled', true);
}

function scheduleSave(employeeId) {
    clearTimeout(saveTimer);
    pendingEmployeeId = employeeId;
    setStatus('Changes detected…', 'idle');

    saveTimer = setTimeout(function () {
        if (pendingEmployeeId) {
            saveSalary(pendingEmployeeId);
        }
    }, 500);
}

function saveSalary(employeeId) {
    if (saving || !PERMISSIONS.edit) {
        return;
    }

    const $salarySelect = $(`.salary-select[data-employee-id="${employeeId}"]`);
    const $holidayPay = $(`.salary-holiday-select[data-employee-id="${employeeId}"]`);
    const $salaryBasis = $(`.salary-basis-select[data-employee-id="${employeeId}"]`);
    const $onHold = $(`.salary-check[data-employee-id="${employeeId}"][data-check-type="on_hold"]`);
    const $probationary = $(`.salary-check[data-employee-id="${employeeId}"][data-check-type="probationary"]`);

    const payload = {
        employee_id: employeeId,
        salary_grade_id: $salarySelect.val() || 0,
        holiday_pay_eligible: Number($holidayPay.val() ?? 1),
        salary_basis: $salaryBasis.val() || 'Attendance-Based',
        on_hold: $onHold.is(':checked') ? 1 : 0,
        probationary: $probationary.is(':checked') ? 1 : 0
    };

    saving = true;
    setStatus('Saving…', 'saving');

    ajaxRequestSafe({
        method: 'POST',
        url: ROUTES.save,
        data: payload,
        successCallback: function (response) {
            saving = false;
            pendingEmployeeId = null;
            setStatus(response?.message || 'Saved', 'saved');
            loadSalaryTable();
        },
        errorCallback: function (xhr) {
            saving = false;
            setStatus('Save failed', 'error');
            showError(xhr?.responseJSON?.message || 'Unable to save salary setup.');
            loadSalaryTable();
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
    if (tableId === 'salaryTable') return salaryTable;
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
