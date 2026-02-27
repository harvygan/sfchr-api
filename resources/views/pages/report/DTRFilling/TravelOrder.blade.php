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

  /* Prevent DataTables overflow issues */
  #dtr_travel_order .dataTables_wrapper{
    width:100% !important;
  }

  #toTable{
    width:100% !important;
    margin:0 !important;
  }

  #toTable th, #toTable td{
    white-space: nowrap;
    vertical-align: middle;
  }

  /* Employee-style filters */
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

    <!-- Header (Employee-style) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Travel Order Report</h5>
        <small class="text-muted">
          Filter by date range, branch, department, and employee then print.
        </small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <button class="btn btn-primary btn-sm px-3" id="btnSearch" type="button">
          <i class="bi bi-search"></i> Search
        </button>

        <button class="btn btn-success btn-sm px-3 fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- Filters (Employee-style block) -->
      <div class="to-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-2 col-md-3">
            <label class="form-label fw-semibold mb-1">From</label>
            <input type="date" class="form-control" id="filterFrom">
          </div>

          <div class="col-lg-2 col-md-3">
            <label class="form-label fw-semibold mb-1">To</label>
            <input type="date" class="form-control" id="filterTo">
          </div>

          <div class="col-lg-2 col-md-3">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach(($branches ?? []) as $branch)
              <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-2 col-md-3">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach(($departments ?? []) as $department)
              <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-4 col-md-12">
            <label class="form-label fw-semibold mb-1">Employee</label>
            <div class="input-group">
              <input type="text" class="form-control" id="filterEmployee" placeholder="Type employee name">
              <button class="btn btn-outline-secondary" type="button" id="btnEmployeeSearch">
                <i class="bi bi-search"></i>
              </button>
            </div>
          </div>

        </div>
      </div>

      <!-- Table (Employee structure) -->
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

    </div>
  </div>

</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  const table = $('#toTable').DataTable({
    deferRender: true,
    processing: true,
    paging: true,
    searching: false,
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
      { targets: [5,6,7,8], className: 'text-center' }
    ]
  });

  /* Default dates */
  try{
    const today = new Date().toISOString().split('T')[0];
    if(!$('#filterFrom').val()) $('#filterFrom').val(today);
    if(!$('#filterTo').val()) $('#filterTo').val(today);
  }catch(e){}

  function loadTravelOrders(){
    ajaxRequest({
      method: 'GET',
     url: '{{ route("report.DTRFilling.TravelOrder.list") }}',
      data: {
        date_from: $('#filterFrom').val(),
        date_to: $('#filterTo').val(),
        branch: $('#filterBranch').val(),
        department: $('#filterDepartment').val(),
        employee: $('#filterEmployee').val(),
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
  }

  /* Events */
  $('#btnSearch, #btnEmployeeSearch').on('click', loadTravelOrders);

  $('#filterEmployee').on('keypress', function(e){
    if(e.which === 13) loadTravelOrders();
  });

  $('#filterFrom, #filterTo, #filterBranch, #filterDepartment')
    .on('change', loadTravelOrders);

  $('#btnPrint').on('click', () => window.print());

  loadTravelOrders();
});
</script>
@endpush