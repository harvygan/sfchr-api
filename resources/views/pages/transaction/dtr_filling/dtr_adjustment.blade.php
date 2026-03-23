@extends('layouts.app')

@section('title', 'DTR Adjustment')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/transaction/dtr_filling/dtradjustment.css') }}">
@endpush

@section('content')
<div class="page-section" id="employeeDtrAdjustment" role="tabpanel">
    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">DTR Adjustment</h5>
                <small class="text-muted">Maintain DTR adjustment entries and apply corrected time logs to official DTR records.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <button class="btn btn-primary btn-sm px-3 fw-semibold" type="button" id="btnOpenDtrAdjModal">
                    <i class="bi bi-plus-lg"></i> Add New
                </button>

                <input
                    type="text"
                    id="dtrAdjSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search DTR adjustment..."
                >
            </div>
        </div>

        <div class="card-body p-3">
            <div class="page-filters">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="dtrAdjFrom">From</label>
                        <input type="date" id="dtrAdjFrom" class="form-control" value="{{ now()->startOfMonth()->format('Y-m-d') }}">
                    </div>

                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1" for="dtrAdjTo">To</label>
                        <input type="date" id="dtrAdjTo" class="form-control" value="{{ now()->endOfMonth()->format('Y-m-d') }}">
                    </div>

                    <div class="col-lg-6 col-md-12">
                        <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
                        <div class="text-muted small">
                            Tip: Change date range to auto-load DTR adjustment records.
                        </div>
                    </div>
                </div>
            </div>

            <div class="table-wrap">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 w-100" id="dtrAdjTable">
                        <thead class="table-light text-uppercase small">
                            <tr>
                                <th rowspan="2" width="70" class="text-start">No.</th>
                                <th rowspan="2" style="min-width:260px;" class="text-start">Name</th>
                                <th rowspan="2" width="140" class="text-start">Date</th>
                                <th colspan="2" class="text-center">AM</th>
                                <th colspan="2" class="text-center">PM</th>
                                <th rowspan="2" width="140" class="text-end">Action</th>
                            </tr>
                            <tr>
                                <th width="120">IN</th>
                                <th width="120">OUT</th>
                                <th width="120">IN</th>
                                <th width="120">OUT</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="dtrAdjModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form id="dtrAdjForm" class="modal-content">
            @csrf
            <input type="hidden" name="id" id="dtrAdj_id">

            <div class="modal-header">
                <div class="dtradj-modal-title">
                    <div class="dtradj-modal-title-icon">
                        <i class="bi bi-clock-history"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0" id="dtrAdjModalTitle">Add DTR Adjustment</h4>
                        <small class="text-muted">Fill in the adjustment details below.</small>
                    </div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="dtradj-panel">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" for="dtrAdj_name">Employee</label>
                            <div class="input-group">
                                <input type="hidden" name="employee_id" id="dtrAdj_employee_id" value="">
                                <input
                                    type="text"
                                    class="form-control"
                                    name="name"
                                    id="dtrAdj_name"
                                    value=""
                                    placeholder="Select employee..."
                                    required
                                    readonly
                                >
                                <button class="btn btn-outline-primary" type="button" id="btnPickEmployee" title="Search employee">
                                    <i class="bi bi-search"></i>
                                </button>
                                <button class="btn btn-outline-danger" type="button" id="btnClearEmployee" title="Clear employee">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label" for="dtrAdj_purpose">Purpose</label>
                            <textarea
                                class="form-control"
                                name="purpose"
                                id="dtrAdj_purpose"
                                rows="3"
                                placeholder="Reason for adjustment..."
                            ></textarea>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label" for="dtrAdj_date_from">Date From</label>
                            <input type="date" class="form-control" name="date_from" id="dtrAdj_date_from" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label" for="dtrAdj_date_to">Date To</label>
                            <input type="date" class="form-control" name="date_to" id="dtrAdj_date_to" required>
                        </div>

                        <div class="col-12">
                            <div class="dtradj-hour-label">Hour (24-Hour Format)</div>
                        </div>

                        <div class="col-12">
                            <div class="hour-grid">
                                <div>
                                    <label class="form-label" for="dtrAdj_am_in">AM IN</label>
                                    <input type="time" class="form-control" name="am_in" id="dtrAdj_am_in">
                                </div>

                                <div>
                                    <label class="form-label" for="dtrAdj_am_out">AM OUT</label>
                                    <input type="time" class="form-control" name="am_out" id="dtrAdj_am_out">
                                </div>

                                <div>
                                    <label class="form-label" for="dtrAdj_pm_in">PM IN</label>
                                    <input type="time" class="form-control" name="pm_in" id="dtrAdj_pm_in">
                                </div>

                                <div>
                                    <label class="form-label" for="dtrAdj_pm_out">PM OUT</label>
                                    <input type="time" class="form-control" name="pm_out" id="dtrAdj_pm_out">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
                    Cancel
                </button>

                <button type="submit" class="btn btn-primary modal-btn" id="dtrAdjModalSubmit">
                    <i class="bi bi-check2-circle"></i> Save Adjustment
                </button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="employeeModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-3">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-bold mb-0">Employee List</h5>
                    <small class="text-muted">Select employee for DTR adjustment</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3 align-items-end mb-3">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold">Branch</label>
                        <select class="form-select" id="employeeFilterBranch">
                            <option value="">All Branch</option>
                        </select>
                    </div>

                    <div class="col-lg-4 col-md-6">
                        <label class="form-label fw-semibold">Department</label>
                        <select class="form-select" id="employeeFilterDepartment">
                            <option value="">All Department</option>
                        </select>
                    </div>

                    <div class="col-lg-5 col-md-12 d-flex justify-content-end">
                        <input
                            type="text"
                            id="employeeModalSearch"
                            class="form-control form-control-sm table-search"
                            placeholder="Search employee..."
                        >
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle w-100" id="employeeModalTable">
                        <thead class="table-light text-uppercase small">
                            <tr>
                                <th width="70">No.</th>
                                <th width="140">Code</th>
                                <th>Name</th>
                                <th width="200">Designation</th>
                                <th width="240">Department</th>
                                <th width="200">Branch</th>
                                <th width="120" class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
