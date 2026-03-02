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
  .otclaim-filters .form-control,
  .otclaim-filters .form-select{
    height:38px;
  }

  /* ===== Employee picker width (same vibe as Loan/Travel) ===== */
  .ot-emp-wrap{ max-width: 420px; } /* adjust if you want shorter/longer */
  #otEmployeeName{ height:38px; }
  .ot-pick-btn{
    height:38px;
    display:inline-flex;
    align-items:center;
    gap:6px;
    white-space:nowrap;
  }
  @media (max-width: 992px){
    .ot-emp-wrap{ max-width: 100%; }
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="dtr_overtime_claim" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- Header (Employee-style) -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">List of Approved Overtime Claims</h5>
        <small class="text-muted">Filter by filing date or employee then print.</small>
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

          <!-- Employee (Pick like your other pages) -->
          <div class="col-lg-4 col-md-6 ot-emp-wrap">
            <label class="form-label fw-semibold mb-1">Employee Name</label>
            <div class="input-group">
              <input type="hidden" id="otEmployeeId" value="">
              <input type="text" class="form-control" id="otEmployeeName" placeholder="Select employee..." readonly>
              <button class="btn btn-outline-primary ot-pick-btn" type="button" id="btnPickEmployee" title="Pick employee">
                <i class="bi bi-search"></i> Pick
              </button>
            </div>
          </div>

          <!-- optional hint space -->
          <div class="col-lg-4 col-md-12">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">Tip: Pick employee then click Search.</div>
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


{{-- EMPLOYEE LIST MODAL (same as your other pick employee modals) --}}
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

      </div><!-- modal-body -->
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
    $('#empFilterBranch').select2({ ...s2, placeholder:'All', allowClear:true, dropdownParent: $('#employeeModal') });
    $('#empFilterDepartment').select2({ ...s2, placeholder:'All', allowClear:true, dropdownParent: $('#employeeModal') });
  }

  // ===== Main table =====
  const table = $('#overtimeTable').DataTable({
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
  });

  // ===== Employee modal table =====
  const dtDom =
    "<'dt-top row mb-2'l>" +
    "<'dt-scroll'rt>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>";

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

  // default To = today
  try{
    const d = new Date();
    const pad = (n)=>String(n).padStart(2,'0');
    const today = `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}`;
    if(!$('#filterTo').val()) $('#filterTo').val(today);
  }catch(e){}

  // ===== Modal instance =====
  const empModal = new bootstrap.Modal(document.getElementById('employeeModal'));

  // open modal
  $('#btnPickEmployee').on('click', function(){
    empModal.show();
    loadEmployees();
  });

  // modal refresh + filters
  $('#btnEmpRefresh').on('click', loadEmployees);
  $('#empFilterBranch, #empFilterDepartment').on('change', loadEmployees);

  function loadEmployees(){
    // uses your existing list endpoint like in other pages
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

    rows.forEach((r, i) => {
      const id   = r.id ?? r.employee_id ?? '';
      const code = r.code ?? r.emp_code ?? r.employee_code ?? '';
      const name = r.employee_name ?? r.name ?? '';
      const des  = r.designation ?? '';
      const dept = r.department_name ?? r.department ?? '';
      const br   = r.branch_name ?? r.branch ?? '';

      empTable.row.add([
        i + 1,
        code,
        name,
        des,
        dept,
        br,
        `<button type="button" class="btn btn-sm btn-link fw-semibold"
                 data-pick-emp="1"
                 data-id="${id}"
                 data-name="${escapeHtml(name)}">Select</button>`
      ]);
    });

    empTable.draw();
  }

  // pick employee
  $('#employeeTable tbody').on('click', 'button[data-pick-emp="1"]', function(){
    $('#otEmployeeId').val($(this).data('id'));
    $('#otEmployeeName').val($(this).data('name'));
    empModal.hide();

    // auto load after picking (optional)
    loadOvertime();
  });

  function loadOvertime() {
    $.ajax({
      url: "{{ url('report/dtr-filling-overtime-claim/list') }}",
      method: 'GET',
      data: {
        from: $('#filterFrom').val(),
        to: $('#filterTo').val(),

        // send both; backend can use either
        employee_id: $('#otEmployeeId').val(),
        employee: $('#otEmployeeName').val()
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
  $('#btnSearch').on('click', loadOvertime);

  $('#filterFrom, #filterTo').on('change', loadOvertime);

  $('#btnPrint').on('click', () => window.print());

  loadOvertime();

});
</script>
@endpush