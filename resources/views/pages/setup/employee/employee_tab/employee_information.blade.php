{{-- =========================================================
   EMPLOYEE MODAL TABS FILE (WHOLE)
   - Contains: emp_info, personal_info, dependent_name, designation
   - Superior modal is OUTSIDE tab panes (IMPORTANT)
   - Script included at bottom
========================================================= --}}

{{-- =========================
     EMPLOYMENT INFO TAB
========================== --}}

@push('styles')
<style>
/* ✅ Superior modal table: sticky header + scroll body */
#superiorModal .dataTables_wrapper { width:100% !important; }

/* We use scrollY so body scrolls nicely */
#superiorModal .dataTables_scrollBody{
  max-height: 55vh !important;
}

/* Sticky header */
#superiorModal .dataTables_scrollHead{
  position: sticky;
  top: 0;
  z-index: 5;
  background: #fff;
}

/* Make select button consistent */
.btn-select-superior{
  height:34px;
  padding:0 14px;
  border-radius:10px;
  font-weight:600;
}

</style>
@endpush

<div class="tab-pane fade show active" id="emp_info" role="tabpanel">
  <div class="container-fluid py-3">

    <!-- =========================
         EMPLOYEE INFORMATION
    ========================== -->
    <div class="card shadow-sm mb-4">
      <div class="card-header bg-light fw-semibold text-primary">
        <i class="fa-solid fa-id-card me-2"></i>Employee Information
      </div>
      <div class="card-body">
        <div class="row g-3 align-items-end">

          <div class="col-lg-6">
            <label class="form-label fw-semibold">Immediate Superior</label>

            <input type="hidden" name="superior_id" id="superior_id">

            <div class="input-group">
              <input type="text" class="form-control" id="superior_name" name="superid"
                     placeholder="Immediate Superior" readonly required />

              <button class="btn btn-outline-secondary" type="button" title="Search Superior"
                      onclick="openSuperiorModal()">
                <i class="fa-solid fa-magnifying-glass"></i>
              </button>

              <button class="btn btn-outline-danger" type="button" title="Clear"
                      onclick="clearSuperior()">
                <i class="fa-solid fa-xmark"></i>
              </button>
            </div>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">DTR ID</label>
            <input type="text" class="form-control" name="dtrid" placeholder="DTR ID" />
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Employee ID</label>
            <input type="text" class="form-control" name="empid" placeholder="Employee ID" />
          </div>

          <div class="col-lg-6">
            <label class="form-label fw-semibold">Bank Account #</label>
            <input type="text" class="form-control" name="bankacc" placeholder="Bank Account #" />
          </div>

        </div>
      </div>
    </div>

    <!-- =========================
         PERSONAL DETAILS
    ========================== -->
    <div class="card shadow-sm mb-4">
      <div class="card-header bg-light fw-semibold text-primary">
        <i class="fa-solid fa-user me-2"></i>Personal Details
      </div>
      <div class="card-body">
        <div class="row g-3">
          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold">Last Name</label>
            <input type="text" class="form-control" name="lname" placeholder="Last Name" />
          </div>
          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold">First Name</label>
            <input type="text" class="form-control" name="fname" placeholder="First Name" />
          </div>
          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold">Middle Name</label>
            <input type="text" class="form-control" name="mname" placeholder="Middle Name" />
          </div>
        </div>
      </div>
    </div>

    <!-- =========================
         GOVERNMENT & TAX DETAILS
    ========================== -->
    <div class="card shadow-sm mb-4">
      <div class="card-header bg-light fw-semibold text-primary">
        <i class="fa-solid fa-file-invoice me-2"></i>Government &amp; Tax Details
      </div>
      <div class="card-body">
        <div class="row g-3">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Tax Exemption</label>
            <select class="form-select" name="taxexempt">
              <option selected disabled>Select</option>
              <option>Z</option>
              <option>S</option>
              <option>ME</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">SSS Number</label>
            <input type="text" class="form-control" name="sss" placeholder="SSS Number" />
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">TIN Number</label>
            <input type="text" class="form-control" name="tin" placeholder="TIN Number" />
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">PhilHealth Number</label>
            <input type="text" class="form-control" name="philhealth" placeholder="PhilHealth Number" />
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Pag-IBIG MID Number</label>
            <input type="text" class="form-control" name="pagibig_mid" placeholder="Pag-IBIG MID" />
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Pag-IBIG Tracking No</label>
            <input type="text" class="form-control" name="pagibig_tracking" placeholder="Tracking No" />
          </div>

        </div>
      </div>
    </div>

    <!-- =========================
         EMPLOYMENT DETAILS
    ========================== -->
    <div class="card shadow-sm mb-2">
      <div class="card-header bg-light fw-semibold text-primary">
        <i class="fa-solid fa-briefcase me-2"></i>Employment Details
      </div>
      <div class="card-body">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Date Hired</label>
            <input type="date" class="form-control" name="date_hired" />
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Date of Permanency</label>
            <input type="date" class="form-control" name="date_permanency" />
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Effective Date</label>
            <input type="date" class="form-control" name="effective_date" />
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" name="branch">
              <option selected disabled>Select Branch</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" name="department">
              <option selected disabled>Select Department</option>
            </select>
          </div>

         <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Designation</label>
            <select class="form-select" name="empos">
              <option selected disabled>Select Designation</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Remark</label>
            <input type="text" class="form-control" name="remark" placeholder="Remark" />
          </div>

          <div class="col-lg-3 col-md-6">
            <div class="form-check mt-2">
              <input class="form-check-input" type="checkbox" name="active" id="active" value="1" checked />
              <label class="form-check-label fw-semibold" for="active">Active</label>
            </div>
          </div>

        </div>
      </div>
    </div>

  </div>
