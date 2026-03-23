@extends('layouts.app')

@section('title', 'Loan Summary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #lsSearch{
    width:260px;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="loan_summary" role="tabpanel">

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

      <div class="page-filters">
        <div class="row g-2 align-items-end">

          <div class="col-lg col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg col-md-6">
            <label class="form-label fw-semibold mb-1">Loan</label>
            <select class="form-select" id="filterLoan">
              <option value="">All Loan</option>
              @foreach($loans as $loan)
                <option value="{{ $loan->id }}">{{ $loan->name }}</option>
              @endforeach
            </select>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="loanSummaryTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="80">No.</th>
                <th>Name</th>
                <th width="200" class="text-end">Loan Amount</th>
                <th width="200" class="text-end">Amount Paid</th>
                <th width="200" class="text-end">Balance</th>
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
<script src="{{ asset('js/report/loan/summary.js') }}"></script>
@endpush