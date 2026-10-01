const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let EMPLOYEE_MODAL_ROWS = [];
let employeePickTarget = 'add';
let deductionTable;
let employeeTable;
let addDeductionModal;
let editDeductionModal;
let employeeModal;

const monthNames = {
    '01': 'January',
    '02': 'February',
    '03': 'March',
    '04': 'April',
    '05': 'May',
    '06': 'June',
    '07': 'July',
    '08': 'August',
    '09': 'September',
    '10': 'October',
    '11': 'November',
    '12': 'December'
};

const periodOptions = {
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

const dtDom = "<'dt-scroll'tr>";
const modalDtDom = "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

function ajaxRequestCompat(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
    }

    return $.ajax({
        type: options.method || 'GET',
        url: options.url,
        data: options.data || {},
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

function toastSuccess(message) {
    Swal.fire({
        icon: 'success',
        title: 'Success',
        text: message,
        timer: 1600,
        showConfirmButton: false
    });
}

function toastError(message) {
    Swal.fire({
        icon: 'error',
        title: 'Error',
        text: message
    });
}

function handleValidationError(xhr, fallbackMessage) {
    if (xhr?.status === 422) {
        let msg = '';
        Object.values(xhr.responseJSON?.errors || {}).forEach(function (arr) {
            msg += (arr?.[0] || '') + '\n';
        });

        toastError(msg.trim() || xhr.responseJSON?.message || fallbackMessage);
        return;
    }

    toastError(xhr?.responseJSON?.message || fallbackMessage);
}

function money(value) {
    const num = Number(String(value ?? 0).replace(/,/g, ''));
    return Number.isNaN(num) ? '0.00' : num.toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function monthLabel(month) {
    const m = String(month).padStart(2, '0');
    return monthNames[m] ?? month ?? '';
}

function periodLabel(row) {
    const scheduleType = row.schedule_type || (Number(row.period) >= 4 ? 'weekly' : 'regular');
    const period = Number(row.post_period ?? row.period ?? 0);
    const option = (periodOptions[scheduleType] || []).find((item) => Number(item.value) === period);

    return option?.label || '';
}

function refreshPeriodOptions(scheduleSelector, periodSelector, preferredPeriod = '', includeAll = false) {
    const scheduleType = $(scheduleSelector).val() || 'regular';
    const options = periodOptions[scheduleType] || periodOptions.regular;
    const current = String(preferredPeriod || $(periodSelector).val() || '');
    const selected = options.some((option) => option.value === current) ? current : '';
    const $period = $(periodSelector);

    $period.empty();
    $period.append(includeAll ? '<option value="">All Period</option>' : '<option value="">Select period</option>');

    options.forEach(function (option) {
        $period.append(new Option(option.label, option.value, false, option.value === selected));
    });

    $period.val(selected);
    if ($.fn.select2 && $period.hasClass('select2-hidden-accessible')) {
        $period.trigger('change.select2');
    }
}

function restrictMoneyInput(selector) {
    $(document).on('input', selector, function () {
        let value = $(this).val().replace(/[^0-9.]/g, '');
        const parts = value.split('.');

        if (parts.length > 2) {
            value = parts[0] + '.' + parts.slice(1).join('');
        }

        const parts2 = value.split('.');
        if (parts2[1]) {
            parts2[1] = parts2[1].substring(0, 2);
            value = parts2[0] + '.' + parts2[1];
        }

        $(this).val(value);
    });

    $(document).on('blur', selector, function () {
        let value = $(this).val().replace(/,/g, '').trim();

        if (value === '' || Number.isNaN(Number(value))) {
            $(this).val('');
            return;
        }

        $(this).val(parseFloat(value).toLocaleString(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        }));
    });
}

function initTables() {
    deductionTable = $('#deductionTable').DataTable({
        paging: true,
        searching: true,
        ordering: false,
        info: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom,
        language: {
            emptyTable: 'No records available for the selected period.'
        },
        columnDefs: [
            { targets: 0, className: 'text-center' },
            { targets: 2, className: 'text-end' },
            { targets: 7, className: 'text-center' }
        ]
    });
    window.LeaveCreditDataTableFooter?.bind(deductionTable);

    employeeTable = $('#employeeTable').DataTable({
        processing: false,
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: modalDtDom,
        language: {
            emptyTable: 'No employees found.'
        },
        columnDefs: [
            { targets: -1, orderable: false, searchable: false, className: 'text-center' }
        ]
    });
}

function initSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const s2Base = { width: 'resolve', dropdownAutoWidth: false };

    $('#filterMonth').select2({
        ...s2Base,
        placeholder: 'All Month',
        allowClear: true,
        minimumResultsForSearch: Infinity
    });

    $('#filterYear').select2({
        ...s2Base,
        placeholder: 'All Year',
        allowClear: true
    });

    $('#filterPayrollType').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity
    });

    $('#filterPeriod').select2({
        ...s2Base,
        placeholder: 'All Period',
        allowClear: true,
        minimumResultsForSearch: Infinity
    });

    $('#employeeFilterBranch').select2({
        ...s2Base,
        placeholder: 'All Branch',
        allowClear: true,
        dropdownParent: $('#employeeModal')
    });

    $('#employeeFilterDepartment').select2({
        ...s2Base,
        placeholder: 'All Department',
        allowClear: true,
        dropdownParent: $('#employeeModal')
    });

    $('#adDeduction').select2({
        ...s2Base,
        dropdownParent: $('#addDeductionModal')
    });

    $('#adMonth').select2({
        ...s2Base,
        dropdownParent: $('#addDeductionModal')
    });

    $('#adYear').select2({
        ...s2Base,
        dropdownParent: $('#addDeductionModal')
    });

    $('#adScheduleType').select2({
        ...s2Base,
        dropdownParent: $('#addDeductionModal'),
        minimumResultsForSearch: Infinity
    });

    $('#adPeriod').select2({
        ...s2Base,
        dropdownParent: $('#addDeductionModal')
    });

    $('#edDeduction').select2({
        ...s2Base,
        dropdownParent: $('#editDeductionModal')
    });

    $('#edMonth').select2({
        ...s2Base,
        dropdownParent: $('#editDeductionModal')
    });

    $('#edYear').select2({
        ...s2Base,
        dropdownParent: $('#editDeductionModal')
    });

    $('#edScheduleType').select2({
        ...s2Base,
        dropdownParent: $('#editDeductionModal'),
        minimumResultsForSearch: Infinity
    });

    $('#edPeriod').select2({
        ...s2Base,
        dropdownParent: $('#editDeductionModal')
    });
}

