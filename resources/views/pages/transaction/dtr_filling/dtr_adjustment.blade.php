@extends('layouts.app')

@section('title', 'DTR Adjustment')

@push('styles')
<style>
  :root{
    --da-border:#e9ecef;
    --da-soft:#f8fafc;
  }

  #dtrAdjSearch{
    width:260px;
  }

  #employeeModalSearch{
    width:280px;
  }

  #employeeDtrAdjustment .card-header .btn{
    height:38px;
    padding:0 14px;
    white-space:nowrap;
    display:inline-flex;
    align-items:center;
    gap:6px;
  }

  #employeeDtrAdjustment .dataTables_wrapper,
  #employeeDtrAdjustment .dataTables_scroll,
  #employeeDtrAdjustment .dataTables_scrollBody{
    width:100% !important;
  }

  #employeeDtrAdjustment .dataTables_scrollBody{
    overflow:visible !important;
  }

  #dtrAdjTable,
  #employeeModalTable{
    width:100% !important;
    margin:0 !important;
  }

  #dtrAdjTable th, #dtrAdjTable td,
  #employeeModalTable th, #employeeModalTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  #dtrAdjTable thead th{
    white-space:nowrap;
  }

  #dtrAdjTable thead tr:first-child th{
    text-align:center;
    vertical-align:middle;
    font-weight:700;
  }

  #dtrAdjTable thead tr:last-child th{
    font-weight:700;
  }

  .page-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .page-filters .form-select,
  .page-filters .form-control{
    height:38px;
  }

  .page-filters .form-label{
    margin:0;
    font-size:.85rem;
    font-weight:600;
    color:#475569;
  }

  .dtradj-action-btn{
    width:34px;
    height:34px;
    padding:0;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    border-radius:8px;
  }

  #dtrAdjModal .modal-dialog{
    max-width:900px;
  }

  #dtrAdjModal .modal-content,
  #employeeModal .modal-content{
    border:0;
    border-radius:16px;
    overflow:hidden;
  }

  #dtrAdjModal .modal-header,
  #employeeModal .modal-header{
    background:#f8fafc;
    border-bottom:1px solid #e9eef5;
  }

  #dtrAdjModal .modal-footer{
    background:#f8fafc;
    border-top:1px solid #e9eef5;
  }

  .dtradj-panel{
    background:#fff;
    border:1px solid var(--da-border);
    border-radius:14px;
    padding:16px;
  }

  #dtrAdjModal .form-label{
    font-weight:600;
    color:#374151;
  }

  #dtrAdjModal .form-control,
  #dtrAdjModal .input-group-text,
  #employeeModal .form-control,
  #employeeModal .form-select{
    min-height:40px;
    border-radius:8px;
    border:1px solid #ced4da;
    box-shadow:none !important;
  }

  #dtrAdjModal .form-control:focus,
  #employeeModal .form-control:focus,
  #employeeModal .form-select:focus{
    border-color:#86b7fe;
  }

  .hour-grid{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:12px;
  }

  .modal-btn{
    min-width:110px;
    height:42px;
    border-radius:12px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:8px;
    font-weight:600;
  }

  @media (max-width: 991.98px){
    #dtrAdjSearch,
    #employeeModalSearch{
      width:100%;
    }

    .hour-grid{
      grid-template-columns:1fr;
    }
  }
</style>
@endpush

@section('content')
<div class="page-section" id="employeeDtrAdjustment" role="tabpanel">

  <div class="card border-0 shadow-sm">

    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">DTR Adjustment</h5>
        <small class="text-muted">Maintain DTR adjustment entries and apply corrected time logs to official DTR records.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap">
        <button class="btn btn-primary btn-sm px-3 fw-semibold" type="button" onclick="openDtrAdjModal()">
          <i class="bi bi-plus-lg"></i> Add New
        </button>

        <input
          type="text"
          id="dtrAdjSearch"
          class="form-control form-control-sm table-search"
          placeholder="Search DTR adjustment..."
        >
      </div>
    </div>

    <div class="card-body p-3">

      <div class="page-filters">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">From</label>
            <input type="date" id="dtrAdjFrom" class="form-control" value="{{ now()->startOfMonth()->format('Y-m-d') }}">
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold mb-1">To</label>
            <input type="date" id="dtrAdjTo" class="form-control" value="{{ now()->endOfMonth()->format('Y-m-d') }}">
          </div>

          <div class="col-lg-6 col-md-12">
            <label class="form-label fw-semibold mb-1 d-none d-lg-block">&nbsp;</label>
            <div class="text-muted small">
              Tip: Change date range to auto-load DTR adjustment records.
            </div>
          </div>

        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="dtrAdjTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th rowspan="2" width="70" style="text-align:left;">No.</th>
              <th rowspan="2" style="min-width:260px; text-align:left;">Name</th>
              <th rowspan="2" width="140" style="text-align:left;">Date</th>
              <th colspan="2">AM</th>
              <th colspan="2">PM</th>
              <th rowspan="2" width="140" class="text-end">Action</th>
            </tr>
            <tr>
              <th width="120">IN</th>
              <th width="120">OUT</th>
              <th width="120">IN</th>
              <th width="120">OUT</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>

    </div>
  </div>

