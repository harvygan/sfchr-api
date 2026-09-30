@extends('layouts.app')

@section('title', 'Loan Branch')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/loan/loan-reports.css') }}?v={{ filemtime(public_path('assets/css/report/loan/loan-reports.css')) }}">
<style>
  #lbSearch{
    width:280px;
  }

  .lb-amt{
    text-align:right;
    font-variant-numeric:tabular-nums;
  }

  .lb-total-row td{
    font-weight:700 !important;
    background:#f8fafc;
  }
</style>
@endpush

@section('content')
<div class="page-section loan-report-page" id="loan_branch" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Loan Branch</h5>
        <small class="text-muted">Branch totals by loan type and payroll period</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="lbSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search...">

        <button class="btn btn-primary btn-sm px-3 fw-semibold" id="btnView" type="button">
          <i class="bi bi-search"></i> View
        </button>

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters loan-branch-filters">
        <div class="loan-report-filter">
          <label for="filterLoan">Loan</label>
          <select class="form-select" id="filterLoan">
            <option value="">All</option>
          </select>
        </div>

        <div class="loan-report-filter loan-period-filter">
          <label for="filterMonth">Monthly Period</label>
          <div class="loan-period-controls">
            <select class="form-select" id="filterMonth">
              <option value="">All Month</option>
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
            <select class="form-select" id="filterYear">
              <option value="">All Year</option>
              @for($year = $currentYear; $year >= $currentYear - 15; $year--)
                <option value="{{ $year }}">{{ $year }}</option>
              @endfor
            </select>
          </div>
        </div>

        <div class="loan-report-filter">
          <label for="filterCutoff">Cutoff</label>
          <select class="form-select" id="filterCutoff">
            <option value="both" selected>15th &amp; 30th of the month</option>
            <option value="15">15th of the month</option>
            <option value="30">30th of the month</option>
          </select>
        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 loan-report-table" id="loanBranchTable">
              <thead>
                <tr>
                  <th>No.</th>
                  <th>Branch</th>
                  <th class="text-end">Amount</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="loanBranchTable"></div>
      </div>

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
    window.pageConfig = {
        routes: {
            index: @json(route('report.loan.branch.index')),
            loans: @json(route('report.loan.branch.loans')),
            list: @json(route('report.loan.branch.list')),
            download: @json(route('report.loan.branch.download'))
        },
        csrfToken: @json(csrf_token()),
        permissions: {
            view: @json(auth()->user()?->can('report loan branch')),
            download: @json(auth()->user()?->can('report download loan branch'))
        }
    };
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/report/loan/branch.js') }}"></script>
@endpush
