@extends('layouts.app')

@section('title', 'Leave Credit Summary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match EMPLOYEE header/action sizing ===== */
  #leave_credit_summary .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #lcsSearch{ height:38px; }

  /* stop DataTables wrapper from causing spill */
  #leave_credit_summary .dataTables_wrapper,
  #leave_credit_summary .dataTables_scroll,
  #leave_credit_summary .dataTables_scrollBody{
    width: 100% !important;
  }

  /* important: allow OUR wrapper to handle scroll */
  #leave_credit_summary .dataTables_scrollBody{
    overflow: visible !important;
  }

  /* table sizing */
  #leaveCreditSummaryTable{
    width: 100% !important;
    margin: 0 !important;
  }
  #leaveCreditSummaryTable th, #leaveCreditSummaryTable td{
    white-space: nowrap;
    vertical-align: middle;
  }

  /* ===== Filters block inside the main card (Employee style) ===== */
  .lcs-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .lcs-filters .form-select,
  .lcs-filters .form-control{
    height:38px;
  }

  /* numeric alignment */
  .lcs-num{ text-align:right; font-variant-numeric: tabular-nums; }

  /* optional: make multi-line th look neat */
  #leaveCreditSummaryTable thead th{
    vertical-align: bottom;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="leave_credit_summary" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header (same as Payslip) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Leave Credit Summary</h5>
        <small class="text-muted">Summary of leave credits by employee • Filterable • Export ready</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="lcsSearch" class="form-control form-control-sm"
               placeholder="Search..." style="width:280px;">

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnRefresh" type="button">
          <i class="bi bi-arrow-clockwise"></i> Refresh
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- Filters (Employee/Payslip style) -->
      <div class="lcs-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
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

          <div class="col-lg-4 col-md-6">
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

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-semibold mb-1">Year</label>
            @php $currentYear = now()->year; @endphp
            <select class="form-select" id="filterYear">
              @for($y = $currentYear; $y >= $currentYear - 10; $y--)
                <option value="{{ $y }}" {{ $y == $currentYear ? 'selected' : '' }}>{{ $y }}</option>
              @endfor
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Tip: Use the search box on the header to filter names fast.
            </div>
          </div>

        </div>
      </div>

      <!-- Table (Payslip structure) -->
      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="leaveCreditSummaryTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="320">Name</th>
                <th width="130" class="text-end">2025<br>Rem.<br>VL</th>
                <th width="130" class="text-end">2025<br>Rem.<br>SL</th>
                <th width="140" class="text-end">Monthly<br>VL</th>
                <th width="140" class="text-end">Monthly<br>SL</th>
                <th width="150" class="text-end">Annually</th>
                <th width="130" class="text-end">Total</th>
                <th width="130" class="text-end">Used<br>VL</th>
                <th width="130" class="text-end">Used<br>SL</th>
                <th width="140" class="text-end">Rem.<br>Leave</th>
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

  const numFmt = (v) =>
    toNum(v).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});

  const table = $('#leaveCreditSummaryTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false, // Payslip uses ordering false
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom:
      "<'dt-top row mb-2'l>" +
      "<'dt-scroll'rt>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
    columnDefs: [
      { targets: [2,3,4,5,6,7,8,9,10], className: 'text-end lcs-num', render: d => numFmt(d) },
      { targets: [0], className: 'text-start' },
      { targets: [1], className: 'text-start' },
    ],
    drawCallback: function () {
      // remove previous total row
      $('#leaveCreditSummaryTable tbody tr.total-row').remove();

      const api = this.api();

      // total only the "Total" column (index 7)
      const sumTotal = api.column(7,{page:'current'}).data()
        .reduce((a,b)=>toNum(a)+toNum(b),0);

      $(api.table().body()).append(`
        <tr class="total-row">
          <td></td>
          <td class="text-center fw-semibold">TOTAL</td>
          <td></td><td></td><td></td><td></td><td></td>
          <td class="text-end fw-semibold">${numFmt(sumTotal)}</td>
          <td></td><td></td><td></td>
        </tr>
      `);
    }
  });

  // header search only
  $('#lcsSearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  // Select2 (same config style as Payslip)
  const select2Config = { width: 'resolve', dropdownAutoWidth: false };

  $('#filterBranch').select2({
    ...select2Config,
    placeholder: 'All Branch',
    allowClear: true
  });

  $('#filterDepartment').select2({
    ...select2Config,
    placeholder: 'All Department',
    allowClear: true
  });

  $('#filterYear').select2({
    ...select2Config,
    minimumResultsForSearch: Infinity
  });

  // initial load
  loadSummary();

  // reload on filter change
  $('#filterBranch, #filterDepartment, #filterYear').on('change', loadSummary);

  // refresh button
  $('#btnRefresh').on('click', loadSummary);

  // optional download
  $('#btnDownload').on('click', function () {
    window.location = '/report/leave-credit/summary/download?' + buildParams();
  });

  function buildParams(){
    return $.param({
      branch_id: $('#filterBranch').val(),
      department_id: $('#filterDepartment').val(),
      year: $('#filterYear').val(),
    });
  }

  function loadSummary(){
    ajaxRequest({
      method: 'GET',
      url: '/report/leave-credit/summary/list',
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        year: $('#filterYear').val(),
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
        r.employee_name ?? '',
        toNum(r.prev_rem_vl ?? r.rem_vl_2025 ?? 0),
        toNum(r.prev_rem_sl ?? r.rem_sl_2025 ?? 0),
        toNum(r.monthly_vl ?? 0),
        toNum(r.monthly_sl ?? 0),
        toNum(r.annually ?? 0),
        toNum(r.total ?? 0),
        toNum(r.used_vl ?? 0),
        toNum(r.used_sl ?? 0),
        toNum(r.rem_leave ?? r.remaining_leave ?? 0),
      ]);
    });

    table.draw();
  }

});
</script>
@endpush