</div>


{{-- =========================
     PERSONAL INFORMATION TAB (LIKE SCREENSHOT)
========================== --}}
<div class="tab-pane fade" id="personal_info" role="tabpanel">
  <div class="container-fluid py-3">

    <div class="card shadow-sm mb-4">
      <div class="card-header bg-light fw-semibold text-primary">
        <i class="fa-solid fa-user-circle me-2"></i>Personal Information
      </div>

      <div class="card-body">

        <!-- Address -->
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
                <input type="text" class="form-control" name="city" placeholder="City/Town">
              </div>
              <div class="col-md-4">
                <input type="text" class="form-control" name="province" placeholder="Province">
              </div>
            </div>
          </div>
        </div>

        <!-- Zipcode + Citizenship -->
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

        <!-- Birthdate + Age -->
        <div class="row g-3 align-items-center mb-2">
          <div class="col-md-2">
            <label class="form-label fw-semibold mb-0">Birth Date</label>
          </div>
          <div class="col-md-4">
            <div class="input-group">
              <input type="date" class="form-control" name="birthdate" placeholder="Date">
    
            </div>
          </div>

          <div class="col-md-2 text-md-end">
            <label class="form-label fw-semibold mb-0">Age</label>
          </div>
          <div class="col-md-4">
            <input type="text" class="form-control" name="age" placeholder="Age">
          </div>
        </div>

        <!-- Sex + Civil Status -->
        <div class="row g-3 align-items-center mb-2">
          <div class="col-md-2">
            <label class="form-label fw-semibold mb-0">Sex</label>
          </div>
          <div class="col-md-4">
            <select class="form-select" name="sex">
              <option value="" selected></option>
              <option value="Male">Male</option>
              <option value="Female">Female</option>
            </select>
          </div>

          <div class="col-md-2 text-md-end">
            <label class="form-label fw-semibold mb-0">Civil Status</label>
          </div>
          <div class="col-md-4">
            <select class="form-select" name="civil_status">
              <option value="" selected></option>
              <option value="Single">Single</option>
              <option value="Married">Married</option>
              <option value="Separated">Separated</option>
              <option value="Widowed">Widowed</option>
            </select>
          </div>
        </div>

        <!-- Contact + Email -->
        <div class="row g-3 align-items-center mb-2">
          <div class="col-md-2">
            <label class="form-label fw-semibold mb-0">Contact</label>
          </div>
          <div class="col-md-4">
            <input type="text" class="form-control" name="contact" placeholder="Contact">
          </div>

          <div class="col-md-2 text-md-end">
            <label class="form-label fw-semibold mb-0">Email Address</label>
          </div>
          <div class="col-md-4">
            <input type="email" class="form-control" name="email" placeholder="Email Address">
          </div>
        </div>

        <!-- Spouse Name -->
        <div class="row g-3 align-items-center mb-2">
          <div class="col-md-2">
            <label class="form-label fw-semibold mb-0">Spouse Name</label>
          </div>
          <div class="col-md-10">
            <input type="text" class="form-control" name="spouse_name" placeholder="Spouse">
          </div>
        </div>

        <!-- Emergency Contact -->
        <div class="row g-3 align-items-start">
          <div class="col-md-2">
            <label class="form-label fw-semibold mb-0">Contact in case of Emergency</label>
          </div>
          <div class="col-md-10">
            <div class="row g-2">
              <div class="col-md-8">
                <input type="text" class="form-control" name="emergency_contact_person" placeholder="Contact Person">
              </div>
              <div class="col-md-4">
                <input type="text" class="form-control" name="emergency_contact_no" placeholder="Contact">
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
   SUPERIOR LIST MODAL (MATCH EMPLOYEE MODAL STYLE)
