@extends('layouts.app')

@section('title', 'Loan Branch')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #lbSearch{
    width:280px;
  }

  .lb-amt{
    text-align:right;
    font-variant-numeric:tabular-nums;
  }

  .lb-total-row td{
    font-weight:700 !important;
    background:#f8fafc;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="loan_branch" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Loan Branch</h5>
        <small class="text-muted">Branch totals by loan type and payroll period</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="lbSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search...">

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

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Loan</label>
            <select class="form-select" id="filterLoan">
              <option value="">All</option>
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Monthly Period</label>
            <div class="d-flex gap-2">
              @php $currentMonth = (int) now()->format('n'); @endphp
              <select class="form-select" id="filterMonth" style="min-width:160px;">
                <option value="1"  {{ $currentMonth === 1 ? 'selected' : '' }}>January</option>
                <option value="2"  {{ $currentMonth === 2 ? 'selected' : '' }}>February</option>
                <option value="3"  {{ $currentMonth === 3 ? 'selected' : '' }}>March</option>
                <option value="4"  {{ $currentMonth === 4 ? 'selected' : '' }}>April</option>
                <option value="5"  {{ $currentMonth === 5 ? 'selected' : '' }}>May</option>
                <option value="6"  {{ $currentMonth === 6 ? 'selected' : '' }}>June</option>
                <option value="7"  {{ $currentMonth === 7 ? 'selected' : '' }}>July</option>
                <option value="8"  {{ $currentMonth === 8 ? 'selected' : '' }}>August</option>
                <option value="9"  {{ $currentMonth === 9 ? 'selected' : '' }}>September</option>
                <option value="10" {{ $currentMonth === 10 ? 'selected' : '' }}>October</option>
                <option value="11" {{ $currentMonth === 11 ? 'selected' : '' }}>November</option>
                <option value="12" {{ $currentMonth === 12 ? 'selected' : '' }}>December</option>
              </select>

              @php $currentYear = now()->year; @endphp
              <select class="form-select" id="filterYear" style="min-width:120px;">
                @for($year = $currentYear; $year >= $currentYear - 15; $year--)
                  <option value="{{ $year }}" {{ $year === $currentYear ? 'selected' : '' }}>{{ $year }}</option>
                @endfor
              </select>
            </div>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Cutoff</label>
            <select class="form-select" id="filterCutoff">
              <option value="15">15th of the month</option>
              <option value="30">30th of the month</option>
              <option value="both">15th &amp; 30th of the month</option>
            </select>
          </div>

        </div>
      </div>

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

  const loansUrl = @json(route('report.loan.branch.loans'));
  const listUrl = @json(route('report.loan.branch.list'));
  const downloadUrl = @json(route('report.loan.branch.download'));

  const toNum = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };

  const money = (v) =>
    toNum(v).toLocaleString(undefined, {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    });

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
    language: {
      emptyTable: 'No branch totals found.'
    },
    rowCallback: function(row, data){
      if(String(data[1] ?? '').trim().toUpperCase() === 'T O T A L'){
        $(row).addClass('lb-total-row');
      }
    },
    columnDefs: [
      { targets: 2, className: 'text-end lb-amt', render: d => money(d) }
    ],
  });

  $('#lbSearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  const select2Config = {
    width: 'resolve',
    dropdownAutoWidth: false
  };

  function initSelect2(){
    if ($.fn.select2) {
      $('#filterLoan').select2({ ...select2Config, placeholder: 'All', allowClear: true });
      $('#filterMonth').select2({ ...select2Config, minimumResultsForSearch: Infinity });
      $('#filterYear').select2({ ...select2Config, minimumResultsForSearch: Infinity });
      $('#filterCutoff').select2({ ...select2Config, minimumResultsForSearch: Infinity });
    }
  }

  initSelect2();

  $('#btnView').on('click', loadLoanBranch);
  $('#btnPrint').on('click', () => window.print());

  $('#btnDownload').on('click', function(){
    window.location = downloadUrl + '?' + buildParams();
  });

  $('#filterLoan, #filterMonth, #filterYear, #filterCutoff').on('change', loadLoanBranch);

  loadLoanOptions();

  function buildParams(){
    return $.param({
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
        loadLoanBranch();
      },
      errorCallback: function(){
        renderLoanOptions([]);
        loadLoanBranch();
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

  function loadLoanBranch(){
    ajaxRequest({
      method: 'GET',
      url: listUrl,
      data: {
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

    rows.forEach((r, i) => {
      table.row.add([
        r.no ?? (i + 1),
        r.branch_name ?? r.branch ?? '',
        toNum(r.amount ?? 0)
      ]);
    });

    table.draw();
  }

});
</script>
@endpush