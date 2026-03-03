@extends('layouts.app')

@section('title', 'DTR Schedule')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  /* same control height vibe */
  .ds-controls .form-select,
  .ds-controls .form-control,
  .ds-controls .btn{ height: 38px; }

  .ds-controls .btn{
    padding: 0 14px;
    white-space: nowrap;
    display: inline-flex;
    align-items: center;
    gap: 6px;
  }

  table.dataTable thead th{ font-weight: 800; vertical-align: middle; }
  .btn-dtr{
    background:#45b049 !important;
    border-color:#45b049 !important;
    color:#fff !important;
    font-weight:700;
    padding: 8px 14px;
    border-radius: 6px;
    display:inline-flex;
    align-items:center;
    gap:8px;
    white-space:nowrap;
  }

  /* schedule modal table */
  .sched-table th{ font-weight:800; text-align:center; }
  .sched-table td{ vertical-align: middle; }
  .sched-input{
    height: 36px;
    border-radius: 6px;
    text-align: center;
    background: #fff;
  }

  /* employee list modal */
  .emp-controls .form-select{ height: 38px; }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="dtr_schedule" role="tabpanel">

  {{-- HEADER (same layout) --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">DTR Schedule</h4>
        <small class="text-muted">Filter employees, then open DTR Schedule to view/assign schedules.</small>
      </div>

      <div class="d-flex gap-2">
        <button class="btn btn-primary fw-semibold" id="btnView" type="button">
          <i class="bi bi-search"></i> View
        </button>
      </div>
    </div>
  </div>

  {{-- TOP FILTER BAR (Branch + Department like screenshot) --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body ds-controls">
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
        <table class="table table-hover align-middle w-100" id="dtrTable">
          <thead class="table-light">
            <tr>
              <th width="80" class="text-center">No.</th>
              <th width="120">DTR ID</th>
              <th width="120">Code</th>
              <th>Name</th>
              <th width="180">Designation</th>
              <th width="260">Department</th>
              <th width="240">Branch</th>
              <th width="220" class="text-center"></th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
    </div>
  </div>

</div>

{{-- ===========================
   MODAL: REGULAR DTR SCHEDULE
=========================== --}}
<div class="modal fade" id="schedModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content">

      <div class="modal-header">
        <h4 class="modal-title fw-semibold mb-0">Regular DTR Schedule</h4>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">

        {{-- hidden current employee --}}
        <input type="hidden" id="schedEmployeeId">
        <input type="hidden" id="schedDtrId">

        <div class="table-responsive">
          <table class="table table-bordered sched-table w-100">
            <thead class="table-light">
              <tr>
                <th rowspan="2" style="width:170px">Day</th>
                <th colspan="2">AM</th>
                <th colspan="2">PM</th>
              </tr>
              <tr>
                <th style="width:170px">IN</th>
                <th style="width:170px">OUT</th>
                <th style="width:170px">IN</th>
                <th style="width:170px">OUT</th>
              </tr>
            </thead>
            <tbody id="schedBody">
              {{-- filled by JS --}}
            </tbody>
          </table>
        </div>

      </div>

      <div class="modal-footer">
        <button class="btn btn-primary fw-semibold" type="button" id="btnAssignOther">
          <i class="bi bi-floppy"></i> Assign to Other
        </button>
        <button class="btn btn-warning text-white fw-semibold" type="button" data-bs-dismiss="modal">
          <i class="bi bi-power"></i> Close
        </button>
      </div>

    </div>
  </div>
</div>

{{-- ===========================
   MODAL: EMPLOYEE LIST (ASSIGN)
=========================== --}}
<div class="modal fade" id="empListModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content">

      <div class="modal-header">
        <h4 class="modal-title fw-semibold mb-0">Employee List</h4>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">

        <div class="row g-3 align-items-end emp-controls mb-3">
          <div class="col-lg-4 col-md-5">
            <label class="form-label fw-semibold mb-1">Branch</label>
            <select class="form-select" id="empFilterBranch">
              <option value="">-- All Branch --</option>
            </select>
          </div>

          <div class="col-lg-4 col-md-5">
            <label class="form-label fw-semibold mb-1">Department</label>
            <select class="form-select" id="empFilterDepartment">
              <option value="">-- All Department --</option>
            </select>
          </div>

          <div class="col-lg-2 col-md-2">
            <button class="btn btn-primary fw-semibold w-100" type="button" id="btnEmpView">
              <i class="bi bi-search"></i> View
            </button>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="empTable">
            <thead class="table-light">
              <tr>
                <th width="80" class="text-center">No.</th>
                <th width="120">DTR ID</th>
                <th width="110">Em ID</th>
                <th>Name</th>
                <th width="180">Designation</th>
                <th width="260">Department</th>
                <th width="240">Branch</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>

      </div>

      <div class="modal-footer">
        <button class="btn btn-primary fw-semibold" type="button" id="btnEmpApply">
          <i class="bi bi-floppy"></i> Apply
        </button>
        <button class="btn btn-warning text-white fw-semibold" type="button" data-bs-dismiss="modal">
          <i class="bi bi-power"></i> Close
        </button>
      </div>

    </div>
  </div>
</div>
@endsection

@push('scripts')
<script>
$(document).ready(function(){

  // ===========
  // Main DT
  // ===========
  const dtrDT = $('#dtrTable').DataTable({
    processing:true,
    paging:true,
    searching:true,
    ordering:true,
    lengthChange:true,
    scrollX:true
  });

  // ===========
  // Emp DT (Assign modal)
  // ===========
  let empDT = null;

  // ===========
  // Load dropdowns (change routes to yours)
  // ===========
  loadBranches('#filterBranch');
  loadBranches('#empFilterBranch');

  $('#filterBranch').on('change', function(){ loadDepartments('#filterDepartment', $(this).val()); });
  $('#empFilterBranch').on('change', function(){ loadDepartments('#empFilterDepartment', $(this).val()); });

  // initial dept
  loadDepartments('#filterDepartment', $('#filterBranch').val());
  loadDepartments('#empFilterDepartment', $('#empFilterBranch').val());

  function loadBranches(selector){
    ajaxRequest({
      method:'GET',
      url: "{{ route('setup.branch.load-branch') }}",
      data:{},
      successCallback:function(res){
        const rows = res.data || res || [];
        const $s = $(selector);
        $s.empty().append(`<option value="">-- All Branch --</option>`);
        rows.forEach(r=>{
          const id = r.id ?? r.branch_id ?? '';
          const name = r.name ?? r.branch_name ?? '';
          $s.append(`<option value="${id}">${escapeHtml(name)}</option>`);
        });
      }
    });
  }

  function loadDepartments(selector, branchId){
    ajaxRequest({
      method:'GET',
      url: "{{ route('setup.department.load-department') }}",
      data:{ branch_id: branchId || '' },
      successCallback:function(res){
        const rows = res.data || res || [];
        const $s = $(selector);
        $s.empty().append(`<option value="">-- All Department --</option>`);
        rows.forEach(r=>{
          const id = r.id ?? r.department_id ?? '';
          const name = r.name ?? r.department_name ?? '';
          $s.append(`<option value="${id}">${escapeHtml(name)}</option>`);
        });
      }
    });
  }

  // ===========
  // View main list
  // ===========
  $('#btnView').on('click', loadDTRList);
  loadDTRList();

  function loadDTRList(){
    ajaxRequest({
      method:'GET',
      url:'/report/dtr-schedule/list', // ✅ change to your route
      data:{
        branch_id: $('#filterBranch').val(),
        department_id: $('#filterDepartment').val(),
      },
      successCallback:function(res){
        renderDTRList(res.data || []);
      },
      errorCallback:function(){ renderDTRList([]); }
    });
  }

  function renderDTRList(rows){
    dtrDT.clear();

    rows.forEach((r,i)=>{
      const dtrId = r.dtr_id ?? r.id ?? '';
      const empId = r.employee_id ?? '';
      const code  = r.code ?? r.emp_code ?? r.employee_code ?? '';
      const name  = r.name ?? r.employee_name ?? '';
      const des   = r.designation ?? r.position ?? '';
      const dept  = r.department ?? r.department_name ?? '';
      const br    = r.branch ?? r.branch_name ?? '';

      dtrDT.row.add([
        `<div class="text-center">${i+1}</div>`,
        escapeHtml(dtrId),
        escapeHtml(code),
        escapeHtml(name),
        escapeHtml(des),
        escapeHtml(dept),
        escapeHtml(br),
        `<div class="text-center">
          <button class="btn-dtr btnOpenSched"
                  data-dtr-id="${escapeHtml(dtrId)}"
                  data-emp-id="${escapeHtml(empId)}">
            <i class="bi bi-clock-history"></i> DTR Schedule
          </button>
        </div>`
      ]);
    });

    dtrDT.draw();
  }

  // ===========
  // Open schedule modal
  // ===========
  $(document).on('click', '.btnOpenSched', function(){
    const dtrId = $(this).data('dtr-id');
    const empId = $(this).data('emp-id');

    $('#schedDtrId').val(dtrId);
    $('#schedEmployeeId').val(empId);

    $('#schedModal').modal('show');
    loadSchedule(dtrId);
  });

  function loadSchedule(dtrId){
    ajaxRequest({
      method:'GET',
      url:'/report/dtr-schedule/get', // ✅ change
      data:{ dtr_id: dtrId },
      successCallback:function(res){
        const sched = res.data || res || {};
        renderSchedule(sched);
      },
      errorCallback:function(){
        renderSchedule({});
      }
    });
  }

  function renderSchedule(s){
    // expected keys per day e.g. s.monday = {am_in:'08:00', am_out:'12:00', pm_in:'13:00', pm_out:'17:00'}
    const days = [
      {key:'monday', label:'Monday'},
      {key:'tuesday', label:'Tuesday'},
      {key:'wednesday', label:'Wednesday'},
      {key:'thursday', label:'Thursday'},
      {key:'friday', label:'Friday'},
      {key:'saturday', label:'Saturday'},
      {key:'sunday', label:'Sunday'},
    ];

    let html = '';
    days.forEach(d=>{
      const row = s[d.key] || {};
      html += `
        <tr>
          <td class="fw-semibold">${d.label}</td>
          <td><input class="form-control sched-input" type="text" readonly value="${fmtTime(row.am_in)}"></td>
          <td><input class="form-control sched-input" type="text" readonly value="${fmtTime(row.am_out)}"></td>
          <td><input class="form-control sched-input" type="text" readonly value="${fmtTime(row.pm_in)}"></td>
          <td><input class="form-control sched-input" type="text" readonly value="${fmtTime(row.pm_out)}"></td>
        </tr>
      `;
    });

    $('#schedBody').html(html);
  }

  function fmtTime(v){
    // accept "08:00" / "08:00:00" / already formatted "08:00 AM"
    if(!v) return '';
    const str = String(v);
    if(str.toUpperCase().includes('AM') || str.toUpperCase().includes('PM')) return str;

    // basic HH:mm -> to 12h
    const parts = str.split(':');
    let hh = parseInt(parts[0] || '0', 10);
    let mm = parts[1] || '00';
    const ampm = hh >= 12 ? 'PM' : 'AM';
    hh = hh % 12; if(hh === 0) hh = 12;
    return `${String(hh).padStart(2,'0')}:${mm} ${ampm}`;
  }

  // ===========
  // Assign to other -> open employee list modal
  // ===========
  $('#btnAssignOther').on('click', function(){
    $('#empListModal').modal('show');
    loadEmpList(); // initial
  });

  $('#btnEmpView').on('click', loadEmpList);

  function loadEmpList(){
    ajaxRequest({
      method:'GET',
      url:'/report/dtr-schedule/employees', // ✅ change
      data:{
        branch_id: $('#empFilterBranch').val(),
        department_id: $('#empFilterDepartment').val(),
      },
      successCallback:function(res){
        renderEmpList(res.data || []);
      },
      errorCallback:function(){ renderEmpList([]); }
    });
  }

  function renderEmpList(rows){
    if(empDT){
      empDT.clear();
      rows.forEach((r,i)=> empDT.row.add(makeEmpRow(r,i)));
      empDT.draw();
      return;
    }

    empDT = $('#empTable').DataTable({
      processing:true,
      paging:true,
      searching:true,
      ordering:true,
      lengthChange:true,
      scrollX:true
    });

    rows.forEach((r,i)=> empDT.row.add(makeEmpRow(r,i)));
    empDT.draw();
  }

  function makeEmpRow(r,i){
    const dtrId = r.dtr_id ?? r.id ?? '';
    const empId = r.employee_id ?? r.emp_id ?? '';
    const code  = r.code ?? r.emp_code ?? r.employee_code ?? '';
    const name  = r.name ?? r.employee_name ?? '';
    const des   = r.designation ?? r.position ?? '';
    const dept  = r.department ?? r.department_name ?? '';
    const br    = r.branch ?? r.branch_name ?? '';

    return [
      `<div class="text-center">${i+1}</div>`,
      `<div class="d-flex align-items-center gap-2">
         <input type="checkbox" class="form-check-input empPick"
                data-dtr-id="${escapeHtml(dtrId)}"
                data-emp-id="${escapeHtml(empId)}">
         <span>${escapeHtml(dtrId)}</span>
       </div>`,
      escapeHtml(code),
      escapeHtml(name),
      escapeHtml(des),
      escapeHtml(dept),
      escapeHtml(br),
    ];
  }

  // Apply assignment
  $('#btnEmpApply').on('click', function(){
    const picked = [];
    $('.empPick:checked').each(function(){
      picked.push({
        employee_id: $(this).data('emp-id'),
        dtr_id: $(this).data('dtr-id'),
      });
    });

    if(picked.length === 0){
      Swal.fire({ icon:'warning', title:'No selection', text:'Please select at least one employee.' });
      return;
    }

    ajaxRequest({
      method:'POST',
      url:'/report/dtr-schedule/assign', // ✅ change
      data:{
        source_dtr_id: $('#schedDtrId').val(),
        source_employee_id: $('#schedEmployeeId').val(),
        targets: picked
      },
      successCallback:function(res){
        Swal.fire({
          icon:'success',
          title:'Assigned!',
          text: res.message || 'Schedule assigned successfully.',
          timer: 1500,
          showConfirmButton:false
        });

        $('#empListModal').modal('hide');
        $('#schedModal').modal('hide');
        loadDTRList();
      },
      errorCallback:function(){
        Swal.fire({ icon:'error', title:'Failed', text:'Unable to assign schedule. Please try again.' });
      }
    });
  });

  // ===========
  // Utilities
  // ===========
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
