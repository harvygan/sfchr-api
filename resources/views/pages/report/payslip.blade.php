@extends('layouts.app')

@section('title', 'Payslip')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match EMPLOYEE header/action sizing ===== */
  #payslip .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #payslipSearch{ height:38px; }

  .ps-action-btn{
    height:34px;
    padding:0 12px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:6px;
  }

  /* stop DataTables wrapper from causing spill */
  #payslip .dataTables_wrapper,
  #payslip .dataTables_scroll,
  #payslip .dataTables_scrollBody{
    width: 100% !important;
  }

  /* important: allow OUR wrapper to handle scroll */
  #payslip .dataTables_scrollBody{
    overflow: visible !important;
  }

  /* table sizing */
  #payslipTable{
    width: 100% !important;
    margin: 0 !important;
  }
  #payslipTable th, #payslipTable td{
    white-space: nowrap;
    vertical-align: middle;
  }

  /* ===== Filters block inside the main card (Employee style) ===== */
  .ps-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .ps-filters .form-select,
  .ps-filters .form-control{
    height:38px;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="payslip" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header (same as Employee) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Payslip</h5>
        <small class="text-muted">Period-based • Secure payroll • Export ready</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="payslipSearch" class="form-control form-control-sm"
               placeholder="Search..." style="width:280px;">

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrintPage" type="button">
          <i class="bi bi-printer"></i> Print All
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- Filters (Employee-style) -->
      <div class="ps-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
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

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">On Hold</label>
            <div class="form-check form-switch mt-2">
              <input class="form-check-input" type="checkbox" id="filterOnHold">
              <label class="form-check-label" for="filterOnHold">Include</label>
            </div>
          </div>

        </div>
      </div>

      <!-- Table (Employee structure) -->
      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="payslipTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="180">Acct #</th>
                <th width="320">Name</th>
                <th width="150" class="text-end">Salary</th>
                <th width="150" class="text-end">Overtime</th>
                <th width="150" class="text-end">Benefits</th>
                <th width="160" class="text-end">Deduction</th>
                <th width="150" class="text-end">Total</th>
                <th width="120" class="text-center">Action</th>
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

  const table = $('#payslipTable').DataTable({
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
      { targets: [3,4,5,6,7], className: 'text-end', render: d => money(d) },
      { targets: 8, orderable: false, searchable: false, className: 'text-center' }
    ],
    drawCallback: function () {
      $('#payslipTable tbody tr.total-row').remove();

      const api = this.api();
      const sum = api.column(7,{page:'current'}).data()
        .reduce((a,b)=>toNum(a)+toNum(b),0);

      $(api.table().body()).append(`
        <tr class="total-row">
          <td></td>
          <td></td>
          <td class="text-center">TOTAL</td>
          <td></td>
          <td></td>
          <td></td>
          <td></td>
          <td class="text-end">${money(sum)}</td>
          <td></td>
        </tr>
      `);
    }
  });

  // header search only
  $('#payslipSearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  // initial load
  loadPayslips();

  // prints the LIST view
  $('#btnPrintPage').on('click', () => window.print());

  // download CSV
  $('#btnDownload').on('click', function () {
    window.location = '/report/payslip/download?' + buildParams();
  });
  
  // ===============================
// ✅ Select2 for Payslip Filters
// (Branch/Dept/Month/Year only)
// ===============================
const select2Config = {
  width: 'resolve',
  dropdownAutoWidth: false
};

// Branch (optional)
$('#filterBranch').select2({
  ...select2Config,
  placeholder: 'All Branch',
  allowClear: true
});

// Department (optional)
$('#filterDepartment').select2({
  ...select2Config,
  placeholder: 'All Department',
  allowClear: true
});

// Month (required) - hide search
$('#filterMonth').select2({
  ...select2Config,
  minimumResultsForSearch: Infinity
});

// Year (required) - hide search
$('#filterYear').select2({
  ...select2Config,
  minimumResultsForSearch: Infinity
});
  // reload on filter change
  $('#filterBranch, #filterDepartment, #filterMonth, #filterYear, #filterOnHold')
    .on('change', loadPayslips);

  function buildParams(){
    return $.param({
      branch_id: $('#filterBranch').val(),
      department_id: $('#filterDepartment').val(),
      month: $('#filterMonth').val(),
      year: $('#filterYear').val(),
      on_hold: $('#filterOnHold').is(':checked') ? 1 : 0
    });
  }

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
      const acct = row.acct_no ?? 'N/A';
      const name = row.employee_name ?? 'Unknown';

      table.row.add([
        i + 1,
        acct,
        name,
        toNum(row.salary),
        toNum(row.overtime),
        toNum(row.benefits),
        toNum(row.deduction),
        toNum(row.total),
        `
          <div class="d-flex justify-content-center">
            <button class="btn btn-sm btn-success ps-action-btn"
                    onclick="printPayslip(${row.id ?? 0})">
              <i class="bi bi-printer"></i> Print
            </button>
          </div>
        `
      ]);
    });

    table.draw();
  }

});

// print one
function printPayslip(id){
  const params = $.param({
    branch_id: $('#filterBranch').val(),
    department_id: $('#filterDepartment').val(),
    month: $('#filterMonth').val(),
    year: $('#filterYear').val(),
    on_hold: $('#filterOnHold').is(':checked') ? 1 : 0
  });

  window.open(`/report/payslip/print/${id}?${params}`, '_blank');
}
</script>
@endpush