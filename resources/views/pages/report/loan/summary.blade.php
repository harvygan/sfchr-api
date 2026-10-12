@extends('layouts.app')

@section('title', 'Loan Summary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/loan/loan-reports.css') }}?v={{ filemtime(public_path('assets/css/report/loan/loan-reports.css')) }}">
<style>
  #lsSearch{
    width:260px;
  }
</style>
@endpush

@section('content')
<div class="page-section loan-report-page" id="loan_summary" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Loan Summary</h5>
        <small class="text-muted">
          Filter by branch, department, and loan type then print or download
        </small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="lsSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search...">

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters loan-summary-filters">
        <div class="loan-report-filter">
          <label for="filterBranch">Branch</label>
          <select class="form-select" id="filterBranch">
            <option value="">All Branch</option>
            @foreach($branches as $branch)
              <option value="{{ $branch->id }}">{{ $branch->name }}</option>
            @endforeach
          </select>
        </div>

        <div class="loan-report-filter">
          <label for="filterDepartment">Department</label>
          <select class="form-select" id="filterDepartment">
            <option value="">All Department</option>
            @foreach($departments as $department)
              <option value="{{ $department->id }}">{{ $department->name }}</option>
            @endforeach
          </select>
        </div>

        <div class="loan-report-filter">
          <label for="filterLoan">Loan</label>
          <select class="form-select" id="filterLoan">
            <option value="">All Loan</option>
            @foreach($loans as $loan)
              <option value="{{ $loan->id }}">{{ $loan->name }}</option>
            @endforeach
          </select>
        </div>
      </div>

      <div class="table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 loan-report-table" id="loanSummaryTable">
              <thead>
                <tr>
                  <th>No.</th>
                  <th>Name</th>
                  <th class="text-end">Loan Amount</th>
                  <th class="text-end">Amount Paid</th>
                  <th class="text-end">Balance</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="loanSummaryTable"></div>
      </div>

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
    window.pageConfig = {
        routes: {
            index: @json(route('report.loan.summary.index')),
            list: @json(route('report.loan.summary.list')),
            download: @json(route('report.loan.summary.download'))
        },
        csrfToken: @json(csrf_token()),
        permissions: {
            view: @json(auth()->user()?->can('report loan summary')),
            download: @json(auth()->user()?->can('report download loan summary'))
        }
    };
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/report/loan/summary.js') }}"></script>
@endpush
