@extends('layouts.app')

@section('title', 'Loan Monthly Period')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match EMPLOYEE header/action sizing ===== */
  #loan_monthly_period .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #lmpSearch{ height:38px; }

  /* stop DataTables wrapper from causing spill */
  #loan_monthly_period .dataTables_wrapper,
  #loan_monthly_period .dataTables_scroll,
  #loan_monthly_period .dataTables_scrollBody{
    width: 100% !important;
  }

  /* important: allow OUR wrapper to handle scroll */
  #loan_monthly_period .dataTables_scrollBody{
    overflow: visible !important;
  }

  /* table sizing */
  #loanMonthlyTable{
    width: 100% !important;
    margin: 0 !important;
  }
  #loanMonthlyTable th, #loanMonthlyTable td{
    white-space: nowrap;
    vertical-align: middle;
  }

  /* ===== Filters block inside the main card (Payslip style) ===== */
  .lmp-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .lmp-filters .form-select,
  .lmp-filters .form-control{
    height:38px;
  }

  /* column helpers (if you don't already have td-center/td-right) */
  .td-center{ text-align:center; }
  .td-right{ text-align:right; font-variant-numeric: tabular-nums; }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="loan_monthly_period" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header (Payslip/Monthly structure) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Loan Monthly Period</h5>
        <small class="text-muted">Filter by branch/department/loan and monthly period</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="lmpSearch" class="form-control form-control-sm"
               placeholder="Search..." style="width:280px;">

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

     <!-- Filters (ONE LINE Layout) -->
<div class="lmp-filters">
  <div class="row g-2 align-items-end">

    <div class="col-lg col-md-6">
      <label class="form-label fw-semibold mb-1">Branch</label>
      <select class="form-select" id="filterBranch">
        <option value="">All Branch</option>
        @isset($branches)
          @foreach($branches as $branch)
            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
          @endforeach
        @endisset
      </select>
    </div>

    <div class="col-lg col-md-6">
      <label class="form-label fw-semibold mb-1">Department</label>
      <select class="form-select" id="filterDepartment">
        <option value="">All Department</option>
        @isset($departments)
          @foreach($departments as $department)
            <option value="{{ $department->id }}">{{ $department->name }}</option>
          @endforeach
        @endisset
      </select>
    </div>

    <div class="col-lg col-md-6">
      <label class="form-label fw-semibold mb-1">Loan</label>
      <select class="form-select" id="filterLoan">
        <option value="">All</option>
        <option value="SSS">SSS Loan</option>
        <option value="HDMF">Pag-IBIG Loan</option>
        <option value="COMPANY">Company Loan</option>
      </select>
    </div>

    <div class="col-lg-auto col-md-6">
      <label class="form-label fw-semibold mb-1">Month</label>
      <select class="form-select" id="filterMonth" style="min-width:130px;">
        <option value="01">Jan</option>
        <option value="02">Feb</option>
        <option value="03">Mar</option>
        <option value="04">Apr</option>
        <option value="05">May</option>
        <option value="06">Jun</option>
        <option value="07">Jul</option>
        <option value="08">Aug</option>
        <option value="09">Sep</option>
        <option value="10">Oct</option>
        <option value="11">Nov</option>
        <option value="12">Dec</option>
      </select>
    </div>

    <div class="col-lg-auto col-md-6">
      <label class="form-label fw-semibold mb-1">Year</label>
      <select class="form-select" id="filterYear" style="min-width:100px;">
        @php $currentYear = now()->year; @endphp
        @for($year = $currentYear; $year >= $currentYear - 15; $year--)
          <option value="{{ $year }}">{{ $year }}</option>
        @endfor
      </select>
    </div>

    <div class="col-lg-auto col-md-6">
      <label class="form-label fw-semibold mb-1">Cutoff</label>
      <select class="form-select" id="filterCutoff" style="min-width:150px;">
        <option value="1">1st</option>
        <option value="15" selected>15th</option>
        <option value="30">End</option>
      </select>
    </div>

  </div>
</div>

      <!-- Table -->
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
    columnDefs: [
      { targets: [2,3,4], className: 'td-center' },
      { targets: [5], className: 'td-right', render: d => money(d) },
    ],
  });

  // header search only
  $('#lmpSearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  // Select2 (same config style)
  const s2 = { width:'resolve', dropdownAutoWidth:false };

  if($.fn.select2){
    $('#filterBranch').select2({ ...s2, placeholder:'All Branch', allowClear:true });
    $('#filterDepartment').select2({ ...s2, placeholder:'All Department', allowClear:true });
    $('#filterLoan').select2({ ...s2, placeholder:'All', allowClear:true });
    $('#filterMonth').select2({ ...s2, minimumResultsForSearch: Infinity });
    $('#filterYear').select2({ ...s2, minimumResultsForSearch: Infinity });
    $('#filterCutoff').select2({ ...s2, minimumResultsForSearch: Infinity });
  } else {
    console.warn('Select2 is not loaded. Include select2 JS/CSS in layouts.app.');
  }

  // actions
  $('#btnView').on('click', loadLoans);
  $('#btnPrint').on('click', ()=>window.print());
  $('#btnDownload').on('click', function(){
    window.location = '/report/loan/monthly/download?' + buildParams(); // change route if needed
  });

  // optional: auto reload when filters change
  $('#filterBranch, #filterDepartment, #filterLoan, #filterMonth, #filterYear, #filterCutoff').on('change', loadLoans);

  // initial load
  loadLoans();

  function buildParams(){
    return $.param({
      branch_id: $('#filterBranch').val(),
      department_id: $('#filterDepartment').val(),
      loan: $('#filterLoan').val(),
      month: $('#filterMonth').val(),
      year: $('#filterYear').val(),
      cutoff: $('#filterCutoff').val(),
    });
  }

  function loadLoans(){
    ajaxRequest({
      method: 'GET',
      url: '/report/loan/monthly/list',
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        loan: $('#filterLoan').val(),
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
        i+1,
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