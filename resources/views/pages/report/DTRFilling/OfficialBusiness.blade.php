@extends('layouts.app')

@section('title', 'Official Business Time Report')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match header/action sizing ===== */
  #dtr_official_business .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  /* Header search (same as other reports) */
  #obSearch{
    height:38px;
    width:260px;
  }

  /* Prevent wrapper spill */
  #dtr_official_business .dataTables_wrapper,
  #dtr_official_business .dataTables_scroll,
  #dtr_official_business .dataTables_scrollBody{
    width:100% !important;
  }
  #dtr_official_business .dataTables_scrollBody{
    overflow: visible !important;
  }

  #obTable{
    width:100% !important;
    margin:0 !important;
  }
  #obTable th, #obTable td{
    white-space: nowrap;
    vertical-align: middle;
  }

  /* Filters */
  .ob-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .ob-filters .form-select,
  .ob-filters .form-control{
    height:38px;
  }

  /* Optional nicer paging */
  #dtr_official_business .dataTables_paginate .paginate_button{
    padding:.25rem .6rem !important;
    margin-left:.15rem !important;
    border-radius:.4rem !important;
  }
  #dtr_official_business .paginate_button.current{
    background:#0d6efd !important;
    color:#fff !important;
    border:1px solid #0d6efd !important;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="dtr_official_business" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header (no Search button, has header search input) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Official Business Time Report</h5>
        <small class="text-muted">Filter by date range, branch, department then print.</small>
      </div>

      <div class="d-flex align-items-center gap-2">

        <input type="text"
               id="obSearch"
               class="form-control form-control-sm"
               placeholder="Search employee...">

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- Filters -->
      <div class="ob-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-3">
            <label class="form-label fw-semibold mb-1">From</label>
            <input type="date" class="form-control" id="filterFrom">
          </div>

          <div class="col-lg-3 col-md-3">
            <label class="form-label fw-semibold mb-1">To</label>
            <input type="date" class="form-control" id="filterTo">
          </div>

          <div class="col-lg-3 col-md-3">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-3">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

        </div>
      </div>

      <!-- Table -->
      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="obTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th rowspan="2" width="70">No.</th>
                <th rowspan="2" width="240">Name</th>
                <th rowspan="2" width="140">Date Filed</th>
                <th rowspan="2" width="260">Purpose</th>
                <th rowspan="2" width="140">Effectivity</th>
                <th colspan="2" class="text-center">AM</th>
                <th colspan="2" class="text-center">PM</th>
                <th rowspan="2" width="220">Superior</th>
              </tr>
              <tr>
                <th class="text-center">IN</th>
                <th class="text-center">OUT</th>
                <th class="text-center">IN</th>
                <th class="text-center">OUT</th>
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

  // ===== Select2 (safe) =====
  const s2 = { width: 'resolve', dropdownAutoWidth: false };
  if($.fn.select2){
    $('#filterBranch').select2({ ...s2, placeholder:'All Branch', allowClear:true });
    $('#filterDepartment').select2({ ...s2, placeholder:'All Department', allowClear:true });
  }

  const dtDom =
    "<'dt-top row mb-2'l>" +
    "<'dt-scroll'rt>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>";

  // ===== Main DataTable =====
  const table = $('#obTable').DataTable({
    deferRender: true,
    processing: true,
    paging: true,
    searching: true,     // ✅ enabled (header search uses this)
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: dtDom,
    columnDefs: [
      { targets: [5,6,7,8], className: 'text-center' }
    ]
  });

  // Default dates to today
  try{
    const today = new Date().toISOString().split('T')[0];
    if(!$('#filterFrom').val()) $('#filterFrom').val(today);
    if(!$('#filterTo').val()) $('#filterTo').val(today);
  }catch(e){}

  // Debounce for server reload while typing
  let tmr = null;
  function debounceLoad(){
    clearTimeout(tmr);
    tmr = setTimeout(loadOB, 400);
  }

  // Header search: instant filter + server reload
  $('#obSearch').on('keyup', function(){
    table.search(this.value).draw();
    debounceLoad();
  });

  // Filters reload
  $('#filterFrom, #filterTo, #filterBranch, #filterDepartment').on('change', loadOB);

  // Print
  $('#btnPrint').on('click', () => window.print());

  loadOB();

  function loadOB(){
    $.ajax({
      url: '{{ route("report.DTRFilling.OfficialBusiness.list") }}',
      type: 'GET',
      dataType: 'json',
      data: {
        date_from: $('#filterFrom').val(),
        date_to: $('#filterTo').val(),
        branch: $('#filterBranch').val(),
        department: $('#filterDepartment').val(),

        // ✅ employee keyword search (backend should filter name)
        employee: $('#obSearch').val()
      },
      success: function(res){
        renderTable(res.data || []);
      },
      error: function(xhr){
        console.log('OB LIST ERROR:', xhr.status, xhr.responseText);
        renderTable([]);
      }
    });
  }

  function renderTable(rows){
    table.clear();

    rows.forEach((r, i) => {
      table.row.add([
        i + 1,
        r.employee_name ?? '',
        r.date_filed ?? '',
        r.purpose ?? '',
        r.effectivity ?? '',
        r.am_in ?? '',
        r.am_out ?? '',
        r.pm_in ?? '',
        r.pm_out ?? '',
        r.superior ?? ''
      ]);
    });

    table.draw();

    // Keep keyword applied after redraw
    const kw = $('#obSearch').val();
    if(kw) table.search(kw).draw(false);
  }

});
</script>
@endpush