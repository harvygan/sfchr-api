@extends('layouts.app')

@section('title', 'Employee Resign')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  /* controls like your pages */
  .er-controls .form-control,
  .er-controls .form-select,
  .er-controls .btn{ height: 38px; }

  .er-controls .btn{
    padding: 0 14px;
    white-space: nowrap;
    display: inline-flex;
    align-items: center;
    gap: 6px;
  }

  table.dataTable thead th{ font-weight: 800; vertical-align: middle; }

  /* modal row spacing */
  .er-modal .col-form-label{ font-weight: 600; }

  .er-search-btn{
    width: 44px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
  }
</style>
@endpush

@section('content')
<div class="tab-pane fade show active" id="employee_resign" role="tabpanel">

  {{-- HEADER  --}}
  <div class="payslip-header mb-3">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h4 class="fw-bold mb-1">Employee Resign</h4>
        <small class="text-muted">Create resignation records and manage effective dates, remarks, and clearance.</small>
      </div>

      <div class="d-flex gap-2">
        <button class="btn btn-primary" id="btnView" type="button">
            <i class="bi bi-search"></i> View
          </button>
        <button type="button" class="btn btn-success fw-semibold" id="btnAddNew">
          <i class="bi bi-plus-lg"></i> Add New
        </button>
      </div>
    </div>
  </div>

  {{-- FILTER BAR (Date File From/To like screenshot) --}}
  <div class="card shadow-sm filter-card mb-3">
    <div class="card-body er-controls">
      <div class="row g-3 align-items-end">

        <div class="col-lg-4 col-md-6">
          <label class="form-label fw-semibold mb-1">Date File</label>
          <div class="input-group">
            <span class="input-group-text fw-semibold">From</span>
            <input type="date" class="form-control" id="dateFrom" value="{{ date('Y-m-d') }}">
            <span class="input-group-text fw-semibold">To</span>
            <input type="date" class="form-control" id="dateTo" value="{{ date('Y-m-d') }}">
          </div>
        </div>

      </div>
    </div>
  </div>

  {{-- TABLE --}}
  <div class="card shadow-sm">
    <div class="card-body">

      <div class="table-responsive">
        <table class="table table-hover align-middle w-100" id="resignTable">
          <thead class="table-light">
            <tr>
              <th width="80" class="text-center">No.</th>
              <th>Name</th>
              <th width="150">Date File</th>
              <th>Reason for Leaving</th>
              <th width="150">Effectivity</th>
              <th width="160">Remarks</th>
              <th width="160">Clearance</th>
              <th width="120" class="text-center">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>

</div>

{{-- ==========================
   MODAL: ADD RECORD
========================== --}}
<div class="modal fade er-modal" id="resignModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">

      <div class="modal-header">
        <h4 class="modal-title fw-semibold mb-0" id="resignModalTitle">Add Record</h4>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3">

          {{-- Filling Date --}}
          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-3 col-form-label">Date Filling</label>
              <div class="col-md-9">
                <div class="input-group">
                  <input type="date" class="form-control" id="mFilingDate">
                </div>
              </div>
            </div>
          </div>

          {{-- Name + search --}}
          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-3 col-form-label">Name</label>
              <div class="col-md-9">
                <div class="input-group">
                  <input type="text" class="form-control bg-light" id="mName" readonly>
                  <button class="btn btn-outline-secondary er-search-btn" type="button" id="btnFindEmployee">
                    <i class="bi bi-search"></i>
                  </button>
                </div>
                <input type="hidden" id="mEmployeeId">
                <input type="hidden" id="mResignId">
              </div>
            </div>
          </div>

          {{-- Reason --}}
          <div class="col-12">
            <div class="row align-items-start">
              <label class="col-md-3 col-form-label">Reason for Leave</label>
              <div class="col-md-9">
                <textarea class="form-control" id="mReason" rows="3" placeholder="Reason for leaving..."></textarea>
              </div>
            </div>
          </div>

          {{-- Effectivity --}}
          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-3 col-form-label">Effective Date</label>
              <div class="col-md-9">
                <div class="input-group">
                  <input type="date" class="form-control" id="mEffectiveDate">
                </div>
              </div>
            </div>
          </div>

          {{-- Remarks --}}
          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-3 col-form-label">Remarks</label>
              <div class="col-md-9">
                <select class="form-select" id="mRemarks">
                  <option value="">-- Select Remarks --</option>
                  <option value="Pending">Pending</option>
                  <option value="Approved">Approved</option>
                  <option value="Denied">Denied</option>
                </select>
              </div>
            </div>
          </div>

          {{-- Clearance --}}
          <div class="col-12">
            <div class="row align-items-center">
              <label class="col-md-3 col-form-label">Clearance</label>
              <div class="col-md-9">
                <select class="form-select" id="mClearance">
                  <option value="">-- Select Clearance --</option>
                  <option value="Pending">Pending</option>
                  <option value="Cleared">Cleared</option>
                  <option value="Uncleared">Uncleared</option>
                </select>
              </div>
            </div>
          </div>

        </div>
      </div>

      <div class="modal-footer">
        <button class="btn btn-warning text-white fw-semibold" type="button" id="btnModalSave">
          <i class="bi bi-download"></i> Save
        </button>
        <button class="btn btn-success text-white fw-semibold" type="button" id="btnModalNew">
          <i class="bi bi-plus-lg"></i> New
        </button>
        <button class="btn btn-danger fw-semibold" type="button" data-bs-dismiss="modal">
          <i class="bi bi-x-lg"></i> Close
        </button>
      </div>

    </div>
  </div>
