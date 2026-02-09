@extends('layouts.app')

@section('title', 'Attendance')

@section('content')
<div class="container-fluid py-3">

    <!-- Page Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h5 class="fw-semibold mb-0">Attendance</h5>
            <small class="text-muted">Manage tardiness deductions and equivalents</small>
        </div>

        <button class="btn btn-primary btn-sm" onclick="openAttendanceModal()">
            <i class="fas fa-plus me-1"></i> Add Attendance
        </button>
    </div>

    <!-- Table Card -->
    <div class="card border-0 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="attendanceTable">
                <thead class="table-light">
                    <tr>
                        <th style="width:5%">#</th>
                        <th>Deduction</th>
                        <th>Tardiness</th>
                        <th>Equivalent</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    {{-- Dynamic rows --}}
                </tbody>
            </table>
        </div>
    </div>

</div>

<!-- Attendance Modal -->
<div class="modal fade" id="attendanceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <form id="AttendanceForm" class="modal-content border-0 shadow rounded-3">
            <input type="hidden" name="id">

            <!-- Modal Header -->
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-semibold">
                    <i class="fas fa-clock me-2"></i>
                    <span id="AttendanceTittle">Attendance Rule</span>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <!-- Modal Body -->
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold">Deduction</label>
                    <select class="form-select" name="deduc" required></select>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Maximum Tardiness</label>
                        <div class="input-group">
                            <input type="number" class="form-control" name="tardi" min="1" required>
                            <select class="form-select" name="tardin">
                                <option value="1">Seconds</option>
                                <option value="2">Minutes</option>
                                <option value="3">Hours</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Equivalent</label>
                        <div class="input-group">
                            <input type="number" class="form-control" name="tardie" min="1" required>
                            <select class="form-select" name="tardien">
                                <option value="1">Seconds</option>
                                <option value="2">Minutes</option>
                                <option value="3">Hours</option>
                                <option value="4">Absent</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="modal-footer gap-2">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
                    Cancel
                </button>
                <button type="submit" class="btn btn-success" id="attendanceModalSubmit">
                    <i class="fas fa-save me-1"></i> Save
                </button>
            </div>
        </form>
    </div>
</div>
<script>


    function openAttendanceModal(attendance = null) {
        $('#AttendanceForm')[0].reset(); // reset form
        if(attendance) {
            $('#AttendanceTittle').text('Edit Attendance');
            $('#attendanceModalSubmit').text('Update Attendance');
            $('#AttendanceForm input[name="id"]').val(attendance.id);
            $('#AttendanceForm select[name="deduc"]').val(attendance.deduc);
            $('#AttendanceForm input[name="tardi"]').val(attendance.tardi);
            $('#AttendanceForm select[name="tardin"]').val(attendance.tardin);
            $('#AttendanceForm input[name="tardie"]').val(attendance.tardie);
            $('#AttendanceForm select[name="tardien"]').val(attendance.tardien);

        } else {
            $('#AttendanceTittle').text('Add Attendance');
            $('#attendanceModalSubmit').text('Save Attendance');
            $('#AttendanceForm input[name="id"]').val('');
        }

        $('#attendanceModal').modal('show');
    }

   
    
</script>
@endsection
