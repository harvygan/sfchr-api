const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let deductionsTable;
let employeeTable;
let employeeModal;
let searchTimer = null;

const dtDom = 't';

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

function initDataTables() {
    deductionsTable = $('#deductionsTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom,
        pageLength: 10,
        language: {
            emptyTable: 'No member obligatory deduction records found.'
        },
        columnDefs: [
            { targets: [0, 2], className: 'text-center' }
        ]
    });
    window.LeaveCreditDataTableFooter?.bind(deductionsTable);

    employeeTable = $('#employeeTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: true,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        scrollX: false,
        dom: dtDom,
        pageLength: 10,
        language: {
            emptyTable: 'No employees found.'
        },
        columnDefs: [
            { targets: [0, 5], className: 'text-center' },
            { targets: [5], orderable: false, searchable: false }
        ]
    });
    window.LeaveCreditDataTableFooter?.bind(employeeTable);
}

function initSelect2() {
    if (!$.fn.select2) {
        return;
    }

    const s2Base = {
        width: 'resolve',
        dropdownAutoWidth: false
    };

    if (!$('#deductionsSelect').hasClass('select2-hidden-accessible')) {
        $('#deductionsSelect').select2({
            ...s2Base,
            placeholder: 'Deductions',
            allowClear: true
        });
    }

    if (!$('#employeeFilterBranch').hasClass('select2-hidden-accessible')) {
        $('#employeeFilterBranch').select2({
            ...s2Base,
            placeholder: 'All Branch',
            allowClear: true,
            dropdownParent: $('#employeeModal')
        });
    }

    if (!$('#employeeFilterDepartment').hasClass('select2-hidden-accessible')) {
        $('#employeeFilterDepartment').select2({
            ...s2Base,
            placeholder: 'All Department',
            allowClear: true,
            dropdownParent: $('#employeeModal')
        });
    }
}

function buildDeductionAction(record) {
    if (!PERMISSIONS.delete) {
        return '<span class="text-muted small">No Access</span>';
    }

    return `
        <button
            type="button"
            title="Delete"
            class="btn btn-sm btn-outline-danger btn-delete-member-obli"
            data-del-id="${record.deducmember_id}"
        >
            <i class="fas fa-trash"></i>
        </button>
    `;
}

function buildEmployeeAction(record) {
    if (!PERMISSIONS.edit) {
        return '<span class="text-muted small">No Access</span>';
    }

    return `
        <button
            type="button"
            class="btn btn-sm btn-outline-primary fw-semibold btn-pick-employee"
            data-pick-emp="1"
            data-id="${record.id}"
        >
            Select
        </button>
    `;
}

function loadDeductionsOptions() {
    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.deductions,
        successCallback: function (res) {
            const select = $('#deductionsSelect');
            const list = Array.isArray(res.data) ? res.data : [];

            select.empty().append('<option value="">Deductions</option>');

            list.forEach(function (d) {
                select.append(`<option value="${d.id}">${escapeHtml(d.name)}</option>`);
            });

            if ($.fn.select2) {
                select.trigger('change.select2');
            }
        },
        errorCallback: function () {
            Swal.fire('Error', 'Failed to load deductions.', 'error');
        }
    });
}

function loadDeductionsTable() {
    const deductionId = $('#deductionsSelect').val();
    const search = $('#deductionsSearch').val();

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.load,
        data: {
            deduction_id: deductionId,
            search: search
        },
        successCallback: function (res) {
            const list = Array.isArray(res.data) ? res.data : [];

            const rows = list.map(function (r, index) {
                return [
                    index + 1,
                    escapeHtml(r.name ?? ''),
                    buildDeductionAction(r)
                ];
            });

            deductionsTable.clear().rows.add(rows).draw(false);
        },
        errorCallback: function () {
            deductionsTable.clear().draw(false);
            Swal.fire('Error', 'Failed to load table data.', 'error');
        }
    });
}

function hydratePickerFilters(branches, departments) {
    const branchVal = $('#employeeFilterBranch').val();
    const deptVal = $('#employeeFilterDepartment').val();

    $('#employeeFilterBranch').find('option:not(:first)').remove();
    $('#employeeFilterDepartment').find('option:not(:first)').remove();

    branches.forEach(function (row) {
        $('#employeeFilterBranch').append(new Option(row.name, row.id, false, false));
    });

    departments.forEach(function (row) {
        $('#employeeFilterDepartment').append(new Option(row.name, row.id, false, false));
    });

    if (branchVal && $('#employeeFilterBranch option[value="' + branchVal + '"]').length) {
        $('#employeeFilterBranch').val(branchVal);
    } else {
        $('#employeeFilterBranch').val('');
    }

    if (deptVal && $('#employeeFilterDepartment option[value="' + deptVal + '"]').length) {
        $('#employeeFilterDepartment').val(deptVal);
    } else {
        $('#employeeFilterDepartment').val('');
    }

    if ($.fn.select2) {
        $('#employeeFilterBranch').trigger('change.select2');
        $('#employeeFilterDepartment').trigger('change.select2');
    }
}

