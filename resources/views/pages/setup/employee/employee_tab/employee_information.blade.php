{{-- =========================================================
   EMPLOYEE MODAL TABS FILE
========================================================= --}}

@push('styles')
<style>
  #employeeModalSearch{
    width:280px;
  }

  #superiorTable th,
  #superiorTable td{
    white-space:nowrap;
    vertical-align:middle;
  }

  .btn-select-superior{
    font-weight:600;
  }
</style>
@endpush

{{-- =========================
     EMPLOYMENT INFO TAB
========================== --}}
<div class="tab-pane fade show active" id="emp_info" role="tabpanel">
  <div class="container-fluid py-3">

    {{-- EMPLOYEE INFORMATION --}}
    <div class="card shadow-sm mb-4">
      <div class="card-header bg-light fw-semibold text-primary">
        <i class="fa-solid fa-id-card me-2"></i>Employee Information
      </div>
      <div class="card-body">
        <div class="row g-3 align-items-end">

          <div class="col-lg-6">
            <label class="form-label fw-semibold">Immediate Superior</label>

            <input type="hidden" name="superid" id="superid">

            <div class="input-group">
              <input type="text"
                     class="form-control"
                     id="superior_name"
                     placeholder="Immediate Superior"
                     readonly>

              <button class="btn btn-outline-secondary" type="button" onclick="openSuperiorModal()">
                <i class="fa-solid fa-magnifying-glass"></i>
              </button>

              <button class="btn btn-outline-danger" type="button" onclick="clearSuperior()">
                <i class="fa-solid fa-xmark"></i>
              </button>
            </div>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">DTR ID</label>
            <input type="text" class="form-control" name="dtrid" placeholder="DTR ID">
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Employee ID</label>
            <input type="text" class="form-control" name="ecode" placeholder="Employee ID" required>
          </div>

          <div class="col-lg-6">
            <label class="form-label fw-semibold">Bank Account #</label>
            <input type="text" class="form-control" name="bankacc" placeholder="Bank Account #">
          </div>

        </div>
      </div>
    </div>

    {{-- PERSONAL DETAILS --}}
    <div class="card shadow-sm mb-4">
      <div class="card-header bg-light fw-semibold text-primary">
        <i class="fa-solid fa-user me-2"></i>Personal Details
      </div>
      <div class="card-body">
        <div class="row g-3">
          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold">Last Name</label>
            <input type="text" class="form-control" name="lname" placeholder="Last Name" required>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold">First Name</label>
            <input type="text" class="form-control" name="fname" placeholder="First Name" required>
          </div>

          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold">Middle Name</label>
            <input type="text" class="form-control" name="mname" placeholder="Middle Name">
          </div>
        </div>
      </div>
    </div>

    {{-- GOVERNMENT & TAX DETAILS --}}
    <div class="card shadow-sm mb-4">
      <div class="card-header bg-light fw-semibold text-primary">
        <i class="fa-solid fa-file-invoice me-2"></i>Government &amp; Tax Details
      </div>
      <div class="card-body">
        <div class="row g-3">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Tax Exemption</label>
            <select class="form-select" name="taxexemp" id="taxexemp">
              <option value="">Select Tax Exemption</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">SSS Number</label>
            <input type="text" class="form-control" name="sssno" placeholder="SSS Number">
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">TIN Number</label>
            <input type="text" class="form-control" name="tin" placeholder="TIN Number">
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">PhilHealth Number</label>
            <input type="text" class="form-control" name="philno" placeholder="PhilHealth Number">
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Pag-IBIG MID Number</label>
            <input type="text" class="form-control" name="pagibigmid" placeholder="Pag-IBIG MID">
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Pag-IBIG Tracking No</label>
            <input type="text" class="form-control" name="pagibigtrack" placeholder="Tracking No">
          </div>

        </div>
      </div>
    </div>

    {{-- EMPLOYMENT DETAILS --}}
    <div class="card shadow-sm mb-2">
      <div class="card-header bg-light fw-semibold text-primary">
        <i class="fa-solid fa-briefcase me-2"></i>Employment Details
      </div>
      <div class="card-body">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Date Hired</label>
            <input type="date" class="form-control" name="entrydate">
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Date of Permanency</label>
            <input type="date" class="form-control" name="dateperma">
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Effective Date</label>
            <input type="date" class="form-control" name="dateeffect">
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" name="branch">
              <option value="">Select Branch</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" name="department">
              <option value="">Select Department</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Designation</label>
            <select class="form-select" name="empos">
              <option value="">Select Designation</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Remark</label>
            <select class="form-select" name="emremark" id="emremark">
              <option value="">Select Remark</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <div class="form-check mt-2">
              <input class="form-check-input" type="checkbox" name="active" id="active" value="1" checked>
              <label class="form-check-label fw-semibold" for="active">Active</label>
            </div>
          </div>

        </div>
      </div>
    </div>

  </div>
