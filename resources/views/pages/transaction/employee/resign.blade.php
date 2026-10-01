@extends('layouts.app')

@section('title', 'Employee Resign')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">

<style>
  #erSearch{
    width:260px;
  }

  #employeeModalSearch{
    width:280px;
  }

  #employee_resign .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  #resignTable,
  #employeeTable{
    width:100% !important;
    margin:0 !important;
  }

  #resignTable th, #resignTable td,
  #employeeTable th, #employeeTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  .er-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .er-filters .form-select,
  .er-filters .form-control{
    height:38px;
  }

  .er-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }

  .er-modal .col-form-label{
    font-weight:600;
    color:#374151;
  }

  .er-search-btn{
    width:44px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
  }
</style>
@endpush

@section('content')
<div class="page-section transaction-employee-pagination-page" id="employee_resign" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Employee Resign</h5>
        <small class="text-muted">Create resignation records and manage effectivity, remarks, and clearance.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        <input
          type="text"
          id="erSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search employee..."
        >

        @can('view employee resign')
        <button type="button" class="btn btn-primary btn-sm px-3 fw-semibold" id="btnAddNew">
          <i class="bi bi-plus-lg"></i> Add New
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">

      <div class="er-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-6 col-md-12">
            <label class="form-label fw-semibold mb-1">Date File</label>
            <div class="input-group">
              <span class="input-group-text fw-semibold">From</span>
              <input type="date" class="form-control" id="dateFrom" value="{{ date('Y-m-d') }}">
              <span class="input-group-text fw-semibold">To</span>
              <input type="date" class="form-control" id="dateTo" value="{{ date('Y-m-d') }}">
            </div>
          </div>

          <div class="col-lg-6 col-md-12">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Filter resignation records by filing date range.
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="resignTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="80" class="text-center">No.</th>
              <th>Name</th>
              <th width="150">Date File</th>
              <th>Reason for Leaving</th>
              <th width="150">Effectivity</th>
              <th width="160">Remarks</th>
              <th width="160">Clearance</th>
              <th width="140">Status</th>
              <th width="140">Employment</th>
              <th width="180" class="text-center">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
      <div class="dt-bottom-host" data-table-host="resignTable" data-page-window="adjacent"></div>

    </div>
  </div>

</div>

<div class="modal fade er-modal" id="resignModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold">
            <i class="bi bi-person-dash me-2 text-danger"></i>
            <span id="resignModalTitle">Add Record</span>
          </h5>
          <small class="text-muted">Manage employee resignation details</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body pt-4">
        <div class="row g-3">

          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-3 col-form-label">Date Filing</label>
              <div class="col-md-9">
                <input type="date" class="form-control" id="mFilingDate">
              </div>
            </div>
          </div>

          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-3 col-form-label">Name</label>
              <div class="col-md-9">
                <div class="input-group">
                  <input type="text" class="form-control bg-light" id="mName" placeholder="Select employee..." readonly>
                  <button class="btn btn-outline-primary er-search-btn" type="button" id="btnFindEmployee">
                    <i class="bi bi-search"></i>
                  </button>
                </div>
                <input type="hidden" id="mEmployeeId">
                <input type="hidden" id="mResignId">
              </div>
            </div>
          </div>

          <div class="col-12">
            <div class="row align-items-start">
              <label class="col-md-3 col-form-label">Reason for Leave</label>
              <div class="col-md-9">
                <textarea class="form-control" id="mReason" rows="3" placeholder="Reason for leaving..."></textarea>
              </div>
            </div>
          </div>

          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-3 col-form-label">Effective Date</label>
              <div class="col-md-9">
                <input type="date" class="form-control" id="mEffectiveDate">
              </div>
            </div>
          </div>

          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-3 col-form-label">Remarks</label>
              <div class="col-md-9">
                <select class="form-select" id="mRemarks">
                  <option value="">-- Select Remarks --</option>
                </select>
              </div>
            </div>
          </div>

          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-3 col-form-label">Clearance</label>
              <div class="col-md-9">
                <select class="form-select" id="mClearance">
                  <option value="">-- Select Clearance --</option>
                  <option value="1">Pending</option>
                  <option value="2">Cleared</option>
                  <option value="3">Uncleared</option>
                </select>
              </div>
            </div>
          </div>

          <div class="col-12" id="resignStatusInfo" style="display:none;">
            <div class="row align-items-start">
              <label class="col-md-3 col-form-label">Status</label>
              <div class="col-md-9">
                <div class="border rounded-3 bg-light p-3">
                  <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                    <span class="badge rounded-pill bg-secondary" id="mStatusBadge">Pending</span>
                    <span class="text-muted small" id="mActionBy"></span>
                  </div>
                  <div class="small text-muted" id="mActionRemarks">No action remarks yet.</div>
                </div>
              </div>
            </div>
          </div>

        </div>
      </div>

      <div class="modal-footer border-0 pt-0">
        <button class="btn btn-primary text-white fw-semibold" type="button" id="btnModalSave">
          <i class="bi bi-save"></i> Save
        </button>
        <button class="btn btn-secondary fw-semibold" type="button" data-bs-dismiss="modal">
          <i class="bi bi-x-lg"></i> Close
        </button>
      </div>

    </div>
  </div>
</div>

<div class="modal fade" id="employeeListModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Employee List</h5>
          <small class="text-muted">Select an employee for resignation record</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" id="employeeFilterBranch">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" id="employeeFilterDepartment">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-lg-5 col-md-12 d-flex justify-content-end">
            <input
              type="text"
              id="employeeModalSearch"
              class="form-control form-control-sm table-search"
              placeholder="Search employee..."
            >
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="employeeTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="140">Code</th>
                <th>Name</th>
                <th width="200">Designation</th>
                <th width="240">Department</th>
                <th width="200">Branch</th>
                <th width="120" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        index: @json(route('transaction.employee.resign.index')),
        store: @json(route('transaction.employee.resign.store')),
        showBase: @json(url('transaction/employee/resign')),
        updateBase: @json(url('transaction/employee/resign')),
        approveBase: @json(url('transaction/employee/resign')),
        disapproveBase: @json(url('transaction/employee/resign')),
        cancelBase: @json(url('transaction/employee/resign')),
        accountabilityBase: @json(url('transaction/employee/resign')),
        employees: @json(route('transaction.employee.resign.employees')),
        remarks: @json(route('transaction.employee.resign.remarks'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view employee resign') ?? false),
        create: @json(auth()->user()?->can('create employee resign') ?? false),
        edit: @json(auth()->user()?->can('edit employee resign') ?? false),
        delete: @json(auth()->user()?->can('delete employee resign') ?? false),
        download: false
    }
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/transaction/employee/resign.js') }}"></script>
@endpush
