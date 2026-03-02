@extends('layouts.app')

@section('title', 'DTR Filing Leave')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Match EMPLOYEE header/action sizing ===== */
  #dtr_filing_leave .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  /* stop DataTables wrapper from causing spill */
  #dtr_filing_leave .dataTables_wrapper{ width:100% !important; }

  /* table sizing */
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

  /* ===== Pick employee width (same vibe as Loan Individual) ===== */
  .lv-emp-wrap{ max-width: 420px; } /* adjust if you want shorter/longer */
  #lvEmployeeName{ height:38px; }
  .lv-pick-btn{
    height:38px;
    display:inline-flex;
    align-items:center;
    gap:6px;
    white-space:nowrap;
  }
  @media (max-width: 992px){
    .lv-emp-wrap{ max-width: 100%; }
  }

  /* optional: nicer paging like your original */
  #dtr_filing_leave .dataTables_wrapper .dataTables_paginate .paginate_button{
    padding:.25rem .6rem !important;
    margin-left:.15rem !important;
    border-radius:.4rem !important;
  }
  #dtr_filing_leave .dataTables_wrapper .dataTables_paginate .paginate_button.current{
    background:#0d6efd !important;
    color:#fff !important;
    border:1px solid #0d6efd !important;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="dtr_filing_leave" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header (Employee-style) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">DTR FILING - Leave Report</h5>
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

          <!-- Employee (Pick modal like your other pages) -->
          <div class="col-lg-2 col-md-12 lv-emp-wrap">
            <label class="form-label fw-semibold mb-1">Employee</label>
            <div class="input-group">
              <input type="hidden" id="lvEmployeeId" value="">
              <input type="text" class="form-control" id="lvEmployeeName" placeholder="Select employee..." readonly>
              <button class="btn btn-outline-primary lv-pick-btn" type="button" id="btnPickEmployee" title="Pick employee">
                <i class="bi bi-search"></i> Pick
              </button>
            </div>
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
  const table = $('#leaveTable').DataTable({
    deferRender: true,
    processing: true,
    paging: true,
    searching: false,  // we do server filtering via ajax
    ordering: false,
    lengthChange: true,
    autoWidth: false,
    responsive: false,
    scrollX: false,
    dom:
      "<'dt-top row mb-2'l>" +
      "<'dt-scroll'rt>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>"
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
    $.ajax({
      url: '/report/employee/list',
      method: 'GET',
      data: {
        branch_id: $('#empFilterBranch').val(),
        department_id: $('#empFilterDepartment').val()
      },
      success: function(res){
        renderEmployees(res.data || []);
      },
      error: function(){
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
    $('#lvEmployeeId').val($(this).data('id'));
    $('#lvEmployeeName').val($(this).data('name'));
    empModal.hide();

    // optional: auto load after pick
    loadLeaves();
  });

  function loadLeaves() {
    ajaxRequest({
      method: 'GET',
      url: '{{ route("report.DTRFilling.leave.list") }}',
      data: {
        date_from: $('#filterFrom').val(),
        date_to: $('#filterTo').val(),
        branch: $('#filterBranch').val(),
        department: $('#filterDepartment').val(),

        // send both so backend can use either
        employee_id: $('#lvEmployeeId').val(),
        employee: $('#lvEmployeeName').val()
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
        r.filing_date ?? '',
        r.purpose ?? '',
        r.date_from ?? '',
        r.date_to ?? '',
        r.no_of_days ?? ''
      ]);
    });

    table.draw();
  }

  // Events
  $('#btnSearch').on('click', loadLeaves);

  // auto-load when filters change
  $('#filterFrom, #filterTo, #filterBranch, #filterDepartment').on('change', loadLeaves);

  $('#btnPrint').on('click', () => window.print());

  // Initial load
  loadLeaves();

});
</script>
@endpush