</div>

<div class="modal fade" id="dtrAdjModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="dtrAdjForm" class="modal-content">
      @csrf
      <input type="hidden" name="id" id="dtrAdj_id">

      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-1">
            <i class="fas fa-clock me-2 text-primary"></i>
            <span id="dtrAdjModalTitle">Add DTR Adjustment</span>
          </h5>
          <small class="text-muted">Fill in the adjustment details below</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-4">
        <div class="dtradj-panel">
          <div class="row g-3">

            <div class="col-12">
              <label class="form-label">Employee</label>
              <div class="input-group">
                <input type="hidden" name="employee_id" id="dtrAdj_employee_id" value="">
                <input
                  type="text"
                  class="form-control"
                  name="name"
                  id="dtrAdj_name"
                  value=""
                  placeholder="Search employee..."
                  required
                  readonly
                >
                <button class="btn btn-outline-secondary" type="button" id="btnPickEmployee">
                  <i class="fas fa-search"></i>
                </button>
                <button class="btn btn-outline-danger" type="button" id="btnClearEmployee">
                  <i class="fas fa-times"></i>
                </button>
              </div>
            </div>

            <div class="col-12">
              <label class="form-label">Purpose</label>
              <textarea
                class="form-control"
                name="purpose"
                id="dtrAdj_purpose"
                rows="3"
                placeholder="Reason for adjustment..."
              ></textarea>
            </div>

            <div class="col-md-6">
              <label class="form-label">Date From</label>
              <input type="date" class="form-control" name="date_from" id="dtrAdj_date_from" required>
            </div>

            <div class="col-md-6">
              <label class="form-label">Date To</label>
              <input type="date" class="form-control" name="date_to" id="dtrAdj_date_to" required>
            </div>

            <div class="col-12">
              <hr class="my-2">
              <label class="form-label fw-semibold">Hour (24-Hour Format)</label>
            </div>

            <div class="col-12">
              <div class="hour-grid">
                <div>
                  <label class="form-label">AM IN</label>
                  <input type="time" class="form-control" name="am_in" id="dtrAdj_am_in">
                </div>

                <div>
                  <label class="form-label">AM OUT</label>
                  <input type="time" class="form-control" name="am_out" id="dtrAdj_am_out">
                </div>

                <div>
                  <label class="form-label">PM IN</label>
                  <input type="time" class="form-control" name="pm_in" id="dtrAdj_pm_in">
                </div>

                <div>
                  <label class="form-label">PM OUT</label>
                  <input type="time" class="form-control" name="pm_out" id="dtrAdj_pm_out">
                </div>
              </div>
            </div>

          </div>
        </div>
      </div>

      <div class="modal-footer px-4 py-3">
        <button type="button" class="btn btn-outline-secondary modal-btn" data-bs-dismiss="modal">
          Cancel
        </button>

        <button type="submit" class="btn btn-primary modal-btn" id="dtrAdjModalSubmit">
          <i class="fas fa-save me-1"></i> Save Adjustment
        </button>
      </div>

    </form>
  </div>
</div>

<div class="modal fade" id="employeeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Employee List</h5>
          <small class="text-muted">Select employee</small>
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
          <table class="table table-hover align-middle w-100" id="employeeModalTable">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="70">No.</th>
                <th width="140">Code</th>
                <th>Name</th>
                <th width="200">Designation</th>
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
let dtrAdjTable = null;
let employeeModalTable = null;
let employeeModalInstance = null;
let employeeRows = [];

