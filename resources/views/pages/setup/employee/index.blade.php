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

  .employee-table-shell{
    display: flex;
    flex-direction: column;
    width: 100%;
    min-width: 0;
    overflow: hidden;
    border: 1px solid var(--bs-border-color);
    border-radius: 10px;
    background: #fff;
  }

  .employee-table-shell .employee-table-responsive{
    display: flex;
    flex-direction: column;
    flex: 1 1 auto;
    min-width: 0;
    min-height: 0;
    width: 100%;
    max-width: 100%;
    overflow: hidden;
  }

  .employee-table-shell .employee-table-scroll{
    position: relative;
    flex: 1 1 auto;
    min-width: 0;
    min-height: 0;
    max-height: 70vh;
    overflow: auto;
    background: #fff;
    scrollbar-gutter: stable;
    -webkit-overflow-scrolling: touch;
  }

  .employee-table-shell .dataTables_wrapper{
    display: flex;
    flex-direction: column;
    width: max-content;
    min-width: 100%;
    overflow: visible;
  }

  .employee-table-shell .dt-scroll{
    display: block;
    width: max-content;
    min-width: 100%;
    overflow: visible;
  }

  .employee-table-shell .employee-dt-bottom-host{
    flex: 0 0 auto;
    width: 100%;
    min-width: 0;
    max-width: 100%;
    border-top: 1px solid rgba(15, 23, 42, .08);
    background: #fff;
    overflow: hidden;
  }

  .employee-table-shell .employee-dt-bottom{
    display: grid;
    grid-template-columns: max-content 1fr max-content;
    align-items: center;
    column-gap: 16px;
    row-gap: 8px;
    width: 100%;
    min-width: 0;
    max-width: 100%;
    box-sizing: border-box;
    padding: 8px 10px;
  }

  .employee-table-shell .employee-dt-footer__label{
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    color: #374151;
    font-size: 13px;
    font-weight: 500;
    white-space: nowrap;
  }

  .employee-table-shell .employee-dt-footer__select{
    width: 70px;
    min-width: 70px;
    height: 38px;
    padding: 0 30px 0 12px;
    border: 1px solid rgba(15, 23, 42, .14);
    border-radius: 8px;
    background-color: #fff;
    box-shadow: none !important;
    font-size: 14px;
  }

  .employee-table-shell .employee-dt-footer__info{
    color: #374151;
    font-size: 14px;
    font-weight: 500;
    text-align: center;
    white-space: nowrap;
  }

  .employee-table-shell .employee-dt-footer__paginate{
    display: flex;
    align-items: center;
    justify-self: end;
    gap: 4px;
    white-space: nowrap;
  }

  .employee-table-shell .employee-dt-page-btn{
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 34px;
    height: 38px;
    padding: 0 10px;
    border: 1px solid transparent;
    border-radius: 8px;
    background: #fff;
    color: #475569;
    font-size: 14px;
    font-weight: 500;
    line-height: 1;
  }

  .employee-table-shell .employee-dt-page-btn:hover:not(:disabled):not(.is-active){
    border-color: rgba(15, 23, 42, .10);
    background: #f8fafc;
    color: #111827;
  }

  .employee-table-shell .employee-dt-page-btn.is-active{
    border-color: rgba(15, 23, 42, .14);
    background: #fff;
    color: #111827;
    box-shadow: 0 1px 2px rgba(15, 23, 42, .06);
  }

  .employee-table-shell .employee-dt-page-btn:disabled{
    cursor: not-allowed;
    opacity: .45;
  }

  #employeeTable{
    table-layout: auto;
    border-collapse: separate;
    border-spacing: 0;
    width: max-content !important;
    min-width: 1900px !important;
    margin: 0 !important;
  }
  #employeeTable th, #employeeTable td{
    white-space: nowrap;
    vertical-align: middle;
  }

  #employeeTable thead th{
    position: sticky;
    top: 0;
    z-index: 30;
    background: #f8fafc;
    background-clip: padding-box;
    color: #111827;
    font-size: .8rem;
    font-weight: 700;
    letter-spacing: .02em;
    padding: .75rem .7rem;
    line-height: 1.2;
    box-shadow: inset 0 -1px 0 rgba(15, 23, 42, .08);
  }

  #employeeTable tbody td{
    background: #fff;
    font-size: .9rem;
    padding: .65rem .7rem;
    line-height: 1.3;
  }

  #employeeTable tbody tr:nth-child(even) td{
    background: #fcfcfd;
  }

  #employeeTable tbody tr:hover td{
    background: #f8fafc;
  }

  @media (max-width: 767.98px){
    .employee-table-shell .employee-dt-bottom{
      grid-template-columns: 1fr;
      justify-items: center;
      gap: .65rem;
    }

    .employee-table-shell .employee-dt-footer__paginate{
      justify-self: center;
    }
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

  .employee-files-shell{
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
    gap: 24px;
    align-items: start;
  }

  .employee-files-shell > *{
    min-width:0;
  }

  .employee-files-panel{
    border: 1px solid rgba(15, 23, 42, 0.08);
    border-radius: 20px;
    background: #fff;
    padding: 24px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.02);
    min-width:0;
    overflow:hidden;
  }

  .employee-files-title{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    margin-bottom:14px;
  }

  .employee-files-kicker{
    font-size:12px;
    text-transform:uppercase;
    letter-spacing:.08em;
    color:#6b7a90;
    font-weight:700;
  }

  .employee-files-summary{
    display:grid;
    grid-template-columns:repeat(2, minmax(0, 1fr));
    gap:12px;
  }

  .employee-files-summary-card{
    border:1px solid rgba(43,87,154,.12);
    border-radius:14px;
    padding:14px;
    background:#fff;
  }

  .employee-files-summary-card h6{
    font-size:13px;
    margin-bottom:10px;
    color:#214f97;
    font-weight:700;
  }

  .employee-files-meta{
    display:grid;
    gap:8px;
  }

  .employee-files-meta div{
    font-size:13px;
    color:#3e4c63;
  }

  .employee-files-meta strong{
    color:#172033;
  }

  .employee-doc-list-shell{
    max-height:360px;
    min-height:180px;
    border-radius:16px;
    overflow:hidden;
  }

  .employee-doc-list{
    display:grid;
    gap:10px;
    height:100%;
    max-height:360px;
    overflow-y:auto;
    overflow-x:hidden;
    padding-right:6px;
    align-content:start;
  }

  .employee-doc-list::-webkit-scrollbar{
    width:8px;
  }

  .employee-doc-list::-webkit-scrollbar-thumb{
    background:rgba(100,116,139,.35);
    border-radius:999px;
  }

  .employee-doc-list::-webkit-scrollbar-track{
    background:rgba(226,232,240,.55);
    border-radius:999px;
  }

  .employee-doc-item{
    display:grid;
    grid-template-columns:40px minmax(0, 1fr) auto;
    align-items:center;
    gap:12px;
    padding: 12px 16px;
    border: 1px solid rgba(15, 23, 42, 0.08);
    border-radius: 14px;
    background: #fff;
    transition: all 0.2s ease;
    min-width:0;
  }

  .employee-doc-item:hover {
    border-color: var(--bs-primary);
    background: #f8fbff;
    transform: translateY(-1px);
    box-shadow: 0 4px 10px rgba(0, 0, 0, 0.04);
  }

  .employee-doc-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    background: #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.2rem;
    color: #475569;
    flex-shrink: 0;
  }

  .employee-doc-item small{
    color:#64748b;
    font-size: 12px;
  }

  .employee-doc-item .min-w-0{
    min-width:0;
    overflow:hidden;
  }

  .employee-doc-item .text-truncate{
    display:block;
    max-width:100%;
  }

  .employee-doc-actions{
    display:flex;
    align-items:center;
    gap:6px;
    flex-shrink:0;
  }

  .employee-doc-empty{
    padding:18px;
    border:1px dashed rgba(43,87,154,.2);
    border-radius:14px;
    text-align:center;
    color:#6b7a90;
    background:#fff;
  }

  .employee-file-actions{
    display:flex;
    gap:10px;
    flex-wrap:wrap;
  }

  @media (max-width: 991px){
    .employee-files-shell{
      grid-template-columns:1fr;
    }

    .employee-files-summary{
      grid-template-columns:1fr;
    }

    .employee-doc-list-shell{
      max-height:280px;
    }

    .employee-doc-list{
      max-height:280px;
    }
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

          <div class="col-lg-2 col-md-6">
            <label for="branch" class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="branch"></select>
          </div>

          <div class="col-lg-2 col-md-6">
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

          <div class="col-lg-2 col-md-6">
            <label for="employeeTypeFilter" class="form-label fw-semibold mb-1">Employee Type</label>
            <select class="form-select" id="employeeTypeFilter">
              <option value="">All</option>
              <option value="regular">Regular</option>
              <option value="non_regularized">Non-Regularized</option>
              <option value="outsourced">Outsourced</option>
              <option value="key_personnel">Key Personnel</option>
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label for="workCategoryFilter" class="form-label fw-semibold mb-1">Work Category</label>
            <select class="form-select" id="workCategoryFilter">
              <option value="">All</option>
              <option value="office">Office</option>
              <option value="non_office">Non-Office</option>
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label for="employeeRemark" class="form-label fw-semibold mb-1">Remarks</label>
            <select class="form-select" id="employeeRemark"></select>
          </div>

        </div>
      </div>

      <div class="employee-table-shell">
        <div class="employee-table-responsive">
          <div class="employee-table-scroll">
            <table class="table table-hover align-middle mb-0 employeeDataTable" id="employeeTable">
              <thead>
                <tr>
                  <th width="70">#</th>
                  <th width="110">DTR ID</th>
                  <th width="110">Em ID</th>
                  <th width="90" class="text-center">Active</th>
                  <th>Name</th>
                  <th width="150">Employee Type</th>
                  <th width="140">Work Category</th>
                  <th>Designation</th>
                  <th>Department</th>
                  <th>Branch</th>
                  <th width="150">Employment Status</th>
                  <th width="150">Resignation Status</th>
                  <th width="140">Effective Date</th>
                  <th width="140" class="text-end">Action</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="employee-dt-bottom-host" data-table-host="employeeTable"></div>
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
          <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#employee_files" type="button">
              <i class="fas fa-folder-open me-1 text-secondary"></i> Files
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
      delete: @json(route('setup.employee.delete', ['id' => ':id'])),
      save201Attachments: @json(route('setup.employee.201.attachments.save', ['id' => ':id'])),
      list201Attachments: @json(route('setup.employee.201.attachments.list', ['id' => ':id'])),
      open201Attachment: @json(route('setup.employee.201.attachments.open', ['id' => ':id', 'documentId' => ':documentId'])),
      preview201: @json(route('setup.employee.201.preview', ['id' => ':id'])),
      pdf201: @json(route('setup.employee.201.pdf', ['id' => ':id']))
    },

    permissions: {
      create: @can('create employee') true @else false @endcan,
      update: @can('update employee') true @else false @endcan,
      delete: @can('delete employee') true @else false @endcan
    }
  };
</script>

<script src="{{ asset('js/setup/employee.js') }}?v={{ filemtime(public_path('js/setup/employee.js')) }}"></script>
@endsection
