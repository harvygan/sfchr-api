const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

const dtDom = "<'dt-scroll'tr>";
const modalDtDom = "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

const monthNames = {
    1: 'January',
    2: 'February',
    3: 'March',
    4: 'April',
    5: 'May',
    6: 'June',
    7: 'July',
    8: 'August',
    9: 'September',
    10: 'October',
    11: 'November',
    12: 'December'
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

let activeEmployeeTarget = 'add';
let employeeRowsCache = [];
let benefitTable = null;
let employeeTable = null;
let addBenefitModal = null;
let editBenefitModal = null;
let employeeModal = null;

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

function money(value) {
    const num = Number(String(value ?? 0).replace(/,/g, ''));
    return Number.isNaN(num) ? '0.00' : num.toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function monthLabel(month) {
    const parsed = parseInt(month, 10);
    return monthNames[parsed] ?? month ?? '';
}

function periodLabel(row) {
    const scheduleType = row.schedule_type || (Number(row.period) >= 4 ? 'weekly' : 'regular');
    const period = Number(row.post_period ?? row.period ?? 0);
    const option = (periodOptions[scheduleType] || []).find((item) => Number(item.value) === period);

    return option?.label || 'All';
}

function refreshPeriodOptions(scheduleSelector, periodSelector, preferredPeriod = '', includeAll = false) {
    const scheduleType = $(scheduleSelector).val() || 'regular';
    const options = periodOptions[scheduleType] || periodOptions.regular;
    const current = String(preferredPeriod || $(periodSelector).val() || '');
    const selected = options.some((option) => option.value === current) ? current : '';
    const $period = $(periodSelector);

    $period.empty();

    if (includeAll) {
        $period.append('<option value="">All</option>');
    } else {
        $period.append('<option value="">Select period</option>');
    }

    options.forEach(function (option) {
        $period.append(new Option(option.label, option.value, false, option.value === selected));
    });

    $period.val(selected);
    if ($.fn.select2 && $period.hasClass('select2-hidden-accessible')) {
        $period.trigger('change.select2');
    }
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

function handleValidationError(xhr, fallback) {
    if (xhr?.status === 422) {
        let message = '';
        Object.values(xhr.responseJSON?.errors || {}).forEach(function (arr) {
            message += (arr?.[0] || '') + '\n';
        });

        toastError(message.trim() || xhr.responseJSON?.message || fallback);
        return;
    }

    toastError(xhr.responseJSON?.message || fallback);
}

function escapeAttr(value) {
    return String(value ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;');
}

function restrictMoneyInput(selector) {
    $(document).on('input', selector, function () {
        let value = $(this).val();
        value = value.replace(/[^0-9.]/g, '');

        const parts = value.split('.');
        if (parts.length > 2) {
            value = parts[0] + '.' + parts.slice(1).join('');
        }

        const fixedParts = value.split('.');
        if (fixedParts[1]) {
            fixedParts[1] = fixedParts[1].substring(0, 2);
            value = fixedParts[0] + '.' + fixedParts[1];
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

function initDataTables() {
    benefitTable = $('#benefitTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom,
        language: {
            emptyTable: 'No records available for the selected period.'
        },
        columnDefs: [
            { targets: [0], className: 'text-center' },
            { targets: [2], className: 'text-end' },
            { targets: [7], className: 'text-center' }
        ]
    });
    window.LeaveCreditDataTableFooter?.bind(benefitTable);

    employeeTable = $('#employeeTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: modalDtDom,
        columnDefs: [
            { targets: [6], orderable: false, searchable: false, className: 'text-center' }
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
        placeholder: 'All',
        allowClear: true,
        minimumResultsForSearch: Infinity
    });

    $('#filterYear').select2({
        ...s2Base,
        placeholder: 'All',
        allowClear: true,
        minimumResultsForSearch: Infinity
    });

    $('#filterPayrollType').select2({
        ...s2Base,
        minimumResultsForSearch: Infinity
    });

    $('#filterPeriod').select2({
        ...s2Base,
        placeholder: 'All',
        allowClear: true,
        minimumResultsForSearch: Infinity
    });

    $('#abBenefit, #abMonth, #abYear, #abScheduleType, #abPeriod').select2({
        ...s2Base,
        dropdownParent: $('#addBenefitModal')
    });

    $('#ebBenefit, #ebMonth, #ebYear, #ebScheduleType, #ebPeriod').select2({
        ...s2Base,
        dropdownParent: $('#editBenefitModal')
    });

    $('#empFilterBranch').select2({
        ...s2Base,
        placeholder: 'All',
        allowClear: true,
        dropdownParent: $('#employeeModal')
    });

    $('#empFilterDepartment').select2({
        ...s2Base,
        placeholder: 'All',
        allowClear: true,
        dropdownParent: $('#employeeModal')
    });
}

function renderActionButtons(row) {
    const buttons = [];

    if (PERMISSIONS.edit) {
        buttons.push(`
            <button
                type="button"
                class="btn btn-sm btn-outline-success table-action btn-edit"
                data-id="${row.id}"
                title="Edit"
            >
                <i class="fas fa-edit"></i>
            </button>
        `);
    }

    if (PERMISSIONS.delete) {
        buttons.push(`
            <button
                type="button"
                class="btn btn-sm btn-outline-danger table-action btn-delete"
                data-id="${row.id}"
                title="Delete"
            >
                <i class="fas fa-trash"></i>
            </button>
        `);
    }

    if (!buttons.length) {
        return '<span class="text-muted small">No Access</span>';
    }

    return `<div class="d-inline-flex gap-1">${buttons.join('')}</div>`;
}

function renderBenefits(rows = []) {
    benefitTable.clear();

    rows.forEach(function (row, index) {
        benefitTable.row.add([
            index + 1,
            row.employee_name ?? '',
            money(row.amt ?? 0),
            row.benefit_name ?? '',
            monthLabel(row.mnth),
            row.yr ?? '',
            `<span class="period-badge">${periodLabel(row)}</span>`,
            renderActionButtons(row)
        ]);
    });

    benefitTable.draw(false);

    if (rows.length === 0) {
        $('#benefitEmptyState').removeClass('d-none');
    } else {
        $('#benefitEmptyState').addClass('d-none');
    }
}

function loadBenefits() {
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
            renderBenefits(res.data ?? []);
        },
        errorCallback: function (xhr) {
            renderBenefits([]);
            toastError(xhr.responseJSON?.message ?? 'Failed to load adjustment benefit records.');
        }
    });
}

function populateEmployeeFilters(rows = []) {
    const currentBranch = $('#empFilterBranch').val();
    const currentDepartment = $('#empFilterDepartment').val();

    $('#empFilterBranch').find('option:not(:first)').remove();
    $('#empFilterDepartment').find('option:not(:first)').remove();

    const branches = new Map();
    const departments = new Map();

    rows.forEach(function (r) {
        const branchId = r.branch_id ?? r.branchId ?? '';
        const branchName = r.branch ?? r.branch_name ?? '';

        if (branchId && branchName && !branches.has(String(branchId))) {
            branches.set(String(branchId), branchName);
        }

        const departmentId = r.department_id ?? r.dept_id ?? r.departmentId ?? '';
        const departmentName = r.department ?? r.department_name ?? '';

        if (departmentId && departmentName && !departments.has(String(departmentId))) {
            departments.set(String(departmentId), departmentName);
        }
    });

    branches.forEach(function (name, id) {
        $('#empFilterBranch').append(new Option(name, id, false, false));
    });

    departments.forEach(function (name, id) {
        $('#empFilterDepartment').append(new Option(name, id, false, false));
    });

    if (currentBranch && $('#empFilterBranch option[value="' + currentBranch + '"]').length) {
        $('#empFilterBranch').val(currentBranch);
    } else {
        $('#empFilterBranch').val('');
    }

    if (currentDepartment && $('#empFilterDepartment option[value="' + currentDepartment + '"]').length) {
        $('#empFilterDepartment').val(currentDepartment);
    } else {
        $('#empFilterDepartment').val('');
    }

    $('#empFilterBranch').trigger('change.select2');
    $('#empFilterDepartment').trigger('change.select2');
}

function renderEmployees(rows = []) {
    employeeTable.clear();

    const branchFilter = $('#empFilterBranch').val();
    const departmentFilter = $('#empFilterDepartment').val();

    const filteredRows = rows.filter(function (r) {
        const rowBranch = String(r.branch_id ?? r.branchId ?? '');
        const rowDepartment = String(r.department_id ?? r.dept_id ?? r.departmentId ?? '');

        if (branchFilter && rowBranch !== String(branchFilter)) return false;
        if (departmentFilter && rowDepartment !== String(departmentFilter)) return false;

        return true;
    });

    filteredRows.forEach(function (r, i) {
        const id = r.id ?? r.employee_id ?? '';
        const code = r.code ?? r.employee_code ?? r.emp_code ?? r.id_number ?? '';
        const name = r.employee_name ?? r.name ?? '';
        const designation = r.designation ?? r.position ?? '';
        const department = r.department ?? r.department_name ?? '';
        const branch = r.branch ?? r.branch_name ?? '';

        employeeTable.row.add([
            i + 1,
            code,
            name,
            designation,
            department,
            branch,
            `
            <button
                type="button"
                class="btn btn-sm btn-outline-primary fw-semibold btn-pick-employee"
                data-pick-emp="1"
                data-id="${id}"
                data-name="${escapeAttr(name)}"
            >
                Select
            </button>
            `
        ]);
    });

    employeeTable.draw(false);
    employeeTable.columns.adjust().draw(false);
}

function loadEmployees() {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.employeeList,
        successCallback: function (res) {
            employeeRowsCache = res.data ?? [];
            populateEmployeeFilters(employeeRowsCache);
            renderEmployees(employeeRowsCache);
        },
        errorCallback: function (xhr) {
            employeeRowsCache = [];
            populateEmployeeFilters([]);
            renderEmployees([]);
            toastError(xhr.responseJSON?.message ?? 'Failed to load employees.');
        }
    });
}

function resetAddForm() {
    $('#addBenefitForm')[0].reset();
    $('#abEmployeeId').val('');
    $('#abEmployeeName').val('');
    $('#abAmount').val('');
    $('#abScheduleType').val('regular');
    refreshPeriodOptions('#abScheduleType', '#abPeriod', '', false);

    if ($.fn.select2) {
        $('#abBenefit').val('').trigger('change');
        $('#abMonth').val('').trigger('change');
        $('#abYear').val('').trigger('change');
        $('#abPeriod').val('').trigger('change');
    }
}

function openEmployeePicker(target) {
    activeEmployeeTarget = target;
    $('#employeeModalSearch').val('');
    employeeTable.search('').draw();

    if ($.fn.select2) {
        $('#empFilterBranch').val('').trigger('change');
        $('#empFilterDepartment').val('').trigger('change');
    } else {
        $('#empFilterBranch').val('');
        $('#empFilterDepartment').val('');
    }

    loadEmployees();
    employeeModal.show();
}

function bindEvents() {
    $('#benefitSearch').on('keyup', function () {
        benefitTable.search(this.value).draw();
    });

    $('#employeeModalSearch').on('keyup', function () {
        employeeTable.search(this.value).draw();
    });

    $('#filterPayrollType').on('change', function () {
        refreshPeriodOptions('#filterPayrollType', '#filterPeriod', '', true);
        loadBenefits();
    });

    $('#filterMonth, #filterYear, #filterPeriod').on('change', function () {
        loadBenefits();
    });

    $('#abScheduleType').on('change', function () {
        refreshPeriodOptions('#abScheduleType', '#abPeriod');
    });

    $('#ebScheduleType').on('change', function () {
        refreshPeriodOptions('#ebScheduleType', '#ebPeriod');
    });

    $('#btnAddNew').on('click', function () {
        resetAddForm();
        addBenefitModal.show();
    });

    $('#btnPickEmployee').on('click', function () {
        openEmployeePicker('add');
    });

    $('#btnPickEmployeeEdit').on('click', function () {
        openEmployeePicker('edit');
    });

    $('#empFilterBranch, #empFilterDepartment').on('change', function () {
        renderEmployees(employeeRowsCache);
    });

    $('#employeeModal').on('shown.bs.modal', function () {
        employeeTable.columns.adjust().draw(false);
    });

    $('#employeeTable tbody').on('click', '.btn-pick-employee', function () {
        const id = $(this).attr('data-id');
        const name = $('<div>').html($(this).attr('data-name')).text();

        if (activeEmployeeTarget === 'edit') {
            $('#ebEmployeeId').val(id);
            $('#ebEmployeeName').val(name);
        } else {
            $('#abEmployeeId').val(id);
            $('#abEmployeeName').val(name);
        }

        employeeModal.hide();
    });

    $('#btnSaveBenefit').on('click', function () {
        if (!PERMISSIONS.create) {
            return;
        }

        const formData = {
            benefitid: $('#abBenefit').val(),
            emid: $('#abEmployeeId').val(),
            amt: $('#abAmount').val().replace(/,/g, ''),
            mnth: $('#abMonth').val(),
            yr: $('#abYear').val(),
            schedule_type: $('#abScheduleType').val(),
            period: $('#abPeriod').val(),
            _token: CSRF
        };

        ajaxRequestCompat({
            method: 'POST',
            url: ROUTES.store,
            data: formData,
            successCallback: function (res) {
                addBenefitModal.hide();
                loadBenefits();
                toastSuccess(res.message ?? 'Saved successfully.');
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
                const row = res.data ?? {};

                $('#ebId').val(row.id ?? '');
                $('#ebEmployeeId').val(row.emid ?? '');
                $('#ebEmployeeName').val(row.employee_name ?? '');
                $('#ebAmount').val(money(row.amt ?? 0));
                $('#ebScheduleType').val(row.schedule_type || (Number(row.period) >= 4 ? 'weekly' : 'regular')).trigger('change');
                refreshPeriodOptions('#ebScheduleType', '#ebPeriod', String(row.post_period ?? (Number(row.period) >= 4 ? Number(row.period) - 3 : row.period)), false);

                if ($.fn.select2) {
                    $('#ebBenefit').val(String(row.benefitid ?? '')).trigger('change');
                    $('#ebMonth').val(String(row.mnth ?? '')).trigger('change');
                    $('#ebYear').val(String(row.yr ?? '')).trigger('change');
                    $('#ebPeriod').val(String(row.post_period ?? row.period ?? '')).trigger('change');
                } else {
                    $('#ebBenefit').val(row.benefitid ?? '');
                    $('#ebMonth').val(row.mnth ?? '');
                    $('#ebYear').val(row.yr ?? '');
                    $('#ebPeriod').val(row.post_period ?? row.period ?? '');
                }

                editBenefitModal.show();
            },
            errorCallback: function (xhr) {
                toastError(xhr.responseJSON?.message ?? 'Failed to fetch record.');
            }
        });
    });

    $('#btnUpdateBenefit').on('click', function () {
        if (!PERMISSIONS.edit) {
            return;
        }

        const id = $('#ebId').val();

        const formData = {
            benefitid: $('#ebBenefit').val(),
            emid: $('#ebEmployeeId').val(),
            amt: $('#ebAmount').val().replace(/,/g, ''),
            mnth: $('#ebMonth').val(),
            yr: $('#ebYear').val(),
            schedule_type: $('#ebScheduleType').val(),
            period: $('#ebPeriod').val(),
            _token: CSRF,
            _method: 'PUT'
        };

        ajaxRequestCompat({
            method: 'POST',
            url: `${ROUTES.updateBase}/${id}`,
            data: formData,
            successCallback: function (res) {
                editBenefitModal.hide();
                loadBenefits();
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
                    loadBenefits();
                    toastSuccess(res.message ?? 'Record deleted successfully.');
                },
                errorCallback: function (xhr) {
                    toastError(xhr.responseJSON?.message ?? 'Failed to delete record.');
                }
            });
        });
    });
}

$(document).ready(function () {
    restrictMoneyInput('#abAmount');
    restrictMoneyInput('#ebAmount');
    initDataTables();
    refreshPeriodOptions('#filterPayrollType', '#filterPeriod', '', true);
    refreshPeriodOptions('#abScheduleType', '#abPeriod');
    refreshPeriodOptions('#ebScheduleType', '#ebPeriod');
    initSelect2();

    addBenefitModal = new bootstrap.Modal(document.getElementById('addBenefitModal'));
    editBenefitModal = new bootstrap.Modal(document.getElementById('editBenefitModal'));
    employeeModal = new bootstrap.Modal(document.getElementById('employeeModal'));

    bindEvents();

    if (PERMISSIONS.view) {
        loadBenefits();
    }
});
