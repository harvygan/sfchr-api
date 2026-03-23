@extends('layouts.app')

@section('title', 'Leave Credit Monitoring')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #lcmSearch{
    width:280px;
  }

  .lcm-tabs .nav-link{
    font-weight:600;
  }

  #leave_credit_monitoring .table-responsive{
    display:flex;
    flex-direction:column;
    min-height:0;
  }

  #leave_credit_monitoring .table-scroll{
    border-radius:10px;
    border:1px solid rgba(15,23,42,.08);
    background:#fff;
    min-height:0;
  }

  #leave_credit_monitoring .dataTables_wrapper{
    display:flex;
    flex-direction:column;
    min-height:0;
    width:100%;
  }

  #leave_credit_monitoring .dt-scroll{
    flex:1 1 auto;
    min-height:0;
    max-height:70vh;
    overflow-x:auto;
    overflow-y:scroll;
    scrollbar-gutter:stable;
  }

  #leave_credit_monitoring .lc-table{
    table-layout:auto;
    border-collapse:separate;
    border-spacing:0;
    width:max-content !important;
    min-width:100% !important;
    margin:0 !important;
  }

  #leave_credit_monitoring .lc-table thead th{
    position:sticky;
    top:0;
    z-index:5;
    background:#f8fafc !important;
    font-size:12px;
    text-transform:uppercase;
    text-align:center;
    vertical-align:middle;
    white-space:normal;
    line-height:1.25;
    padding:.55rem .6rem;
  }

  #leave_credit_monitoring .lc-table tbody td{
    font-size:13px;
    vertical-align:middle;
    text-align:center;
    white-space:normal;
    word-break:break-word;
    line-height:1.3;
    padding:.5rem .6rem;
  }

  .lc-title{
    text-align:center;
    font-weight:800;
    letter-spacing:.3px;
  }

  .lc-subtitle{
    font-weight:700;
    font-size:11px;
    color:#334155;
  }

  .lc-no{
    width:70px;
    min-width:70px;
    max-width:70px;
    text-align:center;
  }

  .lc-name{
    min-width:320px;
    text-align:left !important;
  }

  .lc-narrow{
    min-width:130px;
    text-align:center;
  }

  .lc-day{
    min-width:48px;
    text-align:center;
  }

  #leave_credit_monitoring .lc-table th.sticky-left,
  #leave_credit_monitoring .lc-table td.sticky-left{
    position:sticky;
    left:0;
    z-index:6;
    background:#fff;
  }

  #leave_credit_monitoring .lc-table th.sticky-left-2,
  #leave_credit_monitoring .lc-table td.sticky-left-2{
    position:sticky;
    left:70px;
    z-index:6;
    background:#fff;
  }

  #leave_credit_monitoring .lc-table thead .sticky-left,
  #leave_credit_monitoring .lc-table thead .sticky-left-2{
    z-index:8;
    background:#f1f5f9 !important;
  }

  #leave_credit_monitoring .lc-table td.sticky-left,
  #leave_credit_monitoring .lc-table td.sticky-left-2{
    box-shadow:1px 0 0 rgba(15,23,42,.06);
  }

  .lc-name-cell{
    display:block;
    white-space:normal !important;
    word-break:break-word;
    text-align:left;
    font-weight:600;
    line-height:1.3;
  }

  .lc-value-cell{
    display:block;
    white-space:normal;
    word-break:break-word;
    text-align:center;
    min-height:16px;
  }

  #leave_credit_monitoring .lc-table tbody tr:nth-child(even) td{
    background:#fcfcfd;
  }

  #leave_credit_monitoring .lc-table tbody tr:hover td{
    background:#f8fafc;
  }

  #leave_credit_monitoring .lc-table tbody tr:hover td.sticky-left,
  #leave_credit_monitoring .lc-table tbody tr:hover td.sticky-left-2{
    background:#f8fafc;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="leave_credit_monitoring" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Leave Credit Monitoring</h5>
        <small class="text-muted">Monitoring of Leave Credits for the selected month</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="lcmSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search...">

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnRefresh" type="button">
          <i class="bi bi-arrow-clockwise"></i> Refresh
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
          <div class="table-responsive">
            <div class="table-scroll">
              <table class="table table-bordered table-hover align-middle lc-table" id="tblSummary">
                <thead id="summaryHead"></thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="tab-pane fade" id="pane-sl" role="tabpanel">
          <div class="table-responsive">
            <div class="table-scroll">
              <table class="table table-bordered table-hover align-middle lc-table" id="tblSL">
                <thead id="slHead"></thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="tab-pane fade" id="pane-vl" role="tabpanel">
          <div class="table-responsive">
            <div class="table-scroll">
              <table class="table table-bordered table-hover align-middle lc-table" id="tblVL">
                <thead id="vlHead"></thead>
                <tbody></tbody>
              </table>
            </div>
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