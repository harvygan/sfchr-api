@extends('layouts.app')

@section('title', 'Salary')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #salary_setup .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  #salarySearch{
    width:260px;
  }

  #salaryTable{
    width:100% !important;
    margin:0 !important;
  }

  #salaryTable th,
  #salaryTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  .salary-select{
    min-width:180px;
    height:34px;
  }

  .salary-check{
    width:18px;
    height:18px;
  }

  .salary-num{
    text-align:right;
    font-variant-numeric: tabular-nums;
  }

  .salary-status{
    font-size:.82rem;
    color:#64748b;
  }

  #salaryTable .select2-container{
    min-width:180px !important;
  }

  #salaryTable .select2-container .select2-selection--single{
    height:34px !important;
    min-height:34px !important;
    border-radius:8px !important;
    display:flex !important;
    align-items:center !important;
    border:1px solid #ced4da !important;
  }

  #salaryTable .select2-container .select2-selection__rendered{
    line-height:32px !important;
    padding-left:10px !important;
    padding-right:28px !important;
  }

  #salaryTable .select2-container .select2-selection__arrow{
    height:32px !important;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="salary_setup" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Salary Setup</h5>
        <small class="text-muted">Manage employee salary grades and computed salary breakdown.</small>
      </div>

      <div class="d-flex align-items-center gap-2">
        <div class="salary-status" id="salaryAutoSaveStatus">Auto-save ready</div>

        <input
          type="text"
          id="salarySearch"
          class="form-control form-control-sm table-search"
          placeholder="Search employee..."
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="filterBranch">
              <option value=""> All Branch </option>
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="filterDepartment">
              <option value=""> All Department </option>
            </select>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <div class="table-scroll">
          <table class="table table-hover align-middle mb-0 w-100" id="salaryTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70" class="text-center">No.</th>
                <th>Name</th>
                <th width="220">Salary</th>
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

</div>
@endsection

