@extends('layouts.app')

@section('title', 'Attendance')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/payslip.css') }}">
@endpush

@section('content')
<div class="tab-pane fade show active" id="branch" role="tabpanel">

  {{-- HEADER (same style as payslip) --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Branches</h4>
        <small class="text-muted">Manage company branches and assignments</small>
      </div>

      <div class="d-flex gap-2 deduction-actions">
        <button class="btn btn-primary" type="button" onclick="openBranchModal()">
          <i class="bi bi-plus-lg"></i> New Branch
        </button>
      </div>
    </div>
  </div>


  {{-- TABLE  --}}
  <div class="card shadow-sm">
    <div class="card-body">

      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-semibold mb-0">Branch List</h6>
        <span class="text-muted small">Use search to quickly find branches</span>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="branchTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">#</th>
              <th width="140">Code</th>
              <th>Branch</th>
              <th width="200">Manager</th>
              <th>Address</th>
              <th width="140">Tel</th>
              <th width="120" class="text-end">Actions</th>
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
     BRANCH MODAL
========================== -->
<div class="modal fade" id="branchModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="branchForm" class="modal-content border-0 shadow-lg rounded-3">
      <input type="hidden" name="id">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="bi bi-diagram-3 me-2 text-primary"></i>
            <span id="branchModalTitle">Add Branch</span>
          </h5>
          <small class="text-muted">Fill in the branch information below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">

          <div class="col-md-6">
            <label class="form-label">Branch Code</label>
            <input type="text" class="form-control" name="code" placeholder="e.g. BR-001" required>
            <div class="invalid-feedback">Branch code is required</div>
          </div>

          <div class="col-md-6">
            <label class="form-label">Branch Name</label>
            <input type="text" class="form-control" name="name" placeholder="Main Office" required>
            <div class="invalid-feedback">Branch name is required</div>
          </div>

          <div class="col-md-6">
            <label class="form-label">Branch Manager</label>
            <select class="form-select" name="headid" required>
              <option value="" disabled selected>Select manager</option>
            </select>
            <div class="invalid-feedback">Please select a manager</div>
          </div>

          <div class="col-md-6">
            <label class="form-label">Telephone</label>
            <input type="tel" class="form-control" name="telno" placeholder="+1 234 567 890">
          </div>

          <div class="col-12">
            <label class="form-label">Address</label>
            <input type="text" class="form-control" name="address" placeholder="Street, City, Country">
          </div>

        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">
          Cancel
        </button>

        <button type="submit" class="btn btn-primary px-4" id="branchModalSubmit">
          <i class="bi bi-save"></i> Save Branch
        </button>
      </div>

    </form>
  </div>
</div>

<script>
let branchTable;

$(document).ready(function () {

  // init datatable
  branchTable = $('#branchTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    columnDefs: [
      { targets: 6, orderable: false, searchable: false, className: 'text-end' }
    ]
  });

  // load branches on page load
  load_Branch();

  // connect your custom search input to DataTable search (like payslip feel)
  $('#branchSearch').on('keyup', function () {
    branchTable.search(this.value).draw();
  });

  $('#btnBranchSearch').on('click', function(){
    branchTable.search($('#branchSearch').val()).draw();
  });

  $('#btnBranchReset').on('click', function () {
    $('#branchSearch').val('');
    branchTable.search('').draw();
  });

  // Handle form submission (same logic you already had)
  $('#branchForm').submit(function (e) {
    e.preventDefault();

    const formArray = $(this).serializeArray();
    const formData = {};
    $.each(formArray, function (_, field) {
      formData[field.name] = field.value;
    });

    const isUpdate = formData.id && formData.id !== '';
    const url = isUpdate
      ? '{{ route("setup.branch.update-branch") }}'
      : '{{ route("setup.branch.create-branch") }}';
    const method = isUpdate ? 'PUT' : 'POST';

    ajaxRequest({
      method: method,
      url: url,
      data: formData,
      successCallback: function (res) {
        if (res.success) {

          // single toast is enough (removed duplicate swal)
          Swal.fire({
            icon: 'success',
            title: isUpdate ? 'Branch Updated!' : 'Branch Saved!',
            text: res.message,
            timer: 2000,
            showConfirmButton: false,
            position: 'top-end',
            toast: true
          });

          $('#branchModal').modal('hide');
          load_Branch();

        } else {
          Swal.fire({
            icon: 'error',
            title: 'Oops...',
            text: res.message || 'Failed to save branch'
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
            title: 'Duplicate Branch Code',
            text: err.responseJSON.message
          });
        } else {
          Swal.fire({
            icon: 'error',
            title: 'Server Error',
            text: 'Something went wrong. Please try again later.'
          });
        }
        console.error('Error saving branch:', err);
      }
    });
  });

});

// Open modal for adding/updating branch
function openBranchModal(branch = null) {
  $('#branchForm')[0].reset();

  if (branch) {
    $('#branchModalTitle').text('Update Branch');
    $('#branchModalSubmit').html('<i class="bi bi-save"></i> Update Branch');
    $('#branchForm input[name="id"]').val(branch.id);
    $('#branchForm input[name="code"]').val(branch.code);
    $('#branchForm input[name="name"]').val(branch.name);
    $('#branchForm select[name="headid"]').val(branch.headid || '');
    $('#branchForm input[name="address"]').val(branch.address);
    $('#branchForm input[name="telno"]').val(branch.telno);
  } else {
    $('#branchModalTitle').text('Add Branch');
    $('#branchModalSubmit').html('<i class="bi bi-save"></i> Save Branch');
    $('#branchForm input[name="id"]').val('');
  }

  $('#branchModal').modal('show');
}

// Load branches and managers
function load_Branch() {
  ajaxRequest({
    method: 'GET',
    url: '{{ route("setup.branch.load-branch") }}',
    data: null,
    successCallback: function (response) {
      parseBranch(response.data.branches);
      parseManager(response);
    }
  });
}

// Parse and render branch table
function parseBranch(branches) {
  branchTable.clear().draw();

  if (branches && branches.length > 0) {
    const dataToAdd = branches.map(row => {

      let managerName = 'No Manager';
      if (row.head) {
        managerName = row.head.fullname || row.head.username || row.head.uname || 'No Manager';
      }

      return [
        `${row.id}`,
        `${row.code}`,
        `${row.name}`,
        managerName,
        `${row.address ?? ''}`,
        `${row.telno ?? ''}`,
        `
          <button class="btn btn-sm btn-outline-success me-1" onclick='openBranchModal(${JSON.stringify(row)})'>
            <i class="bi bi-pencil-square"></i>
          </button>
        `
      ];
    });

    branchTable.rows.add(dataToAdd).draw();
  }
}

// Populate manager dropdown
function parseManager(response) {
  if (response.status && response.data && response.data.users) {
    const $dropdown = $('#branchForm select[name="headid"]');
    $dropdown.empty();
    $dropdown.append('<option value="">-- Select Manager --</option>');

    $.each(response.data.users, function (index, user) {
      const fullname = user.fullname || user.username || user.uname || 'No Name';
      $dropdown.append(`<option value="${user.id}">${fullname}</option>`);
    });
  } else {
    console.error('No users found in response');
  }
}
</script>
@endsection