$(document).ready(function(){
    const listUrl = @json(route('transaction.dtr_filling.dtr_adjustment.list'));
    const storeUrl = @json(route('transaction.dtr_filling.dtr_adjustment.store'));
    const showUrl = @json(route('transaction.dtr_filling.dtr_adjustment.show', ['id' => '__ID__']));
    const deleteUrl = @json(route('transaction.dtr_filling.dtr_adjustment.delete'));
    const employeeListUrl = @json(route('report.employee.list'));

    const dtDom =
      "<'dt-scroll'tr>" +
      "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>";

    function escapeHtml(str){
        return String(str ?? '')
            .replaceAll('&','&amp;')
            .replaceAll('<','&lt;')
            .replaceAll('>','&gt;')
            .replaceAll('"','&quot;')
            .replaceAll("'","&#039;");
    }

    dtrAdjTable = $('#dtrAdjTable').DataTable({
        processing:true,
        paging:true,
        searching:true,
        ordering:false,
        lengthChange:true,
        autoWidth:false,
        responsive:false,
        scrollX:false,
        dom: dtDom,
        pageLength:10,
        language:{
            emptyTable:'No DTR adjustment records found.'
        },
        columnDefs:[
            { targets:[7], orderable:false, searchable:false, className:'text-end' }
        ]
    });

    employeeModalTable = $('#employeeModalTable').DataTable({
        processing:true,
        paging:true,
        searching:true,
        ordering:false,
        lengthChange:true,
        autoWidth:false,
        responsive:false,
        scrollX:false,
        dom: dtDom,
        pageLength:10,
        language:{
            emptyTable:'No employees found.'
        },
        columnDefs:[
            { targets:[6], orderable:false, searchable:false, className:'text-center' }
        ]
    });

    employeeModalInstance = new bootstrap.Modal(document.getElementById('employeeModal'));

    if($.fn.select2){
        $('#employeeFilterBranch').select2({
            width:'100%',
            placeholder:'All Branch',
            allowClear:true,
            dropdownParent: $('#employeeModal')
        });

        $('#employeeFilterDepartment').select2({
            width:'100%',
            placeholder:'All Department',
            allowClear:true,
            dropdownParent: $('#employeeModal')
        });
    }

    $('#dtrAdjSearch').on('keyup', function(){
        dtrAdjTable.search(this.value).draw();
    });

    $('#employeeModalSearch').on('keyup', function(){
        employeeModalTable.search(this.value).draw();
    });

    $('#dtrAdjFrom, #dtrAdjTo').on('change', function(){
        loadDtrAdjustment();
    });

    $('#btnPickEmployee').on('click', function(){
        loadEmployees();
        employeeModalInstance.show();
    });

    $('#btnClearEmployee').on('click', function(){
        $('#dtrAdj_employee_id').val('');
        $('#dtrAdj_name').val('');
    });

    $('#employeeFilterBranch, #employeeFilterDepartment').on('change', function(){
        renderEmployeeRows(employeeRows);
    });

    $('#employeeModalTable tbody').on('click', 'button[data-pick="1"]', function(){
        const id = $(this).data('id');
        const name = $(this).data('name');

        $('#dtrAdj_employee_id').val(id);
        $('#dtrAdj_name').val(name);

        employeeModalInstance.hide();
    });

    $('#dtrAdjForm').on('submit', function(e){
        e.preventDefault();
        saveDtrAdjustment();
    });

    $('#dtrAdjTable tbody').on('click', '.btn-edit-dtradj', function(){
        const id = $(this).data('id');
        editDtrAdjustment(id);
    });

    $('#dtrAdjTable tbody').on('click', '.btn-delete-dtradj', function(){
        const id = $(this).data('id');
        deleteSingleDtrAdj(id);
    });

    $('#employeeModal').on('shown.bs.modal', function(){
        employeeModalTable.columns.adjust().draw(false);
    });

    loadDtrAdjustment();

    function getDtrAdjFilters(){
        return {
            from: $('#dtrAdjFrom').val(),
            to: $('#dtrAdjTo').val()
        };
    }

    function loadDtrAdjustment(){
        $.ajax({
            url: listUrl,
            type: 'GET',
            data: getDtrAdjFilters(),
            success: function(res){
                const list = res?.data || [];
                const rows = list.map(function(r, idx){
                    return [
                        idx + 1,
                        escapeHtml(r.name ?? r.employee_name ?? ''),
                        escapeHtml(r.date ?? r.adjustment_date ?? ''),
                        escapeHtml(r.am_in ?? ''),
                        escapeHtml(r.am_out ?? ''),
                        escapeHtml(r.pm_in ?? ''),
                        escapeHtml(r.pm_out ?? ''),
                        `
                        <div class="d-flex justify-content-end gap-1">
                          <button type="button"
                                  class="btn btn-sm btn-outline-warning dtradj-action-btn btn-edit-dtradj"
                                  data-id="${escapeHtml(r.id ?? '')}"
                                  title="Edit">
                            <i class="bi bi-pencil-square"></i>
                          </button>

                          <button type="button"
                                  class="btn btn-sm btn-outline-danger dtradj-action-btn btn-delete-dtradj"
                                  data-id="${escapeHtml(r.id ?? '')}"
                                  title="Delete">
                            <i class="bi bi-trash"></i>
                          </button>
                        </div>
                        `
                    ];
                });

                dtrAdjTable.clear().rows.add(rows).draw(false);
            },
            error: function(){
                dtrAdjTable.clear().draw(false);
                Swal.fire('Error','Unable to load DTR adjustment list.','error');
            }
        });
    }

    function loadEmployees(){
        $.ajax({
            url: employeeListUrl,
            type: 'GET',
            data: {},
            success: function(res){
                employeeRows = res.data || [];
                hydrateEmployeeFilters(employeeRows);
                renderEmployeeRows(employeeRows);
            },
            error: function(){
                employeeRows = [];
                renderEmployeeRows([]);
            }
        });
    }

    function hydrateEmployeeFilters(rows){
        const currentBranch = $('#employeeFilterBranch').val();
        const currentDepartment = $('#employeeFilterDepartment').val();

        $('#employeeFilterBranch').find('option:not(:first)').remove();
        $('#employeeFilterDepartment').find('option:not(:first)').remove();

        const seenBranches = new Set();
        const seenDepartments = new Set();

        rows.forEach(function(r){
            const branchId = String(r.branch_id ?? r.branchId ?? '');
            const branchName = r.branch ?? r.branch_name ?? r.branch_name_text ?? '';

            if(branchId && branchName && !seenBranches.has(branchId)){
                seenBranches.add(branchId);
                $('#employeeFilterBranch').append(new Option(branchName, branchId, false, false));
            }

            const departmentId = String(r.department_id ?? r.dept_id ?? r.departmentId ?? '');
            const departmentName = r.department ?? r.department_name ?? '';

            if(departmentId && departmentName && !seenDepartments.has(departmentId)){
                seenDepartments.add(departmentId);
                $('#employeeFilterDepartment').append(new Option(departmentName, departmentId, false, false));
            }
        });

        if(currentBranch && $('#employeeFilterBranch option[value="' + currentBranch + '"]').length){
            $('#employeeFilterBranch').val(currentBranch);
        }else{
            $('#employeeFilterBranch').val('');
        }

        if(currentDepartment && $('#employeeFilterDepartment option[value="' + currentDepartment + '"]').length){
            $('#employeeFilterDepartment').val(currentDepartment);
        }else{
            $('#employeeFilterDepartment').val('');
        }

        if($.fn.select2){
            $('#employeeFilterBranch').trigger('change.select2');
            $('#employeeFilterDepartment').trigger('change.select2');
        }
    }

    function renderEmployeeRows(rows){
        const branchId = $('#employeeFilterBranch').val();
        const departmentId = $('#employeeFilterDepartment').val();

        const filtered = rows.filter(function(r){
            const rowBranch = String(r.branch_id ?? r.branchId ?? '');
            const rowDepartment = String(r.department_id ?? r.dept_id ?? r.departmentId ?? '');

            if(branchId && rowBranch !== String(branchId)) return false;
            if(departmentId && rowDepartment !== String(departmentId)) return false;

            return true;
        });

        employeeModalTable.clear();

        filtered.forEach(function(r, i){
            const empId = r.id ?? r.employee_id ?? '';
            const code = r.code ?? r.emp_code ?? r.id_number ?? '';
            const name = r.employee_name ?? r.name ?? '';
            const designation = r.designation ?? r.position ?? '';
            const department = r.department_name ?? r.department ?? '';
            const branch = r.branch_name ?? r.branch ?? '';

            employeeModalTable.row.add([
                i + 1,
                escapeHtml(code),
                escapeHtml(name),
                escapeHtml(designation),
                escapeHtml(department),
                escapeHtml(branch),
                `<button type="button"
                         class="btn btn-sm btn-outline-primary fw-semibold"
                         data-pick="1"
                         data-id="${escapeHtml(empId)}"
                         data-name="${escapeHtml(name)}">Select</button>`
            ]);
        });

        employeeModalTable.draw(false);
    }

    function saveDtrAdjustment(){
        const payload = {
            _token: "{{ csrf_token() }}",
            id: $('#dtrAdj_id').val(),
            employee_id: $('#dtrAdj_employee_id').val(),
            name: $('#dtrAdj_name').val(),
            purpose: $('#dtrAdj_purpose').val(),
            date_from: $('#dtrAdj_date_from').val(),
            date_to: $('#dtrAdj_date_to').val(),
            am_in: $('#dtrAdj_am_in').val(),
            am_out: $('#dtrAdj_am_out').val(),
            pm_in: $('#dtrAdj_pm_in').val(),
            pm_out: $('#dtrAdj_pm_out').val()
        };

        if (!payload.employee_id) {
            Swal.fire('Validation Error', 'Please select an employee.', 'warning');
            return;
        }

        if (!payload.purpose) {
            Swal.fire('Validation Error', 'Purpose is required.', 'warning');
            return;
        }

        if (!payload.am_in && !payload.am_out && !payload.pm_in && !payload.pm_out) {
            Swal.fire('Validation Error', 'At least one time entry is required.', 'warning');
            return;
        }

        $.ajax({
            url: storeUrl,
            type: 'POST',
            data: payload,
            success: function(res){
                if(res.status || res.success){
                    Swal.fire('Saved', res.message || 'DTR adjustment has been saved.', 'success');
                    bootstrap.Modal.getInstance(document.getElementById('dtrAdjModal'))?.hide();
                    loadDtrAdjustment();
                }else{
                    Swal.fire('Error', res.message || 'Save failed.', 'error');
                }
            },
            error: function(xhr){
                if(xhr.status === 422 && xhr.responseJSON?.errors){
                    const errors = xhr.responseJSON.errors;
                    const firstKey = Object.keys(errors)[0];
                    Swal.fire('Validation Error', errors[firstKey][0], 'warning');
                    return;
                }

                Swal.fire('Error', xhr.responseJSON?.message || 'Save failed.', 'error');
            }
        });
    }

    function editDtrAdjustment(id){
        $.ajax({
            url: showUrl.replace('__ID__', id),
            type: 'GET',
            success: function(res){
                const row = res?.data;
                if(!row){
                    Swal.fire('Error', 'Record not found.', 'error');
                    return;
                }

                $('#dtrAdj_id').val(row.id ?? '');
                $('#dtrAdj_employee_id').val(row.employee_id ?? '');
                $('#dtrAdj_name').val(row.name ?? row.employee_name ?? '');
                $('#dtrAdj_purpose').val(row.purpose ?? '');
                $('#dtrAdj_date_from').val(row.date_from ?? row.adjustment_date ?? '');
                $('#dtrAdj_date_to').val(row.date_to ?? row.adjustment_date ?? '');
                $('#dtrAdj_am_in').val(String(row.am_in ?? '').slice(0,5));
                $('#dtrAdj_am_out').val(String(row.am_out ?? '').slice(0,5));
                $('#dtrAdj_pm_in').val(String(row.pm_in ?? '').slice(0,5));
                $('#dtrAdj_pm_out').val(String(row.pm_out ?? '').slice(0,5));

                $('#dtrAdjModalTitle').text('Edit DTR Adjustment');
                new bootstrap.Modal(document.getElementById('dtrAdjModal')).show();
            },
            error: function(){
                Swal.fire('Error', 'Unable to load record.', 'error');
            }
        });
    }

    function deleteSingleDtrAdj(id){
        if(!id){
            Swal.fire('Error', 'Invalid record.', 'error');
            return;
        }

        Swal.fire({
            title: 'Delete record?',
            text: 'This action cannot be undone.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Delete'
        }).then(function(result){
            if(!result.isConfirmed) return;

            $.ajax({
                url: deleteUrl,
                type: 'DELETE',
                data: {
                    ids: [id],
                    _token: "{{ csrf_token() }}"
                },
                success: function(res){
                    if(res.status || res.success){
                        Swal.fire('Deleted', res.message || 'Record deleted successfully.', 'success');
                        loadDtrAdjustment();
                    }else{
                        Swal.fire('Error', res.message || 'Delete failed.', 'error');
                    }
                },
                error: function(xhr){
                    Swal.fire('Error', xhr.responseJSON?.message || 'Delete failed.', 'error');
                }
            });
        });
    }

    window.openDtrAdjModal = function(){
        resetDtrAdjForm();
        $('#dtrAdjModalTitle').text('Add DTR Adjustment');
        new bootstrap.Modal(document.getElementById('dtrAdjModal')).show();
    };

    function resetDtrAdjForm(){
        $('#dtrAdj_id').val('');
        $('#dtrAdj_employee_id').val('');
        $('#dtrAdj_name').val('');
        $('#dtrAdj_purpose').val('');
        $('#dtrAdj_date_from').val($('#dtrAdjFrom').val());
        $('#dtrAdj_date_to').val($('#dtrAdjTo').val());
        $('#dtrAdj_am_in').val('08:00');
        $('#dtrAdj_am_out').val('12:00');
        $('#dtrAdj_pm_in').val('13:00');
        $('#dtrAdj_pm_out').val('17:00');
    }
});
</script>
@endpush