function renderActionButtons(row) {
    const buttons = [];

    if (PERMISSIONS.edit) {
        buttons.push(`
            <button type="button" class="btn btn-sm btn-outline-success action-btn btn-edit" data-id="${row.id}" title="Edit">
                <i class="fa fa-edit"></i>
            </button>
        `);
    }

    if (PERMISSIONS.delete) {
        buttons.push(`
            <button type="button" class="btn btn-sm btn-outline-danger action-btn btn-delete" data-id="${row.id}" title="Delete">
                <i class="fas fa-trash"></i>
            </button>
        `);
    }

    if (!buttons.length) {
        return '<span class="text-muted small">No Access</span>';
    }

    return `<div class="d-inline-flex gap-1">${buttons.join('')}</div>`;
}

function renderDeductions(rows = []) {
    deductionTable.clear();

    rows.forEach((row, index) => {
        deductionTable.row.add([
            index + 1,
            row.employee_name ?? '',
            money(row.amt ?? 0),
            row.deduction_name ?? '',
            monthLabel(row.mnth),
            row.yr ?? '',
            `<span class="period-badge">${periodLabel(row)}</span>`,
            renderActionButtons(row)
        ]);
    });

    deductionTable.draw(false);
}

function loadDeductions() {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.list,
        data: {
            month: $('#filterMonth').val(),
            year: $('#filterYear').val(),
            schedule_type: $('#filterPayrollType').val(),
            period: $('#filterPeriod').val()
        },
        successCallback: function (res) {
            renderDeductions(res.data ?? []);
        },
        errorCallback: function (xhr) {
            renderDeductions([]);
            toastError(xhr?.responseJSON?.message ?? 'Failed to load adjustment deduction records.');
        }
    });
}

