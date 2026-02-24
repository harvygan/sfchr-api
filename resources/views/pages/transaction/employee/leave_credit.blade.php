@extends('layouts.app')

@section('title', 'Leave Credit')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  .lc-controls .form-select,
  .lc-controls .form-control,
  .lc-controls .btn{ height: 38px; }

  .lc-controls .btn{
    padding: 0 14px;
    white-space: nowrap;
    display: inline-flex;
    align-items: center;
    gap: 6px;
  }

  table.dataTable thead th{ font-weight: 800; vertical-align: middle; white-space: nowrap; }

  /* inputs inside table like screenshot */
  .lc-input{
    height: 34px;
    padding: 6px 10px;
    text-align: right;
    min-width: 120px;
  }

  /* plus button inside header */
  .btn-plus{
    width: 28px;
    height: 28px;
    padding: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 4px;
  }

  /* keep header cell content aligned */
  .th-flex{
    display:flex;
    align-items:center;
    justify-content:center;
    gap:8px;
  }

  /* dropdown in cell */
  .lc-select{
    height: 34px;
    min-width: 140px;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="leave_credit" role="tabpanel">

  {{-- HEADER --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Leave Credit</h4>
        <small class="text-muted">Filter by branch/department/year, then update monthly or annual leave credits.</small>
      </div>

      <div class="d-flex gap-2">
         <button class="btn btn-primary fw-semibold" id="btnView" type="button">
          <i class="bi bi-search"></i> View
        </button>
        <button class="btn btn-success fw-semibold" id="btnRefresh" type="button">
          <i class="bi bi-arrow-clockwise"></i> Refresh
        </button>
      </div>
    </div>
  </div>

  {{-- FILTER BAR (Branch, Department, Year, Mode, Refresh) --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body lc-controls">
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

        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold mb-1">Year</label>
          <select class="form-select" id="filterYear">
              @for($y = date('Y'); $y >= date('Y') - 10; $y--)
                  <option value="{{ $y }}" {{ $y == date('Y') ? 'selected' : '' }}>
                      {{ $y }}
                  </option>
              @endfor
          </select>
        </div>

        <div class="col-lg-2 col-md-3">
          <label class="form-label fw-semibold mb-1">&nbsp;</label>
          <select class="form-select" id="filterMode">
            <option value="annually" selected>Annually</option>
            <option value="monthly">Monthly</option>
          </select>
        </div>

      </div>
    </div>
  </div>

  {{-- TABLE --}}
  <div class="card shadow-sm">
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="leaveTable">
          <thead class="table-light">
            <tr>
              <th width="80" class="text-center">No.</th>
              <th>Name</th>

              <th width="140" class="text-center" id="thRemVL">2025<br>Rem. VL</th>
              <th width="140" class="text-center" id="thRemSL">2025<br>Rem. SL</th>

              <th width="170" class="text-center">
                <div class="th-flex">
                  <span>Monthly<br>VL</span>
                  <button class="btn btn-primary btn-sm btn-plus" type="button" id="btnMonthlyVL">
                    <i class="bi bi-plus-lg"></i>
                  </button>
                </div>
              </th>

              <th width="170" class="text-center">
                <div class="th-flex">
                  <span>Monthly<br>SL</span>
                  <button class="btn btn-primary btn-sm btn-plus" type="button" id="btnMonthlySL">
                    <i class="bi bi-plus-lg"></i>
                  </button>
                </div>
              </th>

              <th width="140" class="text-center">Annually</th>
              <th width="140" class="text-center">Total</th>

              <th width="170" class="text-center">Effectivity</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>

</div>

{{-- ==========================
   MONTHLY LEAVE MODAL
========================== --}}
<div class="modal fade" id="monthlyLeaveModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-md modal-dialog-centered">
    <div class="modal-content">

      <div class="modal-header">
        <h4 class="modal-title fw-semibold mb-0">Monthly Leave</h4>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <input type="hidden" id="mlTargetField" value="vl"> {{-- vl or sl --}}
        <div class="row g-3">

          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-5 col-form-label">Vacation Leave</label>
              <div class="col-md-7">
                <input type="number" step="0.01" min="0" class="form-control" id="mlVacation">
              </div>
            </div>
          </div>

          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-5 col-form-label">Sick Leave</label>
              <div class="col-md-7">
                <input type="number" step="0.01" min="0" class="form-control" id="mlSick">
              </div>
            </div>
          </div>

        </div>
      </div>

      <div class="modal-footer">
        <button class="btn btn-primary fw-semibold" type="button" id="btnMlOk">
          <i class="bi bi-check2-square"></i> OK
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

  // ====== helpers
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

  // ====== datatable
  const leaveDT = $('#leaveTable').DataTable({
    processing:true,
    paging:true,
    searching:true,
    ordering:true,
    lengthChange:true,
    scrollX:true,
    columnDefs:[
      { targets:[2,3,4,5,6,7], className:'text-end' }
    ]
  });

  // ====== dropdowns (change to your real routes)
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
        $b.empty().append('<option value="">-- All Branch --</option>');
        rows.forEach(r=>{
          const id = r.id ?? r.branch_id ?? '';
          const name = r.name ?? r.branch_name ?? '';
          $b.append(`<option value="${id}">${escapeHtml(name)}</option>`);
        });
        loadDepartments($b.val());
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
        $d.empty().append('<option value="">-- All Department --</option>');
        rows.forEach(r=>{
          const id = r.id ?? r.department_id ?? '';
          const name = r.name ?? r.department_name ?? '';
          $d.append(`<option value="${id}">${escapeHtml(name)}</option>`);
        });
      }
    });
  }

  // ====== load table
  $('#btnView,#btnRefresh').on('click', loadLeaveCredits);
  loadLeaveCredits();

  function loadLeaveCredits(){
    const year = $('#filterYear').val();
    $('#thRemVL').html(`${year-1}<br>Rem. VL`);
    $('#thRemSL').html(`${year-1}<br>Rem. SL`);

    ajaxRequest({
      method:'GET',
      url:'/report/leave-credit/list', // ✅ change
      data:{
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
        year: $('#filterYear').val(),
        mode: $('#filterMode').val()
      },
      successCallback:function(res){
        renderLeave(res.data || []);
      },
      errorCallback:function(){ renderLeave([]); }
    });
  }

  function makeInput(empId, field, value){
    const v = toNumber(value);
    return `<input type="number" step="0.01" min="0"
                  class="form-control form-control-sm lc-input lc-field"
                  data-emp-id="${empId}" data-field="${field}"
                  value="${v}">`;
  }

  function makeEffectivity(empId, value){
    const months = [
      'January','February','March','April','May','June',
      'July','August','September','October','November','December'
    ];
    const sel = (m)=> (String(value||'').toLowerCase() === m.toLowerCase() ? 'selected' : '');
    return `
      <select class="form-select form-select-sm lc-select lc-field"
              data-emp-id="${empId}" data-field="effectivity">
        ${months.map(m=> `<option value="${m}" ${sel(m)}>${m}</option>`).join('')}
      </select>
    `;
  }

  function renderLeave(rows){
    leaveDT.clear();

    rows.forEach((r,i)=>{
      const empId = r.employee_id ?? r.id ?? '';

      const rem_vl = r.rem_vl ?? r.remaining_vl ?? 0;
      const rem_sl = r.rem_sl ?? r.remaining_sl ?? 0;

      const monthly_vl = r.monthly_vl ?? 0;
      const monthly_sl = r.monthly_sl ?? 0;

      const annually = r.annually ?? r.annual ?? 0;
      const total = r.total ?? (toNumber(annually)); // adjust if you compute

      leaveDT.row.add([
        `<div class="text-center">${i+1}</div>`,
        escapeHtml(r.employee_name ?? r.name ?? ''),

        makeInput(empId, 'rem_vl', rem_vl),
        makeInput(empId, 'rem_sl', rem_sl),

        makeInput(empId, 'monthly_vl', monthly_vl),
        makeInput(empId, 'monthly_sl', monthly_sl),

        `<div class="text-end">${money(annually)}</div>`,
        `<div class="text-end">${money(total)}</div>`,

        makeEffectivity(empId, r.effectivity ?? 'January'),
      ]);
    });

    leaveDT.draw();
  }

  // ====== Monthly Leave modal (plus buttons)
  $('#btnMonthlyVL').on('click', function(){
    $('#mlTargetField').val('vl');
    $('#mlVacation').val('');
    $('#mlSick').val('');
    $('#monthlyLeaveModal').modal('show');
  });

  $('#btnMonthlySL').on('click', function(){
    $('#mlTargetField').val('sl');
    $('#mlVacation').val('');
    $('#mlSick').val('');
    $('#monthlyLeaveModal').modal('show');
  });

  // Apply monthly leave values to ALL rows (like bulk set)
  $('#btnMlOk').on('click', function(){
    const vl = toNumber($('#mlVacation').val());
    const sl = toNumber($('#mlSick').val());

    // bulk apply: monthly_vl and monthly_sl columns
    // if you want separate behavior based on which plus was clicked, keep this:
    const target = $('#mlTargetField').val(); // vl or sl

    if(target === 'vl'){
      // set Monthly VL from Vacation Leave
      $('.lc-field[data-field="monthly_vl"]').val(vl);
    }else{
      // set Monthly SL from Sick Leave
      $('.lc-field[data-field="monthly_sl"]').val(sl);
    }

    $('#monthlyLeaveModal').modal('hide');

    // OPTIONAL: auto save bulk here
    // saveLeaveCredits();
  });

  // ====== OPTIONAL: autosave on change (or make a Save button)
  $(document).on('change', '.lc-field', function(){
    // you can auto compute total here if needed
  });

  // Example save function (hook your route)
  function saveLeaveCredits(){
    const payload = {};
    $('.lc-field').each(function(){
      const empId = $(this).data('emp-id');
      const field = $(this).data('field');
      let value = $(this).val();

      if(field !== 'effectivity') value = toNumber(value);
      if(!payload[empId]) payload[empId] = {};
      payload[empId][field] = value;
    });

    ajaxRequest({
      method:'POST',
      url:'/report/leave-credit/save', // ✅ change
      data:{
        year: $('#filterYear').val(),
        items: payload
      },
      successCallback:function(res){
        Swal.fire({
          icon:'success',
          title:'Saved!',
          text: res.message || 'Leave credits updated.',
          timer: 1500,
          showConfirmButton:false
        });
      },
      errorCallback:function(){
        Swal.fire({ icon:'error', title:'Failed', text:'Unable to save leave credits.' });
      }
    });
  }

});
</script>
@endpush
