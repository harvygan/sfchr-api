@extends('layouts.app')

@section('title', 'DTR Filing Leave')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/DTRFilling/leave.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/DTRFilling/dtr-filing.css') }}?v={{ filemtime(public_path('assets/css/report/DTRFilling/dtr-filing.css')) }}">
@endpush

@section('content')
<div class="page-section dtr-filing-report" id="dtr_filing_leave" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">DTR FILING - Leave Report</h5>
        <small class="text-muted">Filter by date range, branch, department then print.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        @can('employee leave print settings manage')
        <button type="button" class="btn btn-outline-primary btn-sm px-3" id="btnLeavePrintSettings">
          <i class="bi bi-printer"></i> Print Settings
        </button>
        @endcan

        <input type="text"
               id="leaveSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search employee...">
        @can('download leave report')
        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">

      <div class="dtr-filing-filters">
          <div class="dtr-filing-filter">
            <label for="filterFrom">From</label>
            <input type="date" class="form-control page-filter-control" id="filterFrom">
          </div>

          <div class="dtr-filing-filter">
            <label for="filterTo">To</label>
            <input type="date" class="form-control page-filter-control" id="filterTo">
          </div>

          <div class="dtr-filing-filter">
            <label for="filterStatus">Status</label>
            <select class="form-select" id="filterStatus">
              <option value="">All Status</option>
              <option value="pending">Pending</option>
              <option value="approved">Approved</option>
              <option value="disapproved">Disapproved</option>
            </select>
          </div>

          <div class="dtr-filing-filter">
            <label for="filterBranch">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="dtr-filing-filter">
            <label for="filterDepartment">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="dtr-filing-filter d-flex align-items-end">
            <button type="button" class="btn btn-outline-secondary w-100" id="leaveResetFilters">Reset Filters</button>
          </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0" id="leaveTable">
              <thead>
                <tr>
                  <th class="sticky-left col-no">No.</th>
                  <th class="sticky-left-2 col-name">Name</th>
                  <th class="col-filing-date">Filing Date</th>
                  <th class="col-purpose">Purpose</th>
                  <th class="col-date-from">Date From</th>
                  <th class="col-date-to">Date To</th>
                  <th class="col-duration">Duration</th>
                  <th class="col-days">No of Day(s)</th>
                  <th class="col-action text-end">Action</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="leaveTable" data-page-window="adjacent"></div>
      </div>

    </div>
  </div>

</div>

@include('pages.partials.leave.leave_print_settings_modal')
@endsection

@push('scripts')
<script>
  window.dtrFilingLeaveConfig = {
    csrfToken: @json(csrf_token()),
    routes: {
      list: @json(route('report.DTRFilling.leave.list')),
      print: @json(route('report.DTRFilling.leave.print', ['leave' => '__ID__'])),
      printSettings: @json(route('report.DTRFilling.leave.print_settings')),
      savePrintSettings: @json(route('report.DTRFilling.leave.print_settings.save'))
    },
    permissions: {
      view: @json(auth()->user()?->can('report leave') ?? false),
      print: @json(auth()->user()?->can('download leave report') ?? false),
      leavePrint: @json(auth()->user()?->can('admin leave print') ?? false),
      managePrintSettings: @json(auth()->user()?->can('employee leave print settings manage') ?? false),
      filterState: { userId: @json(auth()->id()), context: 'backoffice', pageKey: 'report.dtr.leave' }
    }
  };
</script>

<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/shared/filter_state.js') }}?v={{ filemtime(public_path('js/shared/filter_state.js')) }}"></script>
<script src="{{ asset('js/report/DTRFilling/leave.js') }}"></script>
<script src="{{ asset('js/leave/leave_print.js') }}"></script>
@endpush
