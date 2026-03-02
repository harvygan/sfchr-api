@extends('layouts.app')

@section('title', 'Official Business Time Report')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match EMPLOYEE header/action sizing ===== */
  #dtr_official_business .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  /* Prevent wrapper spill */
  #dtr_official_business .dataTables_wrapper{ width:100% !important; }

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

  /* ===== Pick employee width (same vibe as Loan Individual) ===== */
  .ob-emp-wrap{ max-width: 420px; } /* adjust shorter/longer */
  #obEmployeeName{ height:38px; }
  .ob-pick-btn{
    height:38px;
    display:inline-flex;
    align-items:center;
    gap:6px;
    white-space:nowrap;
  }
  @media (max-width: 992px){
    .ob-emp-wrap{ max-width: 100%; }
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

    <!-- Header -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Official Business Time Report</h5>
        <small class="text-muted">Filter by date range, branch, department, and employee then print.</small>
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

      <!-- Filters -->
      <div class="ob-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-2 col-md-3">
            <label class="form-label fw-semibold mb-1">From</label>
            <input type="date" class="form-control" id="filterFrom">
          </div>

          <div class="col-lg-2 col-md-3">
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

          <!-- Employee (Pick modal) -->
          <div class="col-lg-2 col-md-12 ob-emp-wrap">
            <label class="form-label fw-semibold mb-1">Employee</label>
            <div class="input-group">
              <input type="hidden" id="obEmployeeId" value="">
              <input type="text" class="form-control" id="obEmployeeName" placeholder="Select employee..." readonly>
              <button class="btn btn-outline-primary ob-pick-btn" type="button" id="btnPickEmployee" title="Pick employee">
                <i class="bi bi-search"></i> Pick
              </button>
            </div>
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


{{-- EMPLOYEE LIST MODAL --}}
<div class="modal fade" id="employeeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <h5 class="modal-title fw-bold">Employee List</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">

        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-4">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" id="empFilterBranch">
              <option value="">All</option>
              @foreach(($branches ?? []) as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-4">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" id="empFilterDepartment">
              <option value="">All</option>
              @foreach(($departments ?? []) as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-4 d-flex justify-content-lg-end">
            <button class="btn btn-outline-secondary" id="btnEmpRefresh" type="button">
              <i class="bi bi-arrow-clockwise"></i> Refresh
            </button>
          </div>
        </div>

        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle w-100" id="employeeTable">
              <thead class="table-light text-uppercase small">
                <tr>
                  <th width="80">No.</th>
                  <th width="140">Code</th>
                  <th>Name</th>
                  <th width="180">Designation</th>
                  <th width="240">Department</th>
                  <th width="200">Branch</th>
                  <th width="120" class="text-center">Action</th>
                </tr>
              </thead>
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

  function escapeHtml(str){
    return String(str ?? '')
      .replaceAll('&','&amp;')
      .replaceAll('<','&lt;')
      .replaceAll('>','&gt;')
      .replaceAll('"','&quot;')
      .replaceAll("'","&#039;");
  }

  // ===== Select2 (safe) =====
  const s2 = { width: 'resolve', dropdownAutoWidth: false };
  if($.fn.select2){
    $('#filterBranch').select2({ ...s2, placeholder:'All Branch', allowClear:true });
    $('#filterDepartment').select2({ ...s2, placeholder:'All Department', allowClear:true });

    $('#empFilterBranch').select2({ ...s2, placeholder:'All', allowClear:true, dropdownParent: $('#employeeModal') });
    $('#empFilterDepartment').select2({ ...s2, placeholder:'All', allowClear:true, dropdownParent: $('#employeeModal') });
  }

  // ===== Main DataTable =====
  const table = $('#obTable').DataTable({
    deferRender: true,
    processing: true,
    paging: true,
    searching: false,  // use server-side filters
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

  const dtDom =
    "<'dt-top row mb-2'l>" +
    "<'dt-scroll'rt>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>";

  // ===== Employee modal table =====
  const empTable = $('#employeeTable').DataTable({
    processing:true,
    paging:true,
    searching:true,
    ordering:true,
    lengthChange:true,
    autoWidth:false,
    responsive:false,
    scrollX:false,
    dom: dtDom,
    columnDefs: [{ targets:-1, orderable:false, searchable:false, className:'text-center' }]
  });

  // Default dates to today
  try{
    const today = new Date().toISOString().split('T')[0];
    if(!$('#filterFrom').val()) $('#filterFrom').val(today);
    if(!$('#filterTo').val()) $('#filterTo').val(today);
  }catch(e){}

  // ===== Modal instance =====
  const empModal = new bootstrap.Modal(document.getElementById('employeeModal'));

  $('#btnPickEmployee').on('click', function(){
    empModal.show();
    loadEmployees();
  });

  $('#btnEmpRefresh').on('click', loadEmployees);
  $('#empFilterBranch, #empFilterDepartment').on('change', loadEmployees);

  function loadEmployees(){
    ajaxRequest({
      method: 'GET',
      url: '/report/employee/list',
      data: {
        branch_id: $('#empFilterBranch').val(),
        department_id: $('#empFilterDepartment').val()
      },
      successCallback: function(res){
        renderEmployees(res.data || []);
      },
      errorCallback: function(){
        renderEmployees([]);
      }
    });
  }

  function renderEmployees(rows){
    empTable.clear();
    rows.forEach((r,i)=>{
      const id   = r.id ?? r.employee_id ?? '';
      const code = r.code ?? r.emp_code ?? r.employee_code ?? '';
      const name = r.employee_name ?? r.name ?? '';

      empTable.row.add([
        i+1,
        code,
        name,
        r.designation ?? '',
        r.department_name ?? r.department ?? '',
        r.branch_name ?? r.branch ?? '',
        `<button type="button" class="btn btn-sm btn-link fw-semibold"
          data-pick-emp="1"
          data-id="${id}"
          data-name="${escapeHtml(name)}">Select</button>`
      ]);
    });
    empTable.draw();
  }

  $('#employeeTable tbody').on('click', 'button[data-pick-emp="1"]', function(){
    $('#obEmployeeId').val($(this).data('id'));
    $('#obEmployeeName').val($(this).data('name'));
    empModal.hide();

    // optional auto load after pick
    loadOB();
  });

  function loadOB(){
    ajaxRequest({
      method: 'GET',
      url: '{{ route("report.DTRFilling.OfficialBusiness.list") }}',
      data: {
        date_from: $('#filterFrom').val(),
        date_to: $('#filterTo').val(),
        branch: $('#filterBranch').val(),
        department: $('#filterDepartment').val(),

        // send both so backend can use either
        employee_id: $('#obEmployeeId').val(),
        employee: $('#obEmployeeName').val()
      },
      successCallback: function(res){
        renderTable(res.data || []);
      },
      errorCallback: function(){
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
  }

  // Events
  $('#btnSearch').on('click', loadOB);
  $('#filterFrom, #filterTo, #filterBranch, #filterDepartment').on('change', loadOB);

  $('#btnPrint').on('click', () => window.print());

  loadOB();
});
</script>
@endpush