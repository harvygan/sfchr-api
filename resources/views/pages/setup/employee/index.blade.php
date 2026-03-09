@extends('layouts.app')

@section('title', 'Employee')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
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

  #employee .dataTables_wrapper,
  #employee .dataTables_scroll,
  #employee .dataTables_scrollBody{
    width: 100% !important;
  }

  #employee .dataTables_scrollBody{
    overflow: visible !important;
  }

  #employeeTable{
    width: 100% !important;
    margin: 0 !important;
    height: 90%;
  }
  #employeeTable th, #employeeTable td{
    white-space: nowrap;
    vertical-align: middle;
  }

  #employeeTab{ margin-bottom:0 !important; }
  #employeeModal .tab-content{ margin-top:0 !important; }

  #employeeModal .modal-dialog{ max-width:70vw; }
  @media (max-width:1200px){ #employeeModal .modal-dialog{ max-width:95vw; } }
  #employeeModal .modal-content{ height:90vh; }
  #employeeModal .modal-body{ overflow-y:auto; }
  
</style>
@endpush

@section('content')
<div  id="employee" role="tabpanel" class="page-section">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Employee</h5>
        <small class="text-muted">Manage employee records, status, and assignments.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="employeeSearch" class="form-control form-control-sm"
               placeholder="Search employees..." style="width:260px;">

        @can('create employee')
        <button class="btn btn-primary btn-sm px-3" type="button" onclick="EmployeeModal()">
          <i class="bi bi-person-plus"></i> New Employee
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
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

        @canany(['create employee','update employee'])
        <button type="submit" class="btn btn-primary px-4">
          <i class="fas fa-save me-1"></i> Save Employee
        </button>
        @endcanany
      </div>

    </form>
  </div>
</div>

<div class="modal fade" id="employeeAccountModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form id="EmployeeAccountForm" class="modal-content border-0 shadow-lg rounded-4">
      @csrf

      <input type="hidden" name="id" id="account_employee_id">

      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-0">
            <i class="fas fa-user-lock me-2 text-primary"></i>
            Employee Account Setup
          </h5>
          <small class="text-muted">Set username and password for employee login</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3 bg-light">
        <div class="bg-white rounded-3 p-3 shadow-sm">
          <div class="mb-3">
            <label class="form-label fw-semibold">Username</label>
            <input type="text" class="form-control" name="accname" id="accname" placeholder="Username">
          </div>

          <div class="mb-2">
            <label class="form-label fw-semibold">Password</label>
            <input type="password" class="form-control" name="accpass" id="accpass" placeholder="Password">
          </div>

          <small class="text-muted">Leave password blank if you do not want to change it.</small>
        </div>
      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary">
          <i class="fas fa-save me-1"></i> Save Account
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
    { targets: [3], orderable: false },
    { targets: [8], orderable: false },
  ]
});

employeeTable.columns.adjust();

$(document).ready(function () {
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

  initModalSelect2();

  $('#employeeModal').on('shown.bs.modal', function(){
    initModalSelect2();
  });

  $('#EmployeeForm').on('submit', function (e) {
    e.preventDefault();

    ajaxRequest({
      method: 'POST',
      url: "{{ route('setup.employee.store') }}",
      data: $(this).serialize(),
      successCallback: function (res) {
        if (res.status) {
          $('#employeeModal').modal('hide');

          Swal.fire({
            icon: 'success',
            title: res.message || 'Employee Saved!',
            timer: 1500,
            showConfirmButton: false
          });

          resetEmployeeFormUI();
          load_Employee();
        } else {
          Swal.fire('Error', res.message || 'Failed to save employee.', 'error');
        }
      },
      errorCallback: function (xhr) {
        console.log('SAVE STATUS:', xhr.status);
        console.log('SAVE RESPONSE:', xhr.responseJSON || xhr.responseText);

        if (xhr.status === 422 && xhr.responseJSON?.errors) {
          const errs = xhr.responseJSON.errors;
          const firstKey = Object.keys(errs)[0];
          Swal.fire('Validation Error', errs[firstKey][0], 'warning');
          return;
        }

        Swal.fire(
          'Error',
          xhr.responseJSON?.message || 'Failed to save employee.',
          'error'
        );
      }
    });
  });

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
        console.log(xhr.responseJSON || xhr.responseText);
        Swal.fire('Error', xhr.responseJSON?.message || 'Failed to update.', 'error');
        load_Employee();
      }
    });
  });
});

