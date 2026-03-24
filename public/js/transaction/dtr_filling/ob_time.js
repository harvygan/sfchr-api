const CFG = window.pageConfig || {};
const ROUTES = CFG.routes || {};
const PERMISSIONS = CFG.permissions || {};
const CSRF = CFG.csrfToken || '';

let obTable = null;
let employeeModalTable = null;
let obModalInstance = null;
let employeeModalInstance = null;
let pickerTarget = null;
let employeeRows = [];

$(document).ready(function () {
    initModals();
    initTables();
    initSelect2();
    bindEvents();
    applyPermissionUI();

    if (PERMISSIONS.view) {
        loadObTime();
    }
});

function initModals() {
    const obModalEl = document.getElementById('obModal');
    const employeeModalEl = document.getElementById('employeeModal');

    if (obModalEl) {
        obModalInstance = new bootstrap.Modal(obModalEl);
    }

    if (employeeModalEl) {
        employeeModalInstance = new bootstrap.Modal(employeeModalEl);
    }
}

function initTables() {
    const dtDom =
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

    obTable = $('#obTable').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        dom: dtDom,
        pageLength: 10,
        language: {
            emptyTable: 'No official business records found.'
        },
        columnDefs: [
            { targets: [3, 4, 5, 6], className: 'text-center' },
            { targets: [8], orderable: false, searchable: false, className: 'text-end' }
        ]
    });

    employeeModalTable = $('#employeeModalTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        dom: dtDom,
        pageLength: 10,
        language: {
            emptyTable: 'No employees found.'
        },
        columnDefs: [
            { targets: [6], orderable: false, searchable: false, className: 'text-center' }
        ]
    });
}

function initSelect2() {
    if (!$.fn.select2) {
        return;
    }

    $('#employeeFilterBranch').select2({
        width: '100%',
        placeholder: 'All Branch',
        allowClear: true,
        dropdownParent: $('#employeeModal')
    });

    $('#employeeFilterDepartment').select2({
        width: '100%',
        placeholder: 'All Department',
        allowClear: true,
        dropdownParent: $('#employeeModal')
    });
}

function bindEvents() {
    $('#obSearch').on('keyup', function () {
        obTable.search(this.value).draw();
    });

    $('#employeeModalSearch').on('keyup', function () {
        employeeModalTable.search(this.value).draw();
    });

    $('#obFrom, #obTo').on('change', function () {
        loadObTime();
    });

    $('#btnOpenObModal').on('click', function () {
        if (!PERMISSIONS.create) {
            return;
        }
        openObModal();
    });

    $('#btnPickEmployee').on('click', function () {
        pickerTarget = 'employee';
        openEmployeePicker();
    });

    $('#btnPickNotedBy').on('click', function () {
        pickerTarget = 'noted_by';
        openEmployeePicker();
    });

    $('#btnClearEmployee').on('click', function () {
        $('#employee_id').val('');
        $('#employee_name').val('');
    });

    $('#btnClearNotedBy').on('click', function () {
        $('#noted_by_id').val('');
        $('#noted_by_name').val('');
    });

    $('#employeeFilterBranch, #employeeFilterDepartment').on('change', function () {
        renderEmployees(employeeRows);
    });

    $('#employeeModalTable tbody').on('click', 'button[data-pick="1"]', function () {
        const id = $(this).data('id');
        const name = $(this).data('name');

        if (pickerTarget === 'employee') {
            $('#employee_id').val(id);
            $('#employee_name').val(name);
        }

        if (pickerTarget === 'noted_by') {
            $('#noted_by_id').val(id);
            $('#noted_by_name').val(name);
        }

        employeeModalInstance.hide();
    });

    $('#obForm').on('submit', function (e) {
        e.preventDefault();
        saveObTime();
    });

    $('#obTable tbody').on('click', '.btn-edit-ob', function () {
        if (!PERMISSIONS.edit) {
            return;
        }
        editOb($(this).data('id'));
    });

    $('#obTable tbody').on('click', '.btn-delete-ob', function () {
        if (!PERMISSIONS.delete) {
            return;
        }
        deleteOb($(this).data('id'));
    });

    $('#employeeModal').on('shown.bs.modal', function () {
        employeeModalTable.columns.adjust().draw(false);
    });
}

function applyPermissionUI() {
    if (!PERMISSIONS.create) {
        $('#btnOpenObModal').hide();
    }
}

function openEmployeePicker() {
    $('#employeeModalSearch').val('');
    $('#employeeFilterBranch').val('').trigger('change');
    $('#employeeFilterDepartment').val('').trigger('change');
    loadEmployees();
    employeeModalInstance.show();
}

