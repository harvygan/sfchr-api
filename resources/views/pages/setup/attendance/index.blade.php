@extends('layouts.app')

@section('title', 'Attendance')


@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* Header buttons same height like Deduction/Branch */
  #attendance .card-header .btn{
    height: 38px;
    padding: 0 14px;
    white-space: nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #attendanceSearch{ height: 38px; }
</style>
@endpush
@section('content')
<!-- =========================
     ATTENDANCE SECTION
========================== -->
<div id="attendance">

    <div class="card border-0 shadow-sm">
        <!-- Header (same style as Branch) -->
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 fw-semibold">Attendance Setup</h5>
                <small class="text-muted">Manage tardiness rules and deductions</small>
            </div>

            <div class="d-flex align-items-center">
                <!-- Custom Search Input -->
                <input type="text" id="attendanceSearch" class="form-control form-control-sm me-2"
                       placeholder="Search attendance..." style="width: 250px;">
                
                <button class="btn btn-primary btn-sm px-3" type="button" onclick="openAttendanceModal()">
                    <i class="fas fa-plus me-1"></i> Add Attendance
                </button>
            </div>
        </div>

        <!-- Table -->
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
                @can('create atendance')
                <button type="submit" class="btn btn-primary px-4" id="attendanceModalSubmit">
                    <i class="fas fa-save me-1"></i> Save
                </button>
                @endcan
            </div>

        </form>
    </div>
</div>


<script>
let attendanceTable;

$(document).ready(function() {

    attendanceTable = $('#attendanceTable').DataTable({
        processing: true,
        paging: true,
        searching: true,
        ordering: false,
        lengthChange: true,
           dom:
  "<'dt-top row mb-2'l>" +
  "<'dt-scroll'rt>" +
  "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>"
    });

    loadDeductions();
    loadTardiness();

    // custom search input like Branch
    $('#attendanceSearch').on('keyup', function () {
        attendanceTable.search(this.value).draw();
    });

    $('#AttendanceForm').submit(function(e) {
        e.preventDefault();

        const formArray = $(this).serializeArray();
        const formData = {};

        $.each(formArray, function(_, field) {
            formData[field.name] = field.value;
        });

        const isUpdate = formData.id && formData.id !== '';
        const url = isUpdate
            ? '{{ route("setup.attendance.update-attendance-tardiness") }}'
            : '{{ route("setup.attendance.create-attendance-tardiness") }}';

        const method = isUpdate ? 'PUT' : 'POST';

        ajaxRequest({
            method: method,
            url: url,
            data: formData,
            successCallback: function(res) {

                if (res.success) {

                    $('#attendanceModal').modal('hide');

                    $('#attendanceModal').one('hidden.bs.modal', function () {
                        Swal.fire({
                            icon: 'success',
                            title: isUpdate ? 'Attendance Updated!' : 'Attendance Saved!',
                            text: res.message,
                            timer: 2000,
                            showConfirmButton: false
                        });

                        loadTardiness();
                    });

                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Oops...',
                        text: res.message || 'Failed to save Attendance'
                    });
                }
            },

            errorCallback: function(err) {
                if(err.status === 422 && err.responseJSON?.errors){
                    let errors = '';
                    $.each(err.responseJSON.errors, function(key, messages){
                        errors += messages.join(', ') + '\n';
                    });

                    Swal.fire({
                        icon: 'error',
                        title: 'Validation Error',
                        text: errors
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Server Error',
                        text: err?.responseJSON?.error || 'Something went wrong. Please try again later.'
                    });
                }
            }
        });
    });

});


function loadTardiness(){
    ajaxRequest({
        method: 'GET',
        url: '{{ route('setup.attendance.load-tardiness' )}}',
        data: null,
        successCallback: function(response) {
            parseTardiness(response.data.Tardiness)
        }
    });
}


