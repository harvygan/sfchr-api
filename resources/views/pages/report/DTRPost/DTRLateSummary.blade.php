@extends('layouts.app')

@section('title', 'DTR Late Records')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match EMPLOYEE header/action sizing ===== */
  #dtr_late_records .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  /* Prevent wrapper spill */
  #dtr_late_records .dataTables_wrapper{ width:100% !important; }

  /* ❌ REMOVE this (it hides your table when DataTables wraps) */
  /* #dtr_late_records .dataTables_scroll,
     #dtr_late_records .dataTables_scrollBody{ display:none !important; } */

  /* table sizing */
  #lateTable{
    width:100% !important;
    margin:0 !important;
  }
  #lateTable th, #lateTable td{
    white-space: nowrap;
    vertical-align: middle;
  }

  /* ===== Filters block ===== */
  .late-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .late-filters .form-select,
  .late-filters .form-control{
    height:38px;
  }

  /* ===== Employee-like scroll container ===== */
  #dtr_late_records .table-responsive{
    display:flex;
    flex-direction:column;
    min-height:0;
  }
  #dtr_late_records .table-scroll{
    flex: 1 1 auto;
    min-height: 0;
    max-height: 70vh;
    overflow: auto;          /* ✅ both X and Y */
    border-radius: 10px;
    border: 1px solid rgba(15,23,42,.08);
  }

  /* sticky header */
  #lateTable thead th{
    position: sticky;
    top: 0;
    z-index: 5;
    background: #f8fafc;
  }

  /* sticky left columns */
  #lateTable th.sticky-left,
  #lateTable td.sticky-left{
    position: sticky;
    left: 0;
    z-index: 6;
    background: #fff;
  }
  #lateTable th.sticky-left-2,
  #lateTable td.sticky-left-2{
    position: sticky;
    left: 70px; /* No. column width */
    z-index: 6;
    background: #fff;
  }

  /* header sticky cells above body sticky cells */
  #lateTable thead .sticky-left,
  #lateTable thead .sticky-left-2{
    z-index: 8;
    background: #f1f5f9;
  }

  /* tiny AM/PM cells */
  #lateTable th.mini{
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: .03em;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="dtr_late_records" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">DTR Late Records</h5>
        <small class="text-muted">Late / Undertime record per employee</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <button class="btn btn-primary btn-sm px-3" id="btnView" type="button">
          <i class="bi bi-arrow-repeat"></i> View
        </button>

        <button class="btn btn-warning btn-sm px-3 fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- Filters -->
      <div class="late-filters">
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

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-4">
            <label class="form-label fw-semibold mb-1">Month</label>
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
          </div>

          <div class="col-lg-1 col-md-2">
            <label class="form-label fw-semibold mb-1">Year</label>
            @php $currentYear = now()->year; @endphp
            <select class="form-select" id="filterYear" name="year">
              @for($year = $currentYear; $year >= $currentYear - 10; $year--)
                <option value="{{ $year }}">{{ $year }}</option>
              @endfor
            </select>
          </div>

        </div>
      </div>

      <!-- Table -->
      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-bordered align-middle mb-0 w-100" id="lateTable">
            <thead class="table-light" id="lateThead"></thead>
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
$(document).ready(function(){

  function daysInMonth(year, month){ // month: 1..12
    return new Date(year, month, 0).getDate();
  }

  function monthName(mm){
    const names = ["JANUARY","FEBRUARY","MARCH","APRIL","MAY","JUNE","JULY","AUGUST","SEPTEMBER","OCTOBER","NOVEMBER","DECEMBER"];
    return names[(Number(mm)||1)-1] || "";
  }
  
  // ===== Select2 Initialization =====
const s2 = {
  width: 'resolve',
  dropdownAutoWidth: false
};

if ($.fn.select2) {

  // Branch
  $('#filterBranch').select2({
    ...s2,
    placeholder: 'All Branch',
    allowClear: true
  });

  // Department
  $('#filterDepartment').select2({
    ...s2,
    placeholder: 'All Department',
    allowClear: true
  });

  // Month (no search box needed)
  $('#filterMonth').select2({
    ...s2,
    minimumResultsForSearch: Infinity
  });

  // Year (no search box needed)
  $('#filterYear').select2({
    ...s2,
    minimumResultsForSearch: Infinity
  });

}

  function buildHeader(){
    const mm = $('#filterMonth').val();
    const yy = Number($('#filterYear').val());
    if(!mm || !yy) return;

    const dmax = daysInMonth(yy, Number(mm));

    let row1 = `
      <tr>
        <th class="sticky-left" rowspan="3" style="width:70px;">No.</th>
        <th class="sticky-left-2" rowspan="3" style="min-width:220px;">Name</th>
        <th colspan="${dmax*2}" class="text-center">
          <div class="fw-bold">DTR Late/Under Time Record</div>
          <div class="small">FOR THE MONTH OF ${monthName(mm)}</div>
        </th>
        <th rowspan="3" style="min-width:110px;">Total</th>
        <th colspan="2" class="text-center" style="min-width:160px;">No. of Days</th>
      </tr>
    `;

    let row2 = `<tr>`;
    for(let d=1; d<=dmax; d++){
      row2 += `<th colspan="2" class="text-center">${d}</th>`;
    }
    row2 += `<th rowspan="2" class="mini">AM</th><th rowspan="2" class="mini">PM</th></tr>`;

    let row3 = `<tr>`;
    for(let d=1; d<=dmax; d++){
      row3 += `<th class="mini">AM</th><th class="mini">PM</th>`;
    }
    row3 += `</tr>`;

    $('#lateThead').html(row1 + row2 + row3);
  }

  // ✅ DataTable (NO scrollX)
  const table = $('#lateTable').DataTable({
    deferRender: true,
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
    language: { emptyTable: "No data available in table" }
  });

  // ✅ default to current month/year (safe)
  try{
    const d = new Date();
    $('#filterMonth').val(String(d.getMonth()+1).padStart(2,'0'));
    $('#filterYear').val(String(d.getFullYear()));
  }catch(e){}

  buildHeader();
  loadLate();

  $('#btnView').on('click', function(){
    buildHeader();
    loadLate();
  });

  $('#btnPrint').on('click', ()=>window.print());

  $('#btnDownload').on('click', function () {
    const month = $('#filterMonth').val();
    const year = $('#filterYear').val();
    const branch_id = $('#filterBranch').val();
    const department_id = $('#filterDepartment').val();

    let url = "/report/dtr-post-dtr-late-summary/download?";
    let params = [];

    if (month) params.push("month=" + encodeURIComponent(month));
    if (year) params.push("year=" + encodeURIComponent(year));
    if (branch_id) params.push("branch_id=" + encodeURIComponent(branch_id));
    if (department_id) params.push("department_id=" + encodeURIComponent(department_id));

    window.location.href = url + params.join('&');
  });

  // auto reload
  $('#filterBranch, #filterDepartment, #filterMonth, #filterYear')
    .on('change', function(){
      buildHeader();
      loadLate();
    });

  function loadLate(){
    ajaxRequest({
      method: 'GET',
      url: "{{ route('report.DTRPost.DTRLateSummary.list') }}",
      data: {
        branch_id: $('#filterBranch').val(),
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

    const mm = $('#filterMonth').val();
    const yy = Number($('#filterYear').val());
    if(!mm || !yy){
      table.draw();
      return;
    }

    const dmax = daysInMonth(yy, Number(mm));

    rows.forEach((r, idx)=>{
      const cells = [];
      cells.push(idx+1);
      cells.push(r.employee_name ?? r.name ?? '');

      const days = r.days || {};
      for(let d=1; d<=dmax; d++){
        const key = String(d);
        const v = days[key] || {};
        cells.push(v.am ?? '');
        cells.push(v.pm ?? '');
      }

      cells.push(r.total ?? '');
      cells.push(r.days_am ?? '');
      cells.push(r.days_pm ?? '');

      table.row.add(cells);
    });

    table.draw();

    // sticky left columns after draw
    $('#lateTable tbody tr').each(function(){
      $(this).find('td').eq(0).addClass('sticky-left');
      $(this).find('td').eq(1).addClass('sticky-left-2');
    });

    // IMPORTANT after dynamic header change
    table.columns.adjust();
  }

});
</script>
@endpush