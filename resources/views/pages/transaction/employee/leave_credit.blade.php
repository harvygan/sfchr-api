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
        <small class="text-muted">Review authoritative balances by branch, department, credit year, and as-of date. Changes save automatically.</small>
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

          <div class="col-lg-3 col-md-6">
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

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1" for="filterAsOf">As of Date</label>
            <input type="date" class="form-control" id="filterAsOf" value="{{ date('Y-m-d') }}">
          </div>

        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 leaveCreditTable" id="leaveTable">
              <thead>
                <tr>
                  <th class="col-name">Employee</th>
                  <th class="col-policy">Policy / Strategy</th>
                  <th class="col-small text-center">Earned<br>VL / SL / SIL</th>
                  <th class="col-small text-center">Consumed<br>VL / SL / SIL</th>
                  <th class="col-small text-center">Adjustments<br>VL / SL / SIL</th>
                  <th class="col-small text-center">Remaining<br>VL / SL / SIL</th>
                  <th class="col-small text-center">Available<br>VL / SL / SIL</th>
                  <th class="col-peso text-center">Remaining<br>Leave Value</th>
                  <th class="col-effectivity text-center">Effectivity</th>
                  <th class="col-as-of text-center">As Of</th>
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
