@extends('layouts.app')

@section('title', 'Loan Summary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
<div class="tab-pane fade show active" id="loan_summary" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Loan Summary</h4>
        <small class="text-muted">Filter by branch, department, and loan type then view/print/download.</small>
      </div>
      {{-- HEADER --}}
<div class="payslip-header mb-3">
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">


    {{-- ACTION BUTTONS IN HEADER --}}
    <div class="d-flex gap-2 lb-actions">
      <button class="btn btn-primary" id="btnView" type="button">
        <i class="bi bi-search"></i> View
      </button>

      <button class="btn btn-success fw-semibold" id="btnPrint" type="button">
        <i class="bi bi-printer"></i> Print
      </button>

      <button class="btn btn-warning fw-semibold" id="btnDownload" type="button">
        <i class="bi bi-download"></i> Download
      </button>
    </div>

  </div>
</div>

    </div>
  </div>

  {{-- FILTER BAR  --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body">
      <div class="row g-3 align-items-center">

        {{-- Branch --}}
        <div class="col-lg-3 col-md-4">
          <label class="form-label fw-semibold mb-1">Branch</label>
          <select class="form-select" id="filterBranch">
            <option value="">All Branch</option>
          </select>
        </div>

        {{-- Department --}}
        <div class="col-lg-4 col-md-4">
          <label class="form-label fw-semibold mb-1">Department</label>
          <select class="form-select" id="filterDepartment">
            <option value="">All Department</option>
          </select>
        </div>

        {{-- Loan --}}
        <div class="col-lg-3 col-md-4">
          <label class="form-label fw-semibold mb-1">Loan</label>
          <select class="form-select" id="filterLoan">
            <option value="">All Loan</option>
          </select>
        </div>


      </div>
    </div>
  </div>

  {{-- TABLE --}}
  <div class="card shadow-sm">
    <div class="card-body">

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="loanSummaryTable">
          <thead class="table-light">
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
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  const toNum = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };
  const money = (v) => toNum(v).toLocaleString(undefined,{minimumFractionDigits:2, maximumFractionDigits:2});

  const table = $('#loanSummaryTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    columnDefs: [
      { targets:[2,3,4], className:'text-end', render: d => money(d) }
    ]
  });

  // buttons
  $('#btnView').on('click', loadSummary);
  $('#btnPrint').on('click', () => window.print());
  $('#btnDownload').on('click', () => alert('Connect export route'));

  // optional: initial load
  loadSummary();

  function loadSummary(){
    ajaxRequest({
      method: 'GET',
      url: '/report/loan/summary/list', // <-- change to your real route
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
        r.loan_amount ?? 0,
        r.amount_paid ?? 0,
        r.balance ?? 0
      ]);
    });

    table.draw();
  }

});
</script>
@endpush
