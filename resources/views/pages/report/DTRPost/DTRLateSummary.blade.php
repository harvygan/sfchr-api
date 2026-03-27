@extends('layouts.app')

@section('title', 'DTR Late Records')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/DTRPost/DTRLateSummary.css') }}">
@endpush

@section('content')
<div class="page-section" id="dtr_late_records" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">DTR Late Records</h5>
        <small class="text-muted">Late / Undertime record per employee</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="lateSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search employee...">

        <button class="btn btn-primary btn-sm px-3" id="btnView" type="button">
          <i class="bi bi-arrow-repeat"></i> View
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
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

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-4">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select class="form-select" id="filterMonth">
              @foreach([
                '01'=>'January','02'=>'February','03'=>'March','04'=>'April','05'=>'May','06'=>'June',
                '07'=>'July','08'=>'August','09'=>'September','10'=>'October','11'=>'November','12'=>'December'
              ] as $k=>$m)
                <option value="{{ $k }}">{{ $m }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-1 col-md-2">
            <label class="form-label fw-semibold mb-1">Year</label>
            @php $currentYear = now()->year; @endphp
            <select class="form-select" id="filterYear" name="year">
              @for($year = $currentYear; $year >= $currentYear - 10; $year--)
                <option value="{{ $year }}">{{ $year }}</option>
              @endfor
            </select>
          </div>

        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-bordered align-middle mb-0" id="lateTable">
              <thead class="table-light" id="lateThead"></thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="lateTable"></div>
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
      list: @json(route('report.DTRPost.DTRLateSummary.list')),
      download: @json(route('report.DTRPost.DTRLateSummary.download'))
    },
    permissions: {
      view: @json(auth()->user()?->can('report dtrpost late summary') ?? false),
      download: @json(auth()->user()?->can('report download dtrpost late summary') ?? false),
      print: @json(auth()->user()?->can('report download dtrpost late summary') ?? false)
    }
  };
</script>
<script src="{{ asset('js/report/DTRPost/DTRLateSummary.js') }}"></script>
@endpush