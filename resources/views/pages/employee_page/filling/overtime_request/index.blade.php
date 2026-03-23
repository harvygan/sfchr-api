@extends('layouts.app')

@section('title', 'Overtime Request')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/overtimerequest.css') }}">

<style>
    #otSearch {
        width: 260px;
    }

    #employeeModalSearch {
        width: 280px;
    }

    #employeeModalTable {
        width: 100% !important;
        margin: 0 !important;
    }

    #employeeModalTable th,
    #employeeModalTable td {
        white-space: nowrap;
        vertical-align: middle;
    }

    @media (max-width: 992px) {
        #employeeModalSearch {
            width: 100%;
        }
    }
</style>
@endpush

@section('content')
<div class="page-section" id="employeeOT" role="tabpanel">

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Overtime Request</h5>
                <small class="text-muted">Manage employee overtime requests.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap">
                <input type="text" id="otSearch" class="form-control form-control-sm table-search" placeholder="Search overtime request...">

                @can('employee filling overtime request')
                <button type="button" class="btn btn-primary btn-sm px-3" id="btnAddOT">
                    <i class="bi bi-plus-lg"></i> Add New
                </button>
                @endcan
            </div>
        </div>

        <div class="card-body p-3">
            <div class="page-filters mb-3">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1">Filing Date From</label>
                        <input type="date" class="form-control" id="dateFrom" value="{{ now()->startOfMonth()->format('Y-m-d') }}">
                    </div>

                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold mb-1">To</label>
                        <input type="date" class="form-control" id="dateTo" value="{{ now()->format('Y-m-d') }}">
                    </div>
                </div>
            </div>

            <div class="table-wrap">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 w-100" id="otTable">
                        <thead class="table-light text-uppercase small">
                            <tr>
                                <th width="70">No.</th>
                                <th width="130">Filing Date</th>
                                <th width="180">Inclusive Date</th>
                                <th>Purpose</th>
                                <th width="230">Status</th>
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

