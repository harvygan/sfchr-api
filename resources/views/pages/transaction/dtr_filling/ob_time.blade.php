@extends('layouts.app')

@section('title', 'Official Business Time')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/transaction/dtr_filling/obtime.css') }}">
@endpush

@section('content')
<div class="page-section" id="obtime" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Official Business Time</h5>
                <small class="text-muted">Manage official business time records.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
                <button class="btn btn-primary" type="button" id="btnOpenObModal">
                    <i class="bi bi-plus-lg"></i> Add New
                </button>

                <input
                    type="text"
                    id="obSearch"
                    class="form-control form-control-sm table-search"
                    placeholder="Search official business..."
                >
            </div>
        </div>

        <div class="card-body p-3">
            <div class="ob-filters">
                <div class="ob-filters-row">
                    <div class="filter-item">
                        <label class="form-label mb-1" for="obFrom">From</label>
                        <input type="date" id="obFrom" class="form-control" value="{{ now()->startOfMonth()->format('Y-m-d') }}">
                    </div>

                    <div class="filter-item">
                        <label class="form-label mb-1" for="obTo">To</label>
                        <input type="date" id="obTo" class="form-control" value="{{ now()->format('Y-m-d') }}">
                    </div>

                    <div class="filter-item filter-tip">
                        <label class="form-label mb-1 d-none d-lg-block">&nbsp;</label>
                        <div class="text-muted small">
                            Tip: Changing the date range automatically reloads the records.
                        </div>
                    </div>
                </div>
            </div>

            <div class="table-wrap">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 w-100" id="obTable">
                        <thead class="table-light text-uppercase small">
                            <tr>
                                <th width="70">No.</th>
                                <th>Name</th>
                                <th width="130">Filing Date</th>
                                <th width="110" class="text-center">AM In</th>
                                <th width="110" class="text-center">AM Out</th>
                                <th width="110" class="text-center">PM In</th>
                                <th width="110" class="text-center">PM Out</th>
                                <th>Status</th>
                                <th width="170" class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="obModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form id="obForm" class="modal-content">
            @csrf
            <input type="hidden" name="id" id="ob_id">
            <input type="hidden" name="employee_id" id="employee_id">
            <input type="hidden" name="noted_by_id" id="noted_by_id">

            <div class="modal-header">
                <div class="ob-modal-title">
                    <div class="ob-modal-title-icon">
                        <i class="bi bi-briefcase"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0" id="obModalTitle">Official Business Time</h4>
                        <small class="text-muted">Fill in the official business details below.</small>
                    </div>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="ob-layout">
                    <div class="ob-stack">
                        <div class="ob-card">
                            <div class="ob-card-head">
                                <div class="ob-card-head-icon">
                                    <i class="bi bi-person-badge"></i>
                                </div>
                                <div>
                                    <h6>Basic Information</h6>
                                    <small>Employee, noted by, and filing details</small>
                                </div>
                            </div>

                            <div class="ob-card-body">
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label" for="ob_filing_date">Filing Date</label>
                                        <input type="date" class="form-control" name="filing_date" id="ob_filing_date" required>
                                    </div>

                                    <div class="col-md-8">
                                        <label class="form-label" for="employee_name">Employee</label>
                                        <div class="input-group">
                                            <input type="text" class="form-control" id="employee_name" placeholder="Select employee..." readonly required>
                                            <button class="btn btn-outline-primary" type="button" id="btnPickEmployee">
                                                <i class="bi bi-search"></i>
                                            </button>
                                            <button class="btn btn-outline-danger" type="button" id="btnClearEmployee">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="col-12">
                                        <label class="form-label" for="noted_by_name">Noted By</label>
                                        <div class="input-group">
                                            <input type="text" class="form-control" id="noted_by_name" placeholder="Select employee..." readonly required>
                                            <button class="btn btn-outline-primary" type="button" id="btnPickNotedBy">
                                                <i class="bi bi-search"></i>
                                            </button>
                                            <button class="btn btn-outline-danger" type="button" id="btnClearNotedBy">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="ob-card">
                            <div class="ob-card-head">
                                <div class="ob-card-head-icon">
                                    <i class="bi bi-file-earmark-text"></i>
                                </div>
                                <div>
                                    <h6>Official Business Details</h6>
                                    <small>Purpose, destination, and date range</small>
                                </div>
                            </div>

                            <div class="ob-card-body">
                                <div class="row g-3">
                                    <div class="col-12">
                                        <label class="form-label" for="ob_purpose">Purpose</label>
                                        <textarea class="form-control" name="purpose" id="ob_purpose" rows="3" required></textarea>
                                    </div>

                                    <div class="col-12">
                                        <label class="form-label" for="ob_destination">Destination</label>
                                        <textarea class="form-control" name="destination" id="ob_destination" rows="3" required></textarea>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label" for="ob_date_from">Date From</label>
                                        <input type="date" class="form-control" name="travel_from" id="ob_date_from" required>
                                    </div>

                                    <div class="col-md-6">
                                        <label class="form-label" for="ob_date_to">Date To</label>
                                        <input type="date" class="form-control" name="travel_to" id="ob_date_to" required>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="ob-stack">
                        <div class="ob-card">
                            <div class="ob-card-head">
                                <div class="ob-card-head-icon">
                                    <i class="bi bi-clock-history"></i>
                                </div>
                                <div>
                                    <h6>Hour Schedule</h6>
                                    <small>24-hour time entries for reflected DTR</small>
                                </div>
                            </div>

                            <div class="ob-card-body">
                                <div class="ob-inline-note">
                                    <span class="ob-pill">24-hour format</span>
                                    <span class="ob-note">Entered time will reflect to official DTR records.</span>
                                </div>

                                <div class="ob-hour-grid">
                                    <div class="ob-time-box">
                                        <label class="form-label" for="ob_am_in">AM IN</label>
                                        <input type="time" class="form-control" name="am_in" id="ob_am_in" required>
                                    </div>

                                    <div class="ob-time-box">
                                        <label class="form-label" for="ob_am_out">AM OUT</label>
                                        <input type="time" class="form-control" name="am_out" id="ob_am_out" required>
                                    </div>

                                    <div class="ob-time-box">
                                        <label class="form-label" for="ob_pm_in">PM IN</label>
                                        <input type="time" class="form-control" name="pm_in" id="ob_pm_in" required>
                                    </div>

                                    <div class="ob-time-box">
                                        <label class="form-label" for="ob_pm_out">PM OUT</label>
                                        <input type="time" class="form-control" name="pm_out" id="ob_pm_out" required>
                                    </div>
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

                <button type="submit" class="btn btn-primary modal-btn">
                    <i class="bi bi-save"></i> Save Official Business
                </button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="employeeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-3">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-bold mb-0">Employee List</h5>
                    <small class="text-muted">Select employee</small>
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
let obTable = null;
let employeeModalTable = null;
let obModalInstance = null;
let employeeModalInstance = null;
let pickerTarget = null;
let employeeRows = [];

