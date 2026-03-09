@extends('layouts.app')

@section('title', 'Employee Information')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
<style>
  #empHeaderSearch{
    width:280px;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="employee_information" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Employee Information</h5>
        <small class="text-muted">Filter employees by status, type, branch, department, or name.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <input type="text"
               id="empHeaderSearch"
               class="form-control form-control-sm table-search"
               placeholder="Search employee...">

        <button class="btn btn-warning btn-sm fw-semibold" id="btnDownload" type="button">
          <i class="bi bi-download"></i> Download
        </button>

        <button class="btn btn-success btn-sm fw-semibold" id="btnPrint" type="button">
          <i class="bi bi-printer"></i> Print
        </button>
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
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

          <div class="col-lg-4 col-md-3">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value="">All Branch</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>

          <div class="col-lg-4 col-md-3">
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

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="employeeInfoTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="260">Name</th>
                <th width="120">Em ID</th>
                <th width="260">Present Address</th>
                <th width="180">Current Position</th>
                <th width="140">Contact #</th>
                <th width="130">Date Hired</th>
                <th width="160">Date of Permanency</th>
                <th width="130">Date of Birth</th>
                <th width="90" class="text-end">Age</th>
                <th width="120">Gender</th>
                <th width="140">Civil Status</th>
                <th width="220">Department/Branch</th>
                <th width="120" class="text-end">Salary Grade</th>
                <th width="120" class="text-end">Benefits</th>
                <th width="120" class="text-end">Total</th>
                <th width="130">Effective Date</th>
                <th width="140">SSS</th>
                <th width="140">PhilHealth</th>
                <th width="180">Pag-Ibig Tracking No.</th>
                <th width="160">Pag-Ibig MID No.</th>
                <th width="140">BIR</th>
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
      const ctx = this;
      t = setTimeout(() => fn.apply(ctx, args), delay);
    }
  }

  function pick(obj, keys, fallback=''){
    for(const k of keys){
      if(obj && obj[k] !== undefined && obj[k] !== null && String(obj[k]).trim() !== ''){
        return obj[k];
      }
    }
    return fallback;
  }

  function money(value){
    const n = parseFloat(value);
    if (isNaN(n)) return '';
    return n.toLocaleString(undefined, {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2
    });
  }

  const table = $('#employeeInfoTable').DataTable({
    processing: false,
    paging: true,
    searching: true,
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
      { targets:[9,13,14,15], className:'text-end' }
    ],
    language: {
      emptyTable: 'No employee records found.'
    }
  });

  $('#empHeaderSearch').on('keyup', function(){
    table.search(this.value).draw();
  });

  const s2 = { width:'resolve', dropdownAutoWidth:false };
  if($.fn.select2){
    $('#filterStatus').select2({ ...s2, minimumResultsForSearch: Infinity });
    $('#filterType').select2({ ...s2, placeholder:'All', allowClear:true });
    $('#filterBranch').select2({ ...s2, placeholder:'All Branch', allowClear:true });
    $('#filterDepartment').select2({ ...s2, placeholder:'All Department', allowClear:true });
  }

  const autoReload = debounce(loadEmployees, 300);
  $('#filterStatus, #filterType, #filterBranch, #filterDepartment').on('change', autoReload);

  $('#btnPrint').on('click', () => window.print());

  $('#btnDownload').on('click', function(){
    const params = $.param({
      status: $('#filterStatus').val(),
      type: $('#filterType').val(),
      branch: $('#filterBranch').val(),
      department: $('#filterDepartment').val(),
      employee: $('#empHeaderSearch').val()
    });

    window.location.href = `{{ route('report.employee.information.download') }}?` + params;
  });

  loadEmployees();

  function loadEmployees(){
    ajaxRequest({
      method: 'GET',
      url: `{{ route('report.employee.information.list') }}`,
      data: {
        status: $('#filterStatus').val(),
        type: $('#filterType').val(),
        branch: $('#filterBranch').val(),
        department: $('#filterDepartment').val(),
        employee: $('#empHeaderSearch').val()
      },
      successCallback: function(res){
        render(res.data || []);
      },
      errorCallback: function(xhr){
        console.error(xhr);
        render([]);
      }
    });
  }

  function render(rows){
    table.clear();

    rows.forEach((r, i) => {
      const fullname = `${pick(r,['lname'])}, ${pick(r,['fname'])} ${pick(r,['mname'])}`.replace(/\s+/g,' ').trim();
      const deptBranch = `${pick(r,['branch_name'])} ${pick(r,['department_name'])}`.replace(/\s+/g,' ').trim();
      const totalComp = (parseFloat(r.salary_grade_amount || 0) + parseFloat(r.benefits_amount || 0));

      table.row.add([
        i + 1,
        fullname.replace(/,\s*$/, ''),
        pick(r,['ecode','dtrid'], ''),
        pick(r,['present_address'], ''),
        pick(r,['designation'], ''),
        pick(r,['contactno'], ''),
        pick(r,['entrydate'], ''),
        pick(r,['dateperma'], ''),
        pick(r,['bdate'], ''),
        pick(r,['age'], ''),
        pick(r,['sex'], ''),
        pick(r,['cstatus'], ''),
        deptBranch,
        money(pick(r,['salary_grade_amount'], 0)),
        money(pick(r,['benefits_amount'], 0)),
        money(totalComp),
        pick(r,['dateeffect'], ''),
        pick(r,['sssno'], ''),
        pick(r,['philno'], ''),
        pick(r,['pagibigtrack'], ''),
        pick(r,['pagibigmid'], ''),
        pick(r,['tin'], '')
      ]);
    });

    table.draw();
  }

});
</script>
@endpush