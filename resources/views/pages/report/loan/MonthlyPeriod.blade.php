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
            @php $currentMonth = (int) now()->format('n'); @endphp
            <select class="form-select" id="filterMonth" style="min-width:130px;">
              <option value="1"  {{ $currentMonth === 1 ? 'selected' : '' }}>Jan</option>
              <option value="2"  {{ $currentMonth === 2 ? 'selected' : '' }}>Feb</option>
              <option value="3"  {{ $currentMonth === 3 ? 'selected' : '' }}>Mar</option>
              <option value="4"  {{ $currentMonth === 4 ? 'selected' : '' }}>Apr</option>
              <option value="5"  {{ $currentMonth === 5 ? 'selected' : '' }}>May</option>
              <option value="6"  {{ $currentMonth === 6 ? 'selected' : '' }}>Jun</option>
              <option value="7"  {{ $currentMonth === 7 ? 'selected' : '' }}>Jul</option>
              <option value="8"  {{ $currentMonth === 8 ? 'selected' : '' }}>Aug</option>
              <option value="9"  {{ $currentMonth === 9 ? 'selected' : '' }}>Sep</option>
              <option value="10" {{ $currentMonth === 10 ? 'selected' : '' }}>Oct</option>
              <option value="11" {{ $currentMonth === 11 ? 'selected' : '' }}>Nov</option>
              <option value="12" {{ $currentMonth === 12 ? 'selected' : '' }}>Dec</option>
            </select>
          </div>

          <div class="col-lg-auto col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            @php $currentYear = now()->year; @endphp
            <select class="form-select" id="filterYear" style="min-width:100px;">
              @for($year = $currentYear; $year >= $currentYear - 15; $year--)
                <option value="{{ $year }}" {{ $year === $currentYear ? 'selected' : '' }}>{{ $year }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-auto col-md-6">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select class="form-select" id="filterCutoff" style="min-width:210px;">
              <option value="15">15th of the month</option>
              <option value="30">30th of the month</option>
              <option value="both">15th &amp; 30th of the month</option>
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
$(document).ready(function () {

  const loansUrl = @json(route('report.loan.monthlyPeriod.loans'));
  const listUrl = @json(route('report.loan.monthlyPeriod.list'));
  const downloadUrl = @json(route('report.loan.monthlyPeriod.download'));

  const toNum = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };

  const money = (v) =>
    toNum(v).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});

  const table = $('#loanMonthlyTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom:
      "<'dt-top row mb-2'l>" +
      "<'dt-scroll'rt>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
    language: {
      emptyTable: 'No monthly period data found.'
    },
    columnDefs: [
      { targets: [2,3,4], className: 'td-center' },
      { targets: [5], className: 'td-right', render: d => money(d) },
    ],
  });

  $('#lmpSearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  const s2 = { width:'resolve', dropdownAutoWidth:false };

  function initSelect2(){
    if($.fn.select2){
      $('#filterBranch').select2({ ...s2, placeholder:'All Branch', allowClear:true });
      $('#filterDepartment').select2({ ...s2, placeholder:'All Department', allowClear:true });
      $('#filterLoan').select2({ ...s2, placeholder:'All', allowClear:true });
      $('#filterMonth').select2({ ...s2, minimumResultsForSearch: Infinity });
      $('#filterYear').select2({ ...s2, minimumResultsForSearch: Infinity });
      $('#filterCutoff').select2({ ...s2, minimumResultsForSearch: Infinity });
    }
  }

  initSelect2();

  $('#btnPrint').on('click', ()=>window.print());

  $('#btnDownload').on('click', function(){
    window.location = downloadUrl + '?' + buildParams();
  });

  $('#filterBranch, #filterDepartment, #filterLoan, #filterMonth, #filterYear, #filterCutoff').on('change', loadLoans);

  loadLoanOptions();

  function buildParams(){
    return $.param({
      branch_id: $('#filterBranch').val(),
      department_id: $('#filterDepartment').val(),
      loan_id: $('#filterLoan').val(),
      month: $('#filterMonth').val(),
      year: $('#filterYear').val(),
      cutoff: $('#filterCutoff').val(),
    });
  }

  function loadLoanOptions(){
    ajaxRequest({
      method: 'GET',
      url: loansUrl,
      data: {},
      successCallback: function(res){
        renderLoanOptions(res.data || []);
        loadLoans();
      },
      errorCallback: function(){
        renderLoanOptions([]);
        loadLoans();
      }
    });
  }

  function renderLoanOptions(rows){
    const $loan = $('#filterLoan');

    if ($loan.hasClass('select2-hidden-accessible')) {
      $loan.select2('destroy');
    }

    $loan.empty().append('<option value="">All</option>');

    rows.forEach((row) => {
      $loan.append(
        $('<option>', {
          value: row.id,
          text: row.name
        })
      );
    });

    initSelect2();
  }

  function loadLoans(){
    ajaxRequest({
      method: 'GET',
      url: listUrl,
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        loan_id: $('#filterLoan').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        cutoff: $('#filterCutoff').val(),
      },
      successCallback: function(res){
        render(res.data || []);
      },
      errorCallback: function(){
        render([]);
      }
    });
  }

  function render(rows){
    table.clear();

    rows.forEach((r,i)=>{
      table.row.add([
        r.no ?? (i + 1),
        r.employee_name ?? r.name ?? '',
        r.account_no ?? r.acct_no ?? r.account ?? '',
        r.begin_month ?? r.beginning_month ?? '',
        r.remaining_month ?? r.rem_month ?? '',
        toNum(r.amount ?? 0)
      ]);
    });

    table.draw();
  }

});
</script>
@endpush