$(document).ready(function () {
    const routes = {
        load: @json(route('transaction.dtr_filling.ob_time.load')),
        show: @json(route('transaction.dtr_filling.ob_time.show', ['id' => '__ID__'])),
        store: @json(route('transaction.dtr_filling.ob_time.store')),
        delete: @json(route('transaction.dtr_filling.ob_time.delete')),
        employees: @json(route('report.employee.list'))
    };

    const dtDom =
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

    obModalInstance = new bootstrap.Modal(document.getElementById('obModal'));
    employeeModalInstance = new bootstrap.Modal(document.getElementById('employeeModal'));

    function escapeHtml(str) {
        return String(str ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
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
        return template.replace('__ID__', id);
    }

    function initTables() {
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
            editOb($(this).data('id'));
        });

        $('#obTable tbody').on('click', '.btn-delete-ob', function () {
            deleteOb($(this).data('id'));
        });

        $('#employeeModal').on('shown.bs.modal', function () {
            employeeModalTable.columns.adjust().draw(false);
        });
    }

    function openEmployeePicker() {
        $('#employeeModalSearch').val('');
        $('#employeeFilterBranch').val('').trigger('change.select2');
        $('#employeeFilterDepartment').val('').trigger('change.select2');
        loadEmployees();
        employeeModalInstance.show();
    }

    function loadObTime() {
        $.ajax({
            url: routes.load,
            type: 'GET',
            data: {
                from: $('#obFrom').val(),
                to: $('#obTo').val()
            },
            success: function (res) {
                const list = res.data?.list || [];
                obTable.clear();

                list.forEach((row, index) => {
                    obTable.row.add([
                        index + 1,
                        escapeHtml(row.employee_name ?? ''),
                        escapeHtml(row.filing_date ?? ''),
                        escapeHtml(time12(row.am_in ?? '')),
                        escapeHtml(time12(row.am_out ?? '')),
                        escapeHtml(time12(row.pm_in ?? '')),
                        escapeHtml(time12(row.pm_out ?? '')),
                        renderStatus(row.status),
                        `
                            <div class="d-flex justify-content-end gap-1">
                                <button type="button" class="btn btn-sm btn-outline-warning ob-action-btn btn-edit-ob" data-id="${row.id}" title="Edit">
                                    <i class="bi bi-pencil-square"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger ob-action-btn btn-delete-ob" data-id="${row.id}" title="Delete">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </div>
                        `
                    ]);
                });

                obTable.draw(false);
            },
            error: function () {
                obTable.clear().draw(false);
                Swal.fire('Error', 'Unable to load official business list.', 'error');
            }
        });
    }

    function editOb(id) {
        $.ajax({
            url: routeWithId(routes.show, id),
            type: 'GET',
            success: function (res) {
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
            error: function (xhr) {
                Swal.fire('Error', xhr.responseJSON?.message || 'Unable to load record.', 'error');
            }
        });
    }

    function saveObTime() {
        $.ajax({
            url: routes.store,
            type: 'POST',
            data: $('#obForm').serialize(),
            success: function (res) {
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

    function deleteOb(id) {
        Swal.fire({
            icon: 'warning',
            title: 'Delete this record?',
            text: 'This action cannot be undone.',
            showCancelButton: true,
            confirmButtonText: 'Delete',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (!result.isConfirmed) {
                return;
            }

            $.ajax({
                url: routes.delete,
                type: 'DELETE',
                data: {
                    _token: '{{ csrf_token() }}',
                    ids: [id]
                },
                success: function (res) {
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
                error: function (xhr) {
                    Swal.fire('Error', xhr.responseJSON?.message || 'Delete failed.', 'error');
                }
            });
        });
    }

    function loadEmployees() {
        $.ajax({
            url: routes.employees,
            type: 'GET',
            success: function (res) {
                employeeRows = res.data || [];
                hydrateEmployeeFilters(employeeRows);
                renderEmployees(employeeRows);
            },
            error: function () {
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

        filtered.forEach((row, index) => {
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
                        data-id="${empId}"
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
        $('#ob_filing_date').val($('#obFrom').val() || @json(now()->format('Y-m-d')));
        $('#ob_date_from').val($('#obFrom').val() || @json(now()->format('Y-m-d')));
        $('#ob_date_to').val($('#obTo').val() || @json(now()->format('Y-m-d')));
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

    initTables();
    initSelect2();
    bindEvents();
    loadObTime();

    window.openObModal = openObModal;
});
</script>
@endpush