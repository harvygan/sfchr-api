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

            {{-- ✅ FK saved here --}}
            <input type="hidden" name="superid" id="superid">

            <div class="input-group">
              {{-- ✅ display only (no name attr) --}}
              <input type="text" class="form-control" id="superior_name"
                     placeholder="Immediate Superior" readonly />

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
            <input type="text" class="form-control" name="dtrid" placeholder="DTR ID" />
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Employee ID</label>
            {{-- ✅ match DB column: employee.ecode --}}
            <input type="text" class="form-control" name="ecode" placeholder="Employee ID" required />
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
            <input type="text" class="form-control" name="lname" placeholder="Last Name" required />
          </div>
          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-semibold">First Name</label>
            <input type="text" class="form-control" name="fname" placeholder="First Name" required />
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
         ✅ (OPTIONAL) Align names to DB columns if you want to store them:
         - taxexemp, sssno, tin, philno, pagibigmid, pagibigtrack
    ========================== -->
    <div class="card shadow-sm mb-4">
      <div class="card-header bg-light fw-semibold text-primary">
        <i class="fa-solid fa-file-invoice me-2"></i>Government &amp; Tax Details
      </div>
      <div class="card-body">
        <div class="row g-3">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Tax Exemption</label>
            {{-- ✅ DB column is taxexemp --}}
            <select class="form-select" name="taxexemp">
              <option value="" selected>Select</option>
              <option value="Z">Z</option>
              <option value="S">S</option>
              <option value="ME">ME</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">SSS Number</label>
            {{-- ✅ DB column is sssno --}}
            <input type="text" class="form-control" name="sssno" placeholder="SSS Number" />
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">TIN Number</label>
            <input type="text" class="form-control" name="tin" placeholder="TIN Number" />
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">PhilHealth Number</label>
            {{-- ✅ DB column is philno --}}
            <input type="text" class="form-control" name="philno" placeholder="PhilHealth Number" />
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Pag-IBIG MID Number</label>
            {{-- ✅ DB column is pagibigmid --}}
            <input type="text" class="form-control" name="pagibigmid" placeholder="Pag-IBIG MID" />
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Pag-IBIG Tracking No</label>
            {{-- ✅ DB column is pagibigtrack --}}
            <input type="text" class="form-control" name="pagibigtrack" placeholder="Tracking No" />
          </div>

        </div>
      </div>
    </div>

    <!-- =========================
         EMPLOYMENT DETAILS
         ✅ Align date names to DB columns:
         - entrydate, dateperma, dateeffect
    ========================== -->
    <div class="card shadow-sm mb-2">
      <div class="card-header bg-light fw-semibold text-primary">
        <i class="fa-solid fa-briefcase me-2"></i>Employment Details
      </div>
      <div class="card-body">
        <div class="row g-3 align-items-end">

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Date Hired</label>
            <input type="date" class="form-control" name="entrydate" />
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Date of Permanency</label>
            <input type="date" class="form-control" name="dateperma" />
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Effective Date</label>
            <input type="date" class="form-control" name="dateeffect" />
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Branch</label>
            <select class="form-select" name="branch">
              <option value="" selected disabled>Select Branch</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Department</label>
            <select class="form-select" name="department">
              <option value="" selected disabled>Select Department</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Designation</label>
            <select class="form-select" name="empos">
              <option value="" selected disabled>Select Designation</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Remark</label>
            {{-- ✅ FK to emremark.id --}}
            <select class="form-select" name="emremark" id="emremark">
              <option value="" selected>Select Remark</option>
            </select>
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
/* ===== SUPERIOR SEARCH MODAL ===== */
let superiorDT = null;

function openSuperiorModal(){
  $('#superiorModal').modal('show');

  if(!superiorDT){
    superiorDT = $('#superiorTable').DataTable({
      deferRender: true,
      processing: false,
      paging: true,
      searching: true,
      ordering: false,
      lengthChange: false,
      pageLength: 10,
      autoWidth: false,
      dom: "rt",
      scrollY: "55vh",
      scrollCollapse: true,
      columnDefs: [{ targets: [0,4], className: 'text-center' }]
    });

    $('#supSearch').on('keyup', function(){
      superiorDT.search(this.value).draw();
    });

    $('#supLen').on('change', function(){
      superiorDT.page.len(parseInt(this.value,10)).draw();
    });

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

  const $paginate = $(superiorDT.table().container()).find('.dataTables_paginate');
  $('#supPager').empty().append($paginate);
}

function selectSuperior(id, name){
  // ✅ FK only
  $('#superid').val(id);
  // ✅ display only
  $('#superior_name').val(name);
  $('#superiorModal').modal('hide');
}

function clearSuperior(){
  $('#superid').val('');
  $('#superior_name').val('');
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