</div>

{{-- =========================
     PERSONAL INFORMATION TAB
========================== --}}
<div class="tab-pane fade" id="personal_info" role="tabpanel">
  <div class="container-fluid py-3">

    <div class="card shadow-sm mb-4">
      <div class="card-header bg-light fw-semibold text-primary">
        <i class="fa-solid fa-user-circle me-2"></i>Personal Information
      </div>

      <div class="card-body">

        <div class="row g-3 align-items-start mb-2">
          <div class="col-md-2">
            <label class="form-label fw-semibold mb-0">Address</label>
          </div>
          <div class="col-md-10">
            <div class="row g-2">
              <div class="col-md-4">
                <input type="text" class="form-control" name="street" placeholder="Street">
              </div>
              <div class="col-md-8">
                <input type="text" class="form-control" name="barangay" placeholder="Barangay">
              </div>
              <div class="col-md-4">
                <input type="text" class="form-control" name="municipality" placeholder="City/Town">
              </div>
              <div class="col-md-4">
                <input type="text" class="form-control" name="province" placeholder="Province">
              </div>
            </div>
          </div>
        </div>

        <div class="row g-3 align-items-center mb-2">
          <div class="col-md-2">
            <label class="form-label fw-semibold mb-0">Zipcode</label>
          </div>
          <div class="col-md-4">
            <input type="text" class="form-control" name="zipcode" placeholder="Zipcode">
          </div>

          <div class="col-md-2 text-md-end">
            <label class="form-label fw-semibold mb-0">Citizenship</label>
          </div>
          <div class="col-md-4">
            <input type="text" class="form-control" name="citizenship" placeholder="Citizenship">
          </div>
        </div>

        <div class="row g-3 align-items-center mb-2">
          <div class="col-md-2">
            <label class="form-label fw-semibold mb-0">Birth Date</label>
          </div>
          <div class="col-md-4">
            <input type="date" class="form-control" name="birthdate" id="birthdate">
          </div>

          <div class="col-md-2 text-md-end">
            <label class="form-label fw-semibold mb-0">Age</label>
          </div>
          <div class="col-md-4">
            <input type="text" class="form-control" name="age" id="age" placeholder="Age" readonly>
          </div>
        </div>

        <div class="row g-3 align-items-center mb-2">
          <div class="col-md-2">
            <label class="form-label fw-semibold mb-0">Sex</label>
          </div>
          <div class="col-md-4">
            <select class="form-select" name="sex" id="sex">
              <option value="">Select Sex</option>
            </select>
          </div>

          <div class="col-md-2 text-md-end">
            <label class="form-label fw-semibold mb-0">Civil Status</label>
          </div>

          <div class="col-md-4">
            <select class="form-select" name="cstatus" id="emstatus">
              <option value="">Select Civil Status</option>
            </select>
          </div>
        </div>

        <div class="row g-3 align-items-center mb-2">
          <div class="col-md-2">
            <label class="form-label fw-semibold mb-0">Contact</label>
          </div>
          <div class="col-md-4">
            <input type="text" class="form-control" name="contactno" placeholder="Contact">
          </div>

          <div class="col-md-2 text-md-end">
            <label class="form-label fw-semibold mb-0">Email Address</label>
          </div>
          <div class="col-md-4">
            <input type="email" class="form-control" name="emailadd" placeholder="Email Address">
          </div>
        </div>

        <div class="row g-3 align-items-center mb-2">
          <div class="col-md-2">
            <label class="form-label fw-semibold mb-0">Spouse Name</label>
          </div>
          <div class="col-md-10">
            <input type="text" class="form-control" name="spousename" placeholder="Spouse">
          </div>
        </div>

        <div class="row g-3 align-items-start">
          <div class="col-md-2">
            <label class="form-label fw-semibold mb-0">Contact in case of Emergency</label>
          </div>
          <div class="col-md-10">
            <div class="row g-2">
              <div class="col-md-8">
                <input type="text" class="form-control" name="contactpemer" placeholder="Contact Person">
              </div>
              <div class="col-md-4">
                <input type="text" class="form-control" name="contactnoemer" placeholder="Contact">
              </div>
            </div>
          </div>
        </div>

      </div>
    </div>

  </div>
