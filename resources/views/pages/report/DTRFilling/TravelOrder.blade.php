@extends('layouts.app')

@section('title', 'Travel Order Report')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  .deduction-actions .btn{
    height: 38px;
    padding: 0 14px;
    white-space: nowrap;
    display: inline-flex;
    align-items: center;
    gap: 6px;
  }

  /* datatables pagination color */
  .dataTables_wrapper .dataTables_paginate .paginate_button{
    padding: .25rem .6rem !important;
    margin-left: .15rem !important;
    border-radius: .4rem !important;
  }
  .dataTables_wrapper .dataTables_paginate .paginate_button.current{
    background: #0d6efd !important;
    color: #fff !important;
    border: 1px solid #0d6efd !important;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="dtr_travel_order" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Travel Order Report</h4>
        <small class="text-muted">Filter by date range, branch, department, and employee then print.</small>
      </div>

      {{-- HEADER BUTTON (right side) --}}
      <div class="d-flex gap-2 deduction-actions">
        <button class="btn btn-primary" id="btnSearch" type="button">
          <i class="bi bi-search"></i> Search
        </button>

        <button class="btn btn-success fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>
  </div>

  {{-- FILTER BAR--}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body">
      <div class="row g-3 align-items-end">

        {{-- From --}}
        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold">From</label>
          <div class="input-group">
            <input type="date" class="form-control" id="filterFrom">
            <span class="input-group-text"><i class="bi bi-calendar-event"></i></span>
          </div>
        </div>

        {{-- To --}}
        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold">To</label>
          <div class="input-group">
            <input type="date" class="form-control" id="filterTo">
            <span class="input-group-text"><i class="bi bi-calendar-event"></i></span>
          </div>
        </div>

        {{-- Branch --}}
        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold">Branch</label>
          <select class="form-select" id="filterBranch">
            <option value="">All Branch</option>
            <option>Alicia Branch</option>
            <option>Bambang Branch</option>
            <option>Cabagan Branch</option>
            <option>Cabatuan Branch</option>
            <option>Camalaniugan Branch</option>
            <option>Cauayan Branch</option>
            <option>Cordon Branch</option>
            <option>Corporate Office</option>
            <option>Echague Branch</option>
            <option>Ilagan Branch</option>
            <option>Luna Branch Lite</option>
            <option>Ramon Branch</option>
            <option>Reina Mercedes Branch Lite</option>
            <option>Roxas Branch</option>
            <option>San Manuel Branch</option>
            <option>San Mateo Branch</option>
            <option>Santiago Branch</option>
            <option>Solano Branch</option>
            <option>Tuguegarao Branch</option>
            <option>Tumauini Branch</option>
          </select>
        </div>

        {{-- Department --}}
        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold">Department</label>
          <select class="form-select" id="filterDepartment">
            <option value="">All Department</option>
            {{-- load via ajax if needed --}}
          </select>
        </div>

        {{-- Search Employee Name + icon --}}
        <div class="col-lg-4 col-md-12">
          <label class="form-label fw-semibold">Search</label>
          <div class="input-group">
            <input type="text" class="form-control" id="filterEmployee" placeholder="Employee Name">
            <button class="btn btn-outline-secondary" type="button" id="btnEmployeeSearch" title="Search employee">
              <i class="bi bi-search"></i>
            </button>
          </div>
        </div>

      </div>
    </div>
  </div>

  {{-- TABLE --}}
  <div class="card shadow-sm">
    <div class="card-body">

      <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-semibold mb-0">Travel Order List</h6>
        <span class="text-muted small">AM/PM In/Out columns are shown like your report format</span>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="toTable">
          <thead class="table-light">
            <tr>
              <th rowspan="2" style="vertical-align: bottom;" width="70">No.</th>
              <th rowspan="2" style="vertical-align: bottom;" width="240">Name</th>
              <th rowspan="2" style="vertical-align: bottom;" width="140">Date Filed</th>
              <th rowspan="2" style="vertical-align: bottom;" width="260">Purpose</th>
              <th rowspan="2" style="vertical-align: bottom;" width="140">Effectivity</th>

              <th colspan="2" class="text-center" width="200">AM</th>
              <th colspan="2" class="text-center" width="200">PM</th>

              <th rowspan="2" style="vertical-align: bottom;" width="220">Superior</th>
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
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  const table = $('#toTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    columnDefs: [
      { targets: [5,6,7,8], className: 'text-center' }
    ]
  });

  // default dates (today)
  try {
    const d = new Date();
    const yyyy = d.getFullYear();
    const mm = String(d.getMonth()+1).padStart(2,'0');
    const dd = String(d.getDate()).padStart(2,'0');
    const today = `${yyyy}-${mm}-${dd}`;
    $('#filterFrom').val(today);
    $('#filterTo').val(today);
  } catch(e){}

  $('#btnSearch').on('click', loadTravelOrders);
  $('#btnEmployeeSearch').on('click', loadTravelOrders);

  $('#btnPrint').on('click', function(){
    window.print();
  });

  // initial load
  loadTravelOrders();

  function loadTravelOrders(){
    ajaxRequest({
      method: 'GET',
      url: '/transaction/dtr/travel-order/list', // <-- create this route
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

});
</script>
@endpush
