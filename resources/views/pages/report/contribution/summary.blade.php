@extends('layouts.app')

@section('title', 'Contribution Summary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #contriSummarySearch{
    width:260px;
  }

  .table-title-row th{
    font-weight:800;
    text-align:center;
    font-size:18px;
    padding:18px 12px !important;
  }

  #contributionSummaryTable tbody tr.total-row td{
    font-weight:800;
    background:#fafafa;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="contribution_summary" role="tabpanel">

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

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Contribution</label>
            <select class="form-select" id="filterContribution">
              <option value="">All Contribution</option>
              @foreach($contributions as $contri)
                <option value="{{ $contri->id }}">{{ $contri->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Monthly Period</label>
            <select class="form-select" id="filterMonth">
              <option value="">All Month</option>
              @for($m=1;$m<=12;$m++)
                <option value="{{ $m }}" @selected($m === (int) now()->format('n'))>
                  {{ DateTime::createFromFormat('!m',$m)->format('F') }}
                </option>
              @endfor
            </select>
          </div>

          <div class="col-lg-2 col-md-4">
            <label class="form-label fw-semibold mb-1">Year</label>
            @php $currentYear = now()->year; @endphp
            <select class="form-select" id="filterYear">
              <option value="">All Year</option>
              @for($year = $currentYear; $year >= $currentYear - 10; $year--)
                <option value="{{ $year }}" @selected($year === $currentYear)>{{ $year }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-3 col-md-8">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select class="form-select" id="filterCutoff">
              <option value="">All Period</option>
              <option value="1">15th of the Month</option>
              <option value="2" selected>30th of the Month</option>
              <option value="3">15th & 30th of the Month</option>
            </select>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="contributionSummaryTable">
            <thead class="table-light">
              <tr class="table-title-row">
                <th colspan="3" id="tblTitle">Contribution Summary</th>
              </tr>
              <tr class="text-uppercase small">
                <th width="80">No.</th>
                <th>Branch</th>
                <th width="180" class="text-end">Total</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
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
<script src="{{ asset('js/report/contribution/summary.js') }}"></script>
@endpush