@extends('layouts.app')

@section('title', 'Contribution Summary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/contribution/contribution.css') }}?v={{ filemtime(public_path('assets/css/report/contribution/contribution.css')) }}">
<style>
  #contriSummarySearch{
    width:260px;
  }

  .table-title-row th{
    font-weight:800;
    text-align:center;
    font-size:14px;
    padding:10px 10px !important;
  }

  #contributionSummaryTable tbody tr.total-row td{
    font-weight:800;
    background:#fafafa;
  }
</style>
@endpush

@section('content')
<div class="page-section contribution-report-page" id="contribution_summary" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Contribution Summary</h5>
        <small class="text-muted">Summary totals for the selected period and cutoff.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="contriSummarySearch"
               class="form-control form-control-sm table-search"
               placeholder="Search branch...">

        @can('download contribution summary report')
        <button class="btn btn-warning btn-sm fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">

      <div class="report-filters summary-filters">
          <div class="report-filter">
            <label for="filterContribution">Contribution</label>
            <select class="form-select" id="filterContribution">
              <option value="">Select Contribution</option>
              @foreach($contributions as $contri)
                <option value="{{ $contri->id }}">{{ $contri->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="report-filter">
            <label for="filterMonth">Monthly Period</label>
            <select class="form-select" id="filterMonth">
              @for($m = 1; $m <= 12; $m++)
                <option value="{{ $m }}" @selected($m === (int) now()->format('n'))>
                  {{ DateTime::createFromFormat('!m', $m)->format('F') }}
                </option>
              @endfor
            </select>
          </div>

          <div class="report-filter">
            <label for="filterYear">Year</label>
            @php $currentYear = now()->year; @endphp
            <select class="form-select" id="filterYear">
              @for($year = $currentYear; $year >= $currentYear - 10; $year--)
                <option value="{{ $year }}" @selected($year === $currentYear)>{{ $year }}</option>
              @endfor
            </select>
          </div>

          <div class="report-filter">
            <label for="filterScheduleType">Schedule Type</label>
            <select class="form-select" id="filterScheduleType">
              <option value="regular">Regular Cut-Off</option>
              <option value="weekly">Weekly</option>
            </select>
          </div>

          <div class="report-filter">
            <label for="filterCutoff">Post Period</label>
            <select class="form-select" id="filterCutoff">
              <option value="1" selected>15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th and 30th of the Month</option>
            </select>
          </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 contribution-table" id="contributionSummaryTable">
              <thead></thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="contributionSummaryTable"></div>
      </div>

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
  window.contributionSummaryConfig = {
    dataUrl: @json(route('report.contribution.summary.data')),
    downloadUrl: @json(route('report.contribution.summary.download')),
    canViewSummary: @json($canViewSummary ?? false),
    canDownloadSummary: @json($canDownloadSummary ?? false)
  };
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/report/contribution/summary.js') }}"></script>
@endpush