// =========================
// INIT / LOADERS
// =========================
function initPage() {
  Promise.all([
    load_Branch(),
    load_Department(),
    load_employee_remarks(),
    load_Position(),
    load_TaxExemption(),
    load_Employee(),
    loademstatus(),
    loadSex()
  ]).catch(err => console.error(err));
}

function initModalSelect2(){
  
  const $modal = $('#employeeModal');
  const modalS2 = {
    width: '100%',
    dropdownParent: $modal
  };

  const $sex = $('#EmployeeForm select[name="sex"]');
  const $branch = $('#EmployeeForm select[name="branch"]');
  const $dept   = $('#EmployeeForm select[name="department"]');
  const $pos    = $('#EmployeeForm select[name="empos"]');
  const $rem    = $('#EmployeeForm select[name="emremark"]');
  const $tax    = $('#EmployeeForm select[name="taxexemp"]');
  const $status = $('#EmployeeForm select[name="cstatus"]');

  if ($branch.length && !$branch.hasClass('select2-hidden-accessible')) $branch.select2(modalS2);
  if ($dept.length && !$dept.hasClass('select2-hidden-accessible')) $dept.select2(modalS2);
  if ($pos.length && !$pos.hasClass('select2-hidden-accessible')) $pos.select2(modalS2);
  if ($rem.length && !$rem.hasClass('select2-hidden-accessible')) $rem.select2(modalS2);
  if ($tax.length && !$tax.hasClass('select2-hidden-accessible')) $tax.select2(modalS2);
  if ($status.length && !$status.hasClass('select2-hidden-accessible')) $status.select2(modalS2);
  if ($sex.length && !$sex.hasClass('select2-hidden-accessible')) $sex.select2(modalS2);
}

function load_Branch() {
  let cached = null;
  try { cached = localStorage.getItem('branches'); } catch (e) { cached = null; }

  if (cached) {
    try { populateBranchDropdown(JSON.parse(cached)); return Promise.resolve(); } catch (e) {}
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

function computeAge(dateString) {
  if (!dateString) return '';

  const today = new Date();
  const birthDate = new Date(dateString);

  if (isNaN(birthDate.getTime())) return '';

  let age = today.getFullYear() - birthDate.getFullYear();
  const monthDiff = today.getMonth() - birthDate.getMonth();

  if (
    monthDiff < 0 ||
    (monthDiff === 0 && today.getDate() < birthDate.getDate())
  ) {
    age--;
  }

  return age >= 0 ? age : '';
}

$(document).on('change', '#birthdate', function () {
  const age = computeAge($(this).val());
  $('#age').val(age);
});

function populateBranchDropdown(branches) {
  const $filter = $('#branch');
  $filter.empty().append('<option value="">All Branch</option>');
  branches.forEach(b => {
    $filter.append(`<option value="${b.id}">${escapeHtml(b.name ?? b.title ?? '')}</option>`);
  });
  $filter.trigger('change.select2');

  const $modal = $('#EmployeeForm select[name="branch"]');
  if ($modal.length) {
    const current = $modal.val();
    $modal.empty().append('<option value="">Select Branch</option>');
    branches.forEach(b => {
      $modal.append(`<option value="${b.id}">${escapeHtml(b.name ?? b.title ?? '')}</option>`);
    });
    if (current) $modal.val(String(current)).trigger('change');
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
        try { localStorage.setItem('departments', JSON.stringify(depts)); } catch(e){}
        resolve();
      },
      errorCallback: reject
    });
  });
}

function populateDepartmentDropdown(depts) {
  const $filter = $('#department');
  $filter.empty().append('<option value="">All Department</option>');
  depts.forEach(d => $filter.append(`<option value="${d.id}">${escapeHtml(d.name ?? '')}</option>`));
  $filter.trigger('change.select2');

  const $modalDept = $('#EmployeeForm select[name="department"]');
  if ($modalDept.length) {
    const current = $modalDept.val();
    $modalDept.empty().append('<option value="">Select Department</option>');
    depts.forEach(d => $modalDept.append(`<option value="${d.id}">${escapeHtml(d.name ?? '')}</option>`));
    if (current) $modalDept.val(String(current)).trigger('change');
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

        const $filter = $('#employeeRemark');
        $filter.empty().append('<option value="">All Remarks</option>');
        remarks.forEach(r => $filter.append(`<option value="${r.id}">${escapeHtml(r.title ?? '')}</option>`));
        $filter.trigger('change.select2');

        const $modal = $('#EmployeeForm select[name="emremark"]');
        if ($modal.length) {
          const current = $modal.val();
          $modal.empty().append('<option value="">Select Remark</option>');
          remarks.forEach(r => $modal.append(`<option value="${r.id}">${escapeHtml(r.title ?? '')}</option>`));
          if (current) $modal.val(String(current)).trigger('change');
        }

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
          const current = $pos.val();
          $pos.empty().append('<option value="">Select Designation</option>');
          positions.forEach(p => $pos.append(`<option value="${p.id}">${escapeHtml(p.title ?? '')}</option>`));
          if (current) $pos.val(String(current)).trigger('change');
        }
        resolve();
      },
      errorCallback: function () { resolve(); }
    });
  });
}