========================================================= --}}
<div class="modal fade" id="superiorModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg rounded-4">

      <div class="modal-header px-4 py-3">
        <div>
          <h5 class="modal-title fw-semibold mb-0">
            <i class="fa-solid fa-users me-2 text-primary"></i> Employee List
          </h5>
          <small class="text-muted">Select an employee as Immediate Superior</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>

      <div class="modal-body px-4 py-3 bg-light">

        <!-- top controls (custom, clean) -->
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
          <div class="d-flex align-items-center gap-2">
            <span class="text-muted small">Show</span>
            <select id="supLen" class="form-select form-select-sm" style="width:90px;height:36px;">
              <option value="10" selected>10</option>
              <option value="25">25</option>
              <option value="50">50</option>
            </select>
            <span class="text-muted small">entries</span>
          </div>

          <div class="d-flex align-items-center gap-2">
            <span class="text-muted small">Search:</span>
            <input id="supSearch" type="text" class="form-control form-control-sm"
                   style="width:240px;height:36px;" placeholder="Search code / name / branch...">
          </div>
        </div>

        <!-- table card -->
        <div class="bg-white rounded-3 shadow-sm border" style="overflow:hidden;">
          <table class="table table-hover align-middle mb-0 w-100" id="superiorTable">
            <thead class="table-light">
              <tr>
                <th width="70">No.</th>
                <th width="140">Code</th>
                <th>Name</th>
                <th width="220">Branch</th>
                <th width="120" class="text-center">Action</th>
              </tr>
            </thead>
            <tbody></tbody>
          </table>
        </div>

        <!-- footer info + pagination (custom placement) -->
        <div class="d-flex justify-content-between align-items-center mt-2 flex-wrap gap-2">
          <div id="supInfo" class="small text-muted"></div>
          <div id="supPager"></div>
        </div>

      </div>

      <div class="modal-footer px-4 py-3 border-top">
        <button class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
      </div>

    </div>
  </div>
</div>


<script>
/* ===== OPTIONAL: ADD ROWS (DEPENDENT / DESIGNATION) ===== */
function addDependent(){
  const name = $('#dependentName').val();
  const birth = $('#dependentBirth').val();
  if(!name) return;

  $('#dependentTable').append(`
    <tr>
      <td>${escapeHtml(name)}</td>
      <td>${escapeHtml(birth)}</td>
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
  const name = $('#designationName').val();
  const from = $('#designationFrom').val();
  const to = $('#designationTo').val();
  if(!name) return;

  $('#designationTable').append(`
    <tr>
      <td>${escapeHtml(name)}</td>
      <td>${escapeHtml(from)}</td>
      <td>${escapeHtml(to)}</td>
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


/* ===== SUPERIOR SEARCH MODAL ===== */
let superiorDT = null;

function openSuperiorModal(){
  // open modal normally (no z-index hacks)
  $('#superiorModal').modal('show');

  // init datatable once
  if(!superiorDT){
    superiorDT = $('#superiorTable').DataTable({
      deferRender: true,
      processing: false,
      paging: true,
      searching: true,
      ordering: false,
      lengthChange: false,     // ✅ we use our own length select
      pageLength: 10,
      autoWidth: false,

      // ✅ clean layout: table only (we place pagination manually)
      dom: "rt",

      scrollY: "55vh",
      scrollCollapse: true,

      columnDefs: [
        { targets: [0,4], className: 'text-center' }
      ]
    });

    // custom search box
    $('#supSearch').on('keyup', function(){
      superiorDT.search(this.value).draw();
    });

    // custom length select
    $('#supLen').on('change', function(){
      superiorDT.page.len(parseInt(this.value,10)).draw();
    });

    // update footer text + move paginate
    superiorDT.on('draw', function(){
      updateSuperiorFooter();
    });
  }

  loadSuperiorList();
}

$('#superiorModal').on('shown.bs.modal', function(){
  if(superiorDT){
    superiorDT.columns.adjust().draw(false);
    updateSuperiorFooter();
  }
});

function loadSuperiorList(){
  ajaxRequest({
    method: 'GET',
    url: "{{ route('setup.employee.load-employee') }}",
    data: null,
    successCallback: function(res){
      const rows = res.data?.Employee || [];
      renderSuperiorTable(rows);
    },
    errorCallback: function(){
      renderSuperiorTable([]);
    }
  });
}

function renderSuperiorTable(rows){
  if (!superiorDT) return;

  superiorDT.clear();

  rows.forEach((r, idx) => {
    const fullName = `${r.lname ?? ''}, ${r.fname ?? ''} ${r.mname ?? ''}`.trim();
    const branch = (r.branch_detail?.name || r.branchDetail?.name || '');

    superiorDT.row.add([
      idx + 1,
      r.ecode ?? '',
      escapeHtml(fullName),
      escapeHtml(branch),
      `<button type="button" class="btn btn-sm btn-primary btn-select-superior"
        onclick="selectSuperior('${r.id}','${escapeJs(fullName)}')">
        Select
      </button>`
    ]);
  });

  superiorDT.draw(false);
  updateSuperiorFooter();
}

function updateSuperiorFooter(){
  if(!superiorDT) return;

  const info = superiorDT.page.info();
  $('#supInfo').text(`Showing ${info.start + 1} to ${info.end} of ${info.recordsDisplay} entries`);

  // move pagination into our footer container
  const $paginate = $(superiorDT.table().container()).find('.dataTables_paginate');
  $('#supPager').empty().append($paginate);
}

function selectSuperior(id, name){
  $('#superior_id').val(id);
  $('#superior_name').val(name);
  $('input[name="superid"]').val(name);
  $('#superiorModal').modal('hide');
}

function clearSuperior(){
  $('#superior_id').val('');
  $('#superior_name').val('');
  $('input[name="superid"]').val('');
}

/* ===== helpers ===== */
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
