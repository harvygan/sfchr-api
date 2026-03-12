@extends('layouts.app')

@section('title', 'DTR Schedule')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
    #dtr_schedule {
        padding-bottom: 10px;
    }

    #dtr_schedule .page-header {
        background: linear-gradient(135deg, #ffffff 0%, #f8fbff 100%);
        border: 1px solid #e9eef5;
        border-radius: 18px;
        padding: 18px 20px;
        box-shadow: 0 6px 18px rgba(15, 23, 42, 0.05);
    }

    #dtr_schedule .page-title {
        font-size: 1.35rem;
        font-weight: 700;
        color: #0f172a;
        margin-bottom: 4px;
    }

    #dtr_schedule .page-subtitle {
        color: #64748b;
        font-size: 0.92rem;
        margin-bottom: 0;
    }

    #dtr_schedule .btn {
        height: 40px;
        border-radius: 10px;
        padding: 0 16px;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-weight: 600;
    }

    #dtr_schedule .btn i {
        font-size: 0.95rem;
    }

    #dtr_schedule .btn-soft-primary {
        background: #eff6ff;
        color: #0d6efd;
        border: 1px solid #cfe2ff;
    }

    #dtr_schedule .btn-soft-primary:hover {
        background: #dbeafe;
        color: #0b5ed7;
    }

    #dtr_schedule .custom-card {
        border: 1px solid #e9eef5;
        border-radius: 18px;
        box-shadow: 0 6px 18px rgba(15, 23, 42, 0.05);
        overflow: hidden;
    }

    #dtr_schedule .custom-card .card-body {
        padding: 18px;
    }

    #dtr_schedule .filter-label {
        font-size: 0.90rem;
        font-weight: 600;
        color: #334155;
        margin-bottom: 6px;
    }

    #dtr_schedule .form-select,
    #dtr_schedule .form-control {
        height: 42px;
        border-radius: 10px;
        border: 1px solid #dbe2ea;
        box-shadow: none !important;
    }

    #dtr_schedule .form-select:focus,
    #dtr_schedule .form-control:focus {
        border-color: #86b7fe;
    }

    #dtr_schedule .filter-note {
        font-size: 0.83rem;
        color: #64748b;
    }

    #dtr_schedule .summary-strip {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 12px;
    }

    #dtr_schedule .summary-box {
        background: #ffffff;
        border: 1px solid #e9eef5;
        border-radius: 14px;
        padding: 14px 16px;
    }

    #dtr_schedule .summary-label {
        font-size: 0.82rem;
        color: #64748b;
        margin-bottom: 4px;
    }

    #dtr_schedule .summary-value {
        font-size: 1.10rem;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.2;
    }

    #dtr_schedule .table-wrap {
        overflow-x: auto;
    }

    #dtrTable {
        width: 100% !important;
        margin: 0 !important;
    }

    #dtrTable thead th {
        background: #f8fafc;
        color: #334155;
        font-size: 0.88rem;
        font-weight: 700;
        white-space: nowrap;
        border-bottom: 1px solid #e5e7eb !important;
    }

    #dtrTable tbody td {
        vertical-align: middle;
        white-space: nowrap;
        color: #334155;
    }

    #dtrTable tbody tr:hover {
        background: #fafcff;
    }

    #dtr_schedule .btn-dtr {
        background: #45b049 !important;
        border: 1px solid #45b049 !important;
        color: #fff !important;
        font-weight: 700;
        border-radius: 8px;
        padding: 7px 14px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        white-space: nowrap;
    }

    #dtr_schedule .btn-dtr:hover {
        background: #3a983e !important;
        border-color: #3a983e !important;
        color: #fff !important;
    }

    #dtr_schedule .empty-state {
        text-align: center;
        padding: 40px 20px;
        color: #64748b;
    }

    #dtr_schedule .empty-state i {
        font-size: 2rem;
        color: #cbd5e1;
        margin-bottom: 10px;
        display: block;
    }

    #dtr_schedule .dataTables_wrapper .dataTables_filter input {
        border: 1px solid #dbe2ea;
        border-radius: 10px;
        padding: 6px 10px;
        margin-left: 6px;
    }

    #dtr_schedule .dataTables_wrapper .dataTables_length select {
        border: 1px solid #dbe2ea;
        border-radius: 10px;
        padding: 4px 28px 4px 8px;
    }

    #dtr_schedule .dataTables_wrapper .dataTables_info,
    #dtr_schedule .dataTables_wrapper .dataTables_paginate {
        margin-top: 12px;
    }

    #schedModal .modal-content {
        border: 0;
        border-radius: 16px;
        overflow: hidden;
    }

    #schedModal .modal-header {
        background: #f8fafc;
        border-bottom: 1px solid #e9eef5;
    }

    #schedModal .modal-footer {
        background: #f8fafc;
        border-top: 1px solid #e9eef5;
    }

    #schedModal .sched-table th,
    #schedModal .sched-table td {
        vertical-align: middle;
        white-space: nowrap;
    }

    #schedModal .sched-table thead th {
        background: #f8fafc;
        text-align: center;
        font-weight: 700;
    }

    #schedModal .sched-input {
        height: 38px;
        text-align: center;
        border-radius: 8px;
        min-width: 120px;
    }

    @media (max-width: 991.98px) {
        #dtr_schedule .summary-strip {
            grid-template-columns: 1fr;
        }
    }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="dtr_schedule" role="tabpanel">

    <div class="page-header mb-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <div class="page-title">DTR Schedule</div>
                <p class="page-subtitle">
                    View employee DTR schedule records and open the assigned schedule details.
                </p>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <button class="btn btn-soft-primary" id="btnView" type="button">
                    <i class="bi bi-search"></i>
                    <span>View Records</span>
                </button>
            </div>
        </div>
    </div>

    <div class="card custom-card mb-3">
        <div class="card-body">
            <div class="row g-3 align-items-end">
                <div class="col-12 col-md-6 col-lg-3">
                    <label class="filter-label">Branch</label>
                    <select class="form-select" id="filterBranch">
                        <option value="">-- All Branch --</option>
                    </select>
                </div>

                <div class="col-12 col-md-6 col-lg-3">
                    <label class="filter-label">Department</label>
                    <select class="form-select" id="filterDepartment">
                        <option value="">-- All Department --</option>
                    </select>
                </div>

                <div class="col-12 col-lg-6">
                    <div class="filter-note">
                        Filter employees by branch and department. Click <strong>DTR Schedule</strong> to open the employee schedule details.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="summary-strip mb-3">
        <div class="summary-box">
            <div class="summary-label">Selected Branch</div>
            <div class="summary-value" id="summaryBranch">All Branch</div>
        </div>

        <div class="summary-box">
            <div class="summary-label">Selected Department</div>
            <div class="summary-value" id="summaryDepartment">All Department</div>
        </div>

        <div class="summary-box">
            <div class="summary-label">Total Records</div>
            <div class="summary-value" id="summaryCount">0</div>
        </div>
    </div>

    <div class="card custom-card">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <div>
                    <h6 class="mb-1 fw-bold text-dark">Employee DTR Schedule List</h6>
                    <small class="text-muted">Displayed records based on the selected branch and department filters.</small>
                </div>
            </div>

            <div class="table-wrap">
                <table class="table table-hover align-middle" id="dtrTable">
                    <thead>
                        <tr>
                            <th style="width: 70px;">No.</th>
                            <th style="width: 120px;">DTR ID</th>
                            <th style="width: 120px;">Code</th>
                            <th>Name</th>
                            <th style="width: 180px;">Designation</th>
                            <th style="width: 240px;">Department</th>
                            <th style="width: 220px;">Branch</th>
                            <th style="width: 180px;" class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>

            <div id="dtrEmptyState" class="empty-state d-none">
                <i class="bi bi-inbox"></i>
                <div class="fw-semibold mb-1">No DTR schedule records found</div>
                <div class="small">Try changing the selected branch or department.</div>
            </div>
        </div>
    </div>
