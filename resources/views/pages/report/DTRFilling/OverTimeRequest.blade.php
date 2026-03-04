@extends('layouts.app')

@section('title', 'DTR Overtime Request')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match EMPLOYEE header/action sizing ===== */
  #dtr_overtime_request .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  /* Header search (same pattern as other reports) */
  #otSearch{
    height:38px;
    width:260px;
  }

  /* Prevent wrapper spill */
  #dtr_overtime_request .dataTables_wrapper,
  #dtr_overtime_request .dataTables_scroll,
  #dtr_overtime_request .dataTables_scrollBody{
    width:100% !important;
  }
  #dtr_overtime_request .dataTables_scrollBody{
    overflow: visible !important;
  }

  #overtimeTable{
    width:100% !important;
    margin:0 !important;
  }
  #overtimeTable th, #overtimeTable td{
    white-space: nowrap;
    vertical-align: middle;
  }

  /* Filters */
  .otreq-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .otreq-filters .form-select,
  .otreq-filters .form-control{
    height:38px;
  }

  /* Optional nicer paging */
  #dtr_overtime_request .dataTables_paginate .paginate_button{
    padding:.25rem .6rem !important;
    margin-left:.15rem !important;
    border-radius:.4rem !important;
  }
  #dtr_overtime_request .paginate_button.current{
    background:#0d6efd !important;
    color:#fff !important;
    border:1px solid #0d6efd !important;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="dtr_overtime_request" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header (no Search button, no Pick modal; has header search input) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">List of Approved Overtime</h5>
        <small class="text-muted">Filter by filing date then print. Use the search box to find an employee.</small>
      </div>

      <div class="d-flex align-items-center gap-2">

        <input type="text"
               id="otSearch"
               class="form-control form-control-sm"
               placeholder="Search employee...">

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- Filters -->
      <div class="otreq-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-4">
            <label class="form-label fw-semibold mb-1">Filing Date From</label>
            <input type="date" class="form-control" id="filterFrom">
          </div>

          <div class="col-lg-3 col-md-4">
            <label class="form-label fw-semibold mb-1">To</label>
            <input type="date" class="form-control" id="filterTo">
          </div>

          <div class="col-lg-6 col-md-4">
            <label class="form-label fw-semibold mb-1 d-none d-md-block">&nbsp;</label>
            <div class="text-muted small">Tip: Type an employee name in the search box above.</div>
          </div>

        </div>
      </div>

      <!-- Table -->
      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="overtimeTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th>Name</th>
                <th width="160">Filing Date</th>
                <th width="170">Inclusive Date</th>
                <th>Purpose</th>
                <th width="170">Target</th>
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

  const dtDom =
    "<'dt-top row mb-2'l>" +
    "<'dt-scroll'rt>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>";

  // ===== DataTables =====
  const table = $('#overtimeTable').DataTable({
    deferRender: true,
    processing: true,
    paging: true,
    searching: true,   // ✅ enabled (header search uses this)
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: dtDom,
  });

  // Default "To" date = today
  try{
    const d = new Date();
    const pad = (n)=>String(n).padStart(2,'0');
    const today = `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}`;
    if(!$('#filterTo').val()) $('#filterTo').val(today);
    if(!$('#filterFrom').val()) $('#filterFrom').val(today);
  }catch(e){}

  // Debounce for server reload while typing
  let tmr = null;
  function debounceLoad(){
    clearTimeout(tmr);
    tmr = setTimeout(loadOvertime, 400);
  }

  // Header search: instant filter + server reload
  $('#otSearch').on('keyup', function(){
    table.search(this.value).draw();
    debounceLoad();
  });

  // Filters reload
  $('#filterFrom, #filterTo').on('change', loadOvertime);

  // Print
  $('#btnPrint').on('click', () => window.print());

  loadOvertime();

  function loadOvertime(){
    $.ajax({
      url: "{{ route('report.DTRFilling.OverTimeRequest.list') }}",
      type: "GET",
      dataType: "json",
      data: {
        from: $('#filterFrom').val(),
        to: $('#filterTo').val(),

        // ✅ keyword for backend filtering (optional)
        employee: $('#otSearch').val()
      },
      success: function(res){
        renderTable(res.data || []);
      },
      error: function(xhr){
        console.log('OT REQUEST LIST ERROR:', xhr.status, xhr.responseText);
        renderTable([]);
      }
    });
  }

  function renderTable(rows){
    table.clear();

    rows.forEach((row, i) => {
      table.row.add([
        i + 1,
        row.employee_name ?? '',
        row.filing_date ?? '',
        row.inclusive_date ?? '',
        row.purpose ?? '',
        row.target ?? ''
      ]);
    });

    table.draw();

    // keep keyword after redraw
    const kw = $('#otSearch').val();
    if(kw) table.search(kw).draw(false);
  }

});
</script>
@endpush