@extends('layouts.app')

@section('title', 'Travel Order Report')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/DTRFilling/TravelOrder.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/DTRFilling/dtr-filing.css') }}?v={{ filemtime(public_path('assets/css/report/DTRFilling/dtr-filing.css')) }}">

@endpush

@section('content')
<div class="page-section dtr-filing-report" id="dtr_travel_order" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Travel Order Report</h5>
        <small class="text-muted">Filter by date range, branch, department then print. Use search to find an employee.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="toSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search employee...">

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="dtr-filing-filters">
          <div class="dtr-filing-filter">
            <label for="filterFrom">From</label>
            <input type="date" class="form-control" id="filterFrom">
          </div>

          <div class="dtr-filing-filter">
            <label for="filterTo">To</label>
            <input type="date" class="form-control" id="filterTo">
          </div>

          <div class="dtr-filing-filter">
            <label for="filterBranch">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach(($branches ?? []) as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="dtr-filing-filter">
            <label for="filterDepartment">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach(($departments ?? []) as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0" id="toTable">
              <thead>
                <tr>
                  <th class="sticky-left col-no" rowspan="2">No.</th>
                  <th class="sticky-left-2 col-name" rowspan="2">Name</th>
                  <th class="col-date-filed" rowspan="2">Date Filed</th>
                  <th class="col-purpose" rowspan="2">Purpose</th>
                  <th class="col-effectivity" rowspan="2">Effectivity</th>
                  <th colspan="2" class="text-center">AM</th>
                  <th colspan="2" class="text-center">PM</th>
                  <th class="col-superior" rowspan="2">Superior</th>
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
        <div class="dt-bottom-host" data-table-host="toTable" data-page-window="adjacent"></div>
      </div>

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
  window.dtrFilingTravelOrderConfig = {
    csrfToken: @json(csrf_token()),
    routes: {
      list: @json(route('report.DTRFilling.TravelOrder.list'))
    },
    permissions: {
      view: @json(auth()->user()?->can('report travel order') ?? false),
      print: @json(auth()->user()?->can('download travel order') ?? false)
    }
  };
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/report/DTRFilling/TravelOrder.js') }}"></script>
@endpush