function loademstatus() {
  return new Promise((resolve, reject) => {
    ajaxRequest({
      method: 'GET',
      url: '{{ route('setup.employee.loademstatus') }}',
      data: null,
      successCallback: function (res) {
        const statusrows = res.data?.emstatus || [];
        const $status = $('#EmployeeForm select[name="cstatus"]');

        if ($status.length) {
          const current = $status.val();

          $status.empty().append('<option value="">Select Civil Status</option>');

          statusrows.forEach(s => {
            $status.append(`<option value="${s.id}">${escapeHtml(s.name ?? '')}</option>`);
          });

          if (current) {
            $status.val(String(current)).trigger('change');
          }
        }

        resolve();
      },
      errorCallback: reject
    });
  });
}


function load_TaxExemption() {
  return new Promise((resolve, reject) => {
    ajaxRequest({
      method: 'GET',
      url: '{{ route('setup.employee.load-tax-exemption') }}',
      data: null,
      successCallback: function (res) {
        const taxRows = res.data?.taxExemptions || [];
        const $tax = $('#EmployeeForm select[name="taxexemp"]');

        if ($tax.length) {
          const current = $tax.val();

          $tax.empty().append('<option value="">Select Tax Exemption</option>');

          taxRows.forEach(t => {
            $tax.append(`<option value="${t.id}">${escapeHtml(t.taxtitle ?? '')}</option>`);
          });

          if (current) {
            $tax.val(String(current)).trigger('change');
          }
        }

        resolve();
      },
      errorCallback: reject
    });
  });
}

