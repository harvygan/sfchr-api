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
            <label class="form-label fw-semibold">Employee Type</label>
            <select class="form-select" name="employee_type">
              <option value="regular">Regular</option>
              <option value="non_regularized">Non-Regularized</option>
              <option value="outsourced">Outsourced</option>
              <option value="key_personnel">Key Personnel</option>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Work Category</label>
            <select class="form-select" name="work_category">
              <option value="office">Office</option>
              <option value="non_office">Non-Office</option>
            </select>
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
            <label class="form-label fw-semibold">Account</label>
            <select class="form-select" name="account_group" id="account_group">
              <option value="">Select Account</option>
              @foreach(($accountGroups ?? []) as $accountGroup)
                <option value="{{ $accountGroup->code }}" @disabled(! $accountGroup->is_active)>
                  {{ $accountGroup->code }}{{ $accountGroup->is_active ? '' : ' (Inactive)' }}
                </option>
              @endforeach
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

    <div class="card shadow-sm mb-2" id="resignationInfoCard" style="display:none;">
      <div class="card-header bg-light fw-semibold text-primary">
        <i class="fa-solid fa-person-walking-arrow-right me-2"></i>Resignation Information
      </div>
      <div class="card-body">
        <div class="row g-3">
          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Employment Status</label>
            <div><span class="badge rounded-pill bg-secondary" data-resign-field="employment_status">Non-Active</span></div>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Resignation Status</label>
            <div><span class="badge rounded-pill bg-warning text-dark" data-resign-field="status">Pending</span></div>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Resignation Date</label>
            <div class="form-control-plaintext" data-resign-field="datefile">-</div>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Effective Date</label>
            <div class="form-control-plaintext" data-resign-field="dateeffect">-</div>
          </div>

          <div class="col-lg-6">
            <label class="form-label fw-semibold">Reason</label>
            <div class="form-control-plaintext" data-resign-field="reason">-</div>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Approved By</label>
            <div class="form-control-plaintext" data-resign-field="approved_by">-</div>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-semibold">Approved At</label>
            <div class="form-control-plaintext" data-resign-field="approved_at">-</div>
          </div>

          <div class="col-12">
            <label class="form-label fw-semibold">Action Remarks</label>
            <div class="form-control-plaintext" data-resign-field="action_remarks">-</div>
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

        <div class="row g-4 align-items-start mb-4">
          <div class="col-lg-4">
            <label class="form-label fw-semibold">2x2 Picture</label>
            <div class="employee-photo-card">
              <div class="employee-photo-preview" id="employeePhotoPreview">
                <img id="employeePhotoPreviewImage" alt="Employee photo preview">
                <div class="employee-photo-placeholder" id="employeePhotoPlaceholder">
                  <i class="fa-solid fa-camera"></i>
                  <div>
                    <div class="fw-semibold">Upload 2x2 Photo</div>
                    <div class="small">Square headshot preview</div>
                  </div>
                </div>
              </div>

              <input type="file"
                     class="form-control"
                     id="employee_photo"
                     name="employee_photo"
                     accept="image/png,image/jpeg,image/jpg,image/webp">

              <div class="employee-photo-help">
                Accepted formats: JPG, PNG, WEBP. Recommended square photo.
              </div>
            </div>
          </div>

          <div class="col-lg-8">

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

<div class="tab-pane fade" id="employee_files" role="tabpanel">
  <div class="container-fluid py-3">
    <div class="employee-files-shell">
      <div class="employee-files-panel">
        <div class="employee-files-title">
          <div>
            <div class="employee-files-kicker">201 File Overview</div>
            <h5 class="mb-1 fw-bold text-dark">Employee Records Summary</h5>
            <p class="text-muted mb-0">A quick HR-standard snapshot of the employee profile that feeds the printable 201 form.</p>
          </div>
        </div>

        <div class="employee-files-summary">
          <div class="employee-files-summary-card">
            <h6>Employee Information</h6>
            <div class="employee-files-meta">
              <div><strong>Name:</strong> <span data-201-full-name>Not yet saved</span></div>
              <div><strong>Address:</strong> <span data-201-address>N/A</span></div>
              <div><strong>Contact:</strong> <span data-201-contact>N/A</span></div>
              <div><strong>Birthdate:</strong> <span data-201-birthdate>N/A</span></div>
            </div>
          </div>

          <div class="employee-files-summary-card">
            <h6>Employment Details</h6>
            <div class="employee-files-meta">
              <div><strong>Position:</strong> <span data-201-position>N/A</span></div>
              <div><strong>Department:</strong> <span data-201-department>N/A</span></div>
              <div><strong>Date Hired:</strong> <span data-201-entrydate>N/A</span></div>
              <div><strong>Status:</strong> <span data-201-status>Active</span></div>
            </div>
          </div>

          <div class="employee-files-summary-card">
            <h6>Government Information</h6>
            <div class="employee-files-meta">
              <div><strong>SSS:</strong> <span data-201-sssno>N/A</span></div>
              <div><strong>PhilHealth:</strong> <span data-201-philno>N/A</span></div>
              <div><strong>Pag-IBIG:</strong> <span data-201-pagibigmid>N/A</span></div>
              <div><strong>TIN:</strong> <span data-201-tin>N/A</span></div>
            </div>
          </div>

          <div class="employee-files-summary-card">
            <h6>Emergency Contact</h6>
            <div class="employee-files-meta">
              <div><strong>Contact Person:</strong> <span data-201-emergency-person>N/A</span></div>
              <div><strong>Contact Number:</strong> <span data-201-emergency-number>N/A</span></div>
              <div><strong>Photo:</strong> <span data-201-photo-status>Not uploaded</span></div>
              <div><strong>Documents:</strong> <span data-201-document-count>0 attached</span></div>
            </div>
          </div>
        </div>
      </div>

      <div class="employee-files-panel">
        <div class="employee-files-title">
          <div>
            <div class="employee-files-kicker">201 Attachments</div>
            <h5 class="mb-1 fw-bold text-dark">Documents &amp; Print</h5>
          </div>
        </div>

        <div class="mb-3">
          <input type="file"
                 class="d-none"
                 id="employee_201_documents"
                 name="employee_201_documents[]"
                 multiple
                 accept=".pdf,.doc,.docx,image/png,image/jpeg,image/jpg,image/webp">
          <div class="d-flex align-items-center justify-content-between gap-3 flex-wrap">
            <div class="form-text mb-0">Accepted: PDF, DOC, DOCX, JPG, PNG, WEBP. Up to 20MB each.</div>
          </div>
        </div>

        <div class="mb-4 employee-doc-list-shell">
          <div class="employee-doc-list" id="employee201DocumentList">
            <div class="employee-doc-empty">No supporting documents uploaded yet.</div>
          </div>
        </div>

        <div class="employee-file-actions">
          <button type="button" class="btn btn-primary" id="upload201FilesBtn" onclick="triggerEmployee201Upload()">
            <i class="fas fa-upload me-1"></i> Upload Files
          </button>
          <button type="button" class="btn btn-success" id="save201AttachmentsBtn" onclick="saveEmployee201Attachments()" disabled>
            <i class="fas fa-save me-1"></i> Save Attachments
          </button>
        </div>

        <div class="form-text mt-2" id="employee201ActionHint">
          Save the employee record first to enable attachments.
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
