@extends('layouts.app')

@section('title', 'Payslip')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/payslip.css') }}">
<style>
  /* TOTAL row style */
  #payslipTable tbody tr.total-row td{
    font-weight: 800;
    background: #fafafa;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="payslip" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Payslip</h4>
        <small class="text-muted">
          Period-based • Secure payroll • Export ready
        </small>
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

  {{-- FILTERS--}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body">

      <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="fw-semibold">
          Filter Payslips
          <span class="text-muted small ms-1">Choose scope and payroll period</span>
        </div>
        <button class="btn btn-sm btn-outline-secondary" id="btnReset">
          <i class="bi bi-arrow-counterclockwise"></i> Reset
        </button>
      </div>

      <div class="row g-3 align-items-end">

        <div class="col-md-3">
          <label class="form-label fw-semibold">Branch</label>
          <select class="form-select" id="filterBranch">
            <option value="">All Branch</option>
            <option>Alicia Branch</option>
            <option>Bambang Branch</option>
            <option>Cabagan Branch</option>
            <option>Cabatuan Branch</option>
            <option>Camalaniugan Branch</option>
            <option>Cauayan Branch</option>
            <option>Cordon Branch</option>
            <option>Corporate Office</option>
            <option>Echague Branch</option>
            <option>Ilagan Branch</option>
            <option>Luna Branch Lite</option>
            <option>Ramon Branch</option>
            <option>Reina Mercedes Branch Lite</option>
            <option>Roxas Branch</option>
            <option>San Manuel Branch</option>
            <option>San Mateo Branch</option>
            <option>Santiago Branch</option>
            <option>Solano Branch</option>
            <option>Tuguegarao Branch</option>
            <option>Tumauini Branch</option>
          </select>
        </div>

        <div class="col-md-3">
          <label class="form-label fw-semibold">Department</label>
          <select class="form-select" id="filterDepartment">
            <option value="">All Department</option>
          </select>
        </div>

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
              <option>2026</option>
              <option>2025</option>
              <option>2024</option>
              <option>2023</option>
              <option>2022</option>
              <option>2021</option>
              <option>2020</option>
              <option>2019</option>
              <option>2018</option>
            </select>
          </div>
        </div>

        <div class="col-md-3">
          <label class="form-label fw-semibold">Include On Hold</label>
          <div class="form-check form-switch mt-2">
            <input class="form-check-input" type="checkbox" id="filterOnHold">
            <label class="form-check-label" for="filterOnHold">
              Show on-hold payslips
            </label>
          </div>
        </div>

      </div>
    </div>
  </div>

  {{-- TABLE --}}
  <div class="card shadow-sm">
    <div class="card-body">

      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-semibold mb-0">Payslip List</h6>
        <span class="text-muted small">Use search to find employees</span>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="payslipTable">
          <thead class="table-light">
            <tr>
              <th width="70">No.</th>
              <th width="220">Acct #</th>
              <th>Name</th>
              <th width="160" class="text-end">Total</th>
              <th width="170" class="text-center">
              <button class="btn btn-success fw-semibold" id="btnPrint" type="button">
                <i class="bi bi-printer"></i> Print All
              </button>
              </th>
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

  const money = (v) =>
    toNum(v).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});

  const table = $('#payslipTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    columnDefs: [
      { targets: 3, className: 'text-end', render: d => money(d) },
      { targets: 4, orderable: false, searchable: false }
    ],
    drawCallback: function () {
      $('#payslipTable tbody tr.total-row').remove();

      const api = this.api();
      const sum = api.column(3,{page:'current'}).data()
        .reduce((a,b)=>toNum(a)+toNum(b),0);

      $(api.table().body()).append(`
        <tr class="total-row">
          <td></td>
          <td></td>
          <td class="text-center">TOTAL</td>
          <td class="text-end">${money(sum)}</td>
          <td></td>
        </tr>
      `);
    }
  });

  loadPayslips();

  $('#btnView').on('click', loadPayslips);
  $('#btnPrint').on('click', () => window.print());
  $('#btnDownload').on('click', () => alert('Connect export route'));
  $('#btnPrintAll').on('click', () => alert('Connect Print All logic'));

  $('#btnReset').on('click', function () {
    $('#filterBranch').val('');
    $('#filterDepartment').val('');
    $('#filterMonth').val('01');
    $('#filterYear').val('2026');
    $('#filterOnHold').prop('checked', false);
    loadPayslips();
  });

  function loadPayslips() {
    ajaxRequest({
      method: 'GET',
      url: '/report/payslip/list',
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
        on_hold: $('#filterOnHold').is(':checked') ? 1 : 0
      },
      successCallback: function (res) {
        renderTable(res.data || []);
      },
      errorCallback: function () {
        renderTable([]);
      }
    });
  }

  function renderTable(rows) {
    table.clear();

    rows.forEach((row, i) => {
      const acct = row.acct_no ?? row.account_no ?? row.id_number ?? '';
      const total = toNum(row.total);

      table.row.add([
        i + 1,
        acct,
        row.employee_name ?? '',
        total,
        `
          <button class="btn btn-sm btn-outline-primary me-1" onclick="viewPayslip(${row.id})">
            <i class="bi bi-eye"></i>
          </button>
          <button class="btn btn-sm btn-outline-secondary" onclick="printPayslip(${row.id})">
            <i class="bi bi-printer"></i>
          </button>
        `
      ]);
    });

    table.draw();
  }

});

function viewPayslip(id){
  console.log('view', id);
}
function printPayslip(id){
  console.log('print', id);
}
</script>
@endpush