function renderEmployeePickerRows(rows) {
    employeeTable.clear();

    rows.forEach(function (r, index) {
        employeeTable.row.add([
            index + 1,
            escapeHtml(r.code ?? ''),
            escapeHtml(r.name ?? ''),
            escapeHtml(r.department_name ?? ''),
            escapeHtml(r.branch_name ?? ''),
            buildEmployeeAction(r)
        ]);
    });

    employeeTable.draw(false);
    employeeTable.columns.adjust().draw(false);
}

function loadEmployeesForPicker(callback = null) {
    const deductionId = $('#deductionsSelect').val();

    ajaxRequestCompat({
        method: 'GET',
        url: ROUTES.employees,
        data: {
            deduction_id: deductionId,
            search: $('#employeeModalSearch').val(),
            branch_id: $('#employeeFilterBranch').val(),
            department_id: $('#employeeFilterDepartment').val()
        },
        successCallback: function (res) {
            const employees = Array.isArray(res.data?.employees) ? res.data.employees : [];
            const branches = Array.isArray(res.data?.branches) ? res.data.branches : [];
            const departments = Array.isArray(res.data?.departments) ? res.data.departments : [];

            hydratePickerFilters(branches, departments);
            renderEmployeePickerRows(employees);

            if (typeof callback === 'function') {
                callback();
            }
        },
        errorCallback: function () {
            renderEmployeePickerRows([]);
            Swal.fire('Error', 'Failed to load employees.', 'error');
        }
    });
}

function openEmployeePicker() {
    if (!PERMISSIONS.edit) {
        return;
    }

    const deductionId = $('#deductionsSelect').val();

    if (!deductionId) {
        Swal.fire('Warning', 'Please select a deduction first.', 'warning');
        return;
    }

    $('#employeeModalSearch').val('');
    $('#employeeFilterBranch').val('').trigger('change.select2');
    $('#employeeFilterDepartment').val('').trigger('change.select2');

    loadEmployeesForPicker(function () {
        employeeModal.show();
    });
}

function saveMemberObligatoryDeduction(memberId) {
    if (!PERMISSIONS.edit) {
        return;
    }

    const deductionId = $('#deductionsSelect').val();

    ajaxRequestCompat({
        method: 'POST',
        url: ROUTES.save,
        data: {
            _token: CSRF,
            member_id: memberId,
            deduction_id: deductionId
        },
        successCallback: function (res) {
            Swal.fire({
                icon: 'success',
                title: 'Added!',
                text: res.message || 'Employee added successfully.',
                timer: 1200,
                showConfirmButton: false
            });

            employeeModal.hide();
            loadDeductionsTable();
        },
        errorCallback: function (xhr) {
            if (xhr?.status === 422) {
                Swal.fire('Warning', xhr?.responseJSON?.message || 'Employee already assigned.', 'warning');
                return;
            }

            Swal.fire('Error', xhr?.responseJSON?.message || 'Save failed.', 'error');
        }
    });
}

function deleteMemberObligatoryDeduction(id) {
    if (!PERMISSIONS.delete) {
        return;
    }

    Swal.fire({
        title: 'Delete record?',
        text: 'This will remove the employee from the selected deduction.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, delete'
    }).then((result) => {
        if (!result.isConfirmed) {
            return;
        }

        ajaxRequestCompat({
            method: 'DELETE',
            url: ROUTES.delete,
            data: {
                _token: CSRF,
                id: id
            },
            successCallback: function (res) {
                Swal.fire({
                    icon: 'success',
                    title: 'Deleted!',
                    text: res.message || 'Record deleted successfully.',
                    timer: 1200,
                    showConfirmButton: false
                });

                loadDeductionsTable();
            },
            errorCallback: function (xhr) {
                Swal.fire('Error', xhr?.responseJSON?.message || 'Delete failed.', 'error');
            }
        });
    });
}

function bindEvents() {
    $('#deductionsSearch').on('keyup', function () {
        deductionsTable.search(this.value).draw();

        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () {
            loadDeductionsTable();
        }, 300);
    });

    $('#deductionsSelect').on('change', function () {
        loadDeductionsTable();
    });

    $('#btnAddMemberObli').on('click', function () {
        openEmployeePicker();
    });

    $('#employeeFilterBranch, #employeeFilterDepartment').on('change', function () {
        loadEmployeesForPicker();
    });

    $('#employeeModalSearch').on('keyup', function () {
        loadEmployeesForPicker();
    });

    $('#employeeTable tbody').on('click', '.btn-pick-employee', function (e) {
        e.preventDefault();
        saveMemberObligatoryDeduction($(this).attr('data-id'));
    });

    $('#deductionsTable tbody').on('click', '.btn-delete-member-obli', function () {
        deleteMemberObligatoryDeduction($(this).attr('data-del-id'));
    });

    $('#employeeModal').on('shown.bs.modal', function () {
        employeeTable.columns.adjust().draw(false);
    });
}

$(document).ready(function () {
    initDataTables();
    initSelect2();
    employeeModal = new bootstrap.Modal(document.getElementById('employeeModal'));
    bindEvents();

    if (PERMISSIONS.view) {
        loadDeductionsOptions();
        loadDeductionsTable();
    }
});
