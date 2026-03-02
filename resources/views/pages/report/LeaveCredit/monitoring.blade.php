@extends('layouts.app')

@section('title', 'Leave Credit Monitoring')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match EMPLOYEE header/action sizing (Monthly style) ===== */
  #leave_credit_monitoring .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #lcmSearch{ height:38px; }

  /* stop DataTables wrapper from causing spill */
  #leave_credit_monitoring .dataTables_wrapper,
  #leave_credit_monitoring .dataTables_scroll,
  #leave_credit_monitoring .dataTables_scrollBody{
    width: 100% !important;
  }

  /* important: allow OUR wrapper to handle scroll */
  #leave_credit_monitoring .dataTables_scrollBody{
    overflow: visible !important;
  }

  /* table sizing */
  #tblSummary, #tblSL, #tblVL{
    width: 100% !important;
    margin: 0 !important;
  }
  #tblSummary th, #tblSummary td,
  #tblSL th, #tblSL td,
  #tblVL th, #tblVL td{
    white-space: nowrap;
    vertical-align: middle;
  }

  /* ===== Filters block inside the main card (Monthly style) ===== */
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

  /* Tabs (simple, clean) */
  .lcm-tabs .nav-link{ font-weight: 600; }

  /* Monitoring header table look (keep bordered) */
  .lc-table thead th{
    background:#f8fafc;
    font-size:12px;
    text-transform:uppercase;
  }
  .lc-title{
    text-align:center;
    font-weight:800;
    letter-spacing:.3px;
  }
  .lc-subtitle{
    font-weight:700;
    font-size:11px;
    color:#334155;
  }
  .lc-no{ width:70px; text-align:center; }
  .lc-name{ min-width:260px; }
  .lc-narrow{ width:120px; text-align:center; }
  .lc-day{ width:46px; text-align:center; }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="leave_credit_monitoring" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header (EXACT Monthly structure) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Leave Credit Monitoring</h5>
        <small class="text-muted">Monitoring of Leave Credits for the selected month</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="lcmSearch" class="form-control form-control-sm"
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

      <!-- Filters (EXACT Monthly filters block style) -->
      <div class="lcm-filters">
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

          <div class="col-lg-3 col-md-6">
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
              {{-- keep space like Monthly --}}
            </div>
          </div>

        </div>
      </div>

      <!-- Tabs (tables only, still inside the same card body) -->
      <ul class="nav nav-tabs lcm-tabs mb-3" id="lcTabs" role="tablist">
        <li class="nav-item" role="presentation">
          <button class="nav-link active" id="tab-summary" data-bs-toggle="tab" data-bs-target="#pane-summary" type="button" role="tab">
            Summary
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link" id="tab-sl" data-bs-toggle="tab" data-bs-target="#pane-sl" type="button" role="tab">
            Sick Leave
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link" id="tab-vl" data-bs-toggle="tab" data-bs-target="#pane-vl" type="button" role="tab">
            Vacation Leave
          </button>
        </li>
      </ul>

      <div class="tab-content">

        {{-- SUMMARY TAB --}}
        <div class="tab-pane fade show active" id="pane-summary" role="tabpanel">
          <div class="table-responsive">
            <div class="table-scroll">
              <table class="table table-bordered table-hover align-middle w-100 lc-table" id="tblSummary">
                <thead>
                  <tr>
                    <th class="lc-no" rowspan="3">No.</th>
                    <th class="lc-name" rowspan="3">Name</th>
                    <th class="lc-title" colspan="9" id="summaryTitle">
                      MONITORING OF LEAVE CREDITS FOR THE MONTH OF FEBRUARY
                    </th>
                    <th class="lc-narrow" rowspan="3">Total<br>Accum<br>Leave<br>Credit</th>
                  </tr>
                  <tr>
                    <th colspan="4">SICK LEAVE</th>
                    <th colspan="4">VACATION LEAVE</th>
                    <th rowspan="2" class="lc-narrow"> </th>
                  </tr>
                  <tr>
                    <th class="lc-narrow">Monthly<br>Leave<br>Credit</th>
                    <th class="lc-narrow">Earned<br>Leave<br>Credit</th>
                    <th class="lc-narrow">Incurred<br>SL</th>
                    <th class="lc-narrow">Accum.<br>SLC</th>

                    <th class="lc-narrow">Monthly<br>Leave<br>Credit</th>
                    <th class="lc-narrow">Earned<br>Leave<br>Credit</th>
                    <th class="lc-narrow">Incurred<br>VL</th>
                    <th class="lc-narrow">Accum.<br>VLC</th>

                    <th class="lc-narrow"> </th>
                  </tr>
                </thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
        </div>

        {{-- SICK LEAVE TAB --}}
        <div class="tab-pane fade" id="pane-sl" role="tabpanel">
          <div class="table-responsive">
            <div class="table-scroll">
              <table class="table table-bordered table-hover align-middle w-100 lc-table" id="tblSL">
                <thead id="slHead"></thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
        </div>

        {{-- VACATION LEAVE TAB --}}
        <div class="tab-pane fade" id="pane-vl" role="tabpanel">
          <div class="table-responsive">
            <div class="table-scroll">
              <table class="table table-bordered table-hover align-middle w-100 lc-table" id="tblVL">
                <thead id="vlHead"></thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
        </div>

      </div>

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  // ===== Helpers =====
  const monthName = (m) => ({
    '01':'January','02':'February','03':'March','04':'April','05':'May','06':'June',
    '07':'July','08':'August','09':'September','10':'October','11':'November','12':'December'
  })[String(m).padStart(2,'0')] || '';

  const daysInMonth = (month, year) => {
    month = Number(month);
    year = Number(year);
    if(!month || !year) return 31;
    return new Date(year, month, 0).getDate();
  };
  
  // ===== Select2 Script =====
