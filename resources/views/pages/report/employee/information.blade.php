@extends('layouts.app')

@section('title', 'Employee Information')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  .leave-actions .btn{
    height: 38px;
    display: inline-flex;
    align-items: center;
    gap: 6px;
  }

  .input-group .form-control{
    height: 38px;
    padding: 0 .75rem;
  }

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
<div class="tab-pane fade show active" id="employee_information" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Employee Information</h4>
        <small class="text-muted">Filter employees by status, type, branch, department, or name.</small>
      </div>

      {{-- HEADER ACTION BUTTONS --}}
      <div class="d-flex gap-2 leave-actions">
        <button class="btn btn-primary" id="btnSearch" type="button">
          <i class="bi bi-search"></i> Search
        </button>
        <button class="btn btn-warning fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>
        <button class="btn btn-success fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>
  </div>

  {{-- FILTER BAR --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body">
      <div class="d-flex align-items-center gap-3 flex-wrap">

        {{-- LEFT FILTERS (take remaining space) --}}
        <div class="d-flex flex-grow-1 gap-3 flex-wrap">

          {{-- Status --}}
          <div class="flex-fill" style="min-width:120px;">
            <label class="form-label fw-semibold mb-1">Status</label>
            <select class="form-select" id="filterStatus">
              <option value="">All</option>
              <option value="1">Active</option>
              <option value="0">Inactive</option>
            </select>
          </div>

          {{-- Type --}}
          <div class="flex-fill" style="min-width:140px;">
            <label class="form-label fw-semibold mb-1">Type</label>
            <select class="form-select" id="filterType">
              <option value="" selected>All</option>
              @foreach($emremarks as $emremark)
                <option value="{{ $emremark->id }}">{{ $emremark->title }}</option>
              @endforeach
            </select>
          </div>

          {{-- Branch --}}
          <div class="flex-fill" style="min-width:200px;">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          {{-- Department --}}
          <div class="flex-fill" style="min-width:180px;">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value="">All Department</option>
              @foreach($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>

        </div>

        {{-- RIGHT EMPLOYEE SEARCH --}}
        <div style="min-width:280px; max-width:320px;">
          <label class="form-label fw-semibold mb-1">Employee</label>
          <div class="input-group">
            <input type="text" class="form-control" id="filterEmployee" placeholder="Type name">
            <button class="btn btn-outline-secondary" type="button" id="btnEmployeeSearch">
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
    searching: false,
    ordering: false,
    lengthChange: true,
    scrollX: true
  });

  // Events
  $('#btnSearch, #btnEmployeeSearch').on('click', loadEmployees);
  $('#filterStatus, #filterType, #filterBranch, #filterDepartment').on('change', loadEmployees);
  $('#filterEmployee').on('keypress', function(e){
    if(e.which === 13) loadEmployees();
  });

  $('#btnPrint').on('click', () => window.print());

  $('#btnDownload').on('click', function(){

    const params = $.param({
      status: $('#filterStatus').val(),
      type: $('#filterType').val(),
      branch: $('#filterBranch').val(),
      department: $('#filterDepartment').val(),
      employee: $('#filterEmployee').val()
    });

    window.location.href = '/report/employee-information/download?' + params;

  });

  // Initial load
  loadDepartments();
  loadEmployees();

  function loadDepartments(){
    ajaxRequest({
      method: 'GET',
      url: '/report/employee-info/departments',
      successCallback: function(res){
        const deps = res.data || [];
        const d = $('#filterDepartment').empty().append('<option value="">All Department</option>');
        deps.forEach(x => d.append(`<option value="${x.id ?? x.name}">${x.name ?? x}</option>`));
      },
      errorCallback: function(){}
    });
  }

  function loadEmployees(){

    ajaxRequest({
      method: 'GET',
      url: '/report/employee-information/list', // ✅ corrected route
      data: {
        status: $('#filterStatus').val(),
        type: $('#filterType').val(),
        branch: $('#filterBranch').val(),
        department: $('#filterDepartment').val(),
        employee: $('#filterEmployee').val()
      },
      successCallback: function(res){
        console.log(res.data);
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
              `${r.fname ?? ''} ${r.mname ?? ''} ${r.lname ?? ''}`.trim(),
              r.ecode ?? '',
              r.branch ?? '',
              r.designation ?? r.empos ?? '',
              r.philno ?? '',
              r.entrydate ?? '',
              r.dateperma ?? '',
              r.bday ?? ''
          ]);
      });
      table.draw();
  }

});
</script>
@endpush
