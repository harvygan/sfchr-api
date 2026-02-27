@extends('layouts.app')

@section('title', 'Employee Information')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  /* ===== Header buttons (employee style) ===== */
  #employee_information .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }
  #empHeaderSearch{ height:38px; }

  /* ===== Filters block ===== */
  .emp-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .emp-filters .form-select{
    height:38px;
  }

  /* Prevent scroll wrapper problems */
  #employee_information .dataTables_wrapper,
  #employee_information .dataTables_scroll,
  #employee_information .dataTables_scrollBody{
    width:100% !important;
  }
  #employee_information .dataTables_scrollBody{
    overflow: visible !important;
  }
  #employeeInfoTable{
    width:100% !important;
  }
  #employeeInfoTable th,
  #employeeInfoTable td{
    white-space: nowrap;
    vertical-align: middle;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="employee_information" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <!-- ===== HEADER (Search moved here) ===== -->
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Employee Information</h5>
        <small class="text-muted">
          Filter employees by status, type, branch, department, or name.
        </small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text" id="empHeaderSearch"
               class="form-control form-control-sm"
               placeholder="Search employee..."
               style="width:280px;">

        <button class="btn btn-warning btn-sm fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>

        <button class="btn btn-success btn-sm fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <!-- ===== FILTERS ===== -->
      <div class="emp-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-2 col-md-3">
            <label class="form-label fw-semibold mb-1">Status</label>
            <select class="form-select" id="filterStatus">
              <option value="">All</option>
              <option value="1">Active</option>
              <option value="0">Inactive</option>
            </select>
          </div>

          <div class="col-lg-2 col-md-3">
            <label class="form-label fw-semibold mb-1">Type</label>
            <select class="form-select" id="filterType">
              <option value="">All</option>
              @foreach($emremarks as $emremark)
                <option value="{{ $emremark->id }}">{{ $emremark->title }}</option>
              @endforeach
            </select>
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

        </div>
      </div>

      <!-- ===== TABLE ===== -->
      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="employeeInfoTable">
            <thead class="table-light text-uppercase small">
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

</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  function debounce(fn, delay=350){
    let t;
    return function(){
      clearTimeout(t);
      const args = arguments;
      t = setTimeout(()=>fn.apply(this,args), delay);
    }
  }

  const table = $('#employeeInfoTable').DataTable({
    processing: true,
    paging: true,
    searching: true,
    ordering: false,
    lengthChange: true,
    autoWidth:false,
    scrollX:false,
    dom:
      "<'dt-top row mb-2'l>" +
      "<'dt-scroll'rt>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'ip>"
  });

  // Header search
  $('#empHeaderSearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  const autoReload = debounce(loadEmployees, 300);

  $('#filterStatus, #filterType, #filterBranch, #filterDepartment')
    .on('change', autoReload);

  $('#btnPrint').on('click', () => window.print());

  $('#btnDownload').on('click', function(){
    const params = $.param({
      status: $('#filterStatus').val(),
      type: $('#filterType').val(),
      branch: $('#filterBranch').val(),
      department: $('#filterDepartment').val()
    });
    window.location.href = '/report/employee-information/download?' + params;
  });

  loadEmployees();

  function loadEmployees(){
    ajaxRequest({
      method: 'GET',
      url: '/report/employee-information/list',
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