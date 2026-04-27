@extends('layouts.app')

@section('title', 'Leave Credit')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/transaction/employee/leavecredit.css') }}">
@endpush

@section('content')
<div class="page-section" id="leave_credit" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Leave Credit</h5>
        <small class="text-muted">Filter by branch, department, year, and mode. Changes save automatically.</small>
      </div>

      <div class="d-flex align-items-center gap-3 flex-wrap justify-content-end lc-toolbar">
        <div class="lc-status" id="autoSaveStatus">Auto-save ready</div>

        <input
          type="text"
          id="leaveSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search employee..."
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="lc-filters">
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

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            <select class="form-select" id="filterYear">
              @for($y = date('Y'); $y >= date('Y') - 10; $y--)
                <option value="{{ $y }}" {{ $y == date('Y') ? 'selected' : '' }}>
                  {{ $y }}
                </option>
              @endfor
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Mode</label>
            <select class="form-select" id="filterMode">
              <option value="annually" selected>Annually</option>
              <option value="monthly">Monthly</option>
            </select>
          </div>

        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 leaveCreditTable" id="leaveTable">
              <thead>
                <tr>
                  <th class="col-no text-center">No.</th>
                  <th class="col-name">Name</th>
                  <th class="col-small text-center" id="thRemVL">{{ date('Y') - 1 }}<br>Rem. VL</th>
                  <th class="col-small text-center" id="thRemSL">{{ date('Y') - 1 }}<br>Rem. SL</th>

                  <th class="col-input text-center">
                    <div class="th-flex">
                      <span>Monthly<br>VL</span>
                      <button class="lc-apply-btn lc-apply-btn-vl" type="button" id="btnMonthlyVL" title="Apply Vacation Leave to all rows">
                        <i class="bi bi-plus-lg"></i>
                      </button>
                    </div>
                  </th>

                  <th class="col-input text-center">
                    <div class="th-flex">
                      <span>Monthly<br>SL</span>
                      <button class="lc-apply-btn lc-apply-btn-sl" type="button" id="btnMonthlySL" title="Apply Sick Leave to all rows">
                        <i class="bi bi-plus-lg"></i>
                      </button>
                    </div>
                  </th>

                  <th class="col-small text-center">Annually</th>
                  <th class="col-small text-center">Total</th>
                  <th class="col-peso text-center">Peso Equivalent</th>
                  <th class="col-effectivity text-center">Effectivity</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="leaveTable"></div>
      </div>

    </div>
  </div>

</div>

<div class="modal fade" id="monthlyLeaveModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-md modal-dialog-centered">
    <div class="modal-content border-0 shadow-lg">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-semibold mb-0" id="monthlyLeaveModalLabel">Monthly Leave</h5>
          <small id="monthlyLeaveModalSubtext">Apply value to all rows</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <input type="hidden" id="mlTargetField" value="monthly_vl">

        <div class="row g-3">
          <div class="col-12">
            <label class="form-label fw-semibold" id="mlSingleLabel">Vacation Leave</label>
            <input type="number" step="0.001" min="0" class="form-control" id="mlSingleInput" value="">
          </div>
        </div>
      </div>

      <div class="modal-footer">
        <button class="btn btn-primary fw-semibold" type="button" id="btnMlOk">
          <i class="bi bi-check2-square"></i> Apply
        </button>
        <button class="btn btn-outline-secondary fw-semibold" type="button" data-bs-dismiss="modal">
          Close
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
        index: @json(route('transaction.employee.leave_credit.index')),
        branches: @json(route('transaction.employee.leave_credit.branches')),
        departments: @json(route('transaction.employee.leave_credit.departments')),
        list: @json(route('transaction.employee.leave_credit.list')),
        save: @json(route('transaction.employee.leave_credit.save'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view leave credit') ?? false),
        create: false,
        edit: @json(auth()->user()?->can('update leave credit') ?? false),
        delete: false,
        download: false
    }
};
</script>
<script src="{{ asset('js/transaction/employee/leave_credit.js') }}"></script>
@endpush
