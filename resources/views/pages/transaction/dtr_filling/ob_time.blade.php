@extends('layouts.app')

@section('title', 'Official Business Time')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
    #obtime .card-header .btn{
        height:38px;
        padding:0 14px;
        white-space:nowrap;
        display:inline-flex;
        align-items:center;
        gap:6px;
    }

    #obSearch{ height:38px; }

    .ob-filters{
        background:#f8fafc;
        border:1px solid rgba(15,23,42,.08);
        border-radius:12px;
        padding:12px;
        margin-bottom:14px;
    }

    .ob-filters .form-control,
    .ob-filters .form-select{
        height:38px;
    }

    .ob-filters .form-label{
        margin:0;
        font-size:.85rem;
        font-weight:600;
        color:#475569;
    }

    .ob-filters-row{
        display:flex;
        align-items:flex-end;
        gap:12px;
        flex-wrap:nowrap;
        overflow-x:auto;
        padding-bottom:2px;
    }

    .ob-filters-row .filter-item{
        flex:0 0 auto;
        min-width:240px;
    }

    .table-scroll{
        height:55vh;
        overflow:auto;
        width:100%;
        border-radius:12px;
    }

    #obTable{
        width:100% !important;
        margin:0 !important;
    }

    #obTable th,
    #obTable td{
        white-space:nowrap;
        vertical-align:middle;
    }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="obtime" role="tabpanel">
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-semibold">Official Business Time</h5>
                <small class="text-muted">Manage official business time records.</small>
            </div>

            <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
                <button class="btn btn-primary" type="button" onclick="openObModal()">
                    <i class="bi bi-plus-lg"></i> Add New
                </button>

                <input type="text" id="obSearch" class="form-control form-control-sm" placeholder="Search official business..." style="width:280px;">
            </div>
        </div>

        <div class="card-body p-3">
            <div class="ob-filters">
                <div class="ob-filters-row">
                    <div class="filter-item">
                        <label class="form-label mb-1">From</label>
                        <input type="date" id="obFrom" class="form-control" value="{{ now()->startOfMonth()->format('Y-m-d') }}">
                    </div>

                    <div class="filter-item">
                        <label class="form-label mb-1">To</label>
                        <input type="date" id="obTo" class="form-control" value="{{ now()->format('Y-m-d') }}">
                    </div>
                </div>
            </div>

            <div class="table-responsive">
                <div class="table-scroll">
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
        <form id="obForm" class="modal-content border-0 shadow-lg rounded-3">
            @csrf
            <input type="hidden" name="id" id="ob_id">
            <input type="hidden" name="employee_id" id="employee_id">
            <input type="hidden" name="noted_by_id" id="noted_by_id">

            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-semibold">
                        <i class="bi bi-briefcase me-2 text-primary"></i>
                        <span id="obModalTitle">Official Business Time</span>
                    </h5>
                    <small class="text-muted">Fill in the official business details below.</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body pt-4">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Filing Date</label>
                        <input type="date" class="form-control" name="filing_date" id="ob_filing_date" required>
                    </div>

                    <div class="col-md-8">
                        <label class="form-label">Employee</label>
                        <div class="input-group">
                            <input type="text" class="form-control" id="employee_name" placeholder="Select employee..." readonly required>
                            <button class="btn btn-outline-secondary" type="button" id="btnPickEmployee">
                                <i class="bi bi-search"></i>
                            </button>
                            <button class="btn btn-outline-danger" type="button" id="btnClearEmployee">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label">Purpose</label>
                        <textarea class="form-control" name="purpose" id="ob_purpose" rows="3" required></textarea>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label">Destination</label>
                        <textarea class="form-control" name="destination" id="ob_destination" rows="3" required></textarea>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Date From</label>
                        <input type="date" class="form-control" name="travel_from" id="ob_date_from" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Date To</label>
                        <input type="date" class="form-control" name="travel_to" id="ob_date_to" required>
                    </div>

                    <div class="col-12">
                        <hr class="my-2">
                        <label class="form-label fw-semibold">Hour (24-Hour Format)</label>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">AM IN</label>
                        <input type="time" class="form-control" name="am_in" id="ob_am_in" required>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">AM OUT</label>
                        <input type="time" class="form-control" name="am_out" id="ob_am_out" required>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">PM IN</label>
                        <input type="time" class="form-control" name="pm_in" id="ob_pm_in" required>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">PM OUT</label>
                        <input type="time" class="form-control" name="pm_out" id="ob_pm_out" required>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label">Noted By</label>
                        <div class="input-group">
                            <input type="text" class="form-control" id="noted_by_name" placeholder="Select employee..." readonly required>
                            <button class="btn btn-outline-secondary" type="button" id="btnPickNotedBy">
                                <i class="bi bi-search"></i>
                            </button>
                            <button class="btn btn-outline-danger" type="button" id="btnClearNotedBy">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    Cancel
                </button>

                <button type="submit" class="btn btn-primary px-4">
                    <i class="bi bi-save me-1"></i> Save Official Business
                </button>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="employeeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0">
            <div class="modal-header">
                <h5 class="modal-title fw-bold">Select Employee</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <div>
                        <div class="fw-semibold">Employee List</div>
                        <small class="text-muted">Search by code, name, designation, department, or branch.</small>
                    </div>

                    <input type="text" id="employeeModalSearch" class="form-control form-control-sm" placeholder="Search employee..." style="width:260px;">
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle w-100 mb-0" id="employeeModalTable">
                        <thead class="table-light">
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
let employeeModalInstance = null;
let pickerTarget = null;

