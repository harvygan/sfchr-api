@extends('layouts.app')

@section('title', 'Branch')


@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
<!-- =========================
     BRANCH SECTION
========================== -->
<div id="branch" class="page-section">

    <div class="card border-0 shadow-sm">
        <!-- Header  -->
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 fw-semibold">Branches</h5>
                <small class="text-muted">Manage company branches and assignments</small>
            </div>

            <div class="d-flex align-items-center">
                <!-- Custom Search Input  -->
                <input type="text" id="branchSearch" class="form-control form-control-sm me-2 table-search"
                       placeholder="Search branches..." style="width: 250px;">

                @can('create branch')
                <button class="btn btn-primary btn-sm px-3" type="button" onclick="openBranchModal()">
                    <i class="fas fa-plus me-1"></i> New Branch
                </button>
                @endCan
            </div>
        </div>

        <!-- Table -->
        <div class="card-body p-3">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 w-100" id="branchTable">
                    <thead class="table-light text-uppercase small">
                        <tr>
                            <th width="70">#</th>
                            <th width="140">Code</th>
                            <th>Branch</th>
                            <th width="200">Manager</th>
                            <th>Address</th>
                            <th width="140">Tel</th>
                            <th width="140" class="text-end">Actions</th>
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
            <i class="fas fa-sitemap me-2 text-primary"></i>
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

        @can('create branch')
        <button type="submit" class="btn btn-primary px-4" id="branchModalSubmit">
          <i class="fas fa-save me-1"></i> Save Branch
        </button>
        @endCan
      </div>

    </form>
  </div>
</div>

<script>
let branchTable;

function getBranchResponsivePageLength() {
  const container = document.querySelector('#branch .card-body');
  const table = document.querySelector('#branchTable');

  if (!container || !table) return 10;

  const containerHeight = container.clientHeight || 400;
  const theadHeight = table.querySelector('thead')?.offsetHeight || 45;

  let rowHeight = table.querySelector('tbody tr')?.offsetHeight || 46;

  // reserve space for datatable controls
  const topControls = document.querySelector('#branch .dt-top')?.offsetHeight || 42;
  const bottomControls = document.querySelector('#branch .dt-bottom')?.offsetHeight || 56;
  const extraSpace = 24;

  const usableHeight = containerHeight - theadHeight - topControls - bottomControls - extraSpace;
  const rows = Math.floor(usableHeight / rowHeight);

  return Math.max(3, Math.min(10, rows));
}

function adjustBranchTableRows() {
  if (!branchTable) return;

  const rows = getBranchResponsivePageLength();
  if (branchTable.page.len() !== rows) {
    branchTable.page.len(rows).draw(false);
  } else {
    branchTable.columns.adjust().draw(false);
  }
}

$(document).ready(function () {

  // init datatable
  branchTable = $('#branchTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    pageLength: 10,
    dom:
      "<'dt-top row mb-2'l>" +
      "<'dt-scroll'rt>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
    columnDefs: [
      { targets: 6, orderable: false, searchable: false, className: 'text-end' }
    ]
  });

  // load branches on page load
  load_Branch();

  // connect custom search input
  $('#branchSearch').on('keyup', function () {
    branchTable.search(this.value).draw();
  });

  // resize rows on screen resize
  let resizeTimer;
  $(window).on('resize', function () {
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(function () {
      adjustBranchTableRows();
    }, 120);
  });

  // Handle form submission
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
          $('#branchModal').modal('hide');

          $('#branchModal').one('hidden.bs.modal', function () {
            Swal.fire({
              icon: 'success',
              title: isUpdate ? 'Branch Updated!' : 'Branch Saved!',
              text: res.message,
              timer: 2000,
              showConfirmButton: false
            });

            load_Branch();
          });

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
    $('#branchModalSubmit').html('<i class="fas fa-save me-1"></i> Update Branch');

    $('#branchForm input[name="id"]').val(branch.id);
    $('#branchForm input[name="code"]').val(branch.code);
    $('#branchForm input[name="name"]').val(branch.name);
    $('#branchForm select[name="headid"]').val(branch.headid || '');
    $('#branchForm input[name="address"]').val(branch.address);
    $('#branchForm input[name="telno"]').val(branch.telno);
  } else {
    $('#branchModalTitle').text('Add Branch');
    $('#branchModalSubmit').html('<i class="fas fa-save me-1"></i> Save Branch');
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

      setTimeout(function () {
        adjustBranchTableRows();
      }, 120);
    }
  });
}

// Parse and render branch table
function parseBranch(branches) {
  branchTable.clear().draw();

  if (branches && branches.length > 0) {
    const dataToAdd = branches.map(row => {

      let managerName = '';
      if (row.head) managerName = row.head.fullname || row.head.username || row.head.uname || '';

      return [
        `${row.id}`,
        `${row.code}`,
        `${row.name}`,
        managerName,
        `${row.address ?? ''}`,
        `${row.telno ?? ''}`,
        `
          @can('update branch')
          <button class="btn btn-sm btn-outline-success me-1" title="Edit"
                  onclick='openBranchModal(${JSON.stringify(row)})'>
            <i class="fas fa-edit"></i>
          </button>
          @endCan
          @can('delete branch')
          <button class="btn btn-sm btn-outline-danger" title="Delete"
                  onclick="deleteBranch(${row.id}, '${String(row.code ?? '').replace(/'/g, "\\'")}', '${String(row.name ?? '').replace(/'/g, "\\'")}')">
            <i class="fas fa-trash"></i>
          </button>
          @endCan
        `
      ];
    });

    branchTable.rows.add(dataToAdd).draw();
  }

  setTimeout(function () {
    adjustBranchTableRows();
  }, 80);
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

/* =========================
   DELETE BRANCH (GLOBAL)
========================== */
function deleteBranch(id, code = '', name = '') {
  Swal.fire({
    icon: 'warning',
    title: 'Delete Branch?',
    html: `
      <div class="text-start">
        <div><strong>Code:</strong> ${code || '-'}</div>
        <div><strong>Branch:</strong> ${name || '-'}</div>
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
      url: '{{ route("setup.branch.delete-branch") }}',
      data: { id: id },
      successCallback: function (res) {
        if (res.success) {
          Swal.fire({
            icon: 'success',
            title: 'Deleted!',
            text: res.message || 'Branch deleted.',
            timer: 2000,
            showConfirmButton: false
          });
          load_Branch();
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
window.deleteBranch = deleteBranch;
</script>

@endsection