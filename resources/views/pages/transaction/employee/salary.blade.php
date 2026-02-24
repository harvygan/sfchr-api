@extends('layouts.app')

@section('title', 'Salary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  .sal-controls .form-select,
  .sal-controls .form-control,
  .sal-controls .btn{ height: 38px; }

  .sal-controls .btn{
    padding: 0 14px;
    white-space: nowrap;
    display: inline-flex;
    align-items: center;
    gap: 6px;
  }

  table.dataTable thead th{
    font-weight: 800;
    vertical-align: middle;
  }

  .salary-select{
    min-width: 180px;
    height: 34px;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="salary_setup" role="tabpanel">

  {{-- ✅ HEADER (Refresh + Search moved here) --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

      <div>
        <h4 class="fw-bold mb-1">Salary Setup</h4>
        <small class="text-muted">Manage employee salary grades and computed salary breakdown.</small>
      </div>

      <div class="d-flex align-items-center gap-2">

        {{-- Search --}}
        <div class="input-group" style="width: 260px;">
          <span class="input-group-text bg-white">
            <i class="bi bi-search"></i>
          </span>
          <input type="text" class="form-control" id="customSearch" placeholder="Search employee...">
        </div>

        {{-- Refresh --}}
        <button class="btn btn-success fw-semibold" id="btnRefresh" type="button">
          <i class="bi bi-arrow-clockwise"></i> Refresh
        </button>

      </div>
    </div>
  </div>

  {{-- FILTER BAR --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body sal-controls">
      <div class="row g-3 align-items-end">

        <div class="col-lg-3 col-md-4">
          <label class="form-label fw-semibold mb-1">Branch</label>
          <select class="form-select" id="filterBranch">
            <option value="">-- All Branch --</option>
          </select>
        </div>

        <div class="col-lg-4 col-md-5">
          <label class="form-label fw-semibold mb-1">Department</label>
          <select class="form-select" id="filterDepartment">
            <option value="">-- All Department --</option>
          </select>
        </div>

      </div>
    </div>
  </div>

  {{-- TABLE --}}
  <div class="card shadow-sm">
    <div class="card-body">

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="salaryTable">
          <thead class="table-light">
            <tr>
              <th width="70" class="text-center">No.</th>
              <th>Name</th>
              <th width="200">Salary</th>
              <th width="120" class="text-center">On Hold</th>
              <th width="140" class="text-center">Probationary</th>
              <th width="140" class="text-end">Month</th>
              <th width="140" class="text-end">Half Month</th>
              <th width="120" class="text-end">Day</th>
              <th width="120" class="text-end">Hour</th>
              <th width="100" class="text-end">Min</th>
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
$(document).ready(function(){

  const money = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    const val = isNaN(n) ? 0 : n;
    return val.toLocaleString(undefined,{minimumFractionDigits:2, maximumFractionDigits:2});
  };

  // ✅ DataTable (disable default search box)
  const salaryDT = $('#salaryTable').DataTable({
    processing:true,
    paging:true,
    searching:true,
    ordering:true,
    lengthChange:true,
    scrollX:true,
    dom: 't<"d-flex justify-content-between align-items-center mt-2"lip>',
  });

  // ✅ Custom search (header search input)
  $('#customSearch').on('keyup', function(){
    salaryDT.search(this.value).draw();
  });

  // ✅ Refresh button
  $('#btnRefresh').on('click', function(){
    loadSalaryTable();
  });

  // Filters
  $('#filterBranch').on('change', function(){
    loadDepartments($(this).val());
    loadSalaryTable();
  });

  $('#filterDepartment').on('change', loadSalaryTable);

  loadBranches();
  loadSalaryTable();

  function loadBranches(){
    ajaxRequest({
      method:'GET',
      url:'/branches/list', // ✅ change
      data:{},
      successCallback:function(res){
        const rows = res.data || [];
        const $b = $('#filterBranch');
        $b.empty().append('<option value="">-- All Branch --</option>');
        rows.forEach(r=>{
          $b.append(`<option value="${r.id}">${r.branch_name}</option>`);
        });
      }
    });
  }

  function loadDepartments(branchId){
    ajaxRequest({
      method:'GET',
      url:'/departments/list', // ✅ change
      data:{ branch_id: branchId || '' },
      successCallback:function(res){
        const rows = res.data || [];
        const $d = $('#filterDepartment');
        $d.empty().append('<option value="">-- All Department --</option>');
        rows.forEach(r=>{
          $d.append(`<option value="${r.id}">${r.department_name}</option>`);
        });
      }
    });
  }

  function loadSalaryTable(){
    ajaxRequest({
      method:'GET',
      url:'/salary/setup/list', // ✅ change
      data:{
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
      },
      successCallback:function(res){
        renderSalary(res.data || []);
      },
      errorCallback:function(){
        renderSalary([]);
      }
    });
  }

  function renderSalary(rows){
    salaryDT.clear();

    rows.forEach((r,i)=>{
      salaryDT.row.add([
        `<div class="text-center">${i+1}</div>`,
        r.employee_name,
        makeSalarySelect(r),
        `<div class="text-center"><input type="checkbox" ${r.on_hold ? 'checked':''}></div>`,
        `<div class="text-center"><input type="checkbox" ${r.probationary ? 'checked':''}></div>`,
        `<div class="text-end">${money(r.month)}</div>`,
        `<div class="text-end">${money(r.half_month)}</div>`,
        `<div class="text-end">${money(r.day)}</div>`,
        `<div class="text-end">${money(r.hour)}</div>`,
        `<div class="text-end">${money(r.minute)}</div>`,
      ]);
    });

    salaryDT.draw();
  }

  function makeSalarySelect(r){
    return `
      <select class="form-select form-select-sm salary-select">
        <option>${r.salary_grade ?? '-- Select --'}</option>
      </select>
    `;
  }

});
</script>
@endpush
