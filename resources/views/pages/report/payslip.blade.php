@extends('layouts.app')

@section('title', 'Payslip')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

@endpush

@section('content')
<div class="tab-pane fade show active" id="payslip" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header (Employee-style) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Payslip</h5>
        <small class="text-muted">Period-based • Secure payroll • Export ready</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="payslipSearch" class="form-control form-control-sm"
               placeholder="Search..." style="width:280px;">

        <button class="btn btn-success btn-sm fw-semibold" id="btnPrintPage" type="button">
          <i class="bi bi-printer"></i> Print
        </button>

        <button class="btn btn-warning btn-sm fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- Filters (Employee-style block) -->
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

      <!-- Table (Employee structure: table-responsive + table-scroll) -->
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
                <th width="190" class="text-center">
                  <button class="btn btn-success btn-sm fw-semibold" id="btnPrintAll" type="button">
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

  // ✅ IMPORTANT:
  // scrollX:false so DataTables won't create its own scroll wrappers (breaks sticky header)
  const table = $('#payslipTable').DataTable({
    processing: true,
    paging: true,
    searching: true,     // keep searching working
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: "<'row mb-2'<'col-md-6'l><'col-md-6'>>" + "rt" + "<'row mt-2'<'col-md-5'i><'col-md-7'p>>",
    columnDefs: [
      { targets: [3,4,5,6,7], className: 'text-end', render: d => money(d) },
      { targets: 8, orderable: false, searchable: false }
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

  // ✅ header search only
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

  // print all
  $('#btnPrintAll').on('click', function(){
    window.open('/report/payslip/print-all?' + buildParams(), '_blank');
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
          <button class="btn btn-sm btn-success ps-action-btn"
                  onclick="printPayslip(${row.id ?? 0})">
            <i class="bi bi-printer"></i> Print
          </button>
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
