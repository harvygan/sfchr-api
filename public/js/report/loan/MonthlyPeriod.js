@extends('layouts.app')

@section('title', 'Loan Monthly Period')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #lmpSearch{
    width:280px;
  }

  .td-center{
    text-align:center;
  }

  .td-right{
    text-align:right;
    font-variant-numeric: tabular-nums;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="loan_monthly_period" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Loan Monthly Period</h5>
        <small class="text-muted">Filter by branch, department, loan and monthly period</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="lmpSearch"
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
              <option value="">All</option>
            </select>
          </div>

          <div class="col-lg-auto col-md-6">
            <label class="form-label fw-semibold mb-1">Month</label>
            <select class="form-select" id="filterMonth" style="min-width:130px;">
              <option value="">All Month</option>
              <option value="1">Jan</option>
              <option value="2">Feb</option>
              <option value="3">Mar</option>
              <option value="4">Apr</option>
              <option value="5">May</option>
              <option value="6">Jun</option>
              <option value="7">Jul</option>
              <option value="8">Aug</option>
              <option value="9">Sep</option>
              <option value="10">Oct</option>
              <option value="11">Nov</option>
              <option value="12">Dec</option>
            </select>
          </div>

          <div class="col-lg-auto col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            @php $currentYear = now()->year; @endphp
            <select class="form-select" id="filterYear" style="min-width:100px;">
              <option value="">All Year</option>
              @for($year = $currentYear; $year >= $currentYear - 15; $year--)
                <option value="{{ $year }}">{{ $year }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-auto col-md-6">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select class="form-select" id="filterCutoff" style="min-width:210px;">
              <option value="both" selected>15th &amp; 30th of the month</option>
              <option value="15">15th of the month</option>
              <option value="30">30th of the month</option>
            </select>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="loanMonthlyTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="80">No.</th>
                <th>Name</th>
                <th width="180" class="td-center">Account #</th>
                <th width="170" class="td-center">Beginning<br>Month</th>
                <th width="170" class="td-center">Remaining<br>Month</th>
                <th width="160" class="td-right">Amount</th>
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
            index: @json(route('report.loan.monthlyPeriod.index')),
            loans: @json(route('report.loan.monthlyPeriod.loans')),
            list: @json(route('report.loan.monthlyPeriod.list')),
            download: @json(route('report.loan.monthlyPeriod.download'))
        },
        csrfToken: @json(csrf_token()),
        permissions: {
            view: @json(auth()->user()?->can('report loan monthly period')),
            download: @json(auth()->user()?->can('report download loan monthly period'))
        }
    };
</script>
<script src="{{ asset('js/report/loan/MonthlyPeriod.js') }}"></script>
@endpush