@extends('layouts.app')

@section('title', 'DTR Overtime Request')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/DTRFilling/OvertimeRequest.css') }}">
@endpush

@section('content')
<div class="page-section" id="dtr_overtime_request" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">List of Approved Overtime</h5>
        <small class="text-muted">Filter by filling date then print. Use search to find an employee.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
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

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-4">
            <label class="form-label fw-semibold mb-1">Filing Date From</label>
            <input type="date" class="form-control page-filter-control" id="filterFrom">
          </div>

          <div class="col-lg-3 col-md-4">
            <label class="form-label fw-semibold mb-1">To</label>
            <input type="date" class="form-control page-filter-control" id="filterTo">
          </div>

          <div class="col-lg-6 col-md-4">
            <label class="form-label fw-semibold mb-1 d-none d-md-block">&nbsp;</label>
            <div class="text-muted small">Tip: Type an employee name in the search box above.</div>
          </div>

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
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="overtimeTable"></div>
      </div>

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
  window.dtrFilingOverTimeRequestConfig = {
    csrfToken: @json(csrf_token()),
    routes: {
      list: @json(route('report.DTRFilling.OverTimeRequest.list'))
    },
    permissions: {
      view: @json(auth()->user()?->can('report overtime request') ?? false),
      print: @json(auth()->user()?->can('download overtime request') ?? false)
    }
  };
</script>
<script src="{{ asset('js/report/DTRFilling/OverTimeRequest.js') }}"></script>
@endpush