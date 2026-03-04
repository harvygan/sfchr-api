@extends('layouts.app')

@section('title', 'DTR Filing Leave')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match header/action sizing ===== */
  #dtr_filing_leave .card-header .btn{
    height:38px; padding:0 14px; white-space:nowrap;
    display:inline-flex; align-items:center; gap:6px;
  }

  /* Header search like Deduction */
  #leaveSearch{
    height:38px;
    width:260px;
  }

  /* stop DataTables wrapper from causing spill */
  #dtr_filing_leave .dataTables_wrapper,
  #dtr_filing_leave .dataTables_scroll,
  #dtr_filing_leave .dataTables_scrollBody{
    width:100% !important;
  }

  #dtr_filing_leave .dataTables_scrollBody{
    overflow: visible !important;
  }

  #leaveTable{
    width:100% !important;
    margin:0 !important;
  }

  #leaveTable th, #leaveTable td{
    white-space: nowrap;
    vertical-align: middle;
  }

  /* ===== Filters block ===== */
  .leave-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .leave-filters .form-select,
  .leave-filters .form-control{
    height:38px;
  }

  /* nicer paginate */
  #dtr_filing_leave .dataTables_wrapper .dataTables_paginate .paginate_button{
    padding:.25rem .6rem !important; margin-left:.15rem !important; border-radius:.4rem !important;
  }
  #dtr_filing_leave .dataTables_wrapper .dataTables_paginate .paginate_button.current{
    background:#0d6efd !important; color:#fff !important; border:1px solid #0d6efd !important;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="dtr_filing_leave" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header (now with search input like Deduction) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">

      <div>
        <h5 class="mb-0 fw-semibold">DTR FILING - Leave Report</h5>
        <small class="text-muted">Filter by date range, branch, department then print.</small>
      </div>

      <div class="d-flex align-items-center gap-2">

        <!-- ✅ Search employee in header -->
        <input type="text"
               id="leaveSearch"
               class="form-control form-control-sm"
               placeholder="Search employee...">

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>

    </div>

    <div class="card-body p-3">

      <!-- Filters -->
      <div class="leave-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-2 col-md-3">
            <label class="form-label fw-semibold mb-1">From</label>
            <input type="date" class="form-control" id="filterFrom">
          </div>

          <div class="col-lg-2 col-md-3">
            <label class="form-label fw-semibold mb-1">To</label>
            <input type="date" class="form-control" id="filterTo">
          </div>

          <div class="col-lg-4 col-md-3">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-4 col-md-3">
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
          <table class="table table-hover align-middle mb-0 w-100" id="leaveTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th>Name</th>
                <th width="160">Filing Date</th>
                <th>Purpose</th>
                <th width="160">Date From</th>
                <th width="160">Date To</th>
                <th width="140">No of Day(s)</th>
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

  const s2 = { width: 'resolve', dropdownAutoWidth: false };
  if($.fn.select2){
    $('#filterBranch').select2({ ...s2, placeholder:'All Branch', allowClear:true });
    $('#filterDepartment').select2({ ...s2, placeholder:'All Department', allowClear:true });
  }

  const dtDom =
    "<'dt-top row mb-2'l>" +
    "<'dt-scroll'rt>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>";

  const table = $('#leaveTable').DataTable({
    deferRender: true,
    processing: true,
    paging: true,
    searching: true,   // ✅ enable global search (header search will use this)
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom: dtDom
  });

  // Default dates today
  try{
    const today = new Date().toISOString().split('T')[0];
    if(!$('#filterFrom').val()) $('#filterFrom').val(today);
    if(!$('#filterTo').val()) $('#filterTo').val(today);
  }catch(e){}

  // Debounce helper for server reload
  let tmr = null;
  function debounceLoad(){
    clearTimeout(tmr);
    tmr = setTimeout(loadLeaves, 400);
  }

  // ✅ Header Search: filters DataTable + reload from server
  $('#leaveSearch').on('keyup', function(){
    table.search(this.value).draw();  // instant filter on current rows
    debounceLoad();                   // reload server data too
  });



  $('#filterFrom, #filterTo, #filterBranch, #filterDepartment').on('change', loadLeaves);

  $('#btnPrint').on('click', function(){
    window.print();
  });

  loadLeaves();

  function loadLeaves() {
    $.ajax({
      url: "{{ route('report.DTRFilling.leave.list') }}",
      type: "GET",
      dataType: "json",
      data: {
        date_from: $('#filterFrom').val(),
        date_to: $('#filterTo').val(),
        branch: $('#filterBranch').val(),
        department: $('#filterDepartment').val(),

        // ✅ employee keyword (backend can filter by name)
        employee: $('#leaveSearch').val()
      },
      success: function(res){
        renderTable(res.data || []);
      },
      error: function(xhr){
        console.log('LEAVE LIST ERROR:', xhr.status, xhr.responseText);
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
        r.filing_date ?? '',
        r.purpose ?? '',
        r.date_from ?? '',
        r.date_to ?? '',
        r.no_of_days ?? ''
      ]);
    });

    table.draw();

    // Keep current keyword applied after redraw
    const kw = $('#leaveSearch').val();
    if(kw) table.search(kw).draw(false);
  }

});
</script>
@endpush