</div>

<!-- Regular DTR Schedule Modal -->
<div class="modal fade" id="schedModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header px-4 py-3">
                <div>
                    <h5 class="modal-title fw-semibold mb-1">Regular DTR Schedule</h5>
                    <small class="text-muted" id="schedModalSubtitle">Weekly employee schedule</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body px-4 py-4">
                <input type="hidden" id="schedEmployeeId">
                <input type="hidden" id="schedDtrId">

                <div class="table-responsive">
                    <table class="table table-bordered sched-table mb-0">
                        <thead>
                            <tr>
                                <th rowspan="2" style="width: 180px;">Day</th>
                                <th colspan="2">AM</th>
                                <th colspan="2">PM</th>
                            </tr>
                            <tr>
                                <th style="width: 160px;">IN</th>
                                <th style="width: 160px;">OUT</th>
                                <th style="width: 160px;">IN</th>
                                <th style="width: 160px;">OUT</th>
                            </tr>
                        </thead>
                        <tbody id="schedBody"></tbody>
                    </table>
                </div>
            </div>

            <div class="modal-footer px-4 py-3">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>

                @can('update dtr schedule')
                <button type="button" class="btn btn-primary" id="btnSaveSchedule">
                    <i class="bi bi-save"></i>
                    Save Schedule
                </button>
                @endcan
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {
    const $filterBranch = $('#filterBranch');
    const $filterDepartment = $('#filterDepartment');
    const $summaryBranch = $('#summaryBranch');
    const $summaryDepartment = $('#summaryDepartment');
    const $summaryCount = $('#summaryCount');
    const $emptyState = $('#dtrEmptyState');
    const $schedModalSubtitle = $('#schedModalSubtitle');

    const schedModalElement = document.getElementById('schedModal');
    const schedModal = schedModalElement ? new bootstrap.Modal(schedModalElement) : null;

    const dtrTable = $('#dtrTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: true,
        info: true,
        autoWidth: false,
        scrollX: true,
        language: {
            emptyTable: 'No records available for the selected filters.'
        },
        columnDefs: [
            { targets: 0, className: 'text-center' },
            { targets: 7, className: 'text-center' }
        ]
    });

    function escapeHtml(str) {
        return String(str ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function fmtTimeInput(v) {
        if (!v) return '';
        return String(v).substring(0, 5);
    }

    function loadBranches() {
        $.ajax({
            url: '{{ route('setup.branch.load-branch') }}',
            method: 'GET',
            success: function (res) {
                const rows = res.data || res || [];
                let options = '<option value="">-- All Branch --</option>';

                rows.forEach(function (row) {
                    const id = row.id ?? row.branch_id ?? '';
                    const name = row.name ?? row.branch_name ?? '';
                    options += `<option value="${id}">${escapeHtml(name)}</option>`;
                });

                $filterBranch.html(options);
                loadDepartments();
            },
            error: function (xhr) {
                console.error(xhr);
                $filterBranch.html('<option value="">-- All Branch --</option>');
            }
        });
    }

    function loadDepartments() {
        $.ajax({
            url: '{{ route('setup.department.load-department') }}',
            method: 'GET',
            data: {
                branch_id: $filterBranch.val()
            },
            success: function (res) {
                const rows = res.data || res || [];
                let options = '<option value="">-- All Department --</option>';

                rows.forEach(function (row) {
                    const id = row.id ?? row.department_id ?? '';
                    const name = row.name ?? row.department_name ?? '';
                    options += `<option value="${id}">${escapeHtml(name)}</option>`;
                });

                $filterDepartment.html(options);
            },
            error: function (xhr) {
                console.error(xhr);
                $filterDepartment.html('<option value="">-- All Department --</option>');
            }
        });
    }

    function updateSummary(rows = []) {
        const branchText = $filterBranch.find('option:selected').text() || 'All Branch';
        const departmentText = $filterDepartment.find('option:selected').text() || 'All Department';

        $summaryBranch.text($filterBranch.val() ? branchText : 'All Branch');
        $summaryDepartment.text($filterDepartment.val() ? departmentText : 'All Department');
        $summaryCount.text(rows.length);
    }

    function renderRows(rows = []) {
        dtrTable.clear();

        rows.forEach((row, index) => {
            const dtrId = row.dtr_id ?? '';
            const employeeId = row.employee_id ?? '';
            const code = row.code ?? '';
            const name = row.name ?? '';
            const designation = row.designation ?? '';
            const department = row.department ?? '';
            const branch = row.branch ?? '';

            dtrTable.row.add([
                index + 1,
                escapeHtml(dtrId),
                escapeHtml(code),
                escapeHtml(name),
                escapeHtml(designation),
                escapeHtml(department),
                escapeHtml(branch),
                `
                <div class="text-center">
                    <button type="button"
                            class="btn btn-dtr btnOpenSchedule"
                            data-employee-id="${employeeId}"
                            data-dtr-id="${escapeHtml(dtrId)}"
                            data-name="${escapeHtml(name)}">
                        <i class="bi bi-clock-history"></i>
                        DTR Schedule
                    </button>
                </div>
                `
            ]);
        });

        dtrTable.draw(false);
        updateSummary(rows);

        if (rows.length === 0) {
            $emptyState.removeClass('d-none');
        } else {
            $emptyState.addClass('d-none');
        }
    }

    function loadDtrScheduleList() {
        $.ajax({
            url: '{{ route('transaction.employee.dtr-schedule.list') }}',
            method: 'GET',
            data: {
                branch_id: $filterBranch.val(),
                department_id: $filterDepartment.val()
            },
            beforeSend: function () {
                renderRows([]);
            },
            success: function (res) {
                renderRows(res.data ?? []);
            },
            error: function (xhr) {
                console.error(xhr);
                renderRows([]);
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: xhr.responseJSON?.message ?? 'Failed to load DTR schedule records.'
                });
            }
        });
    }

    function dayName(sday) {
        const map = {
            1: 'Monday',
            2: 'Tuesday',
            3: 'Wednesday',
            4: 'Thursday',
            5: 'Friday',
            6: 'Saturday',
            7: 'Sunday'
        };
        return map[sday] || '';
    }

    function scheduleInput(id, key, value) {
        return `
            <input type="time"
                class="form-control sched-input"
                data-id="${id}"
                data-key="${key}"
                value="${fmtTimeInput(value)}"
                @cannot('update dtr schedule') readonly @endcannot>
        `;
    }

    function renderSchedule(rows = []) {
        let html = '';

        rows.forEach(function (row) {
            html += `
                <tr>
                    <td class="fw-semibold">${dayName(row.sday)}</td>
                    <td>${scheduleInput(row.id, 'sinam', row.sinam)}</td>
                    <td>${scheduleInput(row.id, 'soutam', row.soutam)}</td>
                    <td>${scheduleInput(row.id, 'sinpm', row.sinpm)}</td>
                    <td>${scheduleInput(row.id, 'soutpm', row.soutpm)}</td>
                </tr>
            `;
        });

        $('#schedBody').html(html);
    }

    function loadSchedule(employeeId, employeeName, dtrId) {
        $('#schedEmployeeId').val(employeeId);
        $('#schedDtrId').val(dtrId);
        $schedModalSubtitle.text(employeeName || 'Weekly employee schedule');

        $.ajax({
            url: '{{ route('transaction.employee.dtr-schedule.get-schedule') }}',
            method: 'GET',
            data: {
                employee_id: employeeId
            },
            success: function (res) {
                renderSchedule(res.data ?? []);
                if (schedModal) {
                    schedModal.show();
                }
            },
            error: function (xhr) {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: xhr.responseJSON?.message ?? 'Failed to load schedule.'
                });
            }
        });
    }

    $('#btnSaveSchedule').on('click', function () {
    const rows = [];

    $('#schedBody tr').each(function () {
        const inputs = $(this).find('.sched-input');
        if (!inputs.length) return;

        const id = inputs.first().data('id');

        const rowData = {
            id: id
        };

        inputs.each(function () {
            const key = $(this).data('key');
            rowData[key] = $(this).val() || '';
        });

        rows.push(rowData);
    });

    $.ajax({
        url: '{{ route('transaction.employee.dtr-schedule.save-schedule') }}',
        method: 'POST',
        data: {
            _token: '{{ csrf_token() }}',
            rows: rows
        },
        success: function (res) {
            if (res.status) {
                Swal.fire({
                    icon: 'success',
                    title: 'Saved!',
                    text: res.message || 'Schedule saved successfully.',
                    timer: 1200,
                    showConfirmButton: false
                });
            } else {
                Swal.fire('Error', res.message || 'Failed to save schedule.', 'error');
            }
        },
        error: function (xhr) {
            Swal.fire('Error', xhr.responseJSON?.message ?? 'Failed to save schedule.', 'error');
        }
    });
});

    $('#btnView').on('click', function () {
        loadDtrScheduleList();
    });

    $filterBranch.on('change', function () {
        loadDepartments();
        loadDtrScheduleList();
    });

    $filterDepartment.on('change', function () {
        loadDtrScheduleList();
    });

    $(document).on('click', '.btnOpenSchedule', function () {
        const employeeId = $(this).data('employee-id');
        const dtrId = $(this).data('dtr-id');
        const employeeName = $(this).data('name');
        loadSchedule(employeeId, employeeName, dtrId);
    });

    loadBranches();
    loadDtrScheduleList();
});
</script>
@endpush