function loadSex() {
  return new Promise((resolve, reject) => {
    ajaxRequest({
      method: 'GET',
      url: '{{ route('setup.employee.load-sex') }}',
      data: null,
      successCallback: function (res) {
        const rows = res.data?.sex || [];
        const $sex = $('#EmployeeForm select[name="sex"]');

        if ($sex.length) {
          const current = $sex.val();

          $sex.empty().append('<option value="">Select Sex</option>');

          rows.forEach(s => {
            $sex.append(`<option value="${s.id}">${escapeHtml(s.name ?? '')}</option>`);
          });

          if (current) {
            $sex.val(String(current)).trigger('change');
          }
        }

        resolve();
      },
      errorCallback: reject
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

// =========================
// TABLE / FILTERS
// =========================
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
        @can('update employee')
        <button type="button" title="Setup Account" class="btn btn-sm btn-outline-primary action-btn"
                onclick="openEmployeeAccountModal('${row.id}')">
          <i class="fas fa-user-lock"></i>
        </button>
        @endcan

        @can('update employee')
        <button type="button" title="Edit Employee" class="btn btn-sm btn-outline-success action-btn"
                onclick="editEmployee('${row.id}')">
          <i class="fas fa-edit"></i>
        </button>
        @endcan

        @can('delete employee')
        <button type="button" title="Delete Employee" class="btn btn-sm btn-outline-danger action-btn"
                onclick="deleteEmployee('${row.id}')">
          <i class="fas fa-trash"></i>
        </button>
        @endcan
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

// =========================
// MODAL ACTIONS
// =========================
function resetEmployeeFormUI(){
  $('#EmployeeForm')[0].reset();
  $('#employee_id').val('');

  if ($('#superid').length) $('#superid').val('');
  if ($('#superior_name').length) $('#superior_name').val('');

  $('#EmployeeForm select[name="branch"]').val('').trigger('change');
  $('#EmployeeForm select[name="department"]').val('').trigger('change');
  $('#EmployeeForm select[name="empos"]').val('').trigger('change');
  $('#EmployeeForm select[name="emremark"]').val('').trigger('change');
  $('#EmployeeForm select[name="taxexemp"]').val('').trigger('change');
  $('#EmployeeForm select[name="sex"]').val('').trigger('change');
  $('#EmployeeForm select[name="cstatus"]').val('').trigger('change');

  $('#birthdate').val('');
  $('#age').val('');

  $('#dependentTable').empty();
  $('#designationTable').empty();

  const firstTab = document.querySelector('#employeeTab button[data-bs-target="#emp_info"]');
  if (firstTab) new bootstrap.Tab(firstTab).show();
}

function EmployeeModal() {
  $('#employeeModalTitle').text('New Employee');
  resetEmployeeFormUI();
  $('#employeeModal').modal('show');
}

function openEmployeeAccountModal(id) {
  const url = "{{ route('setup.employee.account-data', ['id' => ':id']) }}".replace(':id', id);

  ajaxRequest({
    method: 'GET',
    url: url,
    data: null,
    successCallback: function (res) {
      if (!res.status) return;

      const emp = res.data?.employee || {};

      $('#account_employee_id').val(emp.id ?? '');
      $('#accname').val(emp.accname ?? '');
      $('#accpass').val('');

      $('#employeeAccountModal').modal('show');
    },
    errorCallback: function (xhr) {
      console.log('ACCOUNT LOAD STATUS:', xhr.status);
      console.log(xhr.responseJSON || xhr.responseText);
      Swal.fire('Error', xhr.responseJSON?.message || 'Unable to load account data.', 'error');
    }
  });
}

$('#EmployeeAccountForm').on('submit', function (e) {
  e.preventDefault();

  ajaxRequest({
    method: 'POST',
    url: "{{ route('setup.employee.save-account') }}",
    data: $(this).serialize(),
    successCallback: function (res) {
      if (res.status) {
        $('#employeeAccountModal').modal('hide');

        Swal.fire({
          icon: 'success',
          title: res.message || 'Account saved successfully.',
          timer: 1500,
          showConfirmButton: false
        });

        $('#EmployeeAccountForm')[0].reset();
        $('#account_employee_id').val('');
        load_Employee();
      } else {
        Swal.fire('Error', res.message || 'Failed to save account.', 'error');
      }
    },
    errorCallback: function (xhr) {
      console.log('ACCOUNT SAVE STATUS:', xhr.status);
      console.log(xhr.responseJSON || xhr.responseText);

      if (xhr.status === 422 && xhr.responseJSON?.errors) {
        const errs = xhr.responseJSON.errors;
        const firstKey = Object.keys(errs)[0];
        Swal.fire('Validation Error', errs[firstKey][0], 'warning');
        return;
      }

      Swal.fire('Error', xhr.responseJSON?.message || 'Failed to save account.', 'error');
    }
  });
});

function findEmployeeNameById(id){
  const r = EMPLOYEE_CACHE.find(x => String(x.id) === String(id));
  if (!r) return '';
  return `${r.lname ?? ''}, ${r.fname ?? ''} ${r.mname ?? ''}`.trim();
}

function renderDependentRows(children = []) {
  $('#dependentTable').empty();

  children.forEach(child => {
    $('#dependentTable').append(`
      <tr>
        <td>
          ${escapeHtml(child.name ?? '')}
          <input type="hidden" name="children_name[]" value="${escapeHtml(child.name ?? '')}">
        </td>
        <td>
          ${escapeHtml(child.bdate ?? '')}
          <input type="hidden" name="children_bdate[]" value="${escapeHtml(child.bdate ?? '')}">
        </td>
        <td class="text-center">
          <button type="button" class="btn btn-sm btn-danger" onclick="$(this).closest('tr').remove()">
            <i class="fa fa-trash"></i>
          </button>
        </td>
      </tr>
    `);
  });
}

function renderPreviousDesignationRows(rows = []) {
  $('#designationTable').empty();

  rows.forEach(row => {
    $('#designationTable').append(`
      <tr>
        <td>
          ${escapeHtml(row.name ?? '')}
          <input type="hidden" name="prev_designation_name[]" value="${escapeHtml(row.name ?? '')}">
        </td>
        <td>
          ${escapeHtml(row.dfr ?? '')}
          <input type="hidden" name="prev_designation_from[]" value="${escapeHtml(row.dfr ?? '')}">
        </td>
        <td>
          ${escapeHtml(row.dto ?? '')}
          <input type="hidden" name="prev_designation_to[]" value="${escapeHtml(row.dto ?? '')}">
        </td>
        <td class="text-center">
          <button type="button" class="btn btn-sm btn-danger" onclick="$(this).closest('tr').remove()">
            <i class="fa fa-trash"></i>
          </button>
        </td>
      </tr>
    `);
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

      const emp = res.data?.employee || {};
      const info = emp.eminfo || {};

      $('#employeeModalTitle').text('Edit Employee');
      resetEmployeeFormUI();
      $('#employee_id').val(emp.id ?? '');

      // =========================
      // BASIC / EMPLOYMENT INFO
      // =========================
      $('#EmployeeForm input[name="lname"]').val(emp.lname ?? '');
      $('#EmployeeForm input[name="fname"]').val(emp.fname ?? '');
      $('#EmployeeForm input[name="mname"]').val(emp.mname ?? '');
      $('#EmployeeForm input[name="ecode"]').val(emp.ecode ?? '');
      $('#EmployeeForm input[name="dtrid"]').val(emp.dtrid ?? '');
      $('#EmployeeForm input[name="bankacc"]').val(emp.bankacc ?? '');

      $('#EmployeeForm select[name="taxexemp"]').val(String(emp.taxexemp ?? '')).trigger('change');
      $('#EmployeeForm input[name="sssno"]').val(emp.sssno ?? '');
      $('#EmployeeForm input[name="tin"]').val(emp.tin ?? '');
      $('#EmployeeForm input[name="philno"]').val(emp.philno ?? '');
      $('#EmployeeForm input[name="pagibigmid"]').val(emp.pagibigmid ?? '');
      $('#EmployeeForm input[name="pagibigtrack"]').val(emp.pagibigtrack ?? '');

      $('#EmployeeForm input[name="entrydate"]').val(emp.entrydate ?? '');
      $('#EmployeeForm input[name="dateperma"]').val(emp.dateperma ?? '');
      $('#EmployeeForm input[name="dateeffect"]').val(emp.dateeffect ?? '');

      $('#EmployeeForm select[name="branch"]').val(String(emp.branch ?? '')).trigger('change');
      $('#EmployeeForm select[name="department"]').val(String(emp.dept ?? '')).trigger('change');
      $('#EmployeeForm select[name="empos"]').val(String(emp.empos ?? '')).trigger('change');
      $('#EmployeeForm select[name="emremark"]').val(String(emp.emremark ?? '')).trigger('change');

      $('#EmployeeForm input[name="active"]').prop('checked', String(emp.emrem) === '1');

      $('#superid').val(emp.superid ?? '');
      $('#superior_name').val(findEmployeeNameById(emp.superid ?? ''));

      // =========================
      // PERSONAL INFO FROM eminfo
      // =========================
      $('#EmployeeForm input[name="street"]').val(info.street ?? '');
      $('#EmployeeForm input[name="barangay"]').val(info.barangay ?? '');
      $('#EmployeeForm input[name="municipality"]').val(info.municipality ?? '');
      $('#EmployeeForm input[name="province"]').val(info.province ?? '');
      $('#EmployeeForm input[name="zipcode"]').val(info.zipcode ?? '');
      $('#EmployeeForm input[name="citizenship"]').val(info.citizenship ?? '');

      // birthdate + age
      $('#EmployeeForm input[name="birthdate"]').val(info.bdate ?? emp.bday ?? '');
      $('#EmployeeForm input[name="age"]').val(info.age ?? computeAge(info.bdate ?? emp.bday ?? ''));

      // select fields
      $('#EmployeeForm select[name="sex"]').val(String(info.sex ?? '')).trigger('change');
      $('#EmployeeForm select[name="cstatus"]').val(String(info.cstatus ?? '')).trigger('change');

      // contacts
      $('#EmployeeForm input[name="contactno"]').val(info.contactno ?? '');
      $('#EmployeeForm input[name="emailadd"]').val(info.emailadd ?? '');
      $('#EmployeeForm input[name="spousename"]').val(info.spousename ?? '');
      $('#EmployeeForm input[name="contactpemer"]').val(info.contactpemer ?? '');
      $('#EmployeeForm input[name="contactnoemer"]').val(info.contactnoemer ?? '');


      renderDependentRows(emp.children || []);
      renderPreviousDesignationRows(emp.previous_designations || emp.previousDesignations || []);

      $('#employeeModal').modal('show');
    },
    errorCallback: function (xhr) {
      console.log('EDIT STATUS:', xhr.status);
      console.log(xhr.responseJSON || xhr.responseText);
      Swal.fire('Error', xhr.responseJSON?.message || 'Unable to load employee details.', 'error');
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
        console.log(xhr.responseJSON || xhr.responseText);
        Swal.fire('Error', xhr.responseJSON?.message || 'Unable to delete employee.', 'error');
      }
    });
  });
}

// =========================
// HELPERS
// =========================
function escapeHtml(str){
  return String(str || '')
    .replaceAll('&','&amp;')
    .replaceAll('<','&lt;')
    .replaceAll('>','&gt;')
    .replaceAll('"','&quot;')
    .replaceAll("'","&#039;");
}
</script>
@endsection