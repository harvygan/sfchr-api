@extends('layouts.app')

@section('title', 'Employee Benefits')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/transaction/employee/benefits.css') }}">
@endpush

@section('content')
<div class="page-section" id="employeeBenefits" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Employee Benefits</h5>
        <small class="text-muted">Manage employee benefit amounts per scheduled payroll period.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        <input
          type="text"
          id="benefitsSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search employee..."
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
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

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Payroll Type</label>
            <select class="form-select" id="filterPayrollType">
              <option value="regular">Regular Cut-Off</option>
              <option value="weekly">Weekly</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Post Period</label>
            <select class="form-select" id="filterPeriod">
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th &amp; 30th of the Month</option>
            </select>
          </div>

          <div class="col-12">
            <div class="mini-note">
              Benefit amounts are maintained separately for each selected payroll period. Changes are saved automatically after you stop typing.
            </div>
          </div>
        </div>
      </div>

      <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <div class="mini-note" id="benefitsSummary">Ready.</div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0" id="benefitsTable">
              <thead>
                <tr id="headerRow">
                  <th class="sticky-col-1 text-center">ID</th>
                  <th class="sticky-col-2">Name</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="benefitsTable"></div>
      </div>

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        index: @json(route('transaction.employee.benefits.index')),
        branches: @json(route('transaction.employee.benefits.branches')),
        departments: @json(route('transaction.employee.benefits.departments')),
        list: @json(route('transaction.employee.benefits.list')),
        saveCell: @json(route('transaction.employee.benefits.save-cell'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view employee benefits') ?? false),
        create: false,
        edit: @json(auth()->user()?->can('update employee benefits') ?? false),
        delete: false,
        download: false
    }
};
</script>
<script src="{{ asset('js/transaction/employee/benefits.js') }}"></script>
@endpush
