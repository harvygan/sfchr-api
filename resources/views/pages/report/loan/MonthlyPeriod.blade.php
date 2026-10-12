@extends('layouts.app')

@section('title', 'Loan Monthly Period')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/report/loan/loan-reports.css') }}?v={{ filemtime(public_path('assets/css/report/loan/loan-reports.css')) }}">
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
<div class="page-section loan-report-page" id="loan_monthly_period" role="tabpanel">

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

      <div class="page-filters loan-monthly-filters">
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
            <option value="">All</option>
          </select>
        </div>

        <div class="loan-report-filter">
          <label for="filterMonth">Month</label>
          <select class="form-select" id="filterMonth">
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

        <div class="loan-report-filter">
          <label for="filterYear">Year</label>
          @php $currentYear = now()->year; @endphp
          <select class="form-select" id="filterYear">
            <option value="">All Year</option>
            @for($year = $currentYear; $year >= $currentYear - 15; $year--)
              <option value="{{ $year }}">{{ $year }}</option>
            @endfor
          </select>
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
            <table class="table table-hover align-middle mb-0 loan-report-table" id="loanMonthlyTable">
              <thead>
                <tr>
                  <th>No.</th>
                  <th>Name</th>
                  <th class="td-center">Account #</th>
                  <th class="td-center">Beginning Month</th>
                  <th class="td-center">Remaining Month</th>
                  <th class="td-right">Amount</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="loanMonthlyTable"></div>
      </div>

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script>
$(document).ready(function () {

  const loansUrl = @json(route('report.loan.monthlyPeriod.loans'));
  const listUrl = @json(route('report.loan.monthlyPeriod.list'));
  const downloadUrl = @json(route('report.loan.monthlyPeriod.download'));

  const toNum = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };

  const money = (v) => {
    const n = toNum(v);

    if (n === 0) {
      return '0';
    }

    return n.toLocaleString(undefined, {
      minimumFractionDigits: 3,
      maximumFractionDigits: 3
    });
  };

  const table = $('#loanMonthlyTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: "<'dt-scroll'tr>",
    pageLength: 10,
    lengthMenu: [10, 25, 50, 100],
    language: {
      emptyTable: 'No monthly period data found.'
    },
    columnDefs: [
      { targets: [2,3,4], className: 'td-center' },
      { targets: [5], className: 'td-right', render: d => money(d) },
    ],
  });

  window.LeaveCreditDataTableFooter?.bind(table);

  $('#lmpSearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  const s2 = { width:'resolve', dropdownAutoWidth:false };

  function initSelect2(){
    if($.fn.select2){
      $('#filterBranch').select2({ ...s2, placeholder:'All Branch', allowClear:true });
      $('#filterDepartment').select2({ ...s2, placeholder:'All Department', allowClear:true });
      $('#filterLoan').select2({ ...s2, placeholder:'All', allowClear:true });
      $('#filterMonth').select2({ ...s2, placeholder:'All Month', allowClear:true, minimumResultsForSearch: Infinity });
      $('#filterYear').select2({ ...s2, placeholder:'All Year', allowClear:true, minimumResultsForSearch: Infinity });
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

    $loan.val('');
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
