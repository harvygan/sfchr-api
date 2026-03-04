@extends('layouts.app')

@section('title', 'Travel Order Report')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match EMPLOYEE header/action sizing ===== */
  #dtr_travel_order .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  /* Header search (same pattern as Deduction/Leave/OB/OT) */
  #toSearch{
    height:38px;
    width:260px;
  }

  /* Prevent DataTables overflow issues */
  #dtr_travel_order .dataTables_wrapper,
  #dtr_travel_order .dataTables_scroll,
  #dtr_travel_order .dataTables_scrollBody{
    width:100% !important;
  }
  #dtr_travel_order .dataTables_scrollBody{
    overflow: visible !important;
  }

  #toTable{
    width:100% !important;
    margin:0 !important;
  }
  #toTable th, #toTable td{
    white-space: nowrap;
    vertical-align: middle;
  }

  /* Filters */
  .to-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .to-filters .form-select,
  .to-filters .form-control{
    height:38px;
  }

  /* Optional cleaner pagination */
  #dtr_travel_order .paginate_button{
    padding:.25rem .6rem !important;
    margin-left:.15rem !important;
    border-radius:.4rem !important;
  }
  #dtr_travel_order .paginate_button.current{
    background:#0d6efd !important;
    color:#fff !important;
    border:1px solid #0d6efd !important;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="dtr_travel_order" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header (no Search button, no Pick modal; has header search input) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Travel Order Report</h5>
        <small class="text-muted">Filter by date range, branch, department then print. Use search to find an employee.</small>
      </div>

      <div class="d-flex align-items-center gap-2">

        <input type="text"
               id="toSearch"
               class="form-control form-control-sm"
               placeholder="Search employee...">

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- Filters -->
      <div class="to-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-4">
            <label class="form-label fw-semibold mb-1">From</label>
            <input type="date" class="form-control" id="filterFrom">
          </div>

          <div class="col-lg-3 col-md-4">
            <label class="form-label fw-semibold mb-1">To</label>
            <input type="date" class="form-control" id="filterTo">
          </div>

          <div class="col-lg-3 col-md-4">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach(($branches ?? []) as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-3 col-md-4">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach(($departments ?? []) as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

        </div>
      </div>

      <!-- Table -->
      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="toTable">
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

    </div><!-- card-body -->
  </div><!-- card -->

</div><!-- tab-pane -->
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

  // ===== main datatable =====
  const table = $('#toTable').DataTable({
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
    columnDefs: [{ targets: [5,6,7,8], className: 'text-center' }]
  });

  // ===== default dates =====
  try{
    const today = new Date().toISOString().split('T')[0];
    if(!$('#filterFrom').val()) $('#filterFrom').val(today);
    if(!$('#filterTo').val()) $('#filterTo').val(today);
  }catch(e){}

  // Debounce for server reload while typing
  let tmr = null;
  function debounceLoad(){
    clearTimeout(tmr);
    tmr = setTimeout(loadTravelOrders, 400);
  }

  // Header search: instant filter + server reload
  $('#toSearch').on('keyup', function(){
    table.search(this.value).draw();
    debounceLoad();
  });

  // ===== main loader =====
  function loadTravelOrders(){
    $.ajax({
      url: '{{ route("report.DTRFilling.TravelOrder.list") }}',
      type: 'GET',
      dataType: 'json',
      data: {
        date_from: $('#filterFrom').val(),
        date_to: $('#filterTo').val(),
        branch: $('#filterBranch').val(),
        department: $('#filterDepartment').val(),

        // ✅ keyword search (backend can filter by employee name)
        employee: $('#toSearch').val(),
      },
      success: function(res){
        render(res.data || []);
      },
      error: function(xhr){
        console.log('TRAVEL ORDER LIST ERROR:', xhr.status, xhr.responseText);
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

    // keep keyword after redraw
    const kw = $('#toSearch').val();
    if(kw) table.search(kw).draw(false);
  }

  // ===== events =====
  $('#filterFrom, #filterTo, #filterBranch, #filterDepartment')
    .on('change', loadTravelOrders);

  $('#btnPrint').on('click', () => window.print());

  // initial load
  loadTravelOrders();
});
</script>
@endpush