@extends('layouts.app')

@section('title', 'Leave Credit Monthly')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match EMPLOYEE header/action sizing ===== */
  #leave_credit_monthly .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #lcmSearch{ height:38px; }

  /* stop DataTables wrapper from causing spill */
  #leave_credit_monthly .dataTables_wrapper,
  #leave_credit_monthly .dataTables_scroll,
  #leave_credit_monthly .dataTables_scrollBody{
    width: 100% !important;
  }

  /* important: allow OUR wrapper to handle scroll */
  #leave_credit_monthly .dataTables_scrollBody{
    overflow: visible !important;
  }

  /* table sizing */
  #leaveCreditMonthlyTable{
    width: 100% !important;
    margin: 0 !important;
  }
  #leaveCreditMonthlyTable th, #leaveCreditMonthlyTable td{
    white-space: nowrap;
    vertical-align: middle;
  }

  /* ===== Filters block inside the main card (Employee style) ===== */
  .lcm-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .lcm-filters .form-select,
  .lcm-filters .form-control{
    height:38px;
  }

  /* numeric columns right aligned */
  .lcm-num{ text-align:right; font-variant-numeric: tabular-nums; }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="leave_credit_monthly" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header (same structure as Payslip) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Leave Credit Monthly</h5>
        <small class="text-muted">Monthly leave credits • Vacation Leave / Sick Leave</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="lcmSearch" class="form-control form-control-sm"
               placeholder="Search..." style="width:280px;">

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnRefresh" type="button">
          <i class="bi bi-arrow-clockwise"></i> Refresh
        </button>

        {{-- Optional: Export button (same vibe as Payslip) --}}
        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- Filters (Payslip-style block inside card) -->
      <div class="lcm-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-6 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              {{-- If you already pass $departments, render here --}}
              @isset($departments)
                @foreach($departments as $department)
                  <option value="{{ $department->id }}">{{ $department->name }}</option>
                @endforeach
              @endisset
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

          <div class="col-lg-2 col-md-12">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="d-flex justify-content-lg-end">
              {{-- keep space for future toggles if needed --}}
            </div>
          </div>

        </div>
      </div>

      <!-- Table (same structure) -->
      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="leaveCreditMonthlyTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="90">No.</th>
                <th>Name</th>
                <th width="220" class="text-end">Vacation Leave</th>
                <th width="220" class="text-end">Sick Leave</th>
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

  const numFmt = (v) => toNum(v).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});

  const table = $('#leaveCreditMonthlyTable').DataTable({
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
      { targets: [2,3], className: 'text-end lcm-num', render: d => numFmt(d) }
    ]
  });

  // header search only
  $('#lcmSearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  // select2 (same config style as payslip)
  const select2Config = {
    width: 'resolve',
    dropdownAutoWidth: false
  };

  $('#filterDepartment').select2({
    ...select2Config,
    placeholder: 'All Department',
    allowClear: true
  });

  $('#filterMonth').select2({
    ...select2Config,
    minimumResultsForSearch: Infinity
  });

  $('#filterYear').select2({
    ...select2Config,
    minimumResultsForSearch: Infinity
  });

  // initial load
  loadMonthly();

  // reload on filter change
  $('#filterDepartment, #filterMonth, #filterYear').on('change', loadMonthly);

  // refresh button
  $('#btnRefresh').on('click', loadMonthly);

  // optional download (CSV/Excel)
  $('#btnDownload').on('click', function () {
    window.location = '/report/leave-credit/monthly/download?' + buildParams();
  });

  function buildParams(){
    return $.param({
      department_id: $('#filterDepartment').val(),
      month: $('#filterMonth').val(),
      year: $('#filterYear').val(),
    });
  }

  function loadMonthly(){
    ajaxRequest({
      method: 'GET',
      url: '/report/leave-credit/monthly/list',
      data: {
        department_id: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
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
        r.employee_name ?? r.name ?? '',
        toNum(r.vacation_leave ?? r.vl ?? 0),
        toNum(r.sick_leave ?? r.sl ?? 0),
      ]);
    });

    table.draw();
  }

});
</script>
@endpush