let dtrAdjTable = null;
let employeeModalTable = null;
let dtrAdjModalInstance = null;
let employeeModalInstance = null;
let employeeRows = [];

$(document).ready(function () {
    const routes = {
        list: @json(route('transaction.dtr_filling.dtr_adjustment.list')),
        store: @json(route('transaction.dtr_filling.dtr_adjustment.store')),
        show: @json(route('transaction.dtr_filling.dtr_adjustment.show', ['id' => '__ID__'])),
        delete: @json(route('transaction.dtr_filling.dtr_adjustment.delete')),
        employees: @json(route('report.employee.list'))
    };

    const dtDom =
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

    dtrAdjModalInstance = new bootstrap.Modal(document.getElementById('dtrAdjModal'));
    employeeModalInstance = new bootstrap.Modal(document.getElementById('employeeModal'));

    function escapeHtml(str) {
        return String(str ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function routeWithId(template, id) {
        return template.replace('__ID__', id);
    }

    function initTables() {
        dtrAdjTable = $('#dtrAdjTable').DataTable({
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
                emptyTable: 'No DTR adjustment records found.'
            },
            columnDefs: [
                { targets: [7], orderable: false, searchable: false, className: 'text-end' }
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
            scrollX: false,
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
        $('#dtrAdjSearch').on('keyup', function () {
            dtrAdjTable.search(this.value).draw();
        });

        $('#employeeModalSearch').on('keyup', function () {
            employeeModalTable.search(this.value).draw();
        });

        $('#dtrAdjFrom, #dtrAdjTo').on('change', function () {
            loadDtrAdjustment();
        });

        $('#btnOpenDtrAdjModal').on('click', function () {
            openDtrAdjModal();
        });

        $('#btnPickEmployee').on('click', function () {
            $('#employeeModalSearch').val('');
            $('#employeeFilterBranch').val('').trigger('change.select2');
            $('#employeeFilterDepartment').val('').trigger('change.select2');
            loadEmployees();
            employeeModalInstance.show();
        });

        $('#btnClearEmployee').on('click', function () {
            $('#dtrAdj_employee_id').val('');
            $('#dtrAdj_name').val('');
        });

        $('#employeeFilterBranch, #employeeFilterDepartment').on('change', function () {
            renderEmployeeRows(employeeRows);
        });

        $('#employeeModalTable tbody').on('click', 'button[data-pick="1"]', function () {
            $('#dtrAdj_employee_id').val($(this).data('id'));
            $('#dtrAdj_name').val($(this).data('name'));
            employeeModalInstance.hide();
        });

        $('#dtrAdjForm').on('submit', function (e) {
            e.preventDefault();
            saveDtrAdjustment();
        });

        $('#dtrAdjTable tbody').on('click', '.btn-edit-dtradj', function () {
            editDtrAdjustment($(this).data('id'));
        });

        $('#dtrAdjTable tbody').on('click', '.btn-delete-dtradj', function () {
            deleteSingleDtrAdj($(this).data('id'));
        });

        $('#employeeModal').on('shown.bs.modal', function () {
            employeeModalTable.columns.adjust().draw(false);
        });
    }

    function getFilters() {
        return {
            from: $('#dtrAdjFrom').val(),
            to: $('#dtrAdjTo').val()
        };
    }

    function loadDtrAdjustment() {
        $.ajax({
            url: routes.list,
            type: 'GET',
            data: getFilters(),
            success: function (res) {
                const list = Array.isArray(res?.data) ? res.data : [];
                const rows = list.map(function (row, index) {
                    return [
                        index + 1,
                        escapeHtml(row.name ?? row.employee_name ?? ''),
                        escapeHtml(row.date ?? row.adjustment_date ?? ''),
                        escapeHtml(row.am_in ?? ''),
                        escapeHtml(row.am_out ?? ''),
                        escapeHtml(row.pm_in ?? ''),
                        escapeHtml(row.pm_out ?? ''),
                        `
                            <div class="d-flex justify-content-end gap-1">
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-success dtradj-action-btn btn-edit-dtradj"
                                    data-id="${escapeHtml(row.id ?? '')}"
                                    title="Edit"
                                >
                                    <i class="fas fa-edit"></i>
                                </button>

                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-danger dtradj-action-btn btn-delete-dtradj"
                                    data-id="${escapeHtml(row.id ?? '')}"
                                    title="Delete"
                                >
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        `
                    ];
                });

                dtrAdjTable.clear().rows.add(rows).draw(false);
            },
            error: function () {
                dtrAdjTable.clear().draw(false);
                Swal.fire('Error', 'Unable to load DTR adjustment list.', 'error');
            }
        });
    }

    function loadEmployees() {
        $.ajax({
            url: routes.employees,
            type: 'GET',
            success: function (res) {
                employeeRows = res.data || [];
                hydrateEmployeeFilters(employeeRows);
                renderEmployeeRows(employeeRows);
            },
            error: function () {
                employeeRows = [];
                hydrateEmployeeFilters([]);
                renderEmployeeRows([]);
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
            const branchId = String(row.branch_id ?? row.branchId ?? row.branch_name ?? row.branch ?? '');
            const branchName = row.branch_name ?? row.branch ?? '';

            if (branchId && branchName && !seenBranches.has(branchId)) {
                seenBranches.add(branchId);
                $('#employeeFilterBranch').append(new Option(branchName, branchId, false, false));
            }

            const departmentId = String(row.department_id ?? row.dept_id ?? row.departmentId ?? row.department_name ?? row.department ?? '');
            const departmentName = row.department_name ?? row.department ?? '';

            if (departmentId && departmentName && !seenDepartments.has(departmentId)) {
                seenDepartments.add(departmentId);
                $('#employeeFilterDepartment').append(new Option(departmentName, departmentId, false, false));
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

    function renderEmployeeRows(rows) {
        const branchId = String($('#employeeFilterBranch').val() || '');
        const departmentId = String($('#employeeFilterDepartment').val() || '');

        const filtered = rows.filter(function (row) {
            const rowBranch = String(row.branch_id ?? row.branchId ?? row.branch_name ?? row.branch ?? '');
            const rowDepartment = String(row.department_id ?? row.dept_id ?? row.departmentId ?? row.department_name ?? row.department ?? '');

            if (branchId && rowBranch !== branchId) {
                return false;
            }

            if (departmentId && rowDepartment !== departmentId) {
                return false;
            }

            return true;
        });

        employeeModalTable.clear();

        filtered.forEach(function (row, index) {
            const empId = row.id ?? row.employee_id ?? '';
            const code = row.code ?? row.emp_code ?? row.id_number ?? '';
            const name = row.employee_name ?? row.name ?? '';
            const designation = row.designation ?? row.position ?? '';
            const department = row.department_name ?? row.department ?? '';
            const branch = row.branch_name ?? row.branch ?? '';

            employeeModalTable.row.add([
                index + 1,
                escapeHtml(code),
                escapeHtml(name),
                escapeHtml(designation),
                escapeHtml(department),
                escapeHtml(branch),
                `
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-primary fw-semibold"
                        data-pick="1"
                        data-id="${escapeHtml(empId)}"
                        data-name="${escapeHtml(name)}"
                    >
                        Select
                    </button>
                `
            ]);
        });

        employeeModalTable.draw(false);
        employeeModalTable.columns.adjust().draw(false);
    }

    function saveDtrAdjustment() {
        const payload = {
            _token: @json(csrf_token()),
            id: $('#dtrAdj_id').val(),
            employee_id: $('#dtrAdj_employee_id').val(),
            name: $('#dtrAdj_name').val(),
            purpose: $('#dtrAdj_purpose').val(),
            date_from: $('#dtrAdj_date_from').val(),
            date_to: $('#dtrAdj_date_to').val(),
            am_in: $('#dtrAdj_am_in').val(),
            am_out: $('#dtrAdj_am_out').val(),
            pm_in: $('#dtrAdj_pm_in').val(),
            pm_out: $('#dtrAdj_pm_out').val()
        };

        if (!payload.employee_id) {
            Swal.fire('Validation Error', 'Please select an employee.', 'warning');
            return;
        }

        if (!payload.purpose) {
            Swal.fire('Validation Error', 'Purpose is required.', 'warning');
            return;
        }

        if (!payload.am_in && !payload.am_out && !payload.pm_in && !payload.pm_out) {
            Swal.fire('Validation Error', 'At least one time entry is required.', 'warning');
            return;
        }

        $.ajax({
            url: routes.store,
            type: 'POST',
            data: payload,
            success: function (res) {
                if (res.status || res.success) {
                    Swal.fire('Saved', res.message || 'DTR adjustment has been saved.', 'success');
                    dtrAdjModalInstance.hide();
                    loadDtrAdjustment();
                    return;
                }

                Swal.fire('Error', res.message || 'Save failed.', 'error');
            },
            error: function (xhr) {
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

    function editDtrAdjustment(id) {
        $.ajax({
            url: routeWithId(routes.show, id),
            type: 'GET',
            success: function (res) {
                const row = res?.data;

                if (!row) {
                    Swal.fire('Error', 'Record not found.', 'error');
                    return;
                }

                $('#dtrAdj_id').val(row.id ?? '');
                $('#dtrAdj_employee_id').val(row.employee_id ?? '');
                $('#dtrAdj_name').val(row.name ?? row.employee_name ?? '');
                $('#dtrAdj_purpose').val(row.purpose ?? '');
                $('#dtrAdj_date_from').val(row.date_from ?? row.adjustment_date ?? '');
                $('#dtrAdj_date_to').val(row.date_to ?? row.adjustment_date ?? '');
                $('#dtrAdj_am_in').val(String(row.am_in ?? '').slice(0, 5));
                $('#dtrAdj_am_out').val(String(row.am_out ?? '').slice(0, 5));
                $('#dtrAdj_pm_in').val(String(row.pm_in ?? '').slice(0, 5));
                $('#dtrAdj_pm_out').val(String(row.pm_out ?? '').slice(0, 5));

                $('#dtrAdjModalTitle').text('Edit DTR Adjustment');
                dtrAdjModalInstance.show();
            },
            error: function () {
                Swal.fire('Error', 'Unable to load record.', 'error');
            }
        });
    }

    function deleteSingleDtrAdj(id) {
        if (!id) {
            Swal.fire('Error', 'Invalid record.', 'error');
            return;
        }

        Swal.fire({
            title: 'Delete record?',
            text: 'This action cannot be undone.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Delete'
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            $.ajax({
                url: routes.delete,
                type: 'DELETE',
                data: {
                    ids: [id],
                    _token: @json(csrf_token())
                },
                success: function (res) {
                    if (res.status || res.success) {
                        Swal.fire('Deleted', res.message || 'Record deleted successfully.', 'success');
                        loadDtrAdjustment();
                        return;
                    }

                    Swal.fire('Error', res.message || 'Delete failed.', 'error');
                },
                error: function (xhr) {
                    Swal.fire('Error', xhr.responseJSON?.message || 'Delete failed.', 'error');
                }
            });
        });
    }

    function resetDtrAdjForm() {
        $('#dtrAdjForm')[0].reset();
        $('#dtrAdj_id').val('');
        $('#dtrAdj_employee_id').val('');
        $('#dtrAdj_name').val('');
        $('#dtrAdj_purpose').val('');
        $('#dtrAdj_date_from').val($('#dtrAdjFrom').val());
        $('#dtrAdj_date_to').val($('#dtrAdjTo').val());
        $('#dtrAdj_am_in').val('08:00');
        $('#dtrAdj_am_out').val('12:00');
        $('#dtrAdj_pm_in').val('13:00');
        $('#dtrAdj_pm_out').val('17:00');
    }

    function openDtrAdjModal() {
        resetDtrAdjForm();
        $('#dtrAdjModalTitle').text('Add DTR Adjustment');
        dtrAdjModalInstance.show();
    }

    initTables();
    initSelect2();
    bindEvents();
    loadDtrAdjustment();

    window.openDtrAdjModal = openDtrAdjModal;
});
</script>
@endpush