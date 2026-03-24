const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let salaryTable = null;
let saveTimer = null;
let saving = false;
let pendingEmployeeId = null;

$(document).ready(function () {
    const dtDom =
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

    salaryTable = $('#salaryTable').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: true,
        dom: dtDom,
        columnDefs: [
            { targets: [0, 3, 4], className: 'text-center' },
            { targets: [5, 6, 7, 8, 9], className: 'text-end salary-num' },
            { targets: [2, 3, 4], orderable: false, searchable: false }
        ],
        language: {
            emptyTable: 'No salary setup records found.'
        }
    });

    initFilterSelect2();
    bindEvents();
    applyPermissionUI();

    if (PERMISSIONS.view) {
        loadBranches();
    } else {
        renderSalary([]);
        setStatus('No permission to view', 'error');
    }
});

function bindEvents() {
    $('#salarySearch').on('keyup', function () {
        salaryTable.search(this.value).draw();
    });

    $('#filterBranch').on('change', function () {
        loadDepartments($(this).val(), function () {
            loadSalaryTable();
        });
    });

    $('#filterDepartment').on('change', function () {
        loadSalaryTable();
    });

    $(document).on('change', '.salary-select, .salary-check', function () {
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
}

function initSalarySelect2() {
    if (!$.fn.select2) {
        return;
    }

    $('#salaryTable .salary-select').each(function () {
        const $select = $(this);

        if ($select.hasClass('select2-hidden-accessible')) {
            $select.select2('destroy');
        }

        $select.select2({
            width: '100%',
            dropdownAutoWidth: false
        });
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
            department_id: $('#filterDepartment').val()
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
    const $onHold = $(`.salary-check[data-employee-id="${employeeId}"][data-check-type="on_hold"]`);
    const $probationary = $(`.salary-check[data-employee-id="${employeeId}"][data-check-type="probationary"]`);

    const payload = {
        employee_id: employeeId,
        salary_grade_id: $salarySelect.val() || 0,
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