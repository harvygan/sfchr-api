@extends('layouts.app')

@section('title', 'Obligatory Deduction')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  /* controls aligned like your other pages */
  .od-controls .form-select,
  .od-controls .form-control,
  .od-controls .btn{ height: 38px; }

  .od-controls .btn{
    padding: 0 14px;
    white-space: nowrap;
    display: inline-flex;
    align-items: center;
    gap: 6px;
  }

  table.dataTable thead th{ font-weight: 800; vertical-align: middle; }
  .od-input{
    height: 34px;
    padding: 6px 10px;
    text-align: right;
    min-width: 140px;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="obligatory_deduction" role="tabpanel">

  {{-- ✅ HEADER (buttons must be here) --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Obligatory Deduction</h4>
        <small class="text-muted">Filter employees then update obligatory deductions or add additional benefit entries.</small>
      </div>

      <div class="d-flex gap-2">
        <button class="btn btn-warning fw-semibold" id="btnUpdate" type="button">
          <i class="bi bi-pencil-square"></i> Update
        </button>

        <button type="button" class="btn btn-success fw-semibold" id="btnAdditional">
          <i class="bi bi-plus-circle"></i> Additional
        </button>
      </div>
    </div>
  </div>

  {{-- FILTER BAR (Branch, Department, Monthly Period) --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body od-controls">
      <div class="row g-3 align-items-end">

        <div class="col-lg-3 col-md-4">
          <label class="form-label fw-semibold mb-1">Branch</label>
          <select class="form-select" id="filterBranch">
            <option value="">-- All Branch --</option>
            {{-- ajax --}}
          </select>
        </div>

        <div class="col-lg-4 col-md-5">
          <label class="form-label fw-semibold mb-1">Department</label>
          <select class="form-select" id="filterDepartment">
            <option value="">-- All Department --</option>
            {{-- ajax --}}
          </select>
        </div>

        <div class="col-lg-3 col-md-4">
          <label class="form-label fw-semibold mb-1">Monthly Period</label>
          <select class="form-select" id="filterPeriod">
            <option value="1">1st of the Month</option>
            <option value="15" selected>15th of the Month</option>
            <option value="30">End of the Month</option>
          </select>
        </div>

      </div>
    </div>
  </div>

  {{-- TABLE --}}
  <div class="card shadow-sm">
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="obligTable">
          <thead class="table-light">
            <tr>
              <th width="80" class="text-center">No.</th>
              <th>Name</th>
              <th width="160" class="text-center">BS</th>
              <th width="220" class="text-center">PhilHealthNew</th>
              <th width="260" class="text-center">SSS New Contribution</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>

</div>

{{-- ==========================
   MODAL: ADDITIONAL BENEFIT
========================== --}}
<div class="modal fade" id="additionalModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content">

      <div class="modal-header">
        <h4 class="modal-title fw-semibold mb-0">Additional Benefit</h4>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="additionalTable">
            <thead class="table-light">
              <tr>
                <th width="80" class="text-center">No.</th>
                <th>Name</th>
                <th width="220" class="text-center">PhilHealthNew</th>
                <th width="260" class="text-center">SSS New Contribution</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

      <div class="modal-footer">
        <button class="btn btn-warning fw-semibold" type="button" id="btnAdditionalSave">
          <i class="bi bi-download"></i> Save
        </button>
        <button class="btn btn-danger fw-semibold" type="button" data-bs-dismiss="modal">
          <i class="bi bi-x-lg"></i> Close
        </button>
      </div>

    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function(){

  // helpers
  const money = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    const val = isNaN(n) ? 0 : n;
    return val.toLocaleString(undefined,{minimumFractionDigits:2, maximumFractionDigits:2});
  };
  const toNumber = (v) => {
    const n = Number(String(v ?? 0).replace(/,/g,''));
    return isNaN(n) ? 0 : n;
  };
  function escapeHtml(str){
    return String(str ?? '')
      .replaceAll('&','&amp;')
      .replaceAll('<','&lt;')
      .replaceAll('>','&gt;')
      .replaceAll('"','&quot;')
      .replaceAll("'","&#039;");
  }

  // main table
  const obligDT = $('#obligTable').DataTable({
    processing:true,
    paging:true,
    searching:true,
    ordering:true,
    lengthChange:true,
    scrollX:true,
    columnDefs:[
      { targets:[2,3,4], className:'text-end' }
    ]
  });

  // modal table
  let addDT = null;

  // load dropdowns (change routes to yours)
  loadBranches();
  $('#filterBranch').on('change', function(){ loadDepartments($(this).val()); });

  function loadBranches(){
    ajaxRequest({
      method:'GET',
      url:'/branches/list', // ✅ change
      data:{},
      successCallback:function(res){
        const rows = res.data || res || [];
        const $b = $('#filterBranch');
        $b.empty().append(`<option value="">-- All Branch --</option>`);
        rows.forEach(r=>{
          const id = r.id ?? r.branch_id ?? '';
          const name = r.name ?? r.branch_name ?? '';
          $b.append(`<option value="${id}">${escapeHtml(name)}</option>`);
        });
        loadDepartments($b.val());
        loadObligatory();
      }
    });
  }

  function loadDepartments(branchId){
    ajaxRequest({
      method:'GET',
      url:'/departments/list', // ✅ change
      data:{ branch_id: branchId || '' },
      successCallback:function(res){
        const rows = res.data || res || [];
        const $d = $('#filterDepartment');
        $d.empty().append(`<option value="">-- All Department --</option>`);
        rows.forEach(r=>{
          const id = r.id ?? r.department_id ?? '';
          const name = r.name ?? r.department_name ?? '';
          $d.append(`<option value="${id}">${escapeHtml(name)}</option>`);
        });
      }
    });
  }

  // ===== actions in header
  $('#btnUpdate').on('click', function(){
    saveObligatory(); // save what is in table
  });

  $('#btnAdditional').on('click', function(){
    $('#additionalModal').modal('show');
    loadAdditional();
  });

  // reload table when filters change
  $('#filterDepartment,#filterPeriod').on('change', loadObligatory);

  // initial
  loadObligatory();

  function makeInput(empId, field, value){
    return `<input type="number" step="0.01" min="0"
                  class="form-control form-control-sm od-input od-field"
                  data-emp-id="${empId}" data-field="${field}"
                  value="${toNumber(value)}">`;
  }

  function loadObligatory(){
    ajaxRequest({
      method:'GET',
      url:'/report/obligatory-deduction/list', // ✅ change
      data:{
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        period: $('#filterPeriod').val(),
      },
      successCallback:function(res){
        renderObligatory(res.data || []);
      },
      errorCallback:function(){ renderObligatory([]); }
    });
  }

  function renderObligatory(rows){
    obligDT.clear();

    rows.forEach((r,i)=>{
      const empId = r.employee_id ?? r.id ?? '';

      obligDT.row.add([
        `<div class="text-center">${i+1}</div>`,
        escapeHtml(r.employee_name ?? r.name ?? ''),
        `<div class="text-end">${money(r.bs ?? r.basic_salary ?? 0)}</div>`,
        makeInput(empId, 'philhealth_new', r.philhealth_new ?? r.philHealthNew ?? 0),
        makeInput(empId, 'sss_new', r.sss_new ?? r.sssNew ?? 0),
      ]);
    });

    obligDT.draw();
  }

  function saveObligatory(){
    const payload = {};

    $('.od-field').each(function(){
      const empId = $(this).data('emp-id');
      const field = $(this).data('field');
      const value = toNumber($(this).val());
      if(!payload[empId]) payload[empId] = {};
      payload[empId][field] = value;
    });

    ajaxRequest({
      method:'POST',
      url:'/report/obligatory-deduction/update', // ✅ change
      data:{
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        period: $('#filterPeriod').val(),
        items: payload
      },
      successCallback:function(res){
        Swal.fire({
          icon:'success',
          title:'Updated!',
          text: res.message || 'Obligatory deductions updated.',
          timer: 1500,
          showConfirmButton:false
        });
        loadObligatory();
      },
      errorCallback:function(){
        Swal.fire({ icon:'error', title:'Failed', text:'Unable to update. Please try again.' });
      }
    });
  }

  // =============================
  // Additional modal
  // =============================
  function loadAdditional(){
    ajaxRequest({
      method:'GET',
      url:'/report/obligatory-deduction/additional/list', // ✅ change
      data:{
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        period: $('#filterPeriod').val(),
      },
      successCallback:function(res){
        renderAdditional(res.data || []);
      },
      errorCallback:function(){ renderAdditional([]); }
    });
  }

  function renderAdditional(rows){
    // init datatable once
    if(!addDT){
      addDT = $('#additionalTable').DataTable({
        processing:true,
        paging:true,
        searching:true,
        ordering:true,
        lengthChange:true,
        scrollX:true,
        columnDefs:[{ targets:[2,3], className:'text-end' }]
      });
    }

    addDT.clear();
    rows.forEach((r,i)=>{
      const empId = r.employee_id ?? r.id ?? '';
      addDT.row.add([
        `<div class="text-center">${i+1}</div>`,
        escapeHtml(r.employee_name ?? r.name ?? ''),
        makeInput(empId, 'philhealth_new', r.philhealth_new ?? 0),
        makeInput(empId, 'sss_new', r.sss_new ?? 0),
      ]);
    });
    addDT.draw();
  }

  $('#btnAdditionalSave').on('click', function(){
    const payload = {};
    $('#additionalTable .od-field').each(function(){
      const empId = $(this).data('emp-id');
      const field = $(this).data('field');
      const value = toNumber($(this).val());
      if(!payload[empId]) payload[empId] = {};
      payload[empId][field] = value;
    });

    ajaxRequest({
      method:'POST',
      url:'/report/obligatory-deduction/additional/save', // ✅ change
      data:{
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        period: $('#filterPeriod').val(),
        items: payload
      },
      successCallback:function(res){
        Swal.fire({
          icon:'success',
          title:'Saved!',
          text: res.message || 'Additional benefit saved.',
          timer: 1500,
          showConfirmButton:false
        });
        $('#additionalModal').modal('hide');
        loadObligatory();
      },
      errorCallback:function(){
        Swal.fire({ icon:'error', title:'Failed', text:'Unable to save additional benefit.' });
      }
    });
  });

});
</script>
@endpush