</div>

{{-- =========================
     DEPENDENT TAB
========================== --}}
<div class="tab-pane fade" id="dependent_name" role="tabpanel">
  <div class="container-fluid py-3">

    <div class="card shadow-sm">
      <div class="card-header bg-light fw-semibold text-primary">
        <i class="fa-solid fa-users me-2"></i>Dependent Information
      </div>

      <div class="card-body">

        <div class="row g-2 mb-3">
          <div class="col-md-8">
            <input type="text" class="form-control" id="dependentName" placeholder="Dependent Name">
          </div>
          <div class="col-md-3">
            <input type="date" class="form-control" id="dependentBirth">
          </div>
          <div class="col-md-1">
            <button type="button" class="btn btn-primary w-100" onclick="addDependent()">
              Add
            </button>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-sm table-bordered align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Name</th>
                <th width="150">Birth Date</th>
                <th width="80">Action</th>
              </tr>
            </thead>
            <tbody id="dependentTable"></tbody>
          </table>
        </div>

      </div>
    </div>

  </div>
</div>

{{-- =========================
     DESIGNATION HISTORY TAB
========================== --}}
<div class="tab-pane fade" id="designation" role="tabpanel">
  <div class="container-fluid py-3">

    <div class="card shadow-sm">
      <div class="card-header bg-light fw-semibold text-primary">
        <i class="fa-solid fa-user-tie me-2"></i>Designation History
      </div>

      <div class="card-body">

        <div class="row g-2 mb-3">
          <div class="col-md-6">
            <input type="text" class="form-control" id="designationName" placeholder="Designation Name">
          </div>
          <div class="col-md-2">
            <input type="date" class="form-control" id="designationFrom">
          </div>
          <div class="col-md-2">
            <input type="date" class="form-control" id="designationTo">
          </div>
          <div class="col-md-2">
            <button type="button" class="btn btn-primary w-100" onclick="addDesignation()">
              Add
            </button>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-sm table-bordered align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Designation</th>
                <th width="140">From</th>
                <th width="140">To</th>
                <th width="80">Action</th>
              </tr>
            </thead>
            <tbody id="designationTable"></tbody>
          </table>
        </div>

      </div>
    </div>

  </div>
</div>

{{-- =========================================================
   SUPERIOR LIST MODAL
========================================================= --}}
<div class="modal fade" id="superiorModal" tabindex="-1">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-3">

      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0">Employee List</h5>
          <small class="text-muted">Select an employee as Immediate Superior</small>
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
            <input type="text"
                   id="employeeModalSearch"
                   class="form-control form-control-sm table-search"
                   placeholder="Search employee...">
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle w-100" id="superiorTable">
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

<script>
let superiorDT = null;
let SUPERIOR_MODAL_ROWS = [];
const superiorListUrl = @json(route('report.employee.list'));

