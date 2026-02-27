@extends('layouts.app')

@section('title', 'Department')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* Header buttons same height like Deduction/Branch */
  #dept .card-header .btn{
    height: 38px;
    padding: 0 14px;
    white-space: nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #departmentSearch{ height: 38px; }
</style>
@endpush

@section('content')
<!-- =========================
     DEPARTMENT SECTION
========================== -->
<div id="dept">

    <div class="card border-0 shadow-sm">
        <!-- Header  -->
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 fw-semibold">Departments</h5>
                <small class="text-muted">Manage company departments and heads</small>
            </div>

            <div class="d-flex align-items-center">
                <!-- Custom Search Input  -->
                <input type="text" id="departmentSearch" class="form-control form-control-sm me-2"
                       placeholder="Search departments..." style="width: 250px;">
                @can('create department')
                <button class="btn btn-primary btn-sm px-3" type="button" onclick="openDepartmentModal()">
                    <i class="fas fa-plus me-1"></i> New Department
                </button>
                @endcan

            </div>
        </div>

        <!-- Table -->
        <div class="card-body p-3">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100" id="departmentTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th width="70">#</th>
                            <th width="160">Code</th>
                            <th>Department</th>
                            <th width="240">Head</th>
                            <th width="160" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        {{-- Data populated dynamically --}}
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<!-- =========================
     DEPARTMENT MODAL
========================== -->
<div class="modal fade" id="departmentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="departmentForm" class="modal-content border-0 shadow-lg rounded-3">
      <input type="hidden" name="id">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="fas fa-building me-2 text-primary"></i>
            <span id="departmentModalTitle">Add Department</span>
          </h5>
          <small class="text-muted">Fill in the department details below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">

          <div class="col-md-6">
            <label class="form-label">Department Code</label>
            <input type="text" class="form-control" name="code" placeholder="e.g. DEP-001" required>
            <div class="invalid-feedback">Department code is required</div>
          </div>

          <div class="col-md-6">
            <label class="form-label">Department Name</label>
            <input type="text" class="form-control" name="name" placeholder="Human Resources" required>
            <div class="invalid-feedback">Department name is required</div>
          </div>

          <div class="col-12">
            <label class="form-label">Department Head</label>
            <select class="form-select" name="headid">
              <option value="" disabled selected>Select department head</option>
            </select>
            <div class="invalid-feedback">Please select a department head</div>
          </div>

        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Cancel
        </button>

        @can('create deparment')
        <button type="submit" class="btn btn-primary px-4" id="departmentModalSubmit">
          <i class="fas fa-save me-1"></i> Save Department
        </button>
        @endcan
      </div>

    </form>
  </div>
</div>

<script>
let departmentTable;

$(document).ready(function () {

  // init datatable
  departmentTable = $('#departmentTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
       dom:
  "<'dt-top row mb-2'l>" +
  "<'dt-scroll'rt>" +
  "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
    columnDefs: [
      { targets: 4, orderable: false, searchable: false, className: 'text-end' }
    ]
  });

  // load departments on page load
  load_Department();

  // connect custom search input
  $('#departmentSearch').on('keyup', function () {
    departmentTable.search(this.value).draw();
  });

  // Handle form submission
  $('#departmentForm').submit(function (e) {
    e.preventDefault();

    const formArray = $(this).serializeArray();
    const formData = {};
    $.each(formArray, function (_, field) {
      formData[field.name] = field.value;
    });

    const isUpdate = formData.id && formData.id !== '';
    const url = isUpdate
      ? '{{ route("setup.department.update-department") }}'
      : '{{ route("setup.department.create-department") }}';
    const method = isUpdate ? 'PUT' : 'POST';

    ajaxRequest({
      method: method,
      url: url,
      data: formData,
      successCallback: function (res) {
        if (res.success) {
          $('#departmentModal').modal('hide');

          // show swal after modal fully closes (same behavior as Branch)
          $('#departmentModal').one('hidden.bs.modal', function () {
            Swal.fire({
              icon: 'success',
              title: isUpdate ? 'Department Updated!' : 'Department Saved!',
              text: res.message,
              timer: 2000,
              showConfirmButton: false
            });

            load_Department();
          });

        } else {
          Swal.fire({
            icon: 'error',
            title: 'Oops...',
            text: res.message || 'Failed to save department'
          });
        }
      },
      errorCallback: function (err) {
        if (err.status === 422 && err.responseJSON && err.responseJSON.errors) {
          let errors = '';
          $.each(err.responseJSON.errors, function (key, messages) {
            errors += messages.join(', ') + '\n';
          });
          Swal.fire({
            icon: 'error',
            title: 'Validation Error',
            text: errors
          });
        } else if (err.status === 409 && err.responseJSON && err.responseJSON.message) {
          Swal.fire({
            icon: 'error',
            title: 'Duplicate Department Code',
            text: err.responseJSON.message
          });
        } else {
          Swal.fire({
            icon: 'error',
            title: 'Server Error',
            text: 'Something went wrong. Please try again later.'
          });
        }
        console.error('Error saving department:', err);
      }
    });
  });

});

