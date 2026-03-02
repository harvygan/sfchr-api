@extends('layouts.app')

@section('title', 'Attendance')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match POSITION header/action sizing ===== */
  #employee .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #employeeSearch{ height:38px; }

  .action-btn{
    width:34px; height:34px; padding:0;
    display:inline-flex; align-items:center; justify-content:center;
  }



/* stop DataTables wrapper from causing spill */
#employee .dataTables_wrapper,
#employee .dataTables_scroll,
#employee .dataTables_scrollBody{
  width: 100% !important;
}

/* important: allow scrolling container to scroll */
#employee .dataTables_scrollBody{
  overflow: visible !important;   /* let OUR wrapper handle scroll */
}

/* table sizing */
#employeeTable{
  width: 100% !important;
  margin: 0 !important;
  height: 90%;
}
#employeeTable th, #employeeTable td{
  white-space: nowrap;
  vertical-align: middle;
}



  /* tabs spacing (keep from your code) */
  #employeeTab{ margin-bottom:0 !important; }
  #employeeModal .tab-content{ margin-top:0 !important; }

  /* modal sizing (keep from your code) */
  #employeeModal .modal-dialog{ max-width:70vw; }
  @media (max-width:1200px){ #employeeModal .modal-dialog{ max-width:95vw; } }
  #employeeModal .modal-content{ height:90vh; }
  #employeeModal .modal-body{ overflow-y:auto; }

  /* ===== Filters block inside the main card (clean look) ===== */
  .emp-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="employee" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header  -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Employee</h5>
        <small class="text-muted">Manage employee records, status, and assignments.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="employeeSearch" class="form-control form-control-sm"
               placeholder="Search employees..." style="width:260px;">

        <button class="btn btn-primary btn-sm px-3" type="button" onclick="EmployeeModal()">
          <i class="bi bi-person-plus"></i> New Employee
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- Filters INSIDE card body (still same IDs) -->
      <div class="emp-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label for="branch" class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="branch"></select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label for="department" class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="department"></select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label for="filterType" class="form-label fw-semibold mb-1">Filter</label>
            <select class="form-select" id="filterType">
              <option value="0">All</option>
              <option value="1">Active</option>
              <option value="2">In-Active</option>
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label for="employeeRemark" class="form-label fw-semibold mb-1">Remarks</label>
            <select class="form-select" id="employeeRemark"></select>
          </div>

        </div>
      </div>


      <div class="table-responsive">
      <div class="table-scroll">
        <table class="table table-hover align-middle mb-0 w-100" id="employeeTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">#</th>
              <th width="110">DTR ID</th>
              <th width="110">Em ID</th>
              <th width="90" class="text-center">Active</th>
              <th>Name</th>
              <th>Designation</th>
              <th>Department</th>
              <th>Branch</th>
              <th width="140" class="text-end">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
    </div>
  </div>

</div>

<!-- Employee Modal -->
<div class="modal fade" id="employeeModal" tabindex="-1" aria-labelledby="employeeModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <form id="EmployeeForm" class="modal-content border-0 shadow-lg rounded-4">
      @csrf

      <input type="hidden" name="id" id="employee_id">

      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-0">
            <i class="fas fa-user me-2 text-primary"></i>
            <span id="employeeModalTitle">New Employee</span>
          </h5>
          <small class="text-muted">Manage employee information and records</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3 bg-light">
        <ul class="nav nav-tabs mb-0" id="employeeTab" role="tablist">
          <li class="nav-item">
            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#emp_info" type="button">
              <i class="fas fa-briefcase me-1 text-primary"></i> Employment Info
            </button>
          </li>
          <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#personal_info" type="button">
              <i class="fas fa-user-circle me-1 text-success"></i> Personal Info
            </button>
          </li>
          <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#dependent_name" type="button">
              <i class="fas fa-users me-1 text-info"></i> Dependent Name
            </button>
          </li>
          <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#designation" type="button">
              <i class="fas fa-user-tie me-1 text-warning"></i> Designation
            </button>
          </li>
        </ul>

        <div class="tab-content bg-white rounded-3 p-3 shadow-sm">
          @include('pages.setup.employee.employee_tab.employee_information')
        </div>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary px-4">
          <i class="fas fa-save me-1"></i> Save Employee
        </button>
      </div>

    </form>
  </div>
</div>

<script>
  let EMPLOYEE_CACHE = [];

  const employeeTable = $('#employeeTable').DataTable({
    deferRender: true,
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    dom:
      "<'dt-top row mb-2'l>" +
      "<'dt-scroll'rt>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
    pageLength: 10,
    columnDefs: [
      { targets: [3], orderable: false }, // Active
      { targets: [8], orderable: false }, // Action
    ]
  });

  employeeTable.columns.adjust();

  $(document).ready(function () {
    console.log('Employee page script loaded ✅');

    initPage();

    $('#employeeSearch').on('keyup', function () {
      employeeTable.search(this.value).draw();
    });

    $('#branch, #department, #filterType, #employeeRemark').on('change', function () {
      applyEmployeeFilters();
    });

    const s2Base = { width: 'resolve', dropdownAutoWidth: false };

    $('#branch').select2({ ...s2Base, placeholder: 'All Branch', allowClear: true });
    $('#department').select2({ ...s2Base, placeholder: 'All Department', allowClear: true });
    $('#employeeRemark').select2({ ...s2Base, placeholder: 'All Remarks', allowClear: true });
    $('#filterType').select2({ ...s2Base, minimumResultsForSearch: Infinity });

    // ✅ Save (create/update)
    $('#EmployeeForm').on('submit', function (e) {
      e.preventDefault();

      ajaxRequest({
        method: 'POST',
        url: "{{ route('setup.employee.store') }}",
        data: $(this).serialize(),
        successCallback: function (res) {
          if (res.status) {
            $('#employeeModal').modal('hide');

            Swal.fire({ icon: 'success', title: 'Employee Saved!', timer: 1500, showConfirmButton: false });

            $('#EmployeeForm')[0].reset();
            $('#employee_id').val('');
            load_Employee();
          } else {
            Swal.fire('Error', res.message || 'Failed to save employee.', 'error');
          }
        },
        errorCallback: function (xhr) {
          if (xhr.status === 422 && xhr.responseJSON?.errors) {
            const errs = xhr.responseJSON.errors;
            const firstKey = Object.keys(errs)[0];
            Swal.fire('Validation Error', errs[firstKey][0], 'warning');
            return;
          }
          Swal.fire('Error', 'Failed to save employee.', 'error');
        }
      });
    });

    // ✅ toggle active
    $('#employeeTable tbody').on('change', '.emp-active-toggle', function () {
      const id = $(this).data('id');
      const active = $(this).is(':checked') ? 1 : 0;

      const url = "{{ route('setup.employee.toggle-active', ['id' => ':id']) }}".replace(':id', id);

      ajaxRequest({
        method: 'POST',
        url: url,
        data: { _token: '{{ csrf_token() }}', active: active },
        successCallback: function (res) {
          if (!res.status) {
            Swal.fire('Error', res.message || 'Failed to update.', 'error');
            load_Employee();
          }
        },
        errorCallback: function (xhr) {
          console.log('TOGGLE STATUS:', xhr.status);
          console.log(xhr.responseText);
          Swal.fire('Error', 'Failed to update.', 'error');
          load_Employee();
        }
      });
    });

  }); // ✅ THIS WAS MISSING (closing document ready)


  // =========================
  // FUNCTIONS
  // =========================
  function initPage() {
    Promise.all([
      load_Branch(),
      load_Department(),
      load_employee_remarks(),
      load_Position(),
      load_Employee()
    ]).catch(err => console.error(err));
  }

  function load_Branch() {
    let cached = null;
    try { cached = localStorage.getItem('branches'); } catch (e) { cached = null; }

    if (cached) {
      try {
        populateBranchDropdown(JSON.parse(cached));
        return Promise.resolve();
      } catch (e) {}
    }

    return new Promise((resolve, reject) => {
      ajaxRequest({
        method: 'GET',
        url: '{{ route('setup.branch.load-branch') }}',
        data: null,
        successCallback: function (res) {
          const branches =
            res?.data?.branches ||
            res?.data?.branch ||
            res?.data?.Branch ||
            res?.data?.Branches ||
            res?.branches ||
            res?.branch ||
            [];

          populateBranchDropdown(branches);

          try { localStorage.setItem('branches', JSON.stringify(branches)); } catch (e) {}

          resolve();
        },
        errorCallback: reject
      });
    });
  }

  function populateBranchDropdown(branches) {
    const $filter = $('#branch');
    $filter.empty().append('<option value="">All Branch</option>');
    branches.forEach(b => {
      $filter.append(`<option value="${b.id}">${b.name ?? b.title ?? ''}</option>`);
    });

    const $modal = $('#EmployeeForm select[name="branch"]');
    if ($modal.length) {
      $modal.empty().append('<option value="" disabled selected>Select Branch</option>');
      branches.forEach(b => {
        $modal.append(`<option value="${b.id}">${b.name ?? b.title ?? ''}</option>`);
      });
    }
  }

  function load_Department() {
    const cached = localStorage.getItem('departments');
    if (cached) { populateDepartmentDropdown(JSON.parse(cached)); return Promise.resolve(); }

    return new Promise((resolve, reject) => {
      ajaxRequest({
        method: 'GET',
        url: '{{ route('setup.department.load-department') }}',
        data: null,
        successCallback: function (res) {
          const depts = res.data?.department || [];
          populateDepartmentDropdown(depts);
          localStorage.setItem('departments', JSON.stringify(depts));
          resolve();
        },
        errorCallback: reject
      });
    });
  }

  function populateDepartmentDropdown(depts) {
    $('#department').empty().append('<option value="">All Department</option>');
    depts.forEach(d => $('#department').append(`<option value="${d.id}">${d.name}</option>`));

    const $modalDept = $('#EmployeeForm select[name="department"]');
    if ($modalDept.length) {
      $modalDept.empty().append('<option value="" disabled selected>Select Department</option>');
      depts.forEach(d => $modalDept.append(`<option value="${d.id}">${d.name}</option>`));
    }
  }

  function load_employee_remarks() {
    return new Promise((resolve, reject) => {
      ajaxRequest({
        method: 'GET',
        url: '{{ route('setup.employee.load-employee-remark') }}',
        data: null,
        successCallback: function (res) {
          const remarks = res.data?.EmployeeRemark || [];
          $('#employeeRemark').empty().append('<option value="">All Remarks</option>');
          remarks.forEach(r => $('#employeeRemark').append(`<option value="${r.id}">${r.title}</option>`));
          resolve();
        },
        errorCallback: reject
      });
    });
  }

  function load_Position() {
    return new Promise((resolve) => {
      ajaxRequest({
        method: 'GET',
        url: '{{ route('setup.employee.load-position') }}',
        data: null,
        successCallback: function (res) {
          const positions = res.data?.position || res.data?.Position || res.data?.positions || [];
          const $pos = $('#EmployeeForm select[name="empos"]');
          if ($pos.length) {
            $pos.empty().append('<option value="" disabled selected>Select Designation</option>');
            positions.forEach(p => $pos.append(`<option value="${p.id}">${p.title}</option>`));
          }
          resolve();
        },
        errorCallback: function () { resolve(); }
      });
    });
  }

  function load_Employee() {
    return new Promise((resolve, reject) => {
      ajaxRequest({
        method: 'GET',
        url: '{{ route('setup.employee.load-employee') }}',
        data: null,
        successCallback: function (res) {
          EMPLOYEE_CACHE = res.data?.Employee || [];
          applyEmployeeFilters();
          resolve();
        },
        errorCallback: reject
      });
    });
  }

  function parseEmployee(res) {
    const rows = res.map(row => {
      const fullName = `${row.lname ?? ''}, ${row.fname ?? ''} ${row.mname ?? ''}`.trim();

      const activeCol = `
        <div class="form-check d-flex justify-content-center">
          <input class="form-check-input emp-active-toggle"
                 type="checkbox"
                 data-id="${row.id}"
                 ${String(row.emrem) === '1' ? 'checked' : ''}>
        </div>
      `;

      const actionBtns = `
        <div class="d-flex justify-content-end gap-1">
          <button type="button" title="View Profile" class="btn btn-sm btn-outline-primary action-btn"
                  onclick="employeeProfile('${row.id}')">
            <i class="fas fa-user-tie"></i>
          </button>
          <button type="button" title="Edit Employee" class="btn btn-sm btn-outline-success action-btn"
                  onclick="editEmployee('${row.id}')">
            <i class="fas fa-edit"></i>
          </button>
          <button type="button" title="Delete Employee" class="btn btn-sm btn-outline-danger action-btn"
                  onclick="deleteEmployee('${row.id}')">
            <i class="fas fa-trash"></i>
          </button>
        </div>
      `;

      return [
        `${row.id ?? ''}`,
        `${row.dtrid ?? ''}`,
        `${row.ecode ?? ''}`,
        activeCol,
        fullName,
        `${row.position?.title ?? ''}`,
        `${row.department?.name ?? ''}`,
        `${row.branch_detail?.name ?? row.branchDetail?.name ?? ''}`,
        actionBtns
      ];
    });

    employeeTable.clear().rows.add(rows).draw();
  }

  function applyEmployeeFilters() {
    const branchId = $('#branch').val();
    const deptId = $('#department').val();
    const filterType = $('#filterType').val();
    const remarkId = $('#employeeRemark').val();

    const filtered = EMPLOYEE_CACHE.filter(row => {
      if (branchId && String(row.branch) !== String(branchId)) return false;
      if (deptId && String(row.dept) !== String(deptId)) return false;

      if (filterType === '1' && String(row.emrem) !== '1') return false;
      if (filterType === '2' && String(row.emrem) !== '0') return false;

      if (remarkId && String(row.emremark) !== String(remarkId)) return false;

      return true;
    });

    parseEmployee(filtered);
  }

  function EmployeeModal() {
    $('#employeeModalTitle').text('New Employee');
    $('#EmployeeForm')[0].reset();
    $('#employee_id').val('');
    $('#employeeModal').modal('show');
  }

  function employeeProfile(id) {
    const url = "{{ route('setup.employee.profile', ['id' => ':id']) }}".replace(':id', id);

    ajaxRequest({
      method: 'GET',
      url: url,
      data: null,
      successCallback: function (res) {
        if (!res.status) return;

        const emp = res.data?.employee;

        Swal.fire({
          icon: 'info',
          title: 'Employee Profile',
          html: `
            <div class="text-start">
              <div><b>ID:</b> ${emp?.id ?? ''}</div>
              <div><b>DTR ID:</b> ${emp?.dtrid ?? ''}</div>
              <div><b>Employee Code:</b> ${emp?.ecode ?? ''}</div>
              <div><b>Name:</b> ${emp?.lname ?? ''}, ${emp?.fname ?? ''} ${emp?.mname ?? ''}</div>
              <div><b>Designation:</b> ${emp?.position?.title ?? ''}</div>
              <div><b>Department:</b> ${emp?.department?.name ?? ''}</div>
              <div><b>Branch:</b> ${emp?.branch_detail?.name ?? ''}</div>
            </div>
          `,
          confirmButtonText: 'Close'
        });
      },
      errorCallback: function (xhr) {
        console.log('PROFILE STATUS:', xhr.status);
        console.log(xhr.responseText);
        Swal.fire('Error', 'Unable to load employee profile.', 'error');
      }
    });
  }

  function editEmployee(id) {
    const url = "{{ route('setup.employee.edit', ['id' => ':id']) }}".replace(':id', id);

    ajaxRequest({
      method: 'GET',
      url: url,
      data: null,
      successCallback: function (res) {
        if (!res.status) return;

        const emp = res.data?.employee;

        $('#employeeModalTitle').text('Edit Employee');
        $('#employee_id').val(emp.id ?? '');

        $('#EmployeeForm input[name="lname"]').val(emp.lname ?? '');
        $('#EmployeeForm input[name="fname"]').val(emp.fname ?? '');
        $('#EmployeeForm input[name="mname"]').val(emp.mname ?? '');
        $('#EmployeeForm input[name="empid"]').val(emp.ecode ?? '');
        $('#EmployeeForm input[name="dtrid"]').val(emp.dtrid ?? '');
        $('#EmployeeForm input[name="bankacc"]').val(emp.bankacc ?? '');

        $('#EmployeeForm select[name="branch"]').val(emp.branch ?? '').trigger('change');
        $('#EmployeeForm select[name="department"]').val(emp.dept ?? '').trigger('change');
        $('#EmployeeForm select[name="empos"]').val(emp.empos ?? '').trigger('change');

        $('#EmployeeForm input[name="active"]').prop('checked', String(emp.emrem) === '1');
        $('#EmployeeForm #superior_id').val(emp.superid ?? 0);

        $('#employeeModal').modal('show');
      },
      errorCallback: function (xhr) {
        console.log('EDIT STATUS:', xhr.status);
        console.log(xhr.responseText);
        Swal.fire('Error', 'Unable to load employee details.', 'error');
      }
    });
  }

  function deleteEmployee(id) {
    Swal.fire({
      icon: 'warning',
      title: 'Delete Employee?',
      text: 'This action cannot be undone.',
      showCancelButton: true,
      confirmButtonText: 'Yes, delete',
      cancelButtonText: 'Cancel'
    }).then((result) => {
      if (!result.isConfirmed) return;

      const url = "{{ route('setup.employee.delete', ['id' => ':id']) }}".replace(':id', id);

      ajaxRequest({
        method: 'DELETE',
        url: url,
        data: { _token: '{{ csrf_token() }}' },
        successCallback: function (res) {
          if (res.status) {
            Swal.fire({ icon: 'success', title: 'Deleted!', timer: 1200, showConfirmButton: false });
            load_Employee();
          } else {
            Swal.fire('Error', res.message || 'Delete failed.', 'error');
          }
        },
        errorCallback: function (xhr) {
          console.log('DELETE STATUS:', xhr.status);
          console.log(xhr.responseText);
          Swal.fire('Error', 'Unable to delete employee.', 'error');
        }
      });
    });
  }
</script>
@endsection