function resetAddForm() {
    $('#addDeductionForm')[0].reset();
    $('#adEmployeeId').val('');
    $('#adEmployeeName').val('');
    $('#adAmount').val('');
    $('#adScheduleType').val('regular');
    refreshPeriodOptions('#adScheduleType', '#adPeriod', '', false);

    if ($.fn.select2) {
        $('#adDeduction').val('').trigger('change');
        $('#adMonth').val('').trigger('change');
        $('#adYear').val('').trigger('change');
        $('#adPeriod').val('').trigger('change');
    } else {
        $('#adDeduction').val('');
        $('#adMonth').val('');
        $('#adYear').val('');
        $('#adPeriod').val('');
    }
}

function loadEmployees(q = '') {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.employeeList,
        data: {
            branch_id: $('#employeeFilterBranch').val(),
            department_id: $('#employeeFilterDepartment').val()
        },
        successCallback: function (response) {
            const rows = response.data || [];
            EMPLOYEE_MODAL_ROWS = rows;
            hydrateEmployeeFilters(rows);
            renderEmployeeModalRows(rows);
            $('#employeeModalSearch').val(q);
            employeeTable.search(q).draw();
        },
        errorCallback: function (xhr) {
            EMPLOYEE_MODAL_ROWS = [];
            renderEmployeeModalRows([]);
            toastError(xhr?.responseJSON?.message ?? 'Failed to load employee list.');
        }
    });
}

function hydrateEmployeeFilters(rows) {
    const currentBranch = $('#employeeFilterBranch').val();
    const currentDept = $('#employeeFilterDepartment').val();

    $('#employeeFilterBranch').find('option:not(:first)').remove();
    $('#employeeFilterDepartment').find('option:not(:first)').remove();

    const seenBranches = new Set();
    const seenDepts = new Set();

    rows.forEach(r => {
        const branchId = String(r.branch_id ?? '');
        const branchName = r.branch ?? '';
        if (branchId && branchName && !seenBranches.has(branchId)) {
            seenBranches.add(branchId);
            $('#employeeFilterBranch').append(new Option(branchName, branchId, false, false));
        }

        const deptId = String(r.department_id ?? '');
        const deptName = r.department ?? '';
        if (deptId && deptName && !seenDepts.has(deptId)) {
            seenDepts.add(deptId);
            $('#employeeFilterDepartment').append(new Option(deptName, deptId, false, false));
        }
    });

    if (currentBranch && $('#employeeFilterBranch option[value="' + currentBranch + '"]').length) {
        $('#employeeFilterBranch').val(currentBranch);
    } else {
        $('#employeeFilterBranch').val('');
    }

    if (currentDept && $('#employeeFilterDepartment option[value="' + currentDept + '"]').length) {
        $('#employeeFilterDepartment').val(currentDept);
    } else {
        $('#employeeFilterDepartment').val('');
    }

    $('#employeeFilterBranch').trigger('change.select2');
    $('#employeeFilterDepartment').trigger('change.select2');
}

function renderEmployeeModalRows(rows) {
    const branchId = $('#employeeFilterBranch').val();
    const deptId = $('#employeeFilterDepartment').val();

    const filtered = rows.filter(r => {
        const rowBranch = String(r.branch_id ?? '');
        const rowDept = String(r.department_id ?? '');

        if (branchId && rowBranch !== String(branchId)) return false;
        if (deptId && rowDept !== String(deptId)) return false;

        return true;
    });

    employeeTable.clear();

    filtered.forEach((e, idx) => {
        employeeTable.row.add([
            idx + 1,
            e.code ?? '',
            e.employee_name ?? '',
            e.designation ?? '',
            e.department ?? '',
            e.branch ?? '',
            `<button type="button"
                class="btn btn-sm btn-outline-primary fw-semibold"
                data-pick="1"
                data-id="${e.id ?? ''}"
                data-name="${escapeHtml(e.employee_name ?? '')}">
                Select
             </button>`
        ]);
    });

    employeeTable.draw(false);
}

