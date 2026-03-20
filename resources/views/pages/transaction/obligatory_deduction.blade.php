@extends('layouts.app')

@section('title', 'Transactions')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">

<style>
  #member_obligatory_deduction .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  #deductionsSearch{
    width:260px;
  }

  #employeeModalSearch{
    width:280px;
  }

  #member_obligatory_deduction .dataTables_wrapper,
  #member_obligatory_deduction .dataTables_scroll,
  #member_obligatory_deduction .dataTables_scrollBody{
    width:100% !important;
  }

  #member_obligatory_deduction .dataTables_scrollBody{
    overflow:visible !important;
  }

  #deductionsTable,
  #employeeTable{
    width:100% !important;
    margin:0 !important;
  }

  #deductionsTable th,
  #deductionsTable td,
  #employeeTable th,
  #employeeTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  #deductionsTable thead th,
  #employeeTable thead th{
    white-space:nowrap;
  }

  #deductionsTable tbody td:nth-child(2),
  #employeeTable tbody td:nth-child(3){
    white-space:normal;
  }

  .mod-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .mod-filters .form-select,
  .mod-filters .form-control{
    height:38px;
  }

  .mod-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }
</style>
@endpush

@section('content')
<div class="page-section" id="member_obligatory_deduction" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Member Obligatory Deduction</h5>
        <small class="text-muted">Select deduction then assign members.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap">
        @can('transother oblideduc upd')
        <button
          type="button"
          class="btn btn-primary"
          id="btnAddMemberObli"
        >
          <i class="bi bi-plus-circle"></i> Add New
        </button>
        @endcan

        <input
          type="text"
          id="deductionsSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search member..."
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="mod-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold mb-1">Deduction</label>
            <select class="form-select" id="deductionsSelect">
              <option value="">Deductions</option>
            </select>
          </div>

          <div class="col-lg-8 col-md-6">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Tip: Select deduction first, then click Add New to assign employee.
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="deductionsTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">No.</th>
              <th>Name</th>
              <th width="130" class="text-center">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>

</div>

