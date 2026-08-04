@extends('layouts.app')

@section('title', 'Salary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/transaction/employee/salary.css') }}">
@endpush

@section('content')
<div class="page-section" id="salary_setup" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Salary Setup</h5>
        <small class="text-muted">Manage employee salary grades and computed salary breakdown.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap salary-toolbar">
        <div class="salary-status" id="salaryAutoSaveStatus">Auto-save ready</div>

        <input
          type="text"
          id="salarySearch"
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
              <option value=""> All Branch </option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value=""> All Department </option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Employee Type</label>
            <select class="form-select" id="filterEmployeeType">
              <option value=""> All Employee Types </option>
              <option value="regular">Regular</option>
              <option value="non_regularized">Non-Regularized</option>
              <option value="outsourced">Outsourced</option>
              <option value="key_personnel">Key Personnel</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Work Category</label>
            <select class="form-select" id="filterWorkCategory">
              <option value=""> All Work Categories </option>
              <option value="office">Office</option>
              <option value="non_office">Non-Office</option>
            </select>
          </div>

        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 salaryTable" id="salaryTable">
              <thead>
                <tr>
                  <th class="col-no text-center">No.</th>
                  <th class="col-name">Name</th>
                  <th>Employee Type</th>
                  <th>Work Category</th>
                  <th>Holiday Pay Eligible</th>
                  <th>Salary Basis</th>
                  <th class="col-salary">Salary</th>
                  <th class="col-check text-center">On Hold</th>
                  <th class="col-check text-center">Probationary</th>
                  <th class="col-amount text-end">Month</th>
                  <th class="col-amount text-end">Half Month</th>
                  <th class="col-small-amount text-end">Day</th>
                  <th class="col-small-amount text-end">Hour</th>
                  <th class="col-small-amount text-end">Min</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="salaryTable"></div>
      </div>

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
window.pageConfig = {
    routes: {
        index: @json(route('transaction.employee.salary.index')),
        branches: @json(route('transaction.employee.salary.branches')),
        departments: @json(route('transaction.employee.salary.departments')),
        list: @json(route('transaction.employee.salary.list')),
        save: @json(route('transaction.employee.salary.save'))
    },
    csrfToken: @json(csrf_token()),
    permissions: {
        view: @json(auth()->user()?->can('view employee salary') ?? false),
        create: false,
        edit: @json(auth()->user()?->can('edit employee salary') ?? false),
        delete: false,
        download: false
    }
};
</script>
<script src="{{ asset('js/transaction/employee/salary.js') }}"></script>
@endpush