function openSuperiorModal(){
  const q = ($('#superior_name').val() || '').trim();

  $('#employeeModalSearch').val(q);
  $('#employeeFilterBranch').val('').trigger('change.select2');
  $('#employeeFilterDepartment').val('').trigger('change.select2');

  $('#superiorModal').modal('show');

  if(!superiorDT){
    superiorDT = $('#superiorTable').DataTable({
      processing:false,
      paging:true,
      searching:true,
      ordering:true,
      lengthChange:true,
      autoWidth:false,
      responsive:false,
      scrollX:false,
      dom:
        "<'dt-scroll'tr>" +
        "<'dt-bottom d-flex justify-content-between align-items-center mt-2'lip>",
      language:{
        emptyTable:'No employees found.'
      },
      columnDefs:[
        { targets:-1, orderable:false, searchable:false, className:'text-center' }
      ]
    });

    $('#employeeModalSearch').on('keyup', function(){
      superiorDT.search(this.value).draw();
    });

    $('#employeeFilterBranch, #employeeFilterDepartment').on('change', function(){
      renderSuperiorTable(SUPERIOR_MODAL_ROWS);
    });

    $('#superiorTable tbody').on('click', 'button[data-pick="1"]', function(){
      const id = $(this).data('id');
      const name = $(this).data('name');
      selectSuperior(id, name);
    });
  }

  loadSuperiorList(q);
}

$('#superiorModal').on('shown.bs.modal', function(){
  if(superiorDT){
    superiorDT.columns.adjust().draw(false);
  }

  if($.fn.select2){
    const s2Base = { width:'resolve', dropdownAutoWidth:false };

    if(!$('#employeeFilterBranch').hasClass('select2-hidden-accessible')){
      $('#employeeFilterBranch').select2({
        ...s2Base,
        placeholder:'All Branch',
        allowClear:true,
        dropdownParent: $('#superiorModal')
      });
    }

    if(!$('#employeeFilterDepartment').hasClass('select2-hidden-accessible')){
      $('#employeeFilterDepartment').select2({
        ...s2Base,
        placeholder:'All Department',
        allowClear:true,
        dropdownParent: $('#superiorModal')
      });
    }
  }
});

function loadSuperiorList(q = ''){
  ajaxRequest({
    method: 'GET',
    url: superiorListUrl,
    data: {
      branch_id: '',
      department_id: ''
    },
    successCallback: function(res){
      const rows = res.data || [];
      SUPERIOR_MODAL_ROWS = rows;
      hydrateSuperiorFilters(rows);
      renderSuperiorTable(rows);

      if(superiorDT){
        superiorDT.search(q).draw();
      }
    },
    errorCallback: function(){
      SUPERIOR_MODAL_ROWS = [];
      renderSuperiorTable([]);
    }
  });
}

function hydrateSuperiorFilters(rows){
  const currentBranch = $('#employeeFilterBranch').val();
  const currentDept = $('#employeeFilterDepartment').val();

  $('#employeeFilterBranch').find('option:not(:first)').remove();
  $('#employeeFilterDepartment').find('option:not(:first)').remove();

  const seenBranches = new Set();
  const seenDepts = new Set();

  rows.forEach(r => {
    const branchId = String(r.branch_id ?? r.branchId ?? '');
    const branchName = r.branch ?? r.branch_name ?? '';
    if(branchId && branchName && !seenBranches.has(branchId)){
      seenBranches.add(branchId);
      $('#employeeFilterBranch').append(new Option(branchName, branchId, false, false));
    }

    const deptId = String(r.department_id ?? r.dept_id ?? r.departmentId ?? '');
    const deptName = r.department ?? r.department_name ?? '';
    if(deptId && deptName && !seenDepts.has(deptId)){
      seenDepts.add(deptId);
      $('#employeeFilterDepartment').append(new Option(deptName, deptId, false, false));
    }
  });

  if(currentBranch && $('#employeeFilterBranch option[value="' + currentBranch + '"]').length){
    $('#employeeFilterBranch').val(currentBranch);
  } else {
    $('#employeeFilterBranch').val('');
  }

  if(currentDept && $('#employeeFilterDepartment option[value="' + currentDept + '"]').length){
    $('#employeeFilterDepartment').val(currentDept);
  } else {
    $('#employeeFilterDepartment').val('');
  }

  $('#employeeFilterBranch').trigger('change.select2');
  $('#employeeFilterDepartment').trigger('change.select2');
}

