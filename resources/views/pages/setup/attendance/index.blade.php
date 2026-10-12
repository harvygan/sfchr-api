@extends('layouts.app')

@section('title', 'Attendance')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
@endpush

@section('content')
<!-- =========================
     ATTENDANCE SECTION
========================== -->
<div id="attendance" class="page-section setup-core-pagination-page">

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 fw-semibold">Attendance Setup</h5>
                <small class="text-muted">Manage tardiness rules and deductions</small>
            </div>

            <div class="d-flex align-items-center">
                <input type="text" id="attendanceSearch" class="form-control form-control-sm me-2 table-search"
                       placeholder="Search attendance..." style="width: 250px;">

                @canany(['update attendance', 'create attendance'])
                <button class="btn btn-primary btn-sm px-3" type="button" onclick="openAttendanceModal()">
                    <i class="fas fa-plus me-1"></i> Add Attendance
                </button>
                @endcanany
            </div>
        </div>

        <div class="card-body p-3">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100" id="attendanceTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th width="70">#</th>
                            <th>Deduction</th>
                            <th>Tardiness</th>
                            <th>Equivalent</th>
                            <th width="140" class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
            <div class="dt-bottom-host" data-table-host="attendanceTable" data-page-window="adjacent"></div>
        </div>
    </div>

</div>

<!-- =========================
     ATTENDANCE MODAL
========================== -->
<div class="modal fade" id="attendanceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form id="AttendanceForm" class="modal-content border-0 shadow-lg rounded-3">
            <input type="hidden" name="id" value="">

            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-semibold">
                        <i class="fas fa-clock me-2 text-primary"></i>
                        <span id="AttendanceTitle"></span>
                    </h5>
                    <small class="text-muted">Fill in the attendance rules below</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body pt-4">

                <div class="mb-3">
                    <label class="form-label">Deduction</label>
                    <select class="form-select" name="deduc" required></select>
                </div>

                <div class="row g-3">
                    <div class="col-6">
                        <label class="form-label">Maximum no.</label>
                        <div class="input-group">
                            <input type="number" class="form-control" name="tardi" required>
                            <select class="form-select" name="tardin">
                                <option value="1">second</option>
                                <option value="2">minute</option>
                                <option value="3">hour</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-6">
                        <label class="form-label">Equivalent no.</label>
                        <div class="input-group">
                            <input type="number" class="form-control" name="tardie" required>
                            <select class="form-select" name="tardien">
                                <option value="1">second</option>
                                <option value="2">minute</option>
                                <option value="3">hour</option>
                                <option value="4">absent</option>
                            </select>
                        </div>
                    </div>
                </div>

            </div>

            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    Cancel
                </button>

                @canany(['update attendance', 'create attendance'])
                <button type="submit" class="btn btn-primary px-4" id="attendanceModalSubmit">
                    <i class="fas fa-save me-1"></i> Save
                </button>
                @endcanany
            </div>

        </form>
    </div>
</div>
@endsection

@section('scripts')
<script>
    window.attendanceRoutes = {
        loadTardiness: "{{ route('setup.attendance.load-tardiness') }}",
        create: "{{ route('setup.attendance.create-attendance-tardiness') }}",
        update: "{{ route('setup.attendance.update-attendance-tardiness') }}",
        delete: "{{ route('setup.attendance.delete-attendance-tardiness') }}",
        loadDeduction: "{{ route('setup.deduction.load-deduction') }}"
    };

    window.attendancePermissions = {
        update: @can('update attendance') true @else false @endcan,
        delete: @can('delete attendance') true @else false @endcan
    };
</script>

<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/setup/attendance.js') }}"></script>
@endsection
