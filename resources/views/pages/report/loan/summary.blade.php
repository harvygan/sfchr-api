@extends('layouts.app')

@section('title', 'Loan Summary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* Header button sizing */
  #loan_summary .card-header .btn{
    height:38px;
    padding:0 14px;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #lsSearch{ height:38px; }

  /* Table sizing */
  #loanSummaryTable{
    width:100% !important;
    margin:0 !important;
  }
  #loanSummaryTable th,
  #loanSummaryTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  /* Filters block */
  .ls-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .ls-filters .form-select{
    height:38px;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="loan_summary" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- HEADER (Payslip style) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Loan Summary</h5>
        <small class="text-muted">
          Filter by branch, department, and loan type then view/print/download
        </small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="lsSearch" class="form-control form-control-sm"
               placeholder="Search..." style="width:260px;">

        <button class="btn btn-primary btn-sm px-3 fw-semibold" id="btnView">
          <i class="bi bi-search"></i> View
        </button>

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint">
          <i class="bi bi-printer"></i> Print
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- FILTERS (One Line Layout) -->
      <div class="ls-filters">
        <div class="row g-2 align-items-end">

          <div class="col-lg col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="col-lg col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-lg col-md-6">
            <label class="form-label fw-semibold mb-1">Loan</label>
            <select class="form-select" id="filterLoan">
              <option value="">All Loan</option>
            </select>
          </div>

        </div>
      </div>

      <!-- TABLE -->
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
$(document).ready(function () {

  const toNum = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };
  const money = (v) =>
    toNum(v).toLocaleString(undefined,{minimumFractionDigits:2, maximumFractionDigits:2});

  const table = $('#loanSummaryTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth:false,
    responsive:false,
    scrollX:false,
    dom:
      "<'dt-top row mb-2'l>" +
      "<'dt-scroll'rt>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
    columnDefs: [
      { targets:[2,3,4], className:'text-end', render: d => money(d) }
    ]
  });

  // header search
  $('#lsSearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  // Select2 (optional if loaded)
  const s2 = { width:'resolve', dropdownAutoWidth:false };
  if($.fn.select2){
    $('#filterBranch').select2({ ...s2, placeholder:'All Branch', allowClear:true });
    $('#filterDepartment').select2({ ...s2, placeholder:'All Department', allowClear:true });
    $('#filterLoan').select2({ ...s2, placeholder:'All Loan', allowClear:true });
  }

  // buttons
  $('#btnView').on('click', loadSummary);
  $('#btnPrint').on('click', ()=>window.print());
  $('#btnDownload').on('click', function(){
    window.location = '/report/loan/summary/download?' + buildParams();
  });

  // auto reload on filter change (optional)
  $('#filterBranch, #filterDepartment, #filterLoan').on('change', loadSummary);

  // initial load
  loadSummary();

  function buildParams(){
    return $.param({
      branch_id: $('#filterBranch').val(),
      department_id: $('#filterDepartment').val(),
      loan_id: $('#filterLoan').val(),
    });
  }

  function loadSummary(){
    ajaxRequest({
      method: 'GET',
      url: '/report/loan/summary/list',
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        loan_id: $('#filterLoan').val(),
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

    rows.forEach((r, i) => {
      table.row.add([
        i + 1,
        r.employee_name ?? r.name ?? '',
        toNum(r.loan_amount ?? 0),
        toNum(r.amount_paid ?? 0),
        toNum(r.balance ?? 0)
      ]);
    });

    table.draw();
  }

});
</script>
@endpush