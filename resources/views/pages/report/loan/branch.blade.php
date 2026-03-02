@extends('layouts.app')

@section('title', 'Loan Branch')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match EMPLOYEE header/action sizing ===== */
  #loan_branch .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #lbSearch{ height:38px; }

  /* stop DataTables wrapper from causing spill */
  #loan_branch .dataTables_wrapper,
  #loan_branch .dataTables_scroll,
  #loan_branch .dataTables_scrollBody{
    width: 100% !important;
  }

  /* important: allow OUR wrapper to handle scroll */
  #loan_branch .dataTables_scrollBody{
    overflow: visible !important;
  }

  /* table sizing */
  #loanBranchTable{
    width: 100% !important;
    margin: 0 !important;
  }
  #loanBranchTable th, #loanBranchTable td{
    white-space: nowrap;
    vertical-align: middle;
  }

  /* ===== Filters block inside the main card (Employee/Monthly style) ===== */
  .lb-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .lb-filters .form-select,
  .lb-filters .form-control{
    height:38px;
  }

  .lb-amt{ text-align:right; font-variant-numeric: tabular-nums; }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="loan_branch" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header (Payslip/Monthly structure) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Loan Branch</h5>
        <small class="text-muted">Branch totals by loan type and payroll period</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="lbSearch" class="form-control form-control-sm"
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

      <!-- Filters (Payslip-style block inside card) -->
      <div class="lb-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Loan</label>
            <select class="form-select" id="filterLoan">
              <option value="">All</option>
              <option value="SSS">SSS Loan</option>
              <option value="HDMF">Pag-IBIG Loan</option>
              <option value="COMPANY">Company Loan</option>
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Monthly Period</label>
            <div class="d-flex gap-2">
              <select class="form-select" id="filterMonth" style="min-width:160px;">
                <option value="01">January</option>
                <option value="02">February</option>
                <option value="03">March</option>
                <option value="04">April</option>
                <option value="05">May</option>
                <option value="06">June</option>
                <option value="07">July</option>
                <option value="08">August</option>
                <option value="09">September</option>
                <option value="10">October</option>
                <option value="11">November</option>
                <option value="12">December</option>
              </select>

              @php $currentYear = now()->year; @endphp
              <select class="form-select" id="filterYear" style="min-width:120px;">
                @for($year = $currentYear; $year >= $currentYear - 15; $year--)
                  <option value="{{ $year }}">{{ $year }}</option>
                @endfor
              </select>
            </div>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select class="form-select" id="filterCutoff">
              <option value="1">1st of the Month</option>
              <option value="15" selected>15th of the Month</option>
              <option value="30">End of the Month</option>
            </select>
          </div>

        </div>
      </div>

      <!-- Table -->
      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="loanBranchTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="90">No.</th>
                <th>Branch</th>
                <th width="260" class="text-end">Amount</th>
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

  const table = $('#loanBranchTable').DataTable({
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
      { targets: 2, className: 'text-end lb-amt', render: d => money(d) }
    ],
  });

  // header search only
  $('#lbSearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  // select2 (same config style)
  const select2Config = { width:'resolve', dropdownAutoWidth:false };

  if ($.fn.select2){
    $('#filterLoan').select2({ ...select2Config, placeholder:'All', allowClear:true });
    $('#filterMonth').select2({ ...select2Config, minimumResultsForSearch: Infinity });
    $('#filterYear').select2({ ...select2Config, minimumResultsForSearch: Infinity });
    $('#filterCutoff').select2({ ...select2Config, minimumResultsForSearch: Infinity });
  } else {
    console.warn('Select2 is not loaded. Make sure select2 JS/CSS is included in layouts.app.');
  }

  // actions
  $('#btnView').on('click', loadLoanBranch);
  $('#btnPrint').on('click', () => window.print());
  $('#btnDownload').on('click', function(){
    window.location = '/report/loan/branch/download?' + buildParams(); // change route if needed
  });

  // optional: auto reload when filters change
  $('#filterLoan, #filterMonth, #filterYear, #filterCutoff').on('change', loadLoanBranch);

  // initial load
  loadLoanBranch();

  function buildParams(){
    return $.param({
      loan: $('#filterLoan').val(),
      month: $('#filterMonth').val(),
      year: $('#filterYear').val(),
      cutoff: $('#filterCutoff').val(),
    });
  }

  function loadLoanBranch(){
    ajaxRequest({
      method: 'GET',
      url: '/report/loan/branch/list',
      data: {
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
        i + 1,
        r.branch_name ?? r.branch ?? '',
        toNum(r.amount ?? 0)
      ]);
    });
    table.draw();
  }

});
</script>
@endpush