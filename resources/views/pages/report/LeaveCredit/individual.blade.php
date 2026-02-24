@extends('layouts.app')

@section('title', 'Leave Credit Individual')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

@endpush

@section('content')
<div class="tab-pane fade show active" id="leave_credit_individual" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Leave Credit Individual</h4>
        <small class="text-muted">Pick employee and year, then view Summary / Sick Leave / Vacation Leave.</small>
      </div>
    </div>
  </div>

  {{-- TOP FILTER BAR (Employee Name + search icon + Year) --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body lci-controls">
      <div class="row g-3 align-items-center">

        <div class="col-lg-9">
          <label class="form-label fw-semibold mb-1">Employee Name</label>
          <div class="input-group">
            <input type="hidden" id="employeeId" value="">
            <input type="text" class="form-control" id="employeeName" placeholder="" readonly>
            <button class="btn btn-outline-primary btn-icon" type="button" id="btnPickEmployee" title="Search employee">
              <i class="bi bi-search"></i>
            </button>
          </div>
        </div>

        <div class="col-lg-3">
          <label class="form-label fw-semibold mb-1">Year</label>
          <select class="form-select" id="filterYear">
            @for($y = date('Y'); $y >= 2018; $y--)
              <option value="{{ $y }}" {{ $y == date('Y') ? 'selected' : '' }}>{{ $y }}</option>
            @endfor
          </select>
        </div>

      </div>
    </div>
  </div>

  {{-- TABS + CONTENT (like screenshot) --}}
  <div class="card shadow-sm">
    <div class="card-body">

      <ul class="nav nav-tabs lci-tabs" id="lciTabs" role="tablist">
        <li class="nav-item" role="presentation">
          <button class="nav-link active" id="tab-summary" data-bs-toggle="tab" data-bs-target="#pane-summary" type="button" role="tab">
            Summary
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link" id="tab-sl" data-bs-toggle="tab" data-bs-target="#pane-sl" type="button" role="tab">
            Sick Leave
          </button>
        </li>
        <li class="nav-item" role="presentation">
          <button class="nav-link" id="tab-vl" data-bs-toggle="tab" data-bs-target="#pane-vl" type="button" role="tab">
            Vacation Leave
          </button>
        </li>
      </ul>

      <div class="tab-content" id="lciTabContent">

        {{-- SUMMARY --}}
        <div class="tab-pane fade show active" id="pane-summary" role="tabpanel" aria-labelledby="tab-summary">
          <div class="table-responsive">
            <table class="table table-hover align-middle w-100" id="summaryTable">
              <thead class="table-light">
                <tr>
                  <th width="90">No.</th>
                  <th>Name</th>
                  <th width="180" class="text-center">2025 Rem. VL</th>
                  <th width="180" class="text-center">2025 Rem. SL</th>
                  <th width="160" class="text-center">Monthly VL</th>
                  <th width="160" class="text-center">Monthly SL</th>
                  <th width="160" class="text-center">Annually</th>
                  <th width="160" class="text-center">Total</th>
                  <th width="160" class="text-center">Used VL</th>
                  <th width="160" class="text-center">Used SL</th>
                  <th width="160" class="text-center">Rem. Leave</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>

        {{-- SICK LEAVE --}}
        <div class="tab-pane fade" id="pane-sl" role="tabpanel" aria-labelledby="tab-sl">
          <div class="table-responsive">
            <table class="table table-hover align-middle w-100" id="sickTable">
              <thead class="table-light">
                <tr>
                  <th width="90">No.</th>
                  <th>Name</th>
                  <th width="220" class="text-center">Sick Leave</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>

        {{-- VACATION LEAVE --}}
        <div class="tab-pane fade" id="pane-vl" role="tabpanel" aria-labelledby="tab-vl">
          <div class="table-responsive">
            <table class="table table-hover align-middle w-100" id="vacationTable">
              <thead class="table-light">
                <tr>
                  <th width="90">No.</th>
                  <th>Name</th>
                  <th width="220" class="text-center">Vacation Leave</th>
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

{{-- EMPLOYEE LIST MODAL (when search icon clicked) --}}
<div class="modal fade" id="employeeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">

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
              {{-- load via ajax if needed --}}
            </select>
          </div>

          <div class="col-lg-4">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" id="empFilterDepartment">
              <option value="">All</option>
              {{-- load via ajax if needed --}}
            </select>
          </div>

          <div class="col-lg-4 d-flex justify-content-lg-end">
            <button class="btn btn-outline-secondary" id="btnEmpRefresh" type="button">
              <i class="bi bi-arrow-clockwise"></i> Refresh
            </button>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="employeeTable">
            <thead class="table-light">
              <tr>
                <th width="80">No.</th>
                <th width="140">Code</th>
                <th>Name</th>
                <th width="180">Designation</th>
                <th width="240">Department</th>
                <th width="200">Branch</th>
                <th width="120"></th>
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

  // ===== main tables =====
  const summaryTable = $('#summaryTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    scrollX: true
  });

  const sickTable = $('#sickTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    scrollX: true
  });

  const vacationTable = $('#vacationTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    scrollX: true
  });

  // ===== employee modal table =====
  const employeeTable = $('#employeeTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: true,
    lengthChange: true,
    scrollX: true,
    columnDefs: [{ targets: -1, orderable: false, searchable: false }]
  });

  // bootstrap modal instance
  const empModalEl = document.getElementById('employeeModal');
  const empModal = new bootstrap.Modal(empModalEl);

  // open modal from search icon
  $('#btnPickEmployee').on('click', function(){
    empModal.show();
    loadEmployees(); // load every open (simple)
  });

  // refresh inside modal
  $('#btnEmpRefresh').on('click', loadEmployees);
  $('#empFilterBranch, #empFilterDepartment').on('change', loadEmployees);

  // when year changes, reload active tab data if employee selected
  $('#filterYear').on('change', function(){
    if($('#employeeId').val()) loadActiveTab();
  });

  // when switching tabs, load that tab (if employee selected)
  $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function(){
    if($('#employeeId').val()) loadActiveTab();
  });

  // ===== load helpers =====
  function loadActiveTab(){
    const active = document.querySelector('#lciTabs .nav-link.active')?.id;
    if(active === 'tab-summary') loadSummary();
    if(active === 'tab-sl') loadSick();
    if(active === 'tab-vl') loadVacation();
  }

  function loadSummary(){
    ajaxRequest({
      method: 'GET',
      url: '/report/leave-credit/individual/summary', // <-- change to your real route
      data: {
        employee_id: $('#employeeId').val(),
        year: $('#filterYear').val()
      },
      successCallback: (res) => renderSummary(res.data || []),
      errorCallback: () => renderSummary([])
    });
  }

  function loadSick(){
    ajaxRequest({
      method: 'GET',
      url: '/report/leave-credit/individual/sick', // <-- change to your real route
      data: {
        employee_id: $('#employeeId').val(),
        year: $('#filterYear').val()
      },
      successCallback: (res) => renderSick(res.data || []),
      errorCallback: () => renderSick([])
    });
  }

  function loadVacation(){
    ajaxRequest({
      method: 'GET',
      url: '/report/leave-credit/individual/vacation', // <-- change to your real route
      data: {
        employee_id: $('#employeeId').val(),
        year: $('#filterYear').val()
      },
      successCallback: (res) => renderVacation(res.data || []),
      errorCallback: () => renderVacation([])
    });
  }

  function loadEmployees(){
    ajaxRequest({
      method: 'GET',
      url: '/report/employee/list', // <-- change to your real route
      data: {
        branch_id: $('#empFilterBranch').val(),
        department_id: $('#empFilterDepartment').val()
      },
      successCallback: (res) => renderEmployees(res.data || []),
      errorCallback: () => renderEmployees([])
    });
  }

  // ===== render functions =====
  function renderSummary(rows){
    summaryTable.clear();
    rows.forEach((r,i)=>{
      summaryTable.row.add([
        i+1,
        r.employee_name ?? '',
        r.rem_vl ?? 0,
        r.rem_sl ?? 0,
        r.monthly_vl ?? 0,
        r.monthly_sl ?? 0,
        r.annually ?? 0,
        r.total ?? 0,
        r.used_vl ?? 0,
        r.used_sl ?? 0,
        r.remaining ?? 0
      ]);
    });
    summaryTable.draw();
  }

  function renderSick(rows){
    sickTable.clear();
    rows.forEach((r,i)=>{
      sickTable.row.add([
        i+1,
        r.employee_name ?? '',
        r.sick_leave ?? 0
      ]);
    });
    sickTable.draw();
  }

  function renderVacation(rows){
    vacationTable.clear();
    rows.forEach((r,i)=>{
      vacationTable.row.add([
        i+1,
        r.employee_name ?? '',
        r.vacation_leave ?? 0
      ]);
    });
    vacationTable.draw();
  }

  function renderEmployees(rows){
    employeeTable.clear();

    rows.forEach((r,i)=>{
      const id = r.id ?? r.employee_id ?? '';
      const name = r.employee_name ?? r.name ?? '';
      employeeTable.row.add([
        i+1,
        r.code ?? r.emp_code ?? r.employee_code ?? '',
        name,
        r.designation ?? '',
        r.department ?? r.department_name ?? '',
        r.branch ?? r.branch_name ?? '',
        `<button type="button" class="btn btn-sm btn-link fw-semibold" data-pick-emp="1" data-id="${id}" data-name="${escapeHtml(name)}">Select</button>`
      ]);
    });

    employeeTable.draw();
  }

  // select employee from modal (event delegation)
  $('#employeeTable tbody').on('click', 'button[data-pick-emp="1"]', function(){
    const id = $(this).data('id');
    const name = $(this).data('name');

    $('#employeeId').val(id);
    $('#employeeName').val(name);

    empModal.hide();

    // load current active tab
    loadActiveTab();
  });

  function escapeHtml(str){
    return String(str ?? '')
      .replaceAll('&','&amp;')
      .replaceAll('<','&lt;')
      .replaceAll('>','&gt;')
      .replaceAll('"','&quot;')
      .replaceAll("'","&#039;");
  }

});
</script>
@endpush