// Load departments and heads
function load_Department() {
  ajaxRequest({
    method: 'GET',
    url: '{{ route("setup.department.load-department") }}',
    data: null,
    successCallback: function (response) {
      parseDepartment(response.data.department);
      parseHead(response.data.users);
    }
  });
}

// Parse and render department table
function parseDepartment(res) {
  departmentTable.clear().draw();

  if (res && res.length > 0) {
    const rows = res.map(row => {

      const headName = row.head ? (row.head.fullname || row.head.username || row.head.uname || '') : '';

      return [
        `${row.id}`,
        `${row.code ?? ''}`,
        `${row.name ?? ''}`,
        headName,
        `
          @can('update department')
          <button class="btn btn-sm btn-outline-success me-1" title="Edit"
                  onclick='openDepartmentModal(${JSON.stringify(row)})'>
            <i class="fas fa-edit"></i>
          </button>
          @endcan

          @can('delete department')
          <button class="btn btn-sm btn-outline-danger" title="Delete"
                  onclick="deleteDepartment(${row.id}, '${String(row.code ?? '').replace(/'/g, "\\'")}', '${String(row.name ?? '').replace(/'/g, "\\'")}')">
            <i class="fas fa-trash"></i>
          </button>
          @endcan
        `
      ];
    });

    departmentTable.rows.add(rows).draw();
  }
}

// Populate head dropdown
function parseHead(users) {
  const $dropdown = $('#departmentForm select[name="headid"]');
  $dropdown.empty();
  $dropdown.append('<option value="">-- Select Head --</option>');

  $.each(users, function (_, user) {
    const fullname = user.fullname || user.username || user.uname || 'No Name';
    $dropdown.append(`<option value="${user.id}">${fullname}</option>`);
  });
}

// Open modal for adding/updating department
function openDepartmentModal(dept = null) {
  $('#departmentForm')[0].reset();

  if (dept) {
    $('#departmentModalTitle').text('Update Department');
    $('#departmentModalSubmit').html('<i class="fas fa-save me-1"></i> Update Department');

    $('#departmentForm input[name="id"]').val(dept.id);
    $('#departmentForm input[name="code"]').val(dept.code);
    $('#departmentForm input[name="name"]').val(dept.name);
    $('#departmentForm select[name="headid"]').val(dept.headid || '');
  } else {
    $('#departmentModalTitle').text('Add Department');
    $('#departmentModalSubmit').html('<i class="fas fa-save me-1"></i> Save Department');
    $('#departmentForm input[name="id"]').val('');
    $('#departmentForm select[name="headid"]').val('');
  }

  $('#departmentModal').modal('show');
}

/* =========================
   DELETE DEPARTMENT (GLOBAL)
========================== */
function deleteDepartment(id, code = '', name = '') {
  Swal.fire({
    icon: 'warning',
    title: 'Delete Department?',
    html: `
      <div class="text-start">
        <div><strong>Code:</strong> ${code || '-'}</div>
        <div><strong>Department:</strong> ${name || '-'}</div>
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
      url: '{{ route("setup.department.delete-department") }}',
      data: { id: id },
      successCallback: function (res) {
        if (res.success) {
          Swal.fire({
            icon: 'success',
            title: 'Deleted!',
            text: res.message || 'Department deleted.',
            timer: 2000,
            showConfirmButton: false
          });
          load_Department();
        } else {
          Swal.fire({ icon: 'error', title: 'Oops...', text: res.message || 'Delete failed' });
        }
      },
      errorCallback: function (err) {
        const msg = err?.responseJSON?.message || err?.responseJSON?.error || 'Something went wrong.';
        Swal.fire({ icon: 'error', title: 'Server Error', text: msg });
        console.error(err);
      }
    });
  });
}

// ✅ IMPORTANT: make sure onclick can see it
window.deleteDepartment = deleteDepartment;
</script>

@endsection