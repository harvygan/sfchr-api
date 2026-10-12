@extends('layouts.app')

@section('title', 'Contribution')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/contribution/contribution.css') }}?v={{ filemtime(public_path('assets/css/report/contribution/contribution.css')) }}">

<style>
  #contributionSearch{
    width:260px;
  }

  #contributionTable th,
  #contributionTable td,
  #contributionTable tfoot td{
    white-space:nowrap;
    vertical-align:middle;
  }

  #contributionTable .group-row td{
    font-weight:700;
    background:#f8fafc;
  }

  #contributionTable .subtotal-row td{
    font-weight:700;
    background:#fffdf5;
  }

  #contributionTable tfoot td{
    font-weight:700;
    background:#f8fafc;
    border-top:2px solid #dee2e6;
  }

  .num{
    text-align:right;
    font-variant-numeric:tabular-nums;
  }
</style>
@endpush

@section('content')
<div class="page-section contribution-report-page" id="contribution" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Contribution</h5>
        <small class="text-muted">
         Contribution report for the selected period.
        </small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="contributionSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search employees...">

        @can('download contribution report')
        <button class="btn btn-warning btn-sm fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">

      <div class="report-filters contribution-filters">
          <div class="report-filter">
            <label for="filterBranch">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="report-filter">
            <label for="filterDepartment">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="report-filter">
            <label for="filterContribution">Contribution</label>
            <select class="form-select" id="filterContribution">
              <option value="">Select Contribution</option>
              @foreach($contributions as $c)
                <option value="{{ $c->id }}">
                  {{ $c->name }}
                </option>
              @endforeach
            </select>
          </div>

          <div class="report-filter">
            <label>Monthly Period</label>
            <div class="report-period-controls">
              <select class="form-select" id="filterMonth">
                @for($m = 1; $m <= 12; $m++)
                  <option value="{{ $m }}" @selected($m === (int) now()->format('n'))>
                    {{ DateTime::createFromFormat('!m', $m)->format('F') }}
                  </option>
                @endfor
              </select>

              @php $currentYear = now()->year; @endphp
              <select class="form-select" id="filterYear">
                @for($year = $currentYear; $year >= $currentYear - 15; $year--)
                  <option value="{{ $year }}" @selected($year === $currentYear)>{{ $year }}</option>
                @endfor
              </select>
            </div>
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
              <option value="1">15th of the Month</option>
              <option value="2">30th of the Month</option>
              <option value="3">15th and 30th of the Month</option>
            </select>
          </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 contribution-table" id="contributionTable">
              <thead></thead>
              <tbody></tbody>
              <tfoot></tfoot>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="contributionTable"></div>
      </div>

    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
  window.contributionConfig = {
    listUrl: @json(route('report.contribution.list')),
    downloadUrl: @json(route('report.contribution.download')),
    canDownload: @json($canDownload ?? false),
    canViewReport: @json($canViewReport ?? false)
  };
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/report/contribution/contribution.js') }}?v={{ filemtime(public_path('js/report/contribution/contribution.js')) }}"></script>
@endpush