@can('employee filling overtime request')
<div class="modal fade" id="otModal" tabindex="-1" aria-labelledby="otModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form id="otForm" class="modal-content">
            @csrf
            <input type="hidden" name="id" id="ot_id">

            <div class="modal-header">
                <div class="ot-modal-title">
                    <div class="ot-modal-title-icon">
                        <i class="bi bi-clock"></i>
                    </div>
                    <div>
                        <h4 class="modal-title fw-semibold mb-0" id="otModalLabel">Overtime Request</h4>
                        <small>Create or update an overtime request.</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="ot-layout">

                    <div class="ot-stack">
                        <div class="ot-card">
                            <div class="ot-card-head">
                                <div class="ot-card-head-icon">
                                    <i class="bi bi-clock-history"></i>
                                </div>
                                <div>
                                    <h6>Inclusive Hours</h6>
                                    <small>Covered overtime schedule</small>
                                </div>
                            </div>

                            <div class="ot-card-body">
                                <div class="ot-inline-note">
                                    <span class="ot-pill">24-hour format</span>
                                    <span class="ot-note">Set the overtime hours clearly</span>
                                </div>

                                <div class="ot-time-box">
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label">AM In</label>
                                            <input type="time" class="form-control" name="am_in" id="am_in" value="08:00">
                                        </div>

                                        <div class="col-md-6">
                                            <label class="form-label">AM Out</label>
                                            <input type="time" class="form-control" name="am_out" id="am_out" value="12:00">
                                        </div>
                                    </div>
                                </div>

                                <div class="ot-time-box">
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label">PM In</label>
                                            <input type="time" class="form-control" name="pm_in" id="pm_in" value="13:00">
                                        </div>

                                        <div class="col-md-6">
                                            <label class="form-label">PM Out</label>
                                            <input type="time" class="form-control" name="pm_out" id="pm_out" value="17:00">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="ot-card">
                            <div class="ot-card-head">
                                <div class="ot-card-head-icon">
                                    <i class="bi bi-person-check"></i>
                                </div>
                                <div>
                                    <h6>Approval Routing</h6>
                                    <small>Assign employees involved in the routing</small>
                                </div>
                            </div>

                            <div class="ot-card-body">
                                <div class="ot-routing-grid">
                                    <div class="ot-input-block">
                                        <label class="form-label">Filed By</label>
                                        <div class="input-group">
                                            <input type="hidden" name="filed_by_id" id="filed_by_id" value="{{ $employeeId }}">
                                            <input type="text" class="form-control" id="filed_by" value="{{ $employeeName }}" readonly>
                                        </div>
                                    </div>

                                    <div class="ot-input-block">
                                        <label class="form-label">Immediate Superior</label>
                                        <div class="input-group ot-picker-group">
                                            <input type="hidden" name="immediate_superior_id" id="immediate_superior_id">
                                            <input type="text" class="form-control" id="immediate_superior" placeholder="Select employee..." readonly>
                                            <button class="btn btn-outline-primary" type="button" id="btnPickImmediateSuperior">
                                                <i class="bi bi-search"></i>
                                            </button>
                                            <button class="btn btn-outline-danger" type="button" id="btnClearImmediateSuperior">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="ot-input-block">
                                        <label class="form-label">HRAD</label>
                                        <div class="input-group ot-picker-group">
                                            <input type="hidden" name="hrad_id" id="hrad_id">
                                            <input type="text" class="form-control" id="hrad" placeholder="Select employee..." readonly>
                                            <button class="btn btn-outline-primary" type="button" id="btnPickHrad">
                                                <i class="bi bi-search"></i>
                                            </button>
                                            <button class="btn btn-outline-danger" type="button" id="btnClearHrad">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="ot-input-block">
                                        <label class="form-label">Approved By</label>
                                        <div class="input-group ot-picker-group">
                                            <input type="hidden" name="approved_by_id" id="approved_by_id">
                                            <input type="text" class="form-control" id="approved_by" placeholder="Select employee..." readonly>
                                            <button class="btn btn-outline-primary" type="button" id="btnPickApprovedBy">
                                                <i class="bi bi-search"></i>
                                            </button>
                                            <button class="btn btn-outline-danger" type="button" id="btnClearApprovedBy">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="ot-stack">
                        <div class="ot-card">
                            <div class="ot-card-head">
                                <div class="ot-card-head-icon">
                                    <i class="bi bi-person-badge"></i>
                                </div>
                                <div>
                                    <h6>Basic Information</h6>
                                    <small>Employee and filing details</small>
                                </div>
                            </div>

                            <div class="ot-card-body">
                                <div class="row g-3">
                                    <div class="col-lg-4">
                                        <label class="form-label">Filing Date</label>
                                        <input type="date" class="form-control" name="filing_date" id="filing_date" value="{{ now()->format('Y-m-d') }}" required>
                                    </div>

                                    <div class="col-lg-8">
                                        <label class="form-label">Employee Name</label>
                                        <input type="text" class="form-control" id="employee_name" value="{{ $employeeName }}" readonly>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="ot-card">
                            <div class="ot-card-head">
                                <div class="ot-card-head-icon">
                                    <i class="bi bi-file-earmark-text"></i>
                                </div>
                                <div>
                                    <h6>Overtime Details</h6>
                                    <small>Purpose and inclusive date range</small>
                                </div>
                            </div>

                            <div class="ot-card-body">
                                <div class="row g-3">
                                    <div class="col-12">
                                        <label class="form-label">Purpose</label>
                                        <textarea class="form-control" rows="3" name="purpose" id="purpose" placeholder="Enter purpose" required></textarea>
                                    </div>

                                    <div class="col-12">
                                        <div class="ot-date-grid">
                                            <div>
                                                <label class="form-label">Date From</label>
                                                <input type="date" class="form-control" name="inclusive_from" id="inclusive_from" value="{{ now()->format('Y-m-d') }}" required>
                                            </div>

                                            <div>
                                                <label class="form-label">Date To</label>
                                                <input type="date" class="form-control" name="inclusive_to" id="inclusive_to" value="{{ now()->format('Y-m-d') }}" required>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="col-12">
                                        <label class="form-label">Target Accomplishment</label>
                                        <textarea class="form-control" rows="3" name="target_accomplishment" id="target_accomplishment" placeholder="Enter target accomplishment"></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg"></i> Cancel
                </button>

                <button type="button" class="btn btn-light border modal-btn" id="btnNewOT">
                    <i class="bi bi-arrow-clockwise"></i> Reset
                </button>

                <button type="submit" class="btn btn-primary modal-btn">
                    <i class="bi bi-check2-circle"></i> Save Overtime Request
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
                    <h5 class="modal-title fw-bold mb-0" id="employeeModalLabel">Employee List</h5>
                    <small class="text-muted">Choose employee for routing</small>
                </div>

                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3 align-items-end mb-3">
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label fw-semibold">Branch</label>
                        <select class="form-select" id="empFilterBranch">
                            <option value="">All Branch</option>
                            @foreach($branches as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-lg-4 col-md-6">
                        <label class="form-label fw-semibold">Department</label>
                        <select class="form-select" id="empFilterDepartment">
                            <option value="">All Department</option>
                            @foreach($departments as $department)
                                <option value="{{ $department->id }}">{{ $department->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-lg-5 col-md-12 d-flex justify-content-end">
                        <input type="text" id="employeeModalSearch" class="form-control form-control-sm table-search" placeholder="Search employee...">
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
@endcan
@endsection

@push('scripts')
<script>
let otTable = null;
let employeeModalTable = null;
let employeeModalInstance = null;
let otModalInstance = null;
let pickerTarget = null;

$(document).ready(function () {
    const canManage = @json(auth()->user()?->can('employee filling overtime request'));
    const listUrl = @json(route('employee_page.filling.overtime_request.list'));
    const storeUrl = @json(route('employee_page.filling.overtime_request.store'));
    const showUrl = @json(route('employee_page.filling.overtime_request.show', ['id' => '__ID__']));
    const deleteUrl = @json(route('employee_page.filling.overtime_request.delete', ['id' => '__ID__']));
    const employeeListUrl = @json(route('employee_page.filling.overtime_request.employees'));

    const defaults = {
        today: @json(now()->format('Y-m-d')),
        employeeId: @json($employeeId),
        employeeName: @json($employeeName),
        supervisorId: @json($supervisorId),
        supervisorName: @json($supervisorName),
        hrHeadId: @json($hrHeadId),
        hrHeadName: @json($hrHeadName),
    };

    const employeeModalEl = document.getElementById('employeeModal');
    const otModalEl = document.getElementById('otModal');

    if (employeeModalEl) {
        employeeModalInstance = new bootstrap.Modal(employeeModalEl);
    }

    if (otModalEl) {
        otModalInstance = new bootstrap.Modal(otModalEl);
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function decodeHtml(str) {
        return $('<div>').html(str ?? '').text();
    }

    function formatDisplayTime(value) {
        if (!value) return '';

        const text = String(value).trim();
        const match = text.match(/^(\d{1,2}):(\d{2})(?::\d{2})?$/);

        if (!match) {
            return text;
        }

        let hour = parseInt(match[1], 10);
        const minute = match[2];
        const suffix = hour >= 12 ? 'pm' : 'am';

        hour = hour % 12;
        if (hour === 0) {
            hour = 12;
        }

        return `${String(hour).padStart(2, '0')}:${minute} ${suffix}`;
    }

    function routeWithId(template, id) {
        return template.replace('__ID__', id);
    }

    function resetEmployeePickerFilters() {
        $('#employeeModalSearch').val('');
        $('#empFilterBranch').val('');
        $('#empFilterDepartment').val('');

        if ($.fn.select2) {
            $('#empFilterBranch').trigger('change.select2');
            $('#empFilterDepartment').trigger('change.select2');
        }
    }

    function initEmployeePickerFilters() {
        const s2 = { width: 'resolve', dropdownAutoWidth: false };

        if ($.fn.select2) {
            $('#empFilterBranch').select2({
                ...s2,
                placeholder: 'All Branch',
                allowClear: true,
                dropdownParent: $('#employeeModal')
            });

            $('#empFilterDepartment').select2({
                ...s2,
                placeholder: 'All Department',
                allowClear: true,
                dropdownParent: $('#employeeModal')
            });
        }
    }

    otTable = $('#otTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
        pageLength: 10,
        language: {
            emptyTable: 'No overtime request found.'
        },
        columnDefs: [
            { targets: [5], orderable: false, searchable: false, className: 'text-end' }
        ]
    });

    if ($('#employeeModalTable').length) {
        employeeModalTable = $('#employeeModalTable').DataTable({
            processing: true,
            paging: true,
            searching: true,
            ordering: true,
            lengthChange: true,
            autoWidth: false,
            responsive: false,
            dom: "<'dt-scroll'tr><'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
            pageLength: 10,
            language: {
                emptyTable: 'No employees found.'
            },
            columnDefs: [
                { targets: [6], orderable: false, searchable: false, className: 'text-center' }
            ]
        });

        initEmployeePickerFilters();
    }

    $('#otSearch').on('keyup', function () {
        otTable.search(this.value).draw();
    });

    $('#employeeModalSearch').on('keyup', function () {
        if (employeeModalTable) {
            employeeModalTable.search(this.value).draw();
        }
    });

    $('#dateFrom, #dateTo').on('change', function () {
        loadOTRequests();
    });

    $('#btnAddOT').on('click', function () {
        openOTModal();
    });

    $('#btnPickImmediateSuperior').on('click', function () {
        pickerTarget = 'immediate_superior';
        resetEmployeePickerFilters();
        loadEmployees();
        employeeModalInstance?.show();
    });

    $('#btnPickHrad').on('click', function () {
        pickerTarget = 'hrad';
        resetEmployeePickerFilters();
        loadEmployees();
        employeeModalInstance?.show();
    });

    $('#btnPickApprovedBy').on('click', function () {
        pickerTarget = 'approved_by';
        resetEmployeePickerFilters();
        loadEmployees();
        employeeModalInstance?.show();
    });

    $('#empFilterBranch, #empFilterDepartment').on('change', function () {
        loadEmployees();
    });

    $('#btnClearImmediateSuperior').on('click', function () {
        $('#immediate_superior_id').val('');
        $('#immediate_superior').val('');
    });

    $('#btnClearHrad').on('click', function () {
        $('#hrad_id').val('');
        $('#hrad').val('');
    });

    $('#btnClearApprovedBy').on('click', function () {
        $('#approved_by_id').val('');
        $('#approved_by').val('');
    });

    $('#btnNewOT').on('click', function () {
        resetOTForm();
        $('#purpose').focus();
    });

    $('#employeeModalTable tbody').on('click', 'button[data-pick="1"]', function () {
        const id = $(this).data('id');
        const name = decodeHtml($(this).data('name'));

        if (pickerTarget === 'immediate_superior') {
            $('#immediate_superior_id').val(id);
            $('#immediate_superior').val(name);
        }

        if (pickerTarget === 'hrad') {
            $('#hrad_id').val(id);
            $('#hrad').val(name);
        }

        if (pickerTarget === 'approved_by') {
            $('#approved_by_id').val(id);
            $('#approved_by').val(name);
        }

        employeeModalInstance?.hide();
    });

    $('#otTable tbody').on('click', '.btn-edit-ot', function () {
        editOT($(this).data('id'));
    });

    $('#otTable tbody').on('click', '.btn-delete-ot', function () {
        deleteOT($(this).data('id'));
    });

    $('#otTable tbody').on('click', '.btn-print-ot', function () {
        window.print();
    });

    $('#otForm').on('submit', function (e) {
        e.preventDefault();

        $.ajax({
            url: storeUrl,
            type: 'POST',
            data: $(this).serialize(),
            success: function (res) {
                if (res.status || res.success) {
                    Swal.fire({
                        icon: 'success',
                        title: res.message || 'Overtime request saved successfully.',
                        timer: 1200,
                        showConfirmButton: false
                    });

                    loadOTRequests();
                    otModalInstance?.hide();
                    resetOTForm();
                    return;
                }

                Swal.fire('Error', res.message || 'Failed to save overtime request.', 'error');
            },
            error: function (xhr) {
                if (xhr.status === 422 && xhr.responseJSON?.errors) {
                    const errors = xhr.responseJSON.errors;
                    const firstKey = Object.keys(errors)[0];
                    Swal.fire('Validation Error', errors[firstKey][0], 'warning');
                    return;
                }

                Swal.fire('Error', xhr.responseJSON?.message || 'Failed to save overtime request.', 'error');
            }
        });
    });

    if (employeeModalEl) {
        $(employeeModalEl).on('shown.bs.modal', function () {
            employeeModalTable?.columns.adjust().draw(false);
        });
    }

    loadOTRequests();

    function loadOTRequests() {
        $.ajax({
            url: listUrl,
            type: 'GET',
            data: {
                from: $('#dateFrom').val(),
                to: $('#dateTo').val()
            },
            success: function (res) {
                const rows = Array.isArray(res?.data) ? res.data : [];
                otTable.clear();

                rows.forEach((row, index) => {
                    otTable.row.add([
                        index + 1,
                        escapeHtml(row.filling_date ?? ''),
                        escapeHtml((row.inclusive_from ?? '') + ((row.inclusive_to ?? '') ? ' - ' + row.inclusive_to : '')),
                        escapeHtml(row.purpose ?? ''),
                        renderStatus(row.status),
                        renderActions(row)
                    ]);
                });

                otTable.draw();
            },
            error: function () {
                otTable.clear().draw();
                Swal.fire('Error', 'An error occurred while loading overtime requests.', 'error');
            }
        });
    }

    function renderStatus(status) {
        const raw = status ?? 'For approval of immediate superior';
        const value = String(raw).toLowerCase();

        if (value === 'approved') {
            return '<span class="badge bg-success">Approved</span>';
        }

        if (value.includes('disapproved') || value.includes('rejected')) {
            return '<span class="badge bg-danger">' + escapeHtml(raw) + '</span>';
        }

        if (value.includes('hrad')) {
            return '<span class="badge bg-info text-dark">' + escapeHtml(raw) + '</span>';
        }

        if (value.includes('approving authority')) {
            return '<span class="badge bg-primary">' + escapeHtml(raw) + '</span>';
        }

        return '<span class="badge bg-warning text-dark">' + escapeHtml(raw) + '</span>';
    }

    function renderActions(row) {
        let html = `
            <div class="d-flex justify-content-end gap-1">
                <button type="button"
                        class="btn btn-sm btn-outline-success ot-action-btn btn-print-ot"
                        title="Print">
                     <i class="bi bi-printer-fill"></i>
                </button>
        `;

        if (canManage && row.can_edit) {
            html += `
                <button type="button"
                        class="btn btn-sm btn-outline-success ot-action-btn btn-edit-ot"
                        data-id="${row.id}"
                        title="Edit">
                    <i class="fas fa-edit"></i>
                </button>
            `;
        }

        if (canManage && row.can_delete) {
            html += `
                <button type="button"
                        class="btn btn-sm btn-outline-danger ot-action-btn btn-delete-ot"
                        data-id="${row.id}"
                        title="Delete">
                    <i class="fas fa-trash"></i>
                </button>
            `;
        }

        html += `</div>`;
        return html;
    }

    function loadEmployees() {
        if (!employeeModalTable) {
            return;
        }

        $.ajax({
            url: employeeListUrl,
            type: 'GET',
            data: {
                branch_id: $('#empFilterBranch').val(),
                department_id: $('#empFilterDepartment').val()
            },
            success: function (res) {
                renderEmployees(res.data || []);
            },
            error: function () {
                Swal.fire('Error', 'Failed to load employee list.', 'error');
                renderEmployees([]);
            }
        });
    }

    function renderEmployees(rows) {
        if (!employeeModalTable) {
            return;
        }

        employeeModalTable.clear();

        rows.forEach((row, index) => {
            employeeModalTable.row.add([
                index + 1,
                escapeHtml(row.code ?? ''),
                escapeHtml(row.employee_name ?? ''),
                escapeHtml(row.designation ?? ''),
                escapeHtml(row.department_name ?? ''),
                escapeHtml(row.branch_name ?? ''),
                `<button type="button"
                         class="btn btn-sm btn-outline-primary fw-semibold"
                         data-pick="1"
                         data-id="${row.id}"
                         data-name="${escapeHtml(row.employee_name ?? '')}">
                    Select
                 </button>`
            ]);
        });

        employeeModalTable.draw(false);
        employeeModalTable.columns.adjust().draw(false);
    }

    function editOT(id) {
        $.ajax({
            url: routeWithId(showUrl, id),
            type: 'GET',
            success: function (res) {
                const row = res?.data;

                if (!row) {
                    Swal.fire('Error', 'Record not found.', 'error');
                    return;
                }

                if (row.can_edit === false) {
                    Swal.fire('Warning', 'This overtime request can no longer be edited.', 'warning');
                    return;
                }

                $('#ot_id').val(row.id ?? '');
                $('#filing_date').val(row.filling_date ?? '');
                $('#purpose').val(row.purpose ?? '');
                $('#inclusive_from').val(row.inclusive_from ?? '');
                $('#inclusive_to').val(row.inclusive_to ?? '');
                $('#am_in').val((row.am_in ?? '').slice(0, 5));
                $('#am_out').val((row.am_out ?? '').slice(0, 5));
                $('#pm_in').val((row.pm_in ?? '').slice(0, 5));
                $('#pm_out').val((row.pm_out ?? '').slice(0, 5));
                $('#target_accomplishment').val(row.target_accomplishment ?? '');

                $('#filed_by_id').val(row.filed_by_id ?? defaults.employeeId);
                $('#filed_by').val(row.filed_by ?? defaults.employeeName);

                $('#immediate_superior_id').val(row.immediate_superior_id ?? '');
                $('#immediate_superior').val(row.immediate_superior ?? '');

                $('#hrad_id').val(row.hrad_id ?? '');
                $('#hrad').val(row.hrad ?? '');

                $('#approved_by_id').val(row.approved_by_id ?? '');
                $('#approved_by').val(row.approved_by ?? '');

                otModalInstance?.show();
            },
            error: function () {
                Swal.fire('Error', 'Unable to load record.', 'error');
            }
        });
    }

    function deleteOT(id) {
        Swal.fire({
            icon: 'warning',
            title: 'Delete record?',
            text: 'This action cannot be undone.',
            showCancelButton: true,
            confirmButtonText: 'Delete',
            cancelButtonText: 'Cancel'
        }).then((result) => {
            if (!result.isConfirmed) {
                return;
            }

            $.ajax({
                url: routeWithId(deleteUrl, id),
                type: 'DELETE',
                data: { _token: '{{ csrf_token() }}' },
                success: function (res) {
                    if (res.status || res.success) {
                        Swal.fire({
                            icon: 'success',
                            title: res.message || 'Deleted successfully.',
                            timer: 1200,
                            showConfirmButton: false
                        });

                        loadOTRequests();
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

    function resetOTForm() {
        $('#otForm')[0].reset();
        $('#ot_id').val('');
        $('#filing_date').val(defaults.today);
        $('#inclusive_from').val(defaults.today);
        $('#inclusive_to').val(defaults.today);
        $('#am_in').val('08:00');
        $('#am_out').val('12:00');
        $('#pm_in').val('13:00');
        $('#pm_out').val('17:00');
        $('#target_accomplishment').val('');

        $('#filed_by_id').val(defaults.employeeId);
        $('#filed_by').val(defaults.employeeName);

        $('#immediate_superior_id').val(defaults.supervisorId ?? '');
        $('#immediate_superior').val(defaults.supervisorName ?? '');

        $('#hrad_id').val(defaults.hrHeadId ?? '');
        $('#hrad').val(defaults.hrHeadName ?? '');

        $('#approved_by_id').val('');
        $('#approved_by').val('');

        $('#purpose').val('');
        resetEmployeePickerFilters();
    }

    function openOTModal() {
        resetOTForm();
        otModalInstance?.show();
    }

    window.openOTModal = openOTModal;
});
</script>
@endpush