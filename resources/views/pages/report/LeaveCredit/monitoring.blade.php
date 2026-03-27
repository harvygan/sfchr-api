@extends('layouts.app')

@section('title', 'Leave Credit Monitoring')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/LeaveCredit/Monitoring.css') }}">

@endpush

@section('content')
<div class="page-section" id="leave_credit_monitoring" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Leave Credit Monitoring</h5>
        <small class="text-muted">Monitoring of Leave Credits for the selected month</small>
      </div>

      <div class="lcm-toolbar">
        <input type="text"
               id="lcmSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search employee...">

        <button class="btn btn-primary btn-sm px-3 fw-semibold" id="btnView" type="button">
          <i class="bi bi-arrow-repeat"></i> View
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Monthly Period</label>
            <div class="d-flex gap-2">
              <select class="form-select" id="filterMonth" style="min-width:160px;">
                <option value="1">January</option>
                <option value="2">February</option>
                <option value="3">March</option>
                <option value="4">April</option>
                <option value="5">May</option>
                <option value="6">June</option>
                <option value="7">July</option>
                <option value="8">August</option>
                <option value="9">September</option>
                <option value="10">October</option>
                <option value="11">November</option>
                <option value="12">December</option>
              </select>

              @php $currentYear = now()->year; @endphp
              <select class="form-select" id="filterYear" style="min-width:120px;">
                @for($year = $currentYear; $year >= $currentYear - 15; $year--)
                  <option value="{{ $year }}" {{ $year == $currentYear ? 'selected' : '' }}>{{ $year }}</option>
                @endfor
              </select>
            </div>
          </div>

          <div class="col-lg-2 col-md-12"></div>

        </div>
      </div>

      <ul class="nav nav-tabs lcm-tabs mb-3" id="lcTabs" role="tablist">
        <li class="nav-item" role="presentation">
          <button class="nav-link active" id="tab-summary" data-bs-toggle="tab" data-bs-target="#pane-summary" type="button" role="tab">
            Summary
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link" id="tab-sl" data-bs-toggle="tab" data-bs-target="#pane-sl" type="button" role="tab">
            Sick Leave
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link" id="tab-vl" data-bs-toggle="tab" data-bs-target="#pane-vl" type="button" role="tab">
            Vacation Leave
          </button>
        </li>
      </ul>

      <div class="tab-content">

        <div class="tab-pane fade show active" id="pane-summary" role="tabpanel">
          <div class="table-shell">
            <div class="table-responsive">
              <div class="table-scroll">
                <table class="table table-bordered align-middle mb-0 lc-table" id="tblSummary">
                  <thead id="summaryHead"></thead>
                  <tbody></tbody>
                </table>
              </div>
            </div>
            <div class="dt-bottom-host" data-table-host="tblSummary"></div>
          </div>
        </div>

        <div class="tab-pane fade" id="pane-sl" role="tabpanel">
          <div class="table-shell">
            <div class="table-responsive">
              <div class="table-scroll">
                <table class="table table-bordered align-middle mb-0 lc-table" id="tblSL">
                  <thead id="slHead"></thead>
                  <tbody></tbody>
                </table>
              </div>
            </div>
            <div class="dt-bottom-host" data-table-host="tblSL"></div>
          </div>
        </div>

        <div class="tab-pane fade" id="pane-vl" role="tabpanel">
          <div class="table-shell">
            <div class="table-responsive">
              <div class="table-scroll">
                <table class="table table-bordered align-middle mb-0 lc-table" id="tblVL">
                  <thead id="vlHead"></thead>
                  <tbody></tbody>
                </table>
              </div>
            </div>
            <div class="dt-bottom-host" data-table-host="tblVL"></div>
          </div>
        </div>

      </div>

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
    window.pageConfig = {
        routes: {
            index: @json(route('report.LeaveCredit.monitoring.index')),
            summary: @json(route('report.LeaveCredit.monitoring.summary')),
            sick: @json(route('report.LeaveCredit.monitoring.sick')),
            vacation: @json(route('report.LeaveCredit.monitoring.vacation')),
            download: @json(route('report.LeaveCredit.monitoring.download'))
        },
        csrfToken: @json(csrf_token()),
        permissions: {
            view: @json(auth()->user()?->can('report leave credit monitoring') ?? false),
            download: @json(auth()->user()?->can('report download leave credit monitoring') ?? false)
        }
    };
</script>
<script src="{{ asset('js/report/LeaveCredit/monitoring.js') }}"></script>
@endpush