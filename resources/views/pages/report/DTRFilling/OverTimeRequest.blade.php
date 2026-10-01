@extends('layouts.app')

@section('title', 'DTR Overtime Request')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/DTRFilling/OvertimeRequest.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/DTRFilling/dtr-filing.css') }}?v={{ filemtime(public_path('assets/css/report/DTRFilling/dtr-filing.css')) }}">
@endpush

@section('content')
<div class="page-section dtr-filing-report" id="dtr_overtime_request" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">List of Approved Overtime</h5>
        <small class="text-muted">Filter by filling date then print. Use search to find an employee.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        @can('overtime print settings manage')
        <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#overtimePrintSettings"><i class="bi bi-gear me-1"></i> Print Settings</button>
        @endcan
        <input type="text"
               id="otSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search employee...">
        @can('download overtime request')
        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">

      <div class="dtr-filing-filters">
          <div class="dtr-filing-filter">
            <label for="filterFrom">Filing Date From</label>
            <input type="date" class="form-control page-filter-control" id="filterFrom">
          </div>

          <div class="dtr-filing-filter">
            <label for="filterTo">To</label>
            <input type="date" class="form-control page-filter-control" id="filterTo">
          </div>

          <div class="dtr-filing-filter-note">
            Tip: Type an employee name in the search box above.
          </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0" id="overtimeTable">
              <thead>
                <tr>
                  <th class="sticky-left col-no">No.</th>
                  <th class="sticky-left-2 col-name">Name</th>
                  <th class="col-filing-date">Filing Date</th>
                  <th class="col-inclusive-date">Inclusive Date</th>
                  <th class="col-purpose">Purpose</th>
                  <th class="col-target">Target</th>
                  <th class="col-approver">Approver</th>
                  <th class="text-end">Action</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="overtimeTable" data-page-window="adjacent"></div>
      </div>

    </div>
  </div>

</div>
@can('overtime print settings manage') @include('pages.partials.overtime_print_settings_modal') @endcan
@endsection

@push('scripts')
<script>
  window.dtrFilingOverTimeRequestConfig = {
    csrfToken: @json(csrf_token()),
    routes: {
      list: @json(route('report.DTRFilling.OverTimeRequest.list')),
      print: @json(route('report.DTRFilling.OverTimeRequest.print', ['id' => '__ID__']))
    },
    permissions: {
      view: @json(auth()->user()?->can('report overtime request') ?? false),
      print: @json(auth()->user()?->can('download overtime request') ?? false),
      formPrint: @json(auth()->user()?->can('report overtime request print') ?? false)
    }
  };
  window.overtimePrintSettingsConfig = {
    load: @json(route('report.DTRFilling.OverTimeRequest.settings')),
    save: @json(route('report.DTRFilling.OverTimeRequest.settings.save'))
  };
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/report/DTRFilling/OverTimeRequest.js') }}"></script>
<script src="{{ asset('js/overtime/overtime_print_settings.js') }}"></script>
@endpush
