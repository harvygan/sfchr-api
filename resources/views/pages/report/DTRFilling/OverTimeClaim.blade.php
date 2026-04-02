@extends('layouts.app')

@section('title', 'DTR Overtime Claim')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/DTRFilling/OvertimeClaim.css') }}">
@endpush

@section('content')
<div class="page-section" id="dtr_overtime_claim" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">List of Approved Overtime Claims</h5>
        <small class="text-muted">Select a filling date range first, then search an employee if needed.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="otSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search employee...">
        @can('download overtime claim')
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
            <div class="text-muted small">No records will load until both dates are selected.</div>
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
                  <th class="col-accomplishment">Accomplishment</th>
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
  window.dtrFilingOverTimeClaimConfig = {
    csrfToken: @json(csrf_token()),
    routes: {
      list: @json(route('report.DTRFilling.OverTimeClaim.list'))
    },
    permissions: {
      view: @json(auth()->user()?->can('report overtime claim') ?? false),
      print: @json(auth()->user()?->can('download overtime claim') ?? false)
    }
  };
</script>
<script src="{{ asset('js/report/DTRFilling/OverTimeClaim.js') }}"></script>
@endpush