function loadObTime() {
    requestAjax({
        method: 'GET',
        url: ROUTES.load,
        data: {
            from: $('#obFrom').val(),
            to: $('#obTo').val()
        },
        successCallback: function (res) {
            const list = res.data?.list || [];
            const rows = list.map(function (row, index) {
                let actionHtml = '<div class="d-flex justify-content-end gap-1">';

                if (PERMISSIONS.edit) {
                    actionHtml += `
                        <button type="button" class="btn btn-sm btn-outline-warning ob-action-btn btn-edit-ob" data-id="${escapeAttr(row.id)}" title="Edit">
                            <i class="bi bi-pencil-square"></i>
                        </button>
                    `;
                }

                if (PERMISSIONS.delete) {
                    actionHtml += `
                        <button type="button" class="btn btn-sm btn-outline-danger ob-action-btn btn-delete-ob" data-id="${escapeAttr(row.id)}" title="Delete">
                            <i class="bi bi-trash"></i>
                        </button>
                    `;
                }

                actionHtml += '</div>';

                return [
                    index + 1,
                    escapeHtml(row.employee_name ?? ''),
                    escapeHtml(row.filing_date ?? ''),
                    escapeHtml(time12(row.am_in ?? '')),
                    escapeHtml(time12(row.am_out ?? '')),
                    escapeHtml(time12(row.pm_in ?? '')),
                    escapeHtml(time12(row.pm_out ?? '')),
                    renderStatus(row.status),
                    actionHtml
                ];
            });

            obTable.clear().rows.add(rows).draw(false);
            obTable.columns.adjust().draw(false);
        },
        errorCallback: function (xhr) {
            obTable.clear().draw(false);
            Swal.fire('Error', xhr?.responseJSON?.message || 'Unable to load official business list.', 'error');
        }
    });
}

function editOb(id) {
    requestAjax({
        method: 'GET',
        url: routeWithId(ROUTES.show, id),
        data: null,
        successCallback: function (res) {
            const row = res.data || {};

            $('#ob_id').val(row.id || '');
            $('#employee_id').val(row.employee_id || '');
            $('#employee_name').val(row.employee_name || '');
            $('#ob_filing_date').val(row.filing_date || '');
            $('#ob_purpose').val(row.purpose || '');
            $('#ob_destination').val(row.destination || '');
            $('#ob_date_from').val(row.travel_from || '');
            $('#ob_date_to').val(row.travel_to || '');
            $('#ob_am_in').val((row.am_in || '').slice(0, 5));
            $('#ob_am_out').val((row.am_out || '').slice(0, 5));
            $('#ob_pm_in').val((row.pm_in || '').slice(0, 5));
            $('#ob_pm_out').val((row.pm_out || '').slice(0, 5));
            $('#noted_by_id').val(row.noted_by_id || '');
            $('#noted_by_name').val(row.noted_by || '');

            $('#obModalTitle').text('Edit Official Business Time');
            obModalInstance.show();
        },
        errorCallback: function (xhr) {
            Swal.fire('Error', xhr.responseJSON?.message || 'Unable to load record.', 'error');
        }
    });
}

function saveObTime() {
    requestAjax({
        method: 'POST',
        url: ROUTES.store,
        data: $('#obForm').serialize(),
        successCallback: function (res) {
            if (res.status || res.success) {
                Swal.fire({
                    icon: 'success',
                    title: res.message || 'Official business saved successfully.',
                    timer: 1200,
                    showConfirmButton: false
                });

                obModalInstance.hide();
                loadObTime();
                resetObForm();
                return;
            }

            Swal.fire('Error', res.message || 'Save failed.', 'error');
        },
        errorCallback: function (xhr) {
            if (xhr.status === 422 && xhr.responseJSON?.errors) {
                const errors = xhr.responseJSON.errors;
                const firstKey = Object.keys(errors)[0];
                Swal.fire('Validation Error', errors[firstKey][0], 'warning');
                return;
            }

            Swal.fire('Error', xhr.responseJSON?.message || 'Save failed.', 'error');
        }
    });
}

function deleteOb(id) {
    Swal.fire({
        icon: 'warning',
        title: 'Delete this record?',
        text: 'This action cannot be undone.',
        showCancelButton: true,
        confirmButtonText: 'Delete',
        cancelButtonText: 'Cancel'
    }).then(function (result) {
        if (!result.isConfirmed) {
            return;
        }

        requestAjax({
            method: 'DELETE',
            url: ROUTES.delete,
            data: {
                _token: CSRF,
                ids: [id]
            },
            successCallback: function (res) {
                if (res.status || res.success) {
                    Swal.fire({
                        icon: 'success',
                        title: res.message || 'Deleted successfully.',
                        timer: 1200,
                        showConfirmButton: false
                    });

                    loadObTime();
                    return;
                }

                Swal.fire('Error', res.message || 'Delete failed.', 'error');
            },
            errorCallback: function (xhr) {
                Swal.fire('Error', xhr.responseJSON?.message || 'Delete failed.', 'error');
            }
        });
    });
}

function loadEmployees() {
    requestAjax({
        method: 'GET',
        url: ROUTES.employees,
        data: null,
        successCallback: function (res) {
            employeeRows = res.data || [];
            hydrateEmployeeFilters(employeeRows);
            renderEmployees(employeeRows);
        },
        errorCallback: function () {
            employeeRows = [];
            hydrateEmployeeFilters([]);
            renderEmployees([]);
        }
    });
}