<div class="modal fade" id="employeeModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Employee List</h5>
          <small class="text-muted">Select an employee to add into the selected deduction</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body">
        <div class="row g-3 align-items-end mb-3">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" id="employeeFilterBranch">
              <option value="">All Branch</option>
            </select>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" id="employeeFilterDepartment">
              <option value="">All Department</option>
            </select>
          </div>

          <div class="col-lg-5 col-md-12 d-flex justify-content-end">
            <input
              type="text"
              id="employeeModalSearch"
              class="form-control form-control-sm table-search"
              placeholder="Search employee..."
            >
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="employeeTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="140">Code</th>
                <th>Name</th>
                <th width="240">Department</th>
                <th width="200">Branch</th>
                <th width="120" class="text-center">Action</th>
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
$(document).ready(function(){

  const deductionsUrl = @json(route('transaction.member_obligatory_deduction.deductions'));
  const loadUrl = @json(route('transaction.member_obligatory_deduction.load'));
  const employeesUrl = @json(route('transaction.member_obligatory_deduction.employees'));
  const saveUrl = @json(route('transaction.member_obligatory_deduction.save'));
  const deleteUrl = @json(route('transaction.member_obligatory_deduction.delete'));

  const dtDom =
    "<'dt-scroll'tr>" +
    "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

  const deductionsTable = $('#deductionsTable').DataTable({
    processing:true,
    paging:true,
    searching:true,
    ordering:false,
    lengthChange:true,
    autoWidth:false,
    responsive:false,
    scrollX:false,
    dom:dtDom,
    pageLength:10,
    language:{
      emptyTable:'No member obligatory deduction records found.'
    },
    columnDefs:[
      { targets:[0,2], className:'text-center' }
    ]
  });

  const employeeTable = $('#employeeTable').DataTable({
    processing:true,
    paging:true,
    searching:true,
    ordering:true,
    lengthChange:true,
    autoWidth:false,
    responsive:false,
    scrollX:false,
    dom:dtDom,
    pageLength:10,
    language:{
      emptyTable:'No employees found.'
    },
    columnDefs:[
      { targets:[0,5], className:'text-center' },
      { targets:[5], orderable:false, searchable:false }
    ]
  });

  const s2Base = {
    width:'resolve',
    dropdownAutoWidth:false
  };

  if($.fn.select2){
    $('#deductionsSelect').select2({
      ...s2Base,
      placeholder:'Deductions',
      allowClear:true
    });

    $('#employeeFilterBranch').select2({
      ...s2Base,
      placeholder:'All Branch',
      allowClear:true,
      dropdownParent: $('#employeeModal')
    });

    $('#employeeFilterDepartment').select2({
      ...s2Base,
      placeholder:'All Department',
      allowClear:true,
      dropdownParent: $('#employeeModal')
    });
  }

  const employeeModal = new bootstrap.Modal(document.getElementById('employeeModal'));

  $('#deductionsSearch').on('keyup', function(){
    deductionsTable.search(this.value).draw();
  });

  let searchTimer = null;
  $('#deductionsSearch').on('keyup', function(){
    clearTimeout(searchTimer);
    searchTimer = setTimeout(function(){
      loadDeductionsTable();
    }, 300);
  });

  $('#deductionsSelect').on('change', function(){
    loadDeductionsTable();
  });

  $('#btnAddMemberObli').on('click', function(){
    const deductionId = $('#deductionsSelect').val();

    if(!deductionId){
      Swal.fire('Warning', 'Please select a deduction first.', 'warning');
      return;
    }

    $('#employeeModalSearch').val('');
    $('#employeeFilterBranch').val('').trigger('change.select2');
    $('#employeeFilterDepartment').val('').trigger('change.select2');

    loadEmployeesForPicker(function(){
      employeeModal.show();
    });
  });

  $('#employeeFilterBranch, #employeeFilterDepartment').on('change', function(){
    loadEmployeesForPicker();
  });

  $('#employeeModalSearch').on('keyup', function(){
    loadEmployeesForPicker();
  });

  $('#employeeTable tbody').on('click', 'button[data-pick-emp="1"]', function(e){
    e.preventDefault();

    const memberId = $(this).attr('data-id');
    const deductionId = $('#deductionsSelect').val();

    ajaxRequest({
      method:'POST',
      url:saveUrl,
      data:{
        _token:"{{ csrf_token() }}",
        member_id: memberId,
        deduction_id: deductionId
      },
      successCallback:function(res){
        Swal.fire({
          icon:'success',
          title:'Added!',
          text:res.message || 'Employee added successfully.',
          timer:1200,
          showConfirmButton:false
        });

        employeeModal.hide();
        loadDeductionsTable();
      },
      errorCallback:function(xhr){
        if(xhr?.status === 422){
          Swal.fire('Warning', xhr?.responseJSON?.message || 'Employee already assigned.', 'warning');
          return;
        }

        Swal.fire('Error', xhr?.responseJSON?.message || 'Save failed.', 'error');
      }
    });
  });

  $('#deductionsTable tbody').on('click', 'button[data-del-id]', function(){
    const id = $(this).attr('data-del-id');

    Swal.fire({
      title:'Delete record?',
      text:'This will remove the employee from the selected deduction.',
      icon:'warning',
      showCancelButton:true,
      confirmButtonText:'Yes, delete'
    }).then((result)=>{
      if(result.isConfirmed){
        ajaxRequest({
          method:'DELETE',
          url:deleteUrl,
          data:{
            _token:"{{ csrf_token() }}",
            id:id
          },
          successCallback:function(res){
            Swal.fire({
              icon:'success',
              title:'Deleted!',
              text:res.message || 'Record deleted successfully.',
              timer:1200,
              showConfirmButton:false
            });

            loadDeductionsTable();
          },
          errorCallback:function(xhr){
            Swal.fire('Error', xhr?.responseJSON?.message || 'Delete failed.', 'error');
          }
        });
      }
    });
  });

  function loadDeductionsOptions(){
    ajaxRequest({
      method:'GET',
      url:deductionsUrl,
      successCallback:function(res){
        const select = $('#deductionsSelect');
        const list = Array.isArray(res.data) ? res.data : [];

        select.empty().append('<option value="">Deductions</option>');

        list.forEach(function(d){
          select.append(`<option value="${d.id}">${escapeHtml(d.name)}</option>`);
        });

        if($.fn.select2){
          select.trigger('change.select2');
        }
      },
      errorCallback:function(){
        Swal.fire('Error','Failed to load deductions.','error');
      }
    });
  }

  function loadDeductionsTable(){
    const deductionId = $('#deductionsSelect').val();
    const search = $('#deductionsSearch').val();

    ajaxRequest({
      method:'GET',
      url:loadUrl,
      data:{
        deduction_id: deductionId,
        search: search
      },
      successCallback:function(res){
        const list = Array.isArray(res.data) ? res.data : [];

        const rows = list.map(function(r, index){
          const action = `
            @can('transother oblideduc upd')
            <button
              type="button"
              title="Delete"
              class="btn btn-sm btn-outline-danger"
              data-del-id="${r.deducmember_id}"
            >
                 <i class="fas fa-trash"></i>
            </button>
            @else
            <span class="text-muted small">No Access</span>
            @endcan
          `;

          return [
            index + 1,
            escapeHtml(r.name ?? ''),
            action
          ];
        });

        deductionsTable.clear().rows.add(rows).draw(false);
      },
      errorCallback:function(){
        deductionsTable.clear().draw(false);
        Swal.fire('Error','Failed to load table data.','error');
      }
    });
  }

  function loadEmployeesForPicker(callback = null){
    const deductionId = $('#deductionsSelect').val();

    ajaxRequest({
      method:'GET',
      url:employeesUrl,
      data:{
        deduction_id: deductionId,
        search: $('#employeeModalSearch').val(),
        branch_id: $('#employeeFilterBranch').val(),
        department_id: $('#employeeFilterDepartment').val()
      },
      successCallback:function(res){
        const employees = Array.isArray(res.data?.employees) ? res.data.employees : [];
        const branches = Array.isArray(res.data?.branches) ? res.data.branches : [];
        const departments = Array.isArray(res.data?.departments) ? res.data.departments : [];

        hydratePickerFilters(branches, departments);
        renderEmployeePickerRows(employees);

        if(typeof callback === 'function'){
          callback();
        }
      },
      errorCallback:function(){
        renderEmployeePickerRows([]);
        Swal.fire('Error','Failed to load employees.','error');
      }
    });
  }

  function hydratePickerFilters(branches, departments){
    const branchVal = $('#employeeFilterBranch').val();
    const deptVal = $('#employeeFilterDepartment').val();

    $('#employeeFilterBranch').find('option:not(:first)').remove();
    $('#employeeFilterDepartment').find('option:not(:first)').remove();

    branches.forEach(function(row){
      $('#employeeFilterBranch').append(new Option(row.name, row.id, false, false));
    });

    departments.forEach(function(row){
      $('#employeeFilterDepartment').append(new Option(row.name, row.id, false, false));
    });

    if(branchVal && $('#employeeFilterBranch option[value="' + branchVal + '"]').length){
      $('#employeeFilterBranch').val(branchVal);
    }else{
      $('#employeeFilterBranch').val('');
    }

    if(deptVal && $('#employeeFilterDepartment option[value="' + deptVal + '"]').length){
      $('#employeeFilterDepartment').val(deptVal);
    }else{
      $('#employeeFilterDepartment').val('');
    }

    if($.fn.select2){
      $('#employeeFilterBranch').trigger('change.select2');
      $('#employeeFilterDepartment').trigger('change.select2');
    }
  }

  function renderEmployeePickerRows(rows){
    employeeTable.clear();

    rows.forEach(function(r, index){
      employeeTable.row.add([
        index + 1,
        escapeHtml(r.code ?? ''),
        escapeHtml(r.name ?? ''),
        escapeHtml(r.department_name ?? ''),
        escapeHtml(r.branch_name ?? ''),
        `
          <button
            type="button"
            class="btn btn-sm btn-outline-primary fw-semibold"
            data-pick-emp="1"
            data-id="${r.id}"
          >
            Select
          </button>
        `
      ]);
    });

    employeeTable.draw(false);
    employeeTable.columns.adjust().draw(false);
  }

  function escapeHtml(str){
    return String(str ?? '')
      .replaceAll('&','&amp;')
      .replaceAll('<','&lt;')
      .replaceAll('>','&gt;')
      .replaceAll('"','&quot;')
      .replaceAll("'","&#039;");
  }

  loadDeductionsOptions();
  loadDeductionsTable();

});
</script>
@endpush