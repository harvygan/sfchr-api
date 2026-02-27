@extends('layouts.app')

@section('title', 'DTR Overtime Claim')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match EMPLOYEE header/action sizing ===== */
  #dtr_overtime_claim .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  /* Prevent wrapper spill */
  #dtr_overtime_claim .dataTables_wrapper{ width:100% !important; }

  #overtimeTable{
    width:100% !important;
    margin:0 !important;
  }
  #overtimeTable th, #overtimeTable td{
    white-space: nowrap;
    vertical-align: middle;
  }

  /* Employee-style filters */
  .otclaim-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .otclaim-filters .form-control{ height:38px; }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="dtr_overtime_claim" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header (Employee-style) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">List of Approved Overtime Claims</h5>
        <small class="text-muted">Filter by filing date or employee name then print.</small>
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
      <div class="otclaim-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-2 col-md-3">
            <label class="form-label fw-semibold mb-1">Filing Date From</label>
            <input type="date" class="form-control" id="filterFrom">
          </div>

          <div class="col-lg-2 col-md-3">
            <label class="form-label fw-semibold mb-1">To</label>
            <input type="date" class="form-control" id="filterTo">
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Employee Name</label>
            <div class="input-group">
              <input type="text" class="form-control" id="filterEmployee" placeholder="Employee Name">
              <button class="btn btn-outline-secondary" type="button" id="btnEmployeeSearch" title="Search employee">
                <i class="bi bi-search"></i>
              </button>
            </div>
          </div>

        </div>
      </div>

      <!-- Table (Employee structure) -->
      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="overtimeTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th>Name</th>
                <th width="160">Filing Date</th>
                <th width="170">Inclusive Date</th>
                <th>Accomplishment</th>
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

  const table = $('#overtimeTable').DataTable({
    deferRender: true,
    processing: true,
    paging: true,
    searching: false,     // disable default search
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom:
      "<'dt-top row mb-2'l>" +
      "<'dt-scroll'rt>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>",
  });

  // default To = today
  try{
    const d = new Date();
    const pad = (n)=>String(n).padStart(2,'0');
    const today = `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}`;
    $('#filterTo').val(today);
  }catch(e){}

  function loadOvertime() {
    $.ajax({
      url: "{{ url('report/dtr-filling-overtime-claim/list') }}",
      method: 'GET',
      data: {
        from: $('#filterFrom').val(),
        to: $('#filterTo').val(),
        employee: $('#filterEmployee').val()
      },
      success: function(res) {
        renderTable(res.data || []);
      },
      error: function() {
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
        row.accomplishment ?? ''
      ]);
    });

    table.draw();
  }

  // bindings
  $('#btnSearch, #btnEmployeeSearch').on('click', loadOvertime);

  $('#filterEmployee').on('keypress', function(e){
    if(e.which === 13) loadOvertime();
  });

  $('#filterFrom, #filterTo').on('change', loadOvertime);

  $('#btnPrint').on('click', () => window.print());

  loadOvertime();

});
</script>
@endpush