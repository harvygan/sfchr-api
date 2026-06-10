@extends('layouts.app')

@section('title', 'Obligatory Deduction')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/transaction/employee/obligatorydeduction.css') }}">
@endpush

@section('content')
<div class="page-section" id="obligatory_deduction" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Obligatory Deduction</h5>
        <small class="text-muted">Obligatory deduction columns. Additional entries are editable.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end od-toolbar">
        <div class="od-status" id="odStatus">Ready</div>

        <input
          type="text"
          id="odSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search employee..."
        >

        @can('update obligatory deduction')
        <button class="btn btn-primary btn-sm px-3 fw-semibold" id="btnPersonalDeduction" type="button">
          <i class="bi bi-person-plus"></i> Per Employee
        </button>
        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnAdditional" type="button">
          <i class="bi bi-plus-circle"></i> Additional
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">

      <div class="od-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Monthly Period</label>
            <select class="form-select" id="filterPeriod">
              <option value="15" selected>15th of the Month</option>
              <option value="30">30th of the Month</option>
              <option value="3">15th &amp; 30th of the Month</option>
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Auto-load on filter change
            </div>
          </div>

        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 obligatoryTable" id="obligTable">
              <thead>
                <tr id="obligHeadRow">
                  <th class="col-no text-center">No.</th>
                  <th class="col-name">Name</th>
                  <th class="col-bs text-center">BS</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="obligTable"></div>
      </div>

      <div class="mt-4 pt-3 border-top">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
          <div>
            <h6 class="fw-bold mb-0">Per-Employee Deductions</h6>
            <small class="text-muted">Employee-specific deductions with one-time, monthly, or recurring schedules.</small>
          </div>
          <div class="d-flex align-items-center gap-2 flex-wrap">
            <select class="form-select form-select-sm" id="personalStatusFilter" style="width:160px">
              <option value="active">Active</option>
              <option value="inactive">Inactive</option>
              <option value="completed">Completed</option>
              <option value="all">All Status</option>
            </select>
            <select class="form-select form-select-sm" id="personalModeFilter" style="width:170px">
              <option value="all">All Modes</option>
              <option value="one_time">One-time</option>
              <option value="every_cutoff">Every cutoff</option>
              <option value="monthly">Monthly</option>
              <option value="custom">Custom</option>
            </select>
            <input type="text" id="personalSearch" class="form-control form-control-sm table-search" placeholder="Search deduction...">
          </div>
        </div>

        <div class="table-shell">
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 w-100" id="personalDeductionTable">
              <thead>
                <tr>
                  <th>Employee ID</th>
                  <th>Employee Name</th>
                  <th>Deduction Type</th>
                  <th class="text-end">Amount</th>
                  <th>Mode</th>
                  <th>Period</th>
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
          <div class="dt-bottom-host" data-table-host="personalDeductionTable"></div>
        </div>
      </div>

    </div>
  </div>

</div>

<div class="modal fade" id="additionalModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Additional Deduction</h5>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-8 col-md-12"></div>

          <div class="col-lg-4 col-md-12 d-flex justify-content-end">
            <input
              type="text"
              id="additionalSearch"
              class="form-control form-control-sm table-search"
              placeholder="Search employee..."
            >
          </div>
        </div>

        <div class="table-shell modal-table-shell">
          <div class="table-responsive">
            <div class="table-scroll">
              <table class="table table-hover align-middle mb-0 obligatoryTable" id="additionalTable">
                <thead>
                  <tr id="additionalHeadRow">
                    <th class="col-no text-center">No.</th>
                    <th class="col-name">Name</th>
                  </tr>
                </thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
          <div class="dt-bottom-host" data-table-host="additionalTable"></div>
        </div>
      </div>

      <div class="modal-footer">
        @can('update obligatory deduction')
        <button class="btn btn-warning fw-semibold" type="button" id="btnAdditionalSave">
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
          <div class="col-md-6">
            <label class="form-label fw-semibold">Employee</label>
            <select class="form-select" id="personalEmployee"></select>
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
            <label class="form-label fw-semibold">Payroll Period</label>
            <select class="form-select" id="personalPeriod">
              <option value="1">1st Cutoff</option>
              <option value="2">2nd Cutoff</option>
              <option value="3">15th &amp; 30th</option>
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
        @can('update obligatory deduction')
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
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        index: @json(route('transaction.employee.obligatory_deduction.index')),
        branches: @json(route('transaction.employee.obligatory_deduction.branches')),
        departments: @json(route('transaction.employee.obligatory_deduction.departments')),
        list: @json(route('transaction.employee.obligatory_deduction.list')),
        update: @json(route('transaction.employee.obligatory_deduction.update')),
        additionalList: @json(route('transaction.employee.obligatory_deduction.additional.list')),
        additionalSave: @json(route('transaction.employee.obligatory_deduction.additional.save')),
        personalOptions: @json(route('transaction.employee.obligatory_deduction.personal.options')),
        personalList: @json(route('transaction.employee.obligatory_deduction.personal.list')),
        personalSave: @json(route('transaction.employee.obligatory_deduction.personal.save')),
        personalDeactivate: @json(route('transaction.employee.obligatory_deduction.personal.deactivate', ['deduction' => '__ID__']))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view obligatory deduction') ?? false),
        create: false,
        edit: @json(auth()->user()?->can('update obligatory deduction') ?? false),
        delete: false,
        download: false
    }
};
</script>
<script src="{{ asset('js/transaction/employee/obligatory_deduction.js') }}"></script>
@endpush