function assignPickedEmployee(id, name) {
    const decodedName = $('<div>').html(name).text();

    if (employeePickTarget === 'edit') {
        $('#edEmployeeId').val(id);
        $('#edEmployeeName').val(decodedName);
    } else {
        $('#adEmployeeId').val(id);
        $('#adEmployeeName').val(decodedName);
    }

    employeeModal.hide();
}

function bindEvents() {
    $('#adSearch').on('keyup', function () {
        deductionTable.search(this.value).draw();
    });

    $('#employeeModalSearch').on('keyup', function () {
        employeeTable.search(this.value).draw();
    });

    $('#employeeFilterBranch, #employeeFilterDepartment').on('change', function () {
        renderEmployeeModalRows(EMPLOYEE_MODAL_ROWS);
    });

    $('#employeeModal').on('shown.bs.modal', function () {
        employeeTable.columns.adjust().draw(false);
    });

    $('#employeeTable tbody').on('click', 'button[data-pick="1"]', function () {
        const id = $(this).data('id');
        const name = $(this).data('name');
        assignPickedEmployee(id, name);
    });

    $('#btnAddNew').on('click', function () {
        if (!PERMISSIONS.create) {
            return;
        }

        resetAddForm();
        addDeductionModal.show();
    });

    $('#btnPickAddEmployee').on('click', function () {
        employeePickTarget = 'add';
        $('#employeeFilterBranch').val('').trigger('change.select2');
        $('#employeeFilterDepartment').val('').trigger('change.select2');
        $('#employeeModalSearch').val('');
        loadEmployees('');
        employeeModal.show();
    });

    $('#btnPickEditEmployee').on('click', function () {
        employeePickTarget = 'edit';
        $('#employeeFilterBranch').val('').trigger('change.select2');
        $('#employeeFilterDepartment').val('').trigger('change.select2');
        $('#employeeModalSearch').val('');
        loadEmployees('');
        employeeModal.show();
    });

    $('#filterMonth, #filterYear, #filterPeriod').on('change', function () {
        loadDeductions();
    });

    $('#filterPayrollType').on('change', function () {
        refreshPeriodOptions('#filterPayrollType', '#filterPeriod', '', true);
        loadDeductions();
    });

    $('#adScheduleType').on('change', function () {
        refreshPeriodOptions('#adScheduleType', '#adPeriod');
    });

    $('#edScheduleType').on('change', function () {
        refreshPeriodOptions('#edScheduleType', '#edPeriod');
    });

    $('#btnSaveDeduction').on('click', function () {
        if (!PERMISSIONS.create) {
            return;
        }

        const formData = {
            deducid: $('#adDeduction').val(),
            emid: $('#adEmployeeId').val(),
            amt: $('#adAmount').val().replace(/,/g, ''),
            mnth: $('#adMonth').val(),
            yr: $('#adYear').val(),
            schedule_type: $('#adScheduleType').val(),
            period: $('#adPeriod').val(),
            _token: CSRF
        };

        ajaxRequestCompat({
            method: 'POST',
            url: ROUTES.store,
            data: formData,
            successCallback: function (res) {
                addDeductionModal.hide();
                loadDeductions();
                toastSuccess(res.message ?? 'Record added successfully.');
            },
            errorCallback: function (xhr) {
                handleValidationError(xhr, 'Failed to save record.');
            }
        });
    });

    $(document).on('click', '.btn-edit', function () {
        if (!PERMISSIONS.edit) {
            return;
        }

        const id = $(this).data('id');

        ajaxRequestCompat({
            method: 'GET',
            url: `${ROUTES.showBase}/${id}`,
            successCallback: function (res) {
                const row = res.data || {};

                $('#edId').val(row.id ?? '');
                $('#edDeduction').val(String(row.deducid ?? '')).trigger('change');
                $('#edEmployeeId').val(row.emid ?? '');
                $('#edEmployeeName').val(row.employee_name ?? '');
                $('#edAmount').val(money(row.amt));
                $('#edScheduleType').val(row.schedule_type || (Number(row.period) >= 4 ? 'weekly' : 'regular')).trigger('change');
                refreshPeriodOptions('#edScheduleType', '#edPeriod', String(row.post_period ?? (Number(row.period) >= 4 ? Number(row.period) - 3 : row.period)), false);
                $('#edMonth').val(String(row.mnth ?? '')).trigger('change');
                $('#edYear').val(String(row.yr ?? '')).trigger('change');
                $('#edPeriod').val(String(row.post_period ?? row.period ?? '')).trigger('change');

                editDeductionModal.show();
            },
            errorCallback: function (xhr) {
                toastError(xhr?.responseJSON?.message ?? 'Failed to fetch record.');
            }
        });
    });

    $('#btnUpdateDeduction').on('click', function () {
        if (!PERMISSIONS.edit) {
            return;
        }

        const id = $('#edId').val();

        const formData = {
            deducid: $('#edDeduction').val(),
            emid: $('#edEmployeeId').val(),
            amt: $('#edAmount').val().replace(/,/g, ''),
            mnth: $('#edMonth').val(),
            yr: $('#edYear').val(),
            schedule_type: $('#edScheduleType').val(),
            period: $('#edPeriod').val(),
            _token: CSRF,
            _method: 'PUT'
        };

        ajaxRequestCompat({
            method: 'POST',
            url: `${ROUTES.updateBase}/${id}`,
            data: formData,
            successCallback: function (res) {
                editDeductionModal.hide();
                loadDeductions();
                toastSuccess(res.message ?? 'Record updated successfully.');
            },
            errorCallback: function (xhr) {
                handleValidationError(xhr, 'Failed to update record.');
            }
        });
    });

    $(document).on('click', '.btn-delete', function () {
        if (!PERMISSIONS.delete) {
            return;
        }

        const id = $(this).data('id');

        Swal.fire({
            icon: 'warning',
            title: 'Delete this record?',
            text: 'This action cannot be undone.',
            showCancelButton: true,
            confirmButtonText: 'Yes, delete',
            cancelButtonText: 'Cancel',
            reverseButtons: true
        }).then((result) => {
            if (!result.isConfirmed) return;

            ajaxRequestCompat({
                method: 'POST',
                url: `${ROUTES.destroyBase}/${id}`,
                data: {
                    _token: CSRF,
                    _method: 'DELETE'
                },
                successCallback: function (res) {
                    loadDeductions();
                    toastSuccess(res.message ?? 'Record deleted successfully.');
                },
                errorCallback: function (xhr) {
                    toastError(xhr?.responseJSON?.message ?? 'Failed to delete record.');
                }
            });
        });
    });
}

$(document).ready(function () {
    restrictMoneyInput('#adAmount');
    restrictMoneyInput('#edAmount');
    initTables();
    refreshPeriodOptions('#filterPayrollType', '#filterPeriod', '', true);
    refreshPeriodOptions('#adScheduleType', '#adPeriod');
    refreshPeriodOptions('#edScheduleType', '#edPeriod');
    initSelect2();

    addDeductionModal = new bootstrap.Modal(document.getElementById('addDeductionModal'));
    editDeductionModal = new bootstrap.Modal(document.getElementById('editDeductionModal'));
    employeeModal = new bootstrap.Modal(document.getElementById('employeeModal'));

    bindEvents();

    if (PERMISSIONS.view) {
        loadDeductions();
    }
});
