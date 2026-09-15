@extends('layouts.app')

@section('title', 'Per-Employee Deduction')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/transaction/employee/obligatorydeduction.css') }}">
<style>
  #personalEmployeeSearch{
    width:280px;
  }

  #personalEmployeeTable th,
  #personalEmployeeTable td{
    white-space:nowrap;
    vertical-align:middle;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="obligatory_deduction" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Per-Employee Deduction</h5>
        <small class="text-muted">Employee-specific deductions with one-time, monthly, or recurring schedules.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end od-toolbar">
        <input
          type="text"
          id="personalSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search deduction..."
        >

        @can('update per employee deduction')
        <button class="btn btn-primary btn-sm px-3 fw-semibold" id="btnPersonalDeduction" type="button">
          <i class="bi bi-person-plus"></i> Add Deduction
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">

      <div class="od-filters">
        <div class="row g-3 align-items-end">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Status</label>
            <select class="form-select" id="personalStatusFilter">
              <option value="active">Active</option>
              <option value="inactive">Inactive</option>
              <option value="completed">Completed</option>
              <option value="all">All Status</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Mode</label>
            <select class="form-select" id="personalModeFilter">
              <option value="all">All Modes</option>
              <option value="one_time">One-time</option>
              <option value="every_cutoff">Every cutoff</option>
              <option value="monthly">Monthly</option>
              <option value="custom">Custom</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Payroll Type</label>
            <select class="form-select" id="personalScheduleTypeFilter">
              <option value="regular">Regular Cut-Off</option>
              <option value="weekly">Weekly</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Post Period</label>
            <select class="form-select" id="personalPeriodFilter">
              <option value="">All Post Periods</option>
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th &amp; 30th of the Month</option>
            </select>
          </div>
        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 w-100" id="personalDeductionTable">
              <thead>
                <tr>
                  <th>Employee ID</th>
                  <th>Employee Name</th>
                  <th>Deduction Type</th>
                  <th class="text-end">Amount</th>
                  <th>Mode</th>
                  <th>Payroll Type</th>
                  <th>Post Period</th>
                  <th>Start Date</th>
                  <th>End Date</th>
                  <th class="text-end">Remaining Balance</th>
                  <th class="text-center">Remaining Payments</th>
                  <th>Status</th>
                  <th>Remarks</th>
                  <th class="text-center">Action</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="personalDeductionTable"></div>
      </div>

    </div>
  </div>

</div>

<div class="modal fade" id="personalDeductionModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">
      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Per-Employee Deduction</h5>
          <small class="text-muted">This deduction applies only to the selected employee.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <input type="hidden" id="personalDeductionId">
        <div class="row g-3">
          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-2 col-form-label fw-semibold">Employee</label>
              <div class="col-md-10">
                <input type="hidden" id="personalEmployee">
                <div class="input-group">
                  <input
                    type="text"
                    class="form-control"
                    id="personalEmployeeName"
                    placeholder="Select employee..."
                    readonly
                  >
                  <button type="button" class="btn btn-outline-primary" id="btnPickPersonalEmployee">
                    <i class="bi bi-search"></i> Pick
                  </button>
                </div>
              </div>
            </div>
          </div>

          <div class="col-md-6">
            <label class="form-label fw-semibold">Deduction Type</label>
            <select class="form-select" id="personalDeductionType"></select>
          </div>

          <div class="col-md-4">
            <label class="form-label fw-semibold">Amount</label>
            <input type="number" step="0.01" min="0" class="form-control" id="personalAmount">
          </div>

          <div class="col-md-4">
            <label class="form-label fw-semibold">Deduction Mode</label>
            <select class="form-select" id="personalMode">
              <option value="every_cutoff">Every cutoff</option>
              <option value="one_time">One-time</option>
              <option value="monthly">Monthly</option>
              <option value="custom">Custom</option>
            </select>
          </div>

          <div class="col-md-4">
            <label class="form-label fw-semibold">Payroll Type</label>
            <select class="form-select" id="personalScheduleType">
              <option value="regular">Regular Cut-Off</option>
              <option value="weekly">Weekly</option>
            </select>
          </div>

          <div class="col-md-4">
            <label class="form-label fw-semibold">Post Period</label>
            <select class="form-select" id="personalPeriod">
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th &amp; 30th of the Month</option>
            </select>
          </div>

          <div class="col-md-4">
            <label class="form-label fw-semibold">Start Date</label>
            <input type="date" class="form-control" id="personalStartDate">
          </div>

          <div class="col-md-4">
            <label class="form-label fw-semibold">End Date</label>
            <input type="date" class="form-control" id="personalEndDate">
          </div>

          <div class="col-md-4">
            <label class="form-label fw-semibold">Number of Payments</label>
            <input type="number" min="1" step="1" class="form-control" id="personalNumberOfPayments">
          </div>

          <div class="col-md-4">
            <label class="form-label fw-semibold">Status</label>
            <select class="form-select" id="personalStatus">
              <option value="active">Active</option>
              <option value="inactive">Inactive</option>
              <option value="completed">Completed</option>
            </select>
          </div>

          <div class="col-md-8">
            <label class="form-label fw-semibold">Remarks</label>
            <input type="text" class="form-control" id="personalRemarks" maxlength="1000">
          </div>
        </div>
      </div>

      <div class="modal-footer">
        @can('update per employee deduction')
        <button class="btn btn-primary fw-semibold" type="button" id="btnPersonalSave">
          <i class="bi bi-save"></i> Save
        </button>
        @endcan
        <button class="btn btn-danger fw-semibold" type="button" data-bs-dismiss="modal">
          <i class="bi bi-x-lg"></i> Close
        </button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="personalEmployeeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">
      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Employee List</h5>
          <small class="text-muted">Select an employee</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" id="personalEmployeeBranchFilter">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" id="personalEmployeeDepartmentFilter">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-lg-5 col-md-12 d-flex justify-content-end">
            <input
              type="text"
              id="personalEmployeeSearch"
              class="form-control form-control-sm table-search"
              placeholder="Search employee..."
            >
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="personalEmployeeTable">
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
        personalOptions: @json(route('transaction.employee.per_employee_deduction.options')),
        personalList: @json(route('transaction.employee.per_employee_deduction.list')),
        personalSave: @json(route('transaction.employee.per_employee_deduction.save')),
        personalDeactivate: @json(route('transaction.employee.per_employee_deduction.deactivate', ['deduction' => '__ID__']))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view per employee deduction') ?? false),
        create: false,
        edit: @json(auth()->user()?->can('update per employee deduction') ?? false),
        delete: false,
        download: false
    }
};
</script>
<script src="{{ asset('js/transaction/employee/obligatory_deduction.js') }}?v={{ filemtime(public_path('js/transaction/employee/obligatory_deduction.js')) }}"></script>
@endpush