$(document).ready(function () {
    const loadUrl = @json(route('transaction.dtr_filling.ob_time.load'));
    const showUrl = @json(route('transaction.dtr_filling.ob_time.show', ['id' => '__ID__']));
    const storeUrl = @json(route('transaction.dtr_filling.ob_time.store'));
    const deleteUrl = @json(route('transaction.dtr_filling.ob_time.delete'));
    const employeeListUrl = @json(route('report.employee.list'));

    obTable = $('#obTable').DataTable({
        deferRender: true,
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
        autoWidth: false,
        responsive: false,
        dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>rt<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
        pageLength: 10,
        columnDefs: [
            { targets: [3, 4, 5, 6], className: 'text-center' },
            { targets: [8], className: 'text-end' }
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
        pageLength: 10
    });

    employeeModalInstance = new bootstrap.Modal(document.getElementById('employeeModal'));

    $('#obSearch').on('keyup', function () {
        obTable.search(this.value).draw();
    });

    $('#employeeModalSearch').on('keyup', function () {
        employeeModalTable.search(this.value).draw();
    });

    $('#obFrom, #obTo').on('change', loadObTime);

    $('#btnPickEmployee').on('click', function () {
        pickerTarget = 'employee';
        loadEmployees();
        employeeModalInstance.show();
    });

    $('#btnPickNotedBy').on('click', function () {
        pickerTarget = 'noted_by';
        loadEmployees();
        employeeModalInstance.show();
    });

    $('#btnClearEmployee').on('click', function () {
        $('#employee_id').val('');
        $('#employee_name').val('');
    });

    $('#btnClearNotedBy').on('click', function () {
        $('#noted_by_id').val('');
        $('#noted_by_name').val('');
    });

    $('#employeeModalTable tbody').on('click', 'button[data-pick="1"]', function () {
        const id = $(this).data('id');
        const name = $(this).data('name');

        if (pickerTarget === 'employee') {
            $('#employee_id').val(id);
            $('#employee_name').val(name);
        } else if (pickerTarget === 'noted_by') {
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

    loadObTime();

    function loadObTime() {
        $.ajax({
            url: loadUrl,
            type: 'GET',
            data: {
                from: $('#obFrom').val(),
                to: $('#obTo').val()
            },
            success: function (res) {
                const list = res.data?.list || [];
                obTable.clear();

                list.forEach((r, idx) => {
                    obTable.row.add([
                        idx + 1,
                        escapeHtml(r.employee_name ?? ''),
                        escapeHtml(r.filing_date ?? ''),
                        escapeHtml(time12(r.am_in ?? '')),
                        escapeHtml(time12(r.am_out ?? '')),
                        escapeHtml(time12(r.pm_in ?? '')),
                        escapeHtml(time12(r.pm_out ?? '')),
                        renderStatus(r.status),
                        `<div class="d-flex justify-content-end gap-1">
                            <button type="button" class="btn btn-sm btn-outline-warning btn-edit-ob" data-id="${r.id}" title="Edit">
                                <i class="bi bi-pencil-square"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger btn-delete-ob" data-id="${r.id}" title="Delete">
                                <i class="bi bi-trash"></i>
                            </button>
                        </div>`
                    ]);
                });

                obTable.draw(false);
            },
            error: function () {
                obTable.clear().draw();
                Swal.fire('Error', 'Unable to load official business list.', 'error');
            }
        });
    }

    function editOb(id) {
        $.ajax({
            url: showUrl.replace('__ID__', id),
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

                $('#obModal').modal('show');
            },
            error: function (xhr) {
                Swal.fire('Error', xhr.responseJSON?.message || 'Unable to load record.', 'error');
            }
        });
    }

    function saveObTime() {
        $.ajax({
            url: storeUrl,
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

                    $('#obModal').modal('hide');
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
                url: deleteUrl,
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
            url: employeeListUrl,
            type: 'GET',
            success: function (res) {
                renderEmployees(res.data || []);
            },
            error: function () {
                renderEmployees([]);
            }
        });
    }

    function renderEmployees(rows) {
        employeeModalTable.clear();

        rows.forEach((r, i) => {
            const empId = r.id ?? r.employee_id ?? '';
            const code = r.code ?? r.emp_code ?? r.id_number ?? '';
            const name = r.employee_name ?? r.name ?? '';
            const desig = r.designation ?? r.position ?? '';
            const dept = r.department_name ?? r.department ?? '';
            const branch = r.branch_name ?? r.branch ?? '';

            employeeModalTable.row.add([
                i + 1,
                escapeHtml(code),
                escapeHtml(name),
                escapeHtml(desig),
                escapeHtml(dept),
                escapeHtml(branch),
                `<button type="button"
                    class="btn btn-primary btn-sm"
                    data-pick="1"
                    data-id="${empId}"
                    data-name="${escapeHtml(name)}">
                    <i class="bi bi-check2"></i> Select
                </button>`
            ]);
        });

        employeeModalTable.draw();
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
    }

    window.openObModal = function () {
        resetObForm();
        $('#obModal').modal('show');
    };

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

        let h = parseInt(parts[0], 10);
        const m = parts[1];
        const ampm = h >= 12 ? 'pm' : 'am';
        h = h % 12;
        if (h === 0) h = 12;

        return `${String(h).padStart(2, '0')}:${m} ${ampm}`;
    }
});
</script>
@endpush