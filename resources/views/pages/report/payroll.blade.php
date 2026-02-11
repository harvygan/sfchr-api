@extends('layouts.app')

@section('title', 'Payroll')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/payslip.css') }}">
<style>
  /* TOTAL row look */
  #payrollTable tbody tr.total-row td{
    font-weight: 800;
    background: #fafafa;
  }

  /* bottom expense summary */
  .expense-summary{
    margin-top: 10px;
    padding-top: 8px;
    border-top: 1px solid rgba(0,0,0,.08);
  }
  .expense-row{
    display:flex;
    justify-content:space-between;
    gap: 18px;
    font-size: 15px;
    padding: 2px 0;
  }
  .expense-row .label{
    text-transform: uppercase;
    letter-spacing: .2px;
  }
  .expense-row .amount{
    min-width: 120px;
    text-align: right;
    font-variant-numeric: tabular-nums;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="payroll" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Payroll</h4>
        <small class="text-muted">Period-based • Secure payroll • Export ready</small>
      </div>

         <div class="d-flex gap-2 deduction-actions">
              <button class="btn btn-primary" id="btnView" type="button">
                <i class="bi bi-search"></i> View
              </button>
        
              <button class="btn btn-warning fw-semibold" id="btnDownload" type="button">
                <i class="bi bi-download"></i> Download
              </button>
        
              <button class="btn btn-success fw-semibold" id="btnPrint" type="button">
                <i class="bi bi-printer"></i> Print
              </button>
            </div>
    </div>
  </div>

  {{-- FILTERS --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body">

      <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="fw-semibold">
          Filter Payroll
          <span class="text-muted small ms-1">Choose scope and payroll period</span>
        </div>
        <button class="btn btn-sm btn-outline-secondary" id="btnReset" type="button">
          <i class="bi bi-arrow-counterclockwise"></i> Reset
        </button>
      </div>

      <div class="row g-3 align-items-end">

        {{-- Branch --}}
        <div class="col-md-3">
          <label class="form-label fw-semibold">Branch</label>
          <select class="form-select" id="filterBranch">
            <option value="">All Branch</option>
            <option value="Alicia Branch">Alicia Branch</option>
            <option value="Bambang Branch">Bambang Branch</option>
            <option value="Cabagan Branch">Cabagan Branch</option>
            <option value="Cabatuan Branch">Cabatuan Branch</option>
            <option value="Camalaniugan Branch">Camalaniugan Branch</option>
            <option value="Cauayan Branch">Cauayan Branch</option>
            <option value="Cordon Branch">Cordon Branch</option>
            <option value="Corporate Office">Corporate Office</option>
            <option value="Echague Branch">Echague Branch</option>
            <option value="Ilagan Branch">Ilagan Branch</option>
            <option value="Luna Branch Lite">Luna Branch Lite</option>
            <option value="Ramon Branch">Ramon Branch</option>
            <option value="Reina Mercedes Branch Lite">Reina Mercedes Branch Lite</option>
            <option value="Roxas Branch">Roxas Branch</option>
            <option value="San Manuel Branch">San Manuel Branch</option>
            <option value="San Mateo Branch">San Mateo Branch</option>
            <option value="Santiago Branch">Santiago Branch</option>
            <option value="Solano Branch">Solano Branch</option>
            <option value="Tuguegarao Branch">Tuguegarao Branch</option>
            <option value="Tumauini Branch">Tumauini Branch</option>
          </select>
        </div>

        {{-- Department --}}
        <div class="col-md-3">
          <label class="form-label fw-semibold">Department</label>
          <select class="form-select" id="filterDepartment">
            <option value="">All Department</option>
          </select>
        </div>

        {{-- Period --}}
        <div class="col-md-3">
          <label class="form-label fw-semibold">Payroll Period</label>
          <div class="d-flex gap-2">
            <select class="form-select" id="filterMonth">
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

            <select class="form-select" id="filterYear">
              <option value="2026">2026</option>
              <option value="2025">2025</option>
              <option value="2024">2024</option>
              <option value="2023">2023</option>
              <option value="2022">2022</option>
              <option value="2021">2021</option>
              <option value="2020">2020</option>
              <option value="2019">2019</option>
              <option value="2018">2018</option>
            </select>
          </div>
        </div>

        {{-- On Hold --}}
        <div class="col-md-3">
          <label class="form-label fw-semibold">Include On Hold</label>
          <div class="form-check form-switch mt-2">
            <input class="form-check-input" type="checkbox" id="filterOnHold">
            <label class="form-check-label" for="filterOnHold">Show on-hold payroll</label>
          </div>
        </div>

        {{-- Cutoff --}}
        <div class="col-md-3">
          <label class="form-label fw-semibold">Cutoff</label>
          <select class="form-select" id="filterCutoff">
            <option value="1">1st of the Month</option>
            <option value="15" selected>15th of the Month</option>
            <option value="30">30th of the Month</option>
          </select>
        </div>

      </div>
    </div>
  </div>

  {{-- TABLE --}}
  <div class="card shadow-sm">
    <div class="card-body">

      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-semibold mb-0">Payroll List</h6>
        <span class="text-muted small">Use search to find employees</span>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="payrollTable">
          <thead class="table-light">
            <tr>
              <th width="70">No.</th>
              <th width="120">ID</th>
              <th width="160">Acct #</th>
              <th>Name</th>
              <th width="170" class="text-end">Total Deduction</th>
              <th width="170" class="text-end">Total</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

      {{-- expense summary (bottom list like your screenshot) --}}
      <div class="expense-summary" id="expenseSummary" style="display:none;"></div>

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

  const table = $('#payrollTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    columnDefs: [
      { targets: [4,5], className:'text-end', render: d => money(d) }
    ],
    drawCallback: function(){
      // TOTAL row
      $('#payrollTable tbody tr.total-row').remove();

      const api = this.api();
      const sumDed = api.column(4,{page:'current'}).data().reduce((a,b)=>toNum(a)+toNum(b),0);
      const sumTot = api.column(5,{page:'current'}).data().reduce((a,b)=>toNum(a)+toNum(b),0);

      $(api.table().body()).append(`
        <tr class="total-row">
          <td></td>
          <td></td>
          <td></td>
          <td class="text-center">Total</td>
          <td class="text-end">${money(sumDed)}</td>
          <td class="text-end">${money(sumTot)}</td>
        </tr>
      `);
    }
  });

  loadPayroll();

  $('#btnView').on('click', loadPayroll);
  $('#btnPrint').on('click', () => window.print());
  $('#btnDownload').on('click', () => alert('Connect payroll export route here'));

  $('#btnReset').on('click', function () {
    $('#filterBranch').val('');
    $('#filterDepartment').val('');
    $('#filterMonth').val('01');
    $('#filterYear').val('2026');
    $('#filterCutoff').val('15');
    $('#filterOnHold').prop('checked', false);
    loadPayroll();
  });

  function loadPayroll() {
    ajaxRequest({
      method: 'GET',
      url: '/report/payroll/list', // ✅ change to your payroll route
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        cutoff: $('#filterCutoff').val(),
        on_hold: $('#filterOnHold').is(':checked') ? 1 : 0
      },
      successCallback: function (res) {
        renderTable(res.data || []);
        renderExpenseSummary(res.expenses || res.data?.expenses || []);
      },
      errorCallback: function(){
        renderTable([]);
        renderExpenseSummary([]);
      }
    });
  }

  function renderTable(rows) {
    table.clear();

    rows.forEach((row, i) => {
      const id = row.employee_id ?? row.id ?? '';
      const acct = row.acct_no ?? row.account_no ?? row.acct ?? '';
      const ded = toNum(row.total_deduction ?? row.deduction_total ?? 0);
      const tot = toNum(row.total ?? 0);

      table.row.add([
        i + 1,
        id,
        acct,
        row.employee_name ?? row.name ?? '',
        ded,
        tot
      ]);
    });

    table.draw();
  }

  // Bottom "EXPENSE - ..." list like screenshot
  function renderExpenseSummary(items){
    const $box = $('#expenseSummary');
    $box.empty();

    if(!items || !items.length){
      $box.hide();
      return;
    }

    items.forEach(x => {
      $box.append(`
        <div class="expense-row">
          <div class="label">${x.label ?? x.name ?? ''}</div>
          <div class="amount">${money(x.amount ?? 0)}</div>
        </div>
      `);
    });

    $box.show();
  }

});
</script>
@endpush
