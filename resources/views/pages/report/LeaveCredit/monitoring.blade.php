@extends('layouts.app')

@section('title', 'Leave Credit Monitoring')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #lcmSearch{
    width:280px;
  }

  .lcm-tabs .nav-link{
    font-weight:600;
  }

  #leave_credit_monitoring .table-responsive .lc-table{
    width:100% !important;
    table-layout:auto !important;
    border-collapse:collapse !important;
    border-spacing:0 !important;
    margin:0 !important;
  }

  #leave_credit_monitoring .lc-table thead th{
    background:#f8fafc !important;
    font-size:12px;
    text-transform:uppercase;
    text-align:center;
    vertical-align:middle;
    white-space:nowrap;
  }

  #leave_credit_monitoring .lc-table tbody td{
    vertical-align:middle;
    white-space:nowrap;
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

  .lc-no{
    width:70px;
    min-width:70px;
    text-align:center;
  }

  .lc-name{
    min-width:250px;
    text-align:left !important;
  }

  .lc-narrow{
    min-width:110px;
    text-align:center;
  }

  .lc-day{
    min-width:42px;
    text-align:center;
  }

  #tblSummary_wrapper,
  #tblSL_wrapper,
  #tblVL_wrapper{
    width:100%;
  }

  #tblSL_wrapper .dataTables_scroll,
  #tblVL_wrapper .dataTables_scroll{
    width:100%;
  }

  #tblSL_wrapper .dataTables_scrollHeadInner,
  #tblVL_wrapper .dataTables_scrollHeadInner{
    width:max-content !important;
  }

  #tblSL_wrapper table,
  #tblVL_wrapper table{
    width:max-content !important;
    min-width:100%;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="leave_credit_monitoring" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Leave Credit Monitoring</h5>
        <small class="text-muted">Monitoring of Leave Credits for the selected month</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="lcmSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search...">

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnRefresh" type="button">
          <i class="bi bi-arrow-clockwise"></i> Refresh
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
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
                <option value="1">January</option>
                <option value="2">February</option>
                <option value="3">March</option>
                <option value="4">April</option>
                <option value="5">May</option>
                <option value="6">June</option>
                <option value="7">July</option>
                <option value="8">August</option>
                <option value="9">September</option>
                <option value="10">October</option>
                <option value="11">November</option>
                <option value="12">December</option>
              </select>

              @php $currentYear = now()->year; @endphp
              <select class="form-select" id="filterYear" style="min-width:120px;">
                @for($year = $currentYear; $year >= $currentYear - 15; $year--)
                  <option value="{{ $year }}" {{ $year == $currentYear ? 'selected' : '' }}>{{ $year }}</option>
                @endfor
              </select>
            </div>
          </div>

          <div class="col-lg-2 col-md-12"></div>

        </div>
      </div>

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

        <div class="tab-pane fade show active" id="pane-summary" role="tabpanel">
          <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle lc-table" id="tblSummary">
              <thead>
                <tr>
                  <th class="lc-no" rowspan="3">No.</th>
                  <th class="lc-name" rowspan="3">Name</th>
                  <th class="lc-title" colspan="8" id="summaryTitle">MONITORING OF LEAVE CREDITS</th>
                  <th class="lc-narrow" rowspan="3">Total<br>Accum<br>Leave<br>Credit</th>
                </tr>
                <tr>
                  <th colspan="4">Sick Leave</th>
                  <th colspan="4">Vacation Leave</th>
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
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>

        <div class="tab-pane fade" id="pane-sl" role="tabpanel">
          <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle lc-table" id="tblSL">
              <thead id="slHead"></thead>
              <tbody></tbody>
            </table>
          </div>
        </div>

        <div class="tab-pane fade" id="pane-vl" role="tabpanel">
          <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle lc-table" id="tblVL">
              <thead id="vlHead"></thead>
              <tbody></tbody>
            </table>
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
  const currentMonth = String(new Date().getMonth() + 1);
  $('#filterMonth').val(currentMonth);

  const monthName = (m) => ({
    '01':'January','02':'February','03':'March','04':'April','05':'May','06':'June',
    '07':'July','08':'August','09':'September','10':'October','11':'November','12':'December'
  })[String(m).padStart(2,'0')] || '';

  const daysInMonth = (month, year) => new Date(Number(year), Number(month), 0).getDate();

  const toNum = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };

  const fmt = (v) => toNum(v).toLocaleString(undefined, {
    minimumFractionDigits: 0,
    maximumFractionDigits: 3
  });

  const dtDom =
    "<'dt-top row mb-2'l>" +
    "<'dt-scroll'rt>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>";

  function buildDailyHead(type){
    const m = $('#filterMonth').val();
    const y = $('#filterYear').val();
    const dn = daysInMonth(m, y);

    let html = `
      <tr>
        <th class="lc-no" rowspan="2">No.</th>
        <th class="lc-name" rowspan="2">Name</th>
        <th class="lc-narrow" rowspan="2">Beg.<br>Incurred<br>${type}</th>
        <th class="lc-title" colspan="${dn + 1}">
          ${type === 'SL' ? 'SICK LEAVE' : 'VACATION LEAVE'}<br>
          <span class="lc-subtitle">FOR THE MONTH OF ${monthName(m).toUpperCase()}</span>
        </th>
        <th class="lc-narrow" rowspan="2">End<br>Incurred<br>${type}</th>
      </tr>
      <tr>
    `;

    for (let d = 1; d <= dn; d++) {
      html += `<th class="lc-day">${d}</th>`;
    }

    html += `<th class="lc-day">ST</th></tr>`;

    return html;
  }

  function refreshTitles(){
    const m = $('#filterMonth').val();

    $('#summaryTitle').text(`MONITORING OF LEAVE CREDITS FOR THE MONTH OF ${monthName(m).toUpperCase()}`);
    $('#slHead').html(buildDailyHead('SL'));
    $('#vlHead').html(buildDailyHead('VL'));
  }

  function initSummaryTable(){
    if ($.fn.DataTable.isDataTable('#tblSummary')) {
      $('#tblSummary').DataTable().destroy();
    }

    return $('#tblSummary').DataTable({
      paging: true,
      searching: true,
      ordering: false,
      lengthChange: true,
      autoWidth: false,
      responsive: false,
      scrollX: false,
      dom: dtDom,
      destroy: true
    });
  }

  function initDailyTable(selector){
    if ($.fn.DataTable.isDataTable(selector)) {
      $(selector).DataTable().destroy();
    }

    return $(selector).DataTable({
      paging: true,
      searching: true,
      ordering: false,
      lengthChange: true,
      autoWidth: false,
      responsive: false,
      scrollX: true,
      dom: dtDom,
      destroy: true
    });
  }

  refreshTitles();

  let dtSummary = initSummaryTable();
  let dtSL = initDailyTable('#tblSL');
  let dtVL = initDailyTable('#tblVL');

  function rebuildDailyTables(){
    refreshTitles();
    dtSL = initDailyTable('#tblSL');
    dtVL = initDailyTable('#tblVL');
  }

  function activeTable(){
    const id = document.querySelector('#lcTabs .nav-link.active')?.id;
    if (id === 'tab-sl') return dtSL;
    if (id === 'tab-vl') return dtVL;
    return dtSummary;
  }

  $('#lcmSearch').on('keyup', function(){
    activeTable().search(this.value).draw();
  });

  $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function(){
    $.fn.dataTable.tables({ visible: true, api: true }).columns.adjust();
    activeTable().search($('#lcmSearch').val()).draw();
  });

  const s2 = { width:'resolve', dropdownAutoWidth:false };
  if ($.fn.select2) {
    $('#filterBranch').select2({ ...s2, placeholder:'All Branch', allowClear:true });
    $('#filterDepartment').select2({ ...s2, placeholder:'All Department', allowClear:true });
    $('#filterMonth').select2({ ...s2, minimumResultsForSearch: Infinity });
    $('#filterYear').select2({ ...s2, minimumResultsForSearch: Infinity });
  }

  $('#filterBranch, #filterDepartment, #filterMonth, #filterYear').on('change', function(){
    rebuildDailyTables();
    loadAll();
  });

  $('#btnRefresh').on('click', function(){
    loadAll();
  });

  $('#btnDownload').on('click', function(){
    const activeId = document.querySelector('#lcTabs .nav-link.active')?.id;
    let tab = 'summary';

    if (activeId === 'tab-sl') tab = 'sl';
    if (activeId === 'tab-vl') tab = 'vl';

    window.location = `{{ route('report.LeaveCredit.monitoring.download') }}?` + $.param({
      branch_id: $('#filterBranch').val(),
      department_id: $('#filterDepartment').val(),
      month: $('#filterMonth').val(),
      year: $('#filterYear').val(),
      tab: tab
    });
  });

  function loadAll(){
    loadSummary();
    loadDaily('SL');
    loadDaily('VL');
  }

  function loadSummary(){
    ajaxRequest({
      method: 'GET',
      url: `{{ route('report.LeaveCredit.monitoring.summary') }}`,
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val()
      },
      successCallback: function(res){
        renderSummary(res.data || []);
      },
      errorCallback: function(xhr){
        console.error('summary error', xhr?.responseJSON || xhr);
        renderSummary([]);
      }
    });
  }

  function loadDaily(type){
    ajaxRequest({
      method: 'GET',
      url: type === 'SL'
        ? `{{ route('report.LeaveCredit.monitoring.sick') }}`
        : `{{ route('report.LeaveCredit.monitoring.vacation') }}`,
      data: {
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val()
      },
      successCallback: function(res){
        renderDaily(type, res.data || []);
      },
      errorCallback: function(xhr){
        console.error(type + ' error', xhr?.responseJSON || xhr);
        renderDaily(type, []);
      }
    });
  }

  function renderSummary(rows){
    dtSummary.clear();

    rows.forEach((r, i) => {
      dtSummary.row.add([
        i + 1,
        r.employee_name ?? '',
        fmt(r.sl_monthly ?? 0),
        fmt(r.sl_earned ?? 0),
        fmt(r.sl_incurred ?? 0),
        fmt(r.sl_accum ?? 0),
        fmt(r.vl_monthly ?? 0),
        fmt(r.vl_earned ?? 0),
        fmt(r.vl_incurred ?? 0),
        fmt(r.vl_accum ?? 0),
        fmt(r.total_accum ?? 0)
      ]);
    });

    dtSummary.draw(false);
  }

  function renderDaily(type, rows){
    const dt = type === 'SL' ? dtSL : dtVL;
    const dn = daysInMonth($('#filterMonth').val(), $('#filterYear').val());

    dt.clear();

    rows.forEach((r, i) => {
      const row = [
        i + 1,
        r.employee_name ?? '',
        fmt(r.beg_incurred ?? 0)
      ];

      for (let d = 1; d <= dn; d++) {
        row.push(r[`day_${d}`] ?? '');
      }

      row.push(fmt(r.st ?? 0));
      row.push(fmt(r.end_incurred ?? 0));

      dt.row.add(row);
    });

    dt.draw(false);
    dt.columns.adjust();
  }

  loadAll();
});
</script>
@endpush