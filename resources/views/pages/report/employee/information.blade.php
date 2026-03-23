@extends('layouts.app')

@section('title', 'Employee Information')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #empHeaderSearch{
    width:280px;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="employee_information" role="tabpanel">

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
               placeholder="Search employee...">

        <button class="btn btn-warning btn-sm fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>

        <button class="btn btn-success btn-sm fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-2 col-md-3">
            <label class="form-label fw-semibold mb-1">Status</label>
            <select class="form-select" id="filterStatus">
              <option value="">All</option>
              <option value="1" selected>Active</option>
              <option value="2">Inactive</option>
            </select>
          </div>

          <div class="col-lg-2 col-md-3">
            <label class="form-label fw-semibold mb-1">Type</label>
            <select class="form-select" id="filterType">
              <option value="">All</option>
              @foreach($emremarks as $emremark)
                <option value="{{ $emremark->id }}">{{ $emremark->title }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-4 col-md-3">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-4 col-md-3">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="employeeInfoTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="260">Name</th>
                <th width="120">Em ID</th>
                <th width="260">Present Address</th>
                <th width="180">Current Position</th>
                <th width="140">Contact #</th>
                <th width="130">Date Hired</th>
                <th width="160">Date of Permanency</th>
                <th width="130">Date of Birth</th>
                <th width="90" class="text-end">Age</th>
                <th width="120">Gender</th>
                <th width="140">Civil Status</th>
                <th width="220">Department/Branch</th>
                <th width="120" class="text-end">Salary Grade</th>
                <th width="120" class="text-end">Benefits</th>
                <th width="120" class="text-end">Total</th>
                <th width="130">Effective Date</th>
                <th width="140">SSS</th>
                <th width="140">PhilHealth</th>
                <th width="180">Pag-Ibig Tracking No.</th>
                <th width="160">Pag-Ibig MID No.</th>
                <th width="140">BIR</th>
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
<script src="{{ asset('js/report/employee/information.js') }}"></script>
@endpush