const s2 = { 
  width: 'resolve', 
  dropdownAutoWidth: false 
};

if ($.fn.select2) {

  // Branch (search enabled)
  $('#filterBranch').select2({
    ...s2,
    placeholder: 'All Branch',
    allowClear: true
  });

  // Department (search enabled)
  $('#filterDepartment').select2({
    ...s2,
    placeholder: 'All Department',
    allowClear: true
  });

  // Month (no search box)
  $('#filterMonth').select2({
    ...s2,
    minimumResultsForSearch: Infinity
  });

  // Year (no search box)
  $('#filterYear').select2({
    ...s2,
    minimumResultsForSearch: Infinity
  });

} else {
  console.warn('Select2 is not loaded. Make sure Select2 JS & CSS are included in layouts.app');
}

  // Monthly-style DT dom
  const dtDom =
    "<'dt-top row mb-2'l>" +
    "<'dt-scroll'rt>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>";

  // Build multi-row header for SL/VL tables
  function buildDailyHead(type){
    const m = $('#filterMonth').val();
    const y = $('#filterYear').val();
    const dn = daysInMonth(m,y);

    let row1 = `
      <tr>
        <th class="lc-no" rowspan="3">No.</th>
        <th class="lc-name" rowspan="3">Name</th>
        <th class="lc-narrow" rowspan="3">Beg.<br>Incurred<br>${type}</th>
        <th class="lc-title" colspan="${dn + 1}">
          ${type === 'SL' ? 'SICK LEAVE' : 'VACATION LEAVE'}<br>
          <span class="lc-subtitle">FOR THE MONTH OF ${monthName(m).toUpperCase()}</span>
        </th>
        <th class="lc-narrow" rowspan="3">End<br>Incurred<br>${type}</th>
      </tr>
    `;

    let row2 = `<tr>`;
    for(let d=1; d<=dn; d++) row2 += `<th class="lc-day">${d}</th>`;
    row2 += `<th class="lc-day">ST</th>`;
    row2 += `</tr>`;

    let row3 = `<tr>`;
    for(let d=1; d<=dn; d++) row3 += `<th class="lc-day"></th>`;
    row3 += `<th class="lc-day"></th>`;
    row3 += `</tr>`;

    return row1 + row2 + row3;
  }

  function refreshTitles(){
    const m = $('#filterMonth').val();
    $('#summaryTitle').text(`MONITORING OF LEAVE CREDITS FOR THE MONTH OF ${monthName(m).toUpperCase()}`);
    $('#slHead').html(buildDailyHead('SL'));
    $('#vlHead').html(buildDailyHead('VL'));
  }

  // ===== DataTables init =====
  refreshTitles();

  const dtSummary = $('#tblSummary').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: dtDom
  });

  const dtSL = $('#tblSL').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: dtDom
  });

  const dtVL = $('#tblVL').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: dtDom
  });

  // ===== Header search should filter ACTIVE tab table =====
  function activeKey(){
    const id = document.querySelector('#lcTabs .nav-link.active')?.id;
    if(id === 'tab-sl') return 'sl';
    if(id === 'tab-vl') return 'vl';
    return 'summary';
  }
  function activeTable(){
    const k = activeKey();
    if(k === 'sl') return dtSL;
    if(k === 'vl') return dtVL;
    return dtSummary;
  }

  $('#lcmSearch').on('keyup', function(){
    activeTable().search(this.value).draw();
  });

  $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function(){
    const q = $('#lcmSearch').val();
    activeTable().search(q).draw();
  });

  // ===== Select2 (same as Monthly) =====
  const select2Config = { width: 'resolve', dropdownAutoWidth: false };

  // If select2 isn't loaded, fail silently (prevents JS stop)
  if($.fn.select2){
    $('#filterBranch').select2({ ...select2Config, placeholder:'All Branch', allowClear:true });
    $('#filterDepartment').select2({ ...select2Config, placeholder:'All Department', allowClear:true });
    $('#filterMonth').select2({ ...select2Config, minimumResultsForSearch: Infinity });
    $('#filterYear').select2({ ...select2Config, minimumResultsForSearch: Infinity });
  } else {
    console.warn('Select2 is not loaded. Add Select2 JS/CSS in layouts.app.');
  }

  // ===== Reload when filters change =====
  $('#filterBranch, #filterDepartment, #filterMonth, #filterYear').on('change', function(){
    refreshTitles();
    loadAll();
  });

  // Refresh button
  $('#btnRefresh').on('click', loadAll);

  // Download button (adjust route)
  $('#btnDownload').on('click', function(){
    window.location = '/report/leave-credit/monitoring/download?' + $.param({
      branch_id: $('#filterBranch').val(),
      department_id: $('#filterDepartment').val(),
      month: $('#filterMonth').val(),
      year: $('#filterYear').val(),
      tab: activeKey()
    });
  });

  // initial load
  loadAll();

  function loadAll(){
    loadSummary();
    loadDaily('SL');
    loadDaily('VL');
  }

  function loadSummary(){
    ajaxRequest({
      method: 'GET',
      url: '/report/leave-credit/monitoring/summary',
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val()
      },
      successCallback: (res)=> renderSummary(res.data || []),
      errorCallback: ()=> renderSummary([])
    });
  }

  function loadDaily(type){
    ajaxRequest({
      method: 'GET',
      url: (type === 'SL')
        ? '/report/leave-credit/monitoring/sick-leave'
        : '/report/leave-credit/monitoring/vacation-leave',
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val()
      },
      successCallback: (res)=> renderDaily(type, res.data || []),
      errorCallback: ()=> renderDaily(type, [])
    });
  }

  function renderSummary(rows){
    dtSummary.clear();
    rows.forEach((r, i) => {
      dtSummary.row.add([
        i + 1,
        r.employee_name ?? '',
        r.sl_monthly ?? 0,
        r.sl_earned ?? 0,
        r.sl_incurred ?? 0,
        r.sl_accum ?? 0,
        r.vl_monthly ?? 0,
        r.vl_earned ?? 0,
        r.vl_incurred ?? 0,
        r.vl_accum ?? 0,
        '',
        r.total_accum ?? 0
      ]);
    });
    dtSummary.draw();
  }

  function renderDaily(type, rows){
    const m = $('#filterMonth').val();
    const y = $('#filterYear').val();
    const dn = daysInMonth(m,y);

    const dt = (type === 'SL') ? dtSL : dtVL;
    dt.clear();

    rows.forEach((r, i) => {
      const row = [];
      row.push(i + 1);
      row.push(r.employee_name ?? '');
      row.push(r.beg_incurred ?? 0);

      for(let d=1; d<=dn; d++){
        row.push((r[`day_${d}`] ?? (Array.isArray(r.days) ? (r.days[d-1] ?? '') : '')));
      }

      row.push((r.st ?? 0));
      row.push((r.end_incurred ?? 0));

      dt.row.add(row);
    });

    dt.draw();
  }

});
</script>
@endpush