function renderSuperiorTable(rows){
  if (!superiorDT) return;

  const branchId = $('#employeeFilterBranch').val();
  const deptId = $('#employeeFilterDepartment').val();

  const filtered = rows.filter(r => {
    const rowBranch = String(r.branch_id ?? r.branchId ?? '');
    const rowDept = String(r.department_id ?? r.dept_id ?? r.departmentId ?? '');

    if(branchId && rowBranch !== String(branchId)) return false;
    if(deptId && rowDept !== String(deptId)) return false;

    return true;
  });

  superiorDT.clear();

  filtered.forEach((r, idx) => {
    superiorDT.row.add([
      idx + 1,
      r.code ?? '',
      r.employee_name ?? '',
      r.designation ?? '',
      r.department_name ?? r.department ?? '',
      r.branch_name ?? r.branch ?? '',
      `<button type="button"
        class="btn btn-sm btn-outline-primary fw-semibold"
        data-pick="1"
        data-id="${r.id ?? ''}"
        data-name="${escapeHtml(r.employee_name ?? '')}">
        Select
      </button>`
    ]);
  });

  superiorDT.draw(false);
}

function addDependent(){
  const name = $('#dependentName').val().trim();
  const birth = $('#dependentBirth').val();

  if(!name) return;

  $('#dependentTable').append(`
    <tr>
      <td>
        ${escapeHtml(name)}
        <input type="hidden" name="children_name[]" value="${escapeHtml(name)}">
      </td>
      <td>
        ${escapeHtml(birth)}
        <input type="hidden" name="children_bdate[]" value="${escapeHtml(birth)}">
      </td>
      <td class="text-center">
        <button type="button" class="btn btn-sm btn-danger" onclick="$(this).closest('tr').remove()">
          <i class="fa fa-trash"></i>
        </button>
      </td>
    </tr>
  `);

  $('#dependentName').val('');
  $('#dependentBirth').val('');
}

function addDesignation(){
  const name = $('#designationName').val().trim();
  const from = $('#designationFrom').val();
  const to = $('#designationTo').val();

  if(!name) return;

  $('#designationTable').append(`
    <tr>
      <td>
        ${escapeHtml(name)}
        <input type="hidden" name="prev_designation_name[]" value="${escapeHtml(name)}">
      </td>
      <td>
        ${escapeHtml(from)}
        <input type="hidden" name="prev_designation_from[]" value="${escapeHtml(from)}">
      </td>
      <td>
        ${escapeHtml(to)}
        <input type="hidden" name="prev_designation_to[]" value="${escapeHtml(to)}">
      </td>
      <td class="text-center">
        <button type="button" class="btn btn-sm btn-danger" onclick="$(this).closest('tr').remove()">
          <i class="fa fa-trash"></i>
        </button>
      </td>
    </tr>
  `);

  $('#designationName').val('');
  $('#designationFrom').val('');
  $('#designationTo').val('');
}

function selectSuperior(id, name){
  $('#superid').val(id);
  $('#superior_name').val($('<div>').html(name).text());
  $('#superiorModal').modal('hide');
}

function clearSuperior(){
  $('#superid').val('');
  $('#superior_name').val('');
}

function escapeHtml(str){
  return String(str || '')
    .replaceAll('&','&amp;')
    .replaceAll('<','&lt;')
    .replaceAll('>','&gt;')
    .replaceAll('"','&quot;')
    .replaceAll("'","&#039;");
}
function escapeJs(str){
  return String(str || '')
    .replaceAll('\\','\\\\')
    .replaceAll("'","\\'")
    .replaceAll('"','\\"')
    .replaceAll('\n',' ')
    .replaceAll('\r',' ');
}
</script>