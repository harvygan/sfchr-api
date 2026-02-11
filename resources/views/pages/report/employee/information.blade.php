@extends('layouts.app')

@section('title', 'Employee Information')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
@endpush

@section('content')
<div class="tab-pane fade show active" id="employee_information" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Employee Information</h4>
        <small class="text-muted">Filter employees by status, branch, and department.</small>
      </div>

      {{-- ACTION BUTTONS (TOP RIGHT) --}}
      <div class="d-flex gap-2 emp-actions">
        <button class="btn btn-primary" id="btnFind" type="button">
          <i class="bi bi-search"></i> Find
        </button>

        <button class="btn btn-success fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>

        <button class="btn btn-warning fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
      </div>
    </div>
  </div>

  {{-- FILTER BAR --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body">
      <div class="row g-3 align-items-center">

        {{-- Status --}}
        <div class="col-lg-2 col-md-3">
          <select class="form-select" id="filterStatus">
            <option value="Active" selected>Active</option>
            <option value="Inactive">Inactive</option>
            <option value="All">All</option>
          </select>
        </div>

        {{-- Category / Type  --}}
        <div class="col-lg-2 col-md-3">
          <select class="form-select" id="filterType">
            <option value="" selected>All</option>
            <option value="Regular">Regular</option>
            <option value="Probationary">Probationary</option>
            <option value="Contractual">Contractual</option>
          </select>
        </div>

        {{-- Branch --}}
        <div class="col-lg-4 col-md-6">
          <label class="form-label fw-semibold mb-1">Branch</label>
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
        <div class="col-lg-4 col-md-6">
          <label class="form-label fw-semibold mb-1">Department</label>
          <select class="form-select" id="filterDepartment">
            <option value="">All Department</option>
          </select>
        </div>

      </div>
    </div>
  </div>

  {{-- TABLE --}}
  <div class="card shadow-sm">
    <div class="card-body">

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="employeeInfoTable">
          <thead class="table-light">
            <tr>
              <th width="70">No.</th>
              <th width="260">Name</th>
              <th width="140">Em ID</th>
              <th>Present Address</th>
              <th width="150">Current Position</th>
              <th width="160">Contact #</th>
              <th width="130">Date Hired</th>
              <th width="160">Date of Permanency</th>
              <th width="130">Date of Birth</th>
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

  const table = $('#employeeInfoTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    scrollX: true
  });

  // events
  $('#btnFind').on('click', loadEmployees);
  $('#btnPrint').on('click', () => window.print());
  $('#btnDownload').on('click', function(){
    alert('Connect download/export route for Employee Information');
  });

  // initial load
  loadDepartments();
  loadEmployees();

  function loadDepartments(){
    // optional: replace with your real route
    ajaxRequest({
      method: 'GET',
      url: '/report/employee-info/departments',
      successCallback: function(res){
        const deps = res.data || [];
        const d = $('#filterDepartment').empty().append('<option value="">All Department</option>');
        deps.forEach(x => d.append(`<option value="${x.id ?? x.name}">${x.name ?? x}</option>`));
      },
      errorCallback: function(){
        // keep default
      }
    });
  }

  function loadEmployees(){
    ajaxRequest({
      method: 'GET',
      url: '/report/employee-info/list', // <-- change to your actual route
      data: {
        status: $('#filterStatus').val(),
        type: $('#filterType').val(),
        branch: $('#filterBranch').val(),
        department: $('#filterDepartment').val()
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
        r.name ?? r.employee_name ?? '',
        r.em_id ?? r.employee_id ?? r.id_number ?? '',
        r.present_address ?? r.address ?? '',
        r.current_position ?? r.position ?? '',
        r.contact_no ?? r.contact ?? '',
        r.date_hired ?? '',
        r.date_permanency ?? r.date_of_permanency ?? '',
        r.date_birth ?? r.birthdate ?? ''
      ]);
    });

    table.draw();
  }

});
</script>
@endpush
