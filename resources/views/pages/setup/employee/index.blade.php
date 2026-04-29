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

  .employee-photo-card{
    display:flex;
    flex-direction:column;
    align-items:center;
    gap:12px;
    padding:14px;
    border:1px dashed rgba(43,87,154,.22);
    border-radius:16px;
    background:linear-gradient(180deg, #f8fbff, #ffffff);
  }

  .employee-photo-preview{
    width:192px;
    height:192px;
    border-radius:16px;
    border:1px solid rgba(15,23,42,.08);
    background:linear-gradient(180deg, #eef4ff, #f9fbff);
    overflow:hidden;
    display:grid;
    place-items:center;
    box-shadow: inset 0 1px 0 rgba(255,255,255,.7);
  }

  .employee-photo-preview img{
    width:100%;
    height:100%;
    object-fit:cover;
    display:none;
  }

  .employee-photo-placeholder{
    display:flex;
    flex-direction:column;
    align-items:center;
    justify-content:center;
    gap:8px;
    color:#6b7a90;
    text-align:center;
    padding:18px;
  }

  .employee-photo-placeholder i{
    font-size:2rem;
    color:#2b579a;
  }

  .employee-photo-help{
    font-size:12px;
    color:#6b7a90;
    text-align:center;
  }
</style>
@endpush

@section('content')
<div id="employee" role="tabpanel" class="page-section">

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
    <form id="EmployeeForm" class="modal-content border-0 shadow-lg rounded-4" enctype="multipart/form-data">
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
@endsection

@section('scripts')
<script>
  window.employeeConfig = {
    csrfToken: @json(csrf_token()),
    superiorListUrl: @json(route('report.employee.list')),

    routes: {
      loadBranch: @json(route('setup.branch.load-branch')),
      loadDepartment: @json(route('setup.department.load-department')),
      loadEmployeeRemark: @json(route('setup.employee.load-employee-remark')),
      loadPosition: @json(route('setup.employee.load-position')),
      loadTaxExemption: @json(route('setup.employee.load-tax-exemption')),
      loadEmployee: @json(route('setup.employee.load-employee')),
      loadEmstatus: @json(route('setup.employee.loademstatus')),
      loadSex: @json(route('setup.employee.load-sex')),
      store: @json(route('setup.employee.store')),
      saveAccount: @json(route('setup.employee.save-account'))
    },

    routeTemplates: {
      toggleActive: @json(route('setup.employee.toggle-active', ['id' => ':id'])),
      accountData: @json(route('setup.employee.account-data', ['id' => ':id'])),
      edit: @json(route('setup.employee.edit', ['id' => ':id'])),
      delete: @json(route('setup.employee.delete', ['id' => ':id']))
    },

    permissions: {
      create: @can('create employee') true @else false @endcan,
      update: @can('update employee') true @else false @endcan,
      delete: @can('delete employee') true @else false @endcan
    }
  };
</script>

<script src="{{ asset('js/setup/employee.js') }}"></script>
@endsection
