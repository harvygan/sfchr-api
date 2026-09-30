@extends('layouts.app')

@section('title', 'Employee Information')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/employee/employee-reports.css') }}?v={{ filemtime(public_path('assets/css/report/employee/employee-reports.css')) }}">
@endpush

@section('content')
<div class="page-section employee-report-page" id="employee_information" role="tabpanel">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Employee Information</h5>
        <small class="text-muted">Filter employees by status, type, branch, department, or name.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="empHeaderSearch"
               class="form-control form-control-sm table-search"
               aria-label="Search employees"
               placeholder="Search employee...">

        <button class="btn btn-warning btn-sm fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>

        <button class="btn btn-success btn-sm fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body">
      <div class="page-filters">
        <div class="report-filter">
          <label for="filterStatus">Status</label>
          <select class="form-select" id="filterStatus">
            <option value="">All</option>
            <option value="1" selected>Active</option>
            <option value="2">Inactive</option>
          </select>
        </div>

        <div class="report-filter">
          <label for="filterType">Type</label>
          <select class="form-select" id="filterType">
            <option value="">All</option>
            @foreach($emremarks as $emremark)
              <option value="{{ $emremark->id }}">{{ $emremark->title }}</option>
            @endforeach
          </select>
        </div>

        <div class="report-filter">
          <label for="filterBranch">Branch</label>
          <select class="form-select" id="filterBranch">
            <option value="">All Branch</option>
            @foreach($branches as $branch)
              <option value="{{ $branch->id }}">{{ $branch->name }}</option>
            @endforeach
          </select>
        </div>

        <div class="report-filter">
          <label for="filterDepartment">Department</label>
          <select class="form-select" id="filterDepartment">
            <option value="">All Department</option>
            @foreach($departments as $department)
              <option value="{{ $department->id }}">{{ $department->name }}</option>
            @endforeach
          </select>
        </div>

        <div class="report-filter">
          <label for="filterEmployeeType">Employee Type</label>
          <select class="form-select" id="filterEmployeeType">
            <option value="">All Employee Types</option>
            <option value="regular">Regular</option>
            <option value="non_regularized">Non-Regularized</option>
            <option value="outsourced">Outsourced</option>
            <option value="key_personnel">Key Personnel</option>
          </select>
        </div>

        <div class="report-filter">
          <label for="filterWorkCategory">Work Category</label>
          <select class="form-select" id="filterWorkCategory">
            <option value="">All Work Categories</option>
            <option value="office">Office</option>
            <option value="non_office">Non-Office</option>
          </select>
        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 report-table" id="employeeInfoTable">
              <thead>
                <tr>
                  <th>No.</th>
                  <th>Name</th>
                  <th>Em ID</th>
                  <th>Present Address</th>
                  <th>Current Position</th>
                  <th>Contact #</th>
                  <th>Date Hired</th>
                  <th>Date of Permanency</th>
                  <th>Date of Birth</th>
                  <th class="text-end">Age</th>
                  <th>Gender</th>
                  <th>Civil Status</th>
                  <th>Department/Branch</th>
                  <th>Employee Type</th>
                  <th>Work Category</th>
                  <th>Holiday Pay Eligible</th>
                  <th class="text-end">Salary Grade</th>
                  <th class="text-end">Benefits</th>
                  <th class="text-end">Total</th>
                  <th>Effective Date</th>
                  <th>SSS</th>
                  <th>PhilHealth</th>
                  <th>Pag-Ibig Tracking No.</th>
                  <th>Pag-Ibig MID No.</th>
                  <th>BIR</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="employeeInfoTable" data-page-window="adjacent"></div>
      </div>
    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
  window.pageConfig = {
    csrfToken: @json(csrf_token()),
    routes: {
      list: @json(route('report.employee.information.list')),
      download: @json(route('report.employee.information.download'))
    },
    permissions: {
      view: @json(auth()->user()?->can('report employee information') ?? false),
      download: @json(auth()->user()?->can('report download employee information') ?? false),
      print: @json(auth()->user()?->can('report download employee information') ?? false)
    }
  };
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/report/employee/information.js') }}"></script>
@endpush
