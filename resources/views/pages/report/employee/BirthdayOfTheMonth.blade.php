@extends('layouts.app')

@section('title', 'Birthday of the Month')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/employee/employee-reports.css') }}?v={{ filemtime(public_path('assets/css/report/employee/employee-reports.css')) }}">
@endpush

@section('content')
<div class="page-section employee-report-page" id="birthday_month" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Birthday of the Month</h5>
        <small class="text-muted">View employees celebrating birthdays.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="bomSearch"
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
          <label for="filterMonth">Month</label>
          <select class="form-select" id="filterMonth">
            <option value="">All Month</option>
            @foreach([
              1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
              7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'
            ] as $k=>$m)
              <option value="{{ $k }}">{{ $m }}</option>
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
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 report-table" id="birthdayMonthTable">
              <thead>
                <tr>
                  <th>No.</th>
                  <th>DTR ID</th>
                  <th>Name</th>
                  <th>Date of Birth</th>
                  <th class="text-end">Age</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="birthdayMonthTable" data-page-window="adjacent"></div>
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
      list: @json(route('report.employee.BirthdayOfTheMonth.list')),
      download: @json(route('report.employee.BirthdayOfTheMonth.download'))
    },
    permissions: {
      view: @json(auth()->user()?->can('report employee birthday of the month') ?? false),
      download: @json(auth()->user()?->can('report download employee birthday of the month') ?? false),
      print: @json(auth()->user()?->can('report download employee birthday of the month') ?? false)
    }
  };
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/report/employee/BirthdayOfTheMonth.js') }}"></script>
@endpush
