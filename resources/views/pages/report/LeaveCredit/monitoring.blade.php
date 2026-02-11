@extends('layouts.app')

@section('title', 'Leave Credit Monitoring')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
<div class="tab-pane fade show active" id="leave_credit_monitoring" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Leave Credit Monitoring</h4>
        <small class="text-muted">Monitoring of Leave Credits for the selected month</small>
      </div>
    </div>
  </div>

  {{-- FILTER BAR (top row like your screenshot: Branch / Department / Month / Year) --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body">
      <div class="row g-3 align-items-end">

        <div class="col-lg-3 col-md-6">
          <label class="form-label fw-semibold">Branch</label>
          <select class="form-select" id="filterBranch">
            <option value="">All Branch</option>
            {{-- fill options if you want --}}
          </select>
        </div>

        <div class="col-lg-3 col-md-6">
          <label class="form-label fw-semibold">Department</label>
          <select class="form-select" id="filterDepartment">
            <option value="">All Department</option>
            {{-- fill options if you want --}}
          </select>
        </div>

        <div class="col-lg-3 col-md-6">
          <label class="form-label fw-semibold">Month</label>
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

        <div class="col-lg-3 col-md-6">
          <label class="form-label fw-semibold">Year</label>
          <select class="form-select" id="filterYear">
            <option value="2026" selected>2026</option>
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
    </div>
  </div>

  {{-- TABS + TABLES --}}
  <div class="card shadow-sm">
    <div class="card-body">

      <ul class="nav nav-tabs mb-3" id="lcTabs" role="tablist">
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

        {{-- SICK LEAVE TAB --}}
        <div class="tab-pane fade" id="pane-sl" role="tabpanel">
          <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle w-100 lc-table" id="tblSL">
              <thead id="slHead"></thead>
              <tbody></tbody>
            </table>
          </div>
        </div>

        {{-- VACATION LEAVE TAB --}}
        <div class="tab-pane fade" id="pane-vl" role="tabpanel">
          <div class="table-responsive">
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

  // Build multi-row header for SL/VL tables like your screenshots
  function buildDailyHead(type){ // type = 'SL' or 'VL'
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

    // row2: day numbers + ST
    let row2 = `<tr>`;
    for(let d=1; d<=dn; d++){
      row2 += `<th class="lc-day">${d}</th>`;
    }
    row2 += `<th class="lc-day">ST</th>`;
    row2 += `</tr>`;

    // row3: (blank like screenshot - but keeps the grid consistent)
    let row3 = `<tr>`;
    for(let d=1; d<=dn; d++){
      row3 += `<th class="lc-day"></th>`;
    }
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
    scrollX: true
  });

  const dtSL = $('#tblSL').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    scrollX: true
  });

  const dtVL = $('#tblVL').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    scrollX: true
  });

  // ===== Reload when filters change =====
  $('#filterBranch, #filterDepartment, #filterMonth, #filterYear').on('change', function(){
    refreshTitles();
    loadAll();
  });

  // initial load
  loadAll();

  function loadAll(){
    loadSummary();
    loadDaily('SL');
    loadDaily('VL');
  }

  // ===== AJAX loaders (change URLs to your real routes) =====
  function loadSummary(){
    ajaxRequest({
      method: 'GET',
      url: '/report/leave-credit/monitoring/summary', // <-- change route
      data: {
        branch: $('#filterBranch').val(),
        department: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
      },
      successCallback: (res)=> renderSummary(res.data || []),
      errorCallback: ()=> renderSummary([])
    });
  }

  function loadDaily(type){ // SL or VL
    ajaxRequest({
      method: 'GET',
      url: (type === 'SL')
        ? '/report/leave-credit/monitoring/sick-leave'   // <-- change route
        : '/report/leave-credit/monitoring/vacation-leave', // <-- change route
      data: {
        branch: $('#filterBranch').val(),
        department: $('#filterDepartment').val(),
        month: $('#filterMonth').val(),
        year: $('#filterYear').val(),
      },
      successCallback: (res)=> renderDaily(type, res.data || []),
      errorCallback: ()=> renderDaily(type, [])
    });
  }

  // ===== Renderers =====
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
        '', // spacer column (keeps your grid like screenshot)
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

      // day 1..dn
      // expected keys: day_1 ... day_31 (or you can return array r.days)
      for(let d=1; d<=dn; d++){
        row.push((r[`day_${d}`] ?? '') );
      }

      // ST
      row.push((r.st ?? 0));

      // End incurred
      row.push((r.end_incurred ?? 0));

      dt.row.add(row);
    });

    dt.draw();
  }

});
</script>
@endpush