function hydrateEmployeeFilters(rows) {
    const currentBranch = $('#employeeFilterBranch').val();
    const currentDepartment = $('#employeeFilterDepartment').val();

    $('#employeeFilterBranch').find('option:not(:first)').remove();
    $('#employeeFilterDepartment').find('option:not(:first)').remove();

    const seenBranches = new Set();
    const seenDepartments = new Set();

    rows.forEach(function (row) {
        const branch = row.branch_name ?? row.branch ?? '';
        const department = row.department_name ?? row.department ?? '';

        if (branch && !seenBranches.has(branch)) {
            seenBranches.add(branch);
            $('#employeeFilterBranch').append(new Option(branch, branch, false, false));
        }

        if (department && !seenDepartments.has(department)) {
            seenDepartments.add(department);
            $('#employeeFilterDepartment').append(new Option(department, department, false, false));
        }
    });

    $('#employeeFilterBranch').val(
        currentBranch && $('#employeeFilterBranch option[value="' + currentBranch + '"]').length ? currentBranch : ''
    );

    $('#employeeFilterDepartment').val(
        currentDepartment && $('#employeeFilterDepartment option[value="' + currentDepartment + '"]').length ? currentDepartment : ''
    );

    if ($.fn.select2) {
        $('#employeeFilterBranch').trigger('change.select2');
        $('#employeeFilterDepartment').trigger('change.select2');
    }
}

function renderEmployees(rows) {
    const branch = String($('#employeeFilterBranch').val() || '');
    const department = String($('#employeeFilterDepartment').val() || '');

    const filtered = rows.filter(function (row) {
        const rowBranch = String(row.branch_name ?? row.branch ?? '');
        const rowDepartment = String(row.department_name ?? row.department ?? '');

        if (branch && rowBranch !== branch) return false;
        if (department && rowDepartment !== department) return false;

        return true;
    });

    employeeModalTable.clear();

    filtered.forEach(function (row, index) {
        const empId = row.id ?? row.employee_id ?? '';
        const code = row.code ?? row.emp_code ?? row.id_number ?? '';
        const name = row.employee_name ?? row.name ?? '';
        const designation = row.designation ?? row.position ?? '';
        const dept = row.department_name ?? row.department ?? '';
        const branchName = row.branch_name ?? row.branch ?? '';

        employeeModalTable.row.add([
            index + 1,
            escapeHtml(code),
            escapeHtml(name),
            escapeHtml(designation),
            escapeHtml(dept),
            escapeHtml(branchName),
            `
                <button
                    type="button"
                    class="btn btn-sm btn-outline-primary fw-semibold"
                    data-pick="1"
                    data-id="${escapeAttr(empId)}"
                    data-name="${escapeAttr(name)}"
                >
                    Select
                </button>
            `
        ]);
    });

    employeeModalTable.draw(false);
    employeeModalTable.columns.adjust().draw(false);
}

function renderStatus(status) {
    const raw = status ?? 'For approval of immediate superior';
    const value = String(raw).toLowerCase();

    if (value === 'approved') {
        return '<span class="badge bg-success">Approved</span>';
    }

    if (value.includes('disapproved')) {
        return '<span class="badge bg-danger">' + escapeHtml(raw) + '</span>';
    }

    return '<span class="badge bg-warning text-dark">' + escapeHtml(raw) + '</span>';
}

function resetObForm() {
    $('#obForm')[0].reset();
    $('#ob_id').val('');
    $('#employee_id').val('');
    $('#employee_name').val('');
    $('#noted_by_id').val('');
    $('#noted_by_name').val('');
    $('#ob_filing_date').val($('#obFrom').val() || getTodayDate());
    $('#ob_date_from').val($('#obFrom').val() || getTodayDate());
    $('#ob_date_to').val($('#obTo').val() || getTodayDate());
    $('#ob_am_in').val('08:00');
    $('#ob_am_out').val('12:00');
    $('#ob_pm_in').val('13:00');
    $('#ob_pm_out').val('17:00');
    $('#obModalTitle').text('Official Business Time');
}

function openObModal() {
    resetObForm();
    obModalInstance.show();
}

function time12(value) {
    if (!value) return '';

    const parts = String(value).split(':');
    if (parts.length < 2) return value;

    let hour = parseInt(parts[0], 10);
    const minute = parts[1];
    const ampm = hour >= 12 ? 'pm' : 'am';

    hour = hour % 12;
    if (hour === 0) hour = 12;

    return `${String(hour).padStart(2, '0')}:${minute} ${ampm}`;
}

function routeWithId(template, id) {
    return String(template || '').replace('__ID__', id);
}

function requestAjax(options) {
    if (typeof ajaxRequest === 'function') {
        return ajaxRequest(options);
    }

    $.ajax({
        url: options.url,
        type: options.method || 'GET',
        data: options.data || {},
        headers: {
            'X-CSRF-TOKEN': CSRF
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

function getTodayDate() {
    const date = new Date();
    const month = `${date.getMonth() + 1}`.padStart(2, '0');
    const day = `${date.getDate()}`.padStart(2, '0');
    return `${date.getFullYear()}-${month}-${day}`;
}

function escapeHtml(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}

function escapeAttr(str) {
    return String(str ?? '')
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#039;');
}