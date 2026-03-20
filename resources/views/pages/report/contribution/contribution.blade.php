@extends('layouts.app')

@section('title', 'Contribution')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #contributionSearch{
    width:260px;
  }

  .contrib-flex-row{
    display:flex;
    flex-wrap:nowrap !important;
    gap:16px;
    width:100%;
  }

  .contrib-flex-row > [class*="col-"]{
    flex:1 1 0;
    min-width:180px;
    max-width:none;
  }

  .contrib-flex-row > .col-lg-3:nth-child(4){
    flex:1.4 1 0;
  }

  .contrib-period .form-select,
  .contrib-period .select2-container{
    flex:1 1 0;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="contribution" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Contribution</h5>
        <small class="text-muted">
          Generate contribution reports by branch, department, contribution type, month, year, and cutoff.
        </small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="contributionSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search employees...">

        @can('view contribution report')
        <button class="btn btn-primary btn-sm fw-semibold" id="btnView" type="button">
          <i class="bi bi-search"></i> View
        </button>
        @endcan

        @can('download contribution report')
        <button class="btn btn-warning btn-sm fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
        @endcan
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters contrib-filters">
        <div class="row g-3 align-items-end contrib-flex-row">

          <div class="col-lg-3 col-md-6">
            <label class="form-label">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label">Contribution</label>
            <select class="form-select" id="filterContribution">
              <option value="">All Contribution</option>
              @foreach($contributions as $c)
                <option value="{{ $c->id }}">{{ $c->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label">Monthly Period</label>
            <div class="d-flex gap-2 contrib-period">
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

          <div class="col-lg-3 col-md-6">
            <label class="form-label">Cutoff</label>
            <select class="form-select" id="filterCutoff">
              <option value="1">1st Cutoff (1–15)</option>
              <option value="2" selected>2nd Cutoff (16–End)</option>
              <option value="3">Whole Month</option>
            </select>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="contributionTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="60">No.</th>
              <th width="160">ID Number</th>
              <th>Name</th>
              <th width="150" class="text-end">Employer</th>
              <th width="150" class="text-end">Employee</th>
              <th width="150" class="text-end">Total</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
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
<script src="{{ asset('js/report/contribution/contribution.js') }}"></script>
@endpush