function openAttendanceModal(attendance = null) {

    $('#AttendanceForm')[0].reset();

    if(attendance){

        $('#AttendanceTitle').text('Edit Attendance');
        $('#attendanceModalSubmit').html('<i class="fas fa-save me-1"></i> Update');

        $('#AttendanceForm input[name="id"]').val(attendance.id);
        $('#AttendanceForm select[name="deduc"]').val(attendance.deduc);
        $('#AttendanceForm input[name="tardi"]').val(attendance.tardi);
        $('#AttendanceForm select[name="tardin"]').val(attendance.tardin);
        $('#AttendanceForm input[name="tardie"]').val(attendance.tardie);
        $('#AttendanceForm select[name="tardien"]').val(attendance.tardien);

    } else {

        $('#AttendanceTitle').text('Add Attendance');
        $('#attendanceModalSubmit').html('<i class="fas fa-save me-1"></i> Save');
        $('#AttendanceForm input[name="id"]').val('');
    }

    $('#attendanceModal').modal('show');
}


function loadDeductions(){
    ajaxRequest({
        method: 'GET',
        url: '{{ route('setup.compensation.load-deduction' )}}',
        data: null,
        successCallback: function(response) {
            parseDeduction(response)
        }
    });
}


function parseDeduction(res){

    if(res.data.deduction){

        const $dropdown = $('#AttendanceForm select[name="deduc"]');
        $dropdown.empty();
        $dropdown.append('<option value="">-- Select Deduction --</option>');

        $.each(res.data.deduction, function(index, deduction){
            $dropdown.append('<option value="' + deduction.id + '">' + deduction.code + '</option>');
        });

    }
}


function parseTardiness(res){

    attendanceTable.clear().draw();

    const timeUnits = {
        1: 'second',
        2: 'minute',
        3: 'hour',
        4: 'absent'
    };

    if(res && res.length > 0){

        const dataToAdd = res.map(row => {

            const tardiValue = `${row.tardi} ${timeUnits[row.tardin] || ''}`;
            const tardieValue = `${row.tardie} ${timeUnits[row.tardien] || ''}`;

            const deductionCode = row.deduction?.code ?? '<span class="text-danger fw-semibold">Null</span>';

            return [
                `${row.id}`,
                `${deductionCode}`,
                tardiValue,
                tardieValue,
                `
                  <div class="d-flex justify-content-center gap-1">
                    @can('update attendance')
                    <button class="btn btn-sm btn-outline-success" title="Edit"
                            onclick='openAttendanceModal(${JSON.stringify(row)})'>
                      <i class="fas fa-edit"></i>
                    </button>
                    @endcan
                    @can('delete attendance')
                    <button class="btn btn-sm btn-outline-danger" title="Delete"
                            onclick="deleteAttendance(${row.id}, '${String(deductionCode).replace(/'/g, "\\'")}')">
                      <i class="fas fa-trash"></i>
                    </button>
                    @endcan
                  </div>
                `
            ];
        });

        attendanceTable.rows.add(dataToAdd).draw();
    }
}

/* =========================
   DELETE ATTENDANCE (GLOBAL)
========================== */
function deleteAttendance(id, deductionLabel = '') {
    Swal.fire({
        icon: 'warning',
        title: 'Delete Attendance Rule?',
        html: `
          <div class="text-start">
            <div><strong>Deduction:</strong> ${deductionLabel || '-'}</div>
            <div class="mt-2 text-muted">This action cannot be undone.</div>
          </div>
        `,
        showCancelButton: true,
        confirmButtonText: 'Yes, delete',
        cancelButtonText: 'Cancel',
        reverseButtons: true
    }).then((result) => {
        if (!result.isConfirmed) return;

        ajaxRequest({
            method: 'POST',
            url: '{{ route("setup.attendance.delete-attendance-tardiness") }}',
            data: { id: id },
            successCallback: function(res) {
                if (res.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Deleted!',
                        text: res.message || 'Attendance deleted.',
                        timer: 2000,
                        showConfirmButton: false
                    });
                    loadTardiness();
                } else {
                    Swal.fire({ icon: 'error', title: 'Oops...', text: res.message || 'Delete failed' });
                }
            },
            errorCallback: function(err) {
                const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Something went wrong.';
                Swal.fire({ icon: 'error', title: 'Server Error', text: msg });
                console.error(err);
            }
        });
    });
}

// make it accessible to onclick
window.deleteAttendance = deleteAttendance;
</script>

@endsection