</div>

{{-- ==========================
   MODAL: EMPLOYEE LIST
========================== --}}
<div class="modal fade" id="employeeListModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content">

      <div class="modal-header">
        <h4 class="modal-title fw-semibold mb-0">Employee List</h4>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="employeeTable">
            <thead class="table-light">
              <tr>
                <th width="80">No.</th>
                <th width="130">Code</th>
                <th>Name</th>
                <th width="170">Designation</th>
                <th width="220">Department</th>
                <th width="200">Branch</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>
      </div>

      <div class="modal-footer">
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

  // =============================
  // DataTables
  // =============================
  const resignDT = $('#resignTable').DataTable({
    processing:true,
    paging:true,
    searching:true,
    ordering:true,
    lengthChange:true,
    scrollX:true
  });

  let employeeDT = null;

  // =============================
  // Events
  // =============================
  $('#btnView').on('click', loadResignations);

  $('#btnAddNew').on('click', function(){
    resetResignModal();
    $('#resignModal').modal('show');
  });

  $('#btnModalNew').on('click', resetResignModal);

  $('#btnFindEmployee').on('click', function(){
    $('#employeeListModal').modal('show');
    loadEmployees();
  });

  $('#btnModalSave').on('click', saveResignation);

  // initial load
  loadResignations();

  // =============================
  // Load resignation list
  // =============================
  function loadResignations(){
    ajaxRequest({
      method:'GET',
      url:'/report/employee-resign/list', // ✅ change to your route
      data:{
        date_from: $('#dateFrom').val(),
        date_to: $('#dateTo').val()
      },
      successCallback:function(res){
        renderResignations(res.data || []);
      },
      errorCallback:function(){ renderResignations([]); }
    });
  }

  function renderResignations(rows){
    resignDT.clear();

    rows.forEach((r,i)=>{
      const id = r.id ?? r.resign_id ?? '';
      resignDT.row.add([
        `<div class="text-center">${i+1}</div>`,
        escapeHtml(r.employee_name ?? r.name ?? ''),
        escapeHtml(r.filing_date ?? r.date_file ?? ''),
        escapeHtml(r.reason ?? r.reason_for_leaving ?? ''),
        escapeHtml(r.effective_date ?? r.effectivity ?? ''),
        escapeHtml(r.remarks ?? ''),
        escapeHtml(r.clearance ?? ''),
        `<div class="text-center">
          <button class="btn btn-sm btn-outline-primary btnEdit"
                  data-id="${id}">
            <i class="bi bi-pencil"></i>
          </button>
        </div>`
      ]);
    });

    resignDT.draw();
  }

  // Edit
  $(document).on('click', '.btnEdit', function(){
    const id = $(this).data('id');
    ajaxRequest({
      method:'GET',
      url:'/report/employee-resign/get', // ✅ change
      data:{ id },
      successCallback:function(res){
        const r = res.data || res || {};
        fillResignModal(r);
        $('#resignModal').modal('show');
      }
    });
  });

  function fillResignModal(r){
    $('#resignModalTitle').text('Edit Record');
    $('#mResignId').val(r.id ?? r.resign_id ?? '');
    $('#mEmployeeId').val(r.employee_id ?? '');
    $('#mName').val(r.employee_name ?? r.name ?? '');
    $('#mFilingDate').val((r.filing_date ?? r.date_file ?? '').slice(0,10));
    $('#mReason').val(r.reason ?? r.reason_for_leaving ?? '');
    $('#mEffectiveDate').val((r.effective_date ?? r.effectivity ?? '').slice(0,10));
    $('#mRemarks').val(r.remarks ?? '');
    $('#mClearance').val(r.clearance ?? '');
  }

  function resetResignModal(){
    $('#resignModalTitle').text('Add Record');
    $('#mResignId').val('');
    $('#mEmployeeId').val('');
    $('#mName').val('');
    $('#mFilingDate').val(new Date().toISOString().slice(0,10));
    $('#mReason').val('');
    $('#mEffectiveDate').val('');
    $('#mRemarks').val('');
    $('#mClearance').val('');
  }

  // =============================
  // Save (✅ show success when add/create)
  // =============================
  function saveResignation(){
    const isUpdate = !!$('#mResignId').val();

    const payload = {
      id: $('#mResignId').val(),
      employee_id: $('#mEmployeeId').val(),
      filing_date: $('#mFilingDate').val(),
      reason: $('#mReason').val(),
      effective_date: $('#mEffectiveDate').val(),
      remarks: $('#mRemarks').val(),
      clearance: $('#mClearance').val(),
    };

    ajaxRequest({
      method:'POST',
      url: isUpdate ? '/report/employee-resign/update' : '/report/employee-resign/store', // ✅ change
      data: payload,
      successCallback:function(res){

        // ✅ BIG centered success popup (like you asked before)
        Swal.fire({
          icon: 'success',
          title: isUpdate ? 'Updated!' : 'Saved!',
          text: res.message || (isUpdate ? 'Record updated successfully.' : 'Record saved successfully.'),
          showConfirmButton: false,
          timer: 1800
        });

        $('#resignModal').modal('hide');
        loadResignations();
      },
      errorCallback:function(){
        Swal.fire({
          icon:'error',
          title:'Failed',
          text:'Unable to save record. Please try again.'
        });
      }
    });
  }

  // =============================
  // Employees picker
  // =============================
  function loadEmployees(){
    ajaxRequest({
      method:'GET',
      url:'/employee/list', // ✅ change to your route
      data:{},
      successCallback:function(res){
        renderEmployees(res.data || res || []);
      },
      errorCallback:function(){ renderEmployees([]); }
    });
  }

  function renderEmployees(rows){
    if(employeeDT){
      employeeDT.clear();
      rows.forEach((r,i)=> employeeDT.row.add(makeEmpRow(r,i)));
      employeeDT.draw();
      return;
    }

    employeeDT = $('#employeeTable').DataTable({
      processing:true,
      paging:true,
      searching:true,
      ordering:true,
      lengthChange:true,
      scrollX:true
    });

    rows.forEach((r,i)=> employeeDT.row.add(makeEmpRow(r,i)));
    employeeDT.draw();
  }

  function makeEmpRow(r,i){
    const id   = r.id ?? r.employee_id ?? '';
    const code = r.code ?? r.emp_code ?? r.employee_code ?? '';
    const name = r.name ?? r.employee_name ?? r.full_name ?? '';
    const des  = r.designation ?? r.position ?? '';
    const dept = r.department ?? r.department_name ?? '';
    const br   = r.branch ?? r.branch_name ?? '';

    return [
      i+1,
      `<a href="#" class="pick-emp text-decoration-none"
          data-id="${id}"
          data-name="${escapeHtml(name)}">${escapeHtml(code)}</a>`,
      `<a href="#" class="pick-emp text-decoration-none"
          data-id="${id}"
          data-name="${escapeHtml(name)}">${escapeHtml(name)}</a>`,
      escapeHtml(des),
      escapeHtml(dept),
      escapeHtml(br),
    ];
  }

  $(document).on('click', '.pick-emp', function(e){
    e.preventDefault();
    $('#mEmployeeId').val($(this).data('id'));
    $('#mName').val($(this).data('name'));
    $('#employeeListModal').modal('hide');
  });

  // utils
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
