@extends('layouts.app')

@section('title', 'Loan Monthly Period')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
<div class="tab-pane fade show active" id="loan_monthly_period" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Loan Monthly Period</h4>
        <small class="text-muted">Filter by branch/department/loan and monthly period</small>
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

  {{-- FILTER BAR --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body">

      <div class="row g-3 align-items-end">

        {{-- Top Row: Branch / Department / Loan --}}
        <div class="col-lg-4 col-md-6">
          <label class="form-label fw-semibold">Branch</label>
          <select class="form-select" id="filterBranch">
            <option value="">All Branch</option>
            {{-- fill via ajax if needed --}}
          </select>
        </div>

        <div class="col-lg-4 col-md-6">
          <label class="form-label fw-semibold">Department</label>
          <select class="form-select" id="filterDepartment">
            <option value="">All Department</option>
            {{-- fill via ajax if needed --}}
          </select>
        </div>

        <div class="col-lg-4 col-md-12">
          <label class="form-label fw-semibold">Loan</label>
          <select class="form-select" id="filterLoan">
            <option value="">All</option>
            {{-- fill via ajax if needed --}}
            <option value="SSS">SSS Loan</option>
            <option value="HDMF">Pag-IBIG Loan</option>
            <option value="COMPANY">Company Loan</option>
          </select>
        </div>

        {{-- Bottom Row: Monthly Period + Buttons (RIGHT SIDE) --}}
        <div class="col-lg-2 col-md-4">
          <label class="form-label fw-semibold">Monthly Period</label>
          <select class="form-select" id="filterMonth">
            <option value="01">January</option>
            <option value="02" selected>February</option>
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
        </div>

        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold">&nbsp;</label>
          <select class="form-select" id="filterYear">
            @for($y = date('Y'); $y >= 2018; $y--)
              <option value="{{ $y }}" {{ $y == date('Y') ? 'selected' : '' }}>{{ $y }}</option>
            @endfor
          </select>
        </div>

        <div class="col-lg-4 col-md-5">
          <label class="form-label fw-semibold">&nbsp;</label>
          <select class="form-select" id="filterCutoff">
            <option value="1">1st of the Month</option>
            <option value="15" selected>15th of the Month</option>
            <option value="30">End of the Month</option>
          </select>
        </div>

      </div>
    </div>
  </div>

  {{-- TABLE --}}
  <div class="card shadow-sm">
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="loanMonthlyTable">
          <thead class="table-light">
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
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  const toNum = v => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };
  const money = v => toNum(v).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});

  const table = $('#loanMonthlyTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    scrollX: true,
    columnDefs: [
      { targets: [2,3,4], className: 'td-center' },
      { targets: [5], className: 'td-right', render: d => money(d) },
    ],
  });

  $('#btnView').on('click', loadLoans);
  $('#btnPrint').on('click', ()=>window.print());
  $('#btnDownload').on('click', ()=>alert('Connect export route here'));

  // optional: initial load
  loadLoans();

  function loadLoans(){
    ajaxRequest({
      method: 'GET',
      url: '/report/loan/monthly/list', // <-- change to your real route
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
        r.amount ?? 0
      ]);
    });

    table.draw();
  }

});
</script>
@endpush
