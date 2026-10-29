@extends('layouts.app')

@section('title', 'Official Business Time Report')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/DTRFilling/OfficialBusiness.css') }}?v={{ filemtime(public_path('assets/css/report/DTRFilling/OfficialBusiness.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/DTRFilling/dtr-filing.css') }}?v={{ filemtime(public_path('assets/css/report/DTRFilling/dtr-filing.css')) }}">
@endpush

@section('content')
<div class="page-section dtr-filing-report" id="dtr_official_business" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Official Business Time Report</h5>
        <small class="text-muted">Filter by date range, branch, department then print.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        @can('employee official business print settings manage')
        <button type="button" class="btn btn-outline-primary btn-sm px-3" id="btnFieldWorkPrintSettings">
          <i class="bi bi-printer"></i> Print Settings
        </button>
        @endcan

        <input type="text"
               id="obSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search employee...">
        @can('download official business')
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
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0" id="obTable">
              <thead>
                <tr>
                  <th class="sticky-left col-no" rowspan="2">No.</th>
                  <th class="sticky-left-2 col-name" rowspan="2">Name</th>
                  <th class="col-date-filed" rowspan="2">Date Filed</th>
                  <th class="col-purpose" rowspan="2">Purpose</th>
                  <th class="col-effectivity" rowspan="2">Effectivity</th>
                  <th colspan="2" class="text-center">AM</th>
                  <th colspan="2" class="text-center">PM</th>
                  <th class="col-superior" rowspan="2">Department Approver</th>
                  <th class="col-action text-end" rowspan="2">Action</th>
                </tr>
                <tr>
                  <th class="col-am text-center">IN</th>
                  <th class="col-am text-center">OUT</th>
                  <th class="col-pm text-center">IN</th>
                  <th class="col-pm text-center">OUT</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="obTable" data-page-window="adjacent"></div>
      </div>

    </div>
  </div>

</div>

<div class="modal fade" id="obReportViewModal" tabindex="-1" aria-labelledby="obReportViewTitle" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow">
      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-semibold" id="obReportViewTitle">Official Business Details</h5>
          <small class="text-muted" id="obReportViewSubtitle"></small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body p-4" id="obReportViewBody"></div>
      <div class="modal-footer">
        <span class="small text-muted me-auto" id="obReportViewPrintPermissionHint">
          <i class="bi bi-lock me-1" aria-hidden="true"></i>
          Print form requires “Print Field Work Form” or “Download Official Business Report”.
        </span>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn btn-success d-none" id="obReportViewPrint" aria-label="Print Official Business form">
          <i class="bi bi-printer" aria-hidden="true"></i>
        </button>
      </div>
    </div>
  </div>
</div>

@include('pages.partials.official_business.field_work_print_settings_modal')
@endsection

@push('scripts')
<script>
  window.dtrFilingOfficialBusinessConfig = {
    csrfToken: @json(csrf_token()),
    routes: {
      list: @json(route('report.DTRFilling.OfficialBusiness.list')),
      fieldWorkView: @json(route('report.DTRFilling.OfficialBusiness.view', ['id' => '__ID__'])),
      fieldWorkPrint: @json(route('report.DTRFilling.OfficialBusiness.field_work_print', ['id' => '__ID__'])),
      printSettings: @json(route('report.DTRFilling.OfficialBusiness.field_work_print_settings')),
      savePrintSettings: @json(route('report.DTRFilling.OfficialBusiness.field_work_print_settings.save'))
    },
    permissions: {
      view: @json(auth()->user()?->can('report official business') ?? false),
      print: @json(auth()->user()?->can('download official business') ?? false),
      fieldWorkPrint: @json((auth()->user()?->can('employee official business print') ?? false) || (auth()->user()?->can('download official business') ?? false)),
      managePrintSettings: @json(auth()->user()?->can('employee official business print settings manage') ?? false)
    }
  };
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/report/DTRFilling/OfficialBusiness.js') }}?v={{ filemtime(public_path('js/report/DTRFilling/OfficialBusiness.js')) }}"></script>
<script src="{{ asset('js/official_business/official_business_print.js') }}"></script>
@endpush