@push('scripts')
<script>
$(document).ready(function () {

  const branchUrl = @json(route('transaction.employee.salary.branches'));
  const departmentUrl = @json(route('transaction.employee.salary.departments'));
  const listUrl = @json(route('transaction.employee.salary.list'));
  const saveUrl = @json(route('transaction.employee.salary.save'));

  let saveTimer = null;
  let saving = false;

  const dtDom =
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

  const money = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    const val = isNaN(n) ? 0 : n;
    return val.toLocaleString(undefined,{
      minimumFractionDigits:2,
      maximumFractionDigits:2
    });
  };

  function setStatus(message, type = 'idle'){
    const $status = $('#salaryAutoSaveStatus');
    $status.text(message);

    if(type === 'saving'){
      $status.css('color', '#2563eb');
    }else if(type === 'saved'){
      $status.css('color', '#16a34a');
    }else if(type === 'error'){
      $status.css('color', '#dc2626');
    }else{
      $status.css('color', '#64748b');
    }
  }

  function escapeHtml(str){
    return String(str ?? '')
      .replaceAll('&','&amp;')
      .replaceAll('<','&lt;')
      .replaceAll('>','&gt;')
      .replaceAll('"','&quot;')
      .replaceAll("'","&#039;");
  }

  const salaryDT = $('#salaryTable').DataTable({
    paging:true,
    searching:true,
    ordering:true,
    lengthChange:true,
    autoWidth:false,
    responsive:false,
    scrollX:true,
    dom:dtDom,
    columnDefs:[
      { targets:[0,3,4], className:'text-center' },
      { targets:[5,6,7,8,9], className:'text-end salary-num' }
    ],
    language: {
      emptyTable: 'No salary setup records found.'
    }
  });

  const s2Base = {
    width:'resolve',
    dropdownAutoWidth:false
  };

  if($.fn.select2){
    $('#filterBranch').select2({
      ...s2Base,
      placeholder:' All Branch ',
      allowClear:true
    });

    $('#filterDepartment').select2({
      ...s2Base,
      placeholder:' All Department ',
      allowClear:true
    });
  }

  $('#salarySearch').on('keyup', function(){
    salaryDT.search(this.value).draw();
  });

  $('#filterBranch').on('change', function(){
    loadDepartments($(this).val(), function () {
      loadSalaryTable();
    });
  });

  $('#filterDepartment').on('change', function(){
    loadSalaryTable();
  });

  $(document).on('change', '.salary-select, .salary-check', function(){
    const employeeId = $(this).data('employee-id');
    scheduleSave(employeeId);
  });

  loadBranches();

  function loadBranches(){
    ajaxRequest({
      method:'GET',
      url: branchUrl,
      data:{},
      successCallback:function(res){
        const rows = (res && res.data) ? res.data : [];
        const $branch = $('#filterBranch');

        $branch.empty().append('<option value=""> All Branch </option>');

        rows.forEach((r) => {
          const id = r.id ?? '';
          const name = r.name ?? '';
          $branch.append(`<option value="${id}">${escapeHtml(name)}</option>`);
        });

        if($.fn.select2){
          $branch.trigger('change.select2');
        }

        loadDepartments($branch.val(), function () {
          loadSalaryTable();
        });
      },
      errorCallback:function(){
        const $branch = $('#filterBranch');
        $branch.empty().append('<option value=""> All Branch </option>');
        if($.fn.select2){
          $branch.trigger('change.select2');
        }
        loadSalaryTable();
      }
    });
  }

  function loadDepartments(branchId, callback = null){
    ajaxRequest({
      method:'GET',
      url: departmentUrl,
      data:{ branch_id: branchId || '' },
      successCallback:function(res){
        const rows = (res && res.data) ? res.data : [];
        const $department = $('#filterDepartment');

        $department.empty().append('<option value=""> All Department </option>');

        rows.forEach((r) => {
          const id = r.id ?? '';
          const name = r.name ?? '';
          $department.append(`<option value="${id}">${escapeHtml(name)}</option>`);
        });

        if($.fn.select2){
          $department.trigger('change.select2');
        }

        if(typeof callback === 'function'){
          callback();
        }
      },
      errorCallback:function(){
        const $department = $('#filterDepartment');
        $department.empty().append('<option value=""> All Department </option>');
        if($.fn.select2){
          $department.trigger('change.select2');
        }

        if(typeof callback === 'function'){
          callback();
        }
      }
    });
  }

  function loadSalaryTable(){
    setStatus('Loading…', 'saving');

    ajaxRequest({
      method:'GET',
      url:listUrl,
      data:{
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val()
      },
      successCallback:function(res){
        renderSalary((res && res.data) ? res.data : []);
        setStatus('Loaded', 'saved');
      },
      errorCallback:function(){
        renderSalary([]);
        setStatus('Failed to load', 'error');
      }
    });
  }

  function renderSalary(rows){
    salaryDT.clear();

    rows.forEach((r, i) => {
      salaryDT.row.add([
        i + 1,
        escapeHtml(r.employee_name ?? ''),
        makeSalarySelect(r),
        `<input type="checkbox" class="form-check-input salary-check" data-employee-id="${r.employee_id ?? ''}" data-check-type="on_hold" ${Number(r.on_hold ?? 0) ? 'checked' : ''}>`,
        `<input type="checkbox" class="form-check-input salary-check" data-employee-id="${r.employee_id ?? ''}" data-check-type="probationary" ${Number(r.probationary ?? 0) ? 'checked' : ''}>`,
        money(r.month ?? 0),
        money(r.half_month ?? 0),
        money(r.day ?? 0),
        money(r.hour ?? 0),
        money(r.minute ?? 0)
      ]);
    });

    salaryDT.draw(false);
    initSalarySelect2();
  }

  function makeSalarySelect(r){
    const currentValue = r.salary_grade_id ?? '';
    const options = Array.isArray(r.salary_options) ? r.salary_options : [];

    let html = `<select class="form-select form-select-sm salary-select" data-employee-id="${r.employee_id ?? ''}">`;
    html += `<option value="0"> Select </option>`;

    options.forEach((opt) => {
      const value = opt.id ?? '';
      const label = opt.code ?? '';
      const selected = String(value) === String(currentValue) ? 'selected' : '';
      html += `<option value="${escapeHtml(value)}" ${selected}>${escapeHtml(label)}</option>`;
    });

    html += `</select>`;
    return html;
  }

 function initSalarySelect2(){
  if(!$.fn.select2){
    return;
  }

  $('#salaryTable .salary-select').each(function(){
    const $select = $(this);

    if($select.hasClass('select2-hidden-accessible')){
      $select.select2('destroy');
    }

    $select.select2({
      width: '100%',
      dropdownAutoWidth: false
    });
  });
}

  function scheduleSave(employeeId){
    clearTimeout(saveTimer);
    setStatus('Changes detected…', 'idle');

    saveTimer = setTimeout(function(){
      saveSalary(employeeId);
    }, 500);
  }

  function saveSalary(employeeId){
    if(saving) return;

    const $salarySelect = $(`.salary-select[data-employee-id="${employeeId}"]`);
    const $onHold = $(`.salary-check[data-employee-id="${employeeId}"][data-check-type="on_hold"]`);
    const $probationary = $(`.salary-check[data-employee-id="${employeeId}"][data-check-type="probationary"]`);

    const salaryGradeId = $salarySelect.val() || 0;
    const onHold = $onHold.is(':checked') ? 1 : 0;
    const probationary = $probationary.is(':checked') ? 1 : 0;

    saving = true;
    setStatus('Saving…', 'saving');

    ajaxRequest({
      method:'POST',
      url:saveUrl,
      data:{
        employee_id: employeeId,
        salary_grade_id: salaryGradeId,
        on_hold: onHold,
        probationary: probationary,
        _token: '{{ csrf_token() }}'
      },
      successCallback:function(){
        saving = false;
        setStatus('Saved', 'saved');
        loadSalaryTable();
      },
      errorCallback:function(xhr){
        saving = false;
        setStatus('Save failed', 'error');

        Swal.fire({
          icon: 'error',
          title: 'Error',
          text: xhr?.responseJSON?.message || 'Unable to save salary setup.'
        });
      }
    });
  }

});
</script>
@endpush