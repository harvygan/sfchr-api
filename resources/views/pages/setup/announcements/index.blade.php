@extends('layouts.app')

@section('title', 'Announcements')

@push('styles')
<style>
  .announcement-thumb-grid{display:flex;gap:6px;flex-wrap:wrap}
  .announcement-thumb-grid img{width:46px;height:46px;object-fit:cover;border-radius:10px;border:1px solid rgba(15,23,42,.1)}
  .announcement-file-chip{display:inline-flex;align-items:center;gap:6px;padding:8px 10px;border-radius:10px;border:1px solid rgba(15,23,42,.1);background:#f8fafc;font-size:.85rem;color:#334155;text-decoration:none}
  .announcement-attachment-trigger{
    display:inline-flex;
    align-items:center;
    gap:8px;
    padding:10px 14px;
    border-radius:12px;
    border:1px dashed rgba(37,99,235,.35);
    background:rgba(37,99,235,.06);
    color:#2563eb;
    font-weight:600;
    cursor:pointer;
    white-space:nowrap;
  }
  .announcement-attachment-trigger:hover{background:rgba(37,99,235,.1)}
  .announcement-attachment-toolbar{
    display:flex;
    align-items:flex-start;
    gap:12px;
    flex-wrap:wrap;
    margin-bottom:12px;
  }
  .announcement-attachment-empty{
    color:#64748b;
    font-size:.95rem;
    align-self:center;
  }
  .announcement-attachment-list{
    display:flex;
    gap:10px;
    flex-wrap:wrap;
    align-items:flex-start;
    min-height:52px;
    flex:1 1 320px;
  }
  .announcement-attachment-preview-item{position:relative;display:inline-flex}
  .announcement-attachment-preview-link{
    display:block;
    width:180px;
    max-width:100%;
    border-radius:14px;
    overflow:hidden;
    border:1px solid rgba(15,23,42,.1);
    background:#0f172a;
  }
  .announcement-attachment-preview-link img,
  .announcement-attachment-preview-link video{
    display:block;
    width:100%;
    height:140px;
    object-fit:cover;
  }
  .announcement-attachment-remove{
    position:absolute;
    top:6px;
    right:6px;
    width:16px;
    height:16px;
    border:none;
    border-radius:999px;
    background:#dc3545;
    color:#fff;
    font-size:.7rem;
    font-weight:700;
    line-height:1;
    display:flex;
    align-items:center;
    justify-content:center;
    box-shadow:0 4px 12px rgba(220,53,69,.25);
    z-index:3;
    padding:0;
    cursor:pointer;
  }
  .announcement-attachment-remove:hover{background:#bb2d3b}
  .announcement-upload-preview{
    min-height:88px;
    border:1px dashed rgba(15,23,42,.16);
    border-radius:16px;
    padding:16px;
    background:linear-gradient(180deg,#f8fafc 0%,#f1f5f9 100%);
  }
  .announcement-file-input{display:none}
  .announcement-recipient-summary{
    min-height:38px;
    border:1px solid var(--bs-border-color);
    border-radius:.375rem;
    padding:.625rem .75rem;
    background:#f8fafc;
  }
  .announcement-employee-table th,
  .announcement-employee-table td{
    vertical-align:middle;
    white-space:nowrap;
  }
  .announcement-employee-table tbody td:nth-child(3){
    white-space:normal;
  }
  .announcement-filter-panel{
    display:grid;
    grid-template-columns:repeat(2,minmax(220px,300px));
    gap:16px;
    padding:14px 16px;
    margin-bottom:16px;
    border:1px solid var(--bs-border-color);
    border-radius:12px;
    background:#f8fafc;
  }
  .announcement-filter-panel .form-label{
    margin-bottom:6px;
    font-weight:600;
    color:#334155;
  }
  .announcement-filter-panel .select2-container{
    width:100% !important;
  }
  .announcement-filter-panel .select2-selection--single{
    height:38px !important;
    border:1px solid var(--bs-border-color) !important;
    border-radius:.375rem !important;
  }
  .announcement-filter-panel .select2-selection__rendered{
    line-height:36px !important;
    padding-left:12px !important;
  }
  .announcement-filter-panel .select2-selection__arrow{
    height:36px !important;
  }
  @media (max-width: 768px){
    .announcement-filter-panel{grid-template-columns:1fr}
  }
</style>
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
@endpush

@section('content')
<div id="announcementManagementPage" class="page-section setup-core-pagination-page">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Announcements</h5>
        <small class="text-muted">Manage employee announcements and upload images or supporting files.</small>
      </div>
      <div class="d-flex align-items-center gap-2 flex-wrap">
        <input type="text" id="announcementSearch" class="form-control form-control-sm table-search" placeholder="Search announcements..." style="width:260px;">
        <button type="button" class="btn btn-primary btn-sm px-3" id="btnCreateAnnouncement">
          <i class="bi bi-megaphone me-1"></i> New Announcement
        </button>
      </div>
    </div>
    <div class="card-body p-3">
      <div class="announcement-filter-panel" aria-label="Announcement filters">
        <div>
          <label class="form-label" for="announcementMonthFilter">Month</label>
          <select id="announcementMonthFilter" class="form-select announcement-filter-select2">
            <option value="">All Months</option>
            @foreach(range(1, 12) as $month)
              <option value="{{ $month }}">{{ date('F', mktime(0, 0, 0, $month, 1)) }}</option>
            @endforeach
          </select>
        </div>
        <div>
          <label class="form-label" for="announcementYearFilter">Year</label>
          <select id="announcementYearFilter" class="form-select announcement-filter-select2">
            <option value="">All Years</option>
            @foreach(range(now()->year + 1, now()->year - 10) as $year)
              <option value="{{ $year }}">{{ $year }}</option>
            @endforeach
          </select>
        </div>
      </div>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="announcementTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">#</th>
              <th width="230">Title</th>
              <th>Description</th>
              <th width="180" class="text-center">Audience</th>
              <th width="160" class="text-center">Attachments</th>
              <th width="140" class="text-center">Status</th>
              <th width="170">Posted</th>
              <th width="160" class="text-end">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
      <div class="dt-bottom-host" data-table-host="announcementTable" data-page-window="adjacent"></div>
    </div>
  </div>
</div>

<div class="modal fade" id="announcementModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <form id="announcementForm" class="modal-content border-0 shadow-lg" enctype="multipart/form-data">
      @csrf
      <input type="hidden" name="id">
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold"><i class="bi bi-megaphone-fill me-2 text-primary"></i><span id="announcementModalTitle">New Announcement</span></h5>
          <small class="text-muted">Post an update for employees with one or many images or files.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body pt-4">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Title</label>
            <input type="text" class="form-control" name="title" required>
          </div>
          <div class="col-md-3">
            <label class="form-label">Date &amp; Time Posted</label>
            <input type="datetime-local" class="form-control" name="posted_at" step="60">
          </div>
          <div class="col-md-3">
            <label class="form-label">Status</label>
            <select class="form-select" name="is_active" required>
              <option value="1">Active</option>
              <option value="0">Inactive</option>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label">Description</label>
            <textarea class="form-control" name="description" rows="7" required></textarea>
          </div>
          <div class="col-12">
            <label class="form-label">Recipients</label>
            <div class="d-flex gap-2 flex-wrap align-items-start">
              <button type="button" class="btn btn-outline-primary" id="btnOpenAnnouncementEmployeeModal">
                <i class="bi bi-people me-1"></i> Select Employees
              </button>
              <div class="flex-grow-1 announcement-recipient-summary" id="announcementRecipientSummary">
                None selected. This announcement will be visible to all employees.
              </div>
            </div>
            <div id="announcementSelectedEmployeeInputs"></div>
            <small class="text-muted">Leave the selection empty if the announcement should be shown to all employees.</small>
          </div>
          <div class="col-12">
            <label class="form-label">Attachments</label>
            <div id="announcementAttachmentPreview" class="announcement-upload-preview">
              <button type="button" class="announcement-attachment-trigger" id="announcementAttachmentTrigger">
                <i class="bi bi-paperclip"></i>
                <span>Choose Files</span>
              </button>
              <span class="announcement-attachment-empty">No files selected. Maximum 100 MB per file.</span>
            </div>
            <input type="file" name="attachments[]" id="announcementAttachmentsInput" class="announcement-file-input" multiple>
            <small class="text-muted">You can upload one or multiple images, videos, or files. Uploading new attachments while editing replaces the old set.</small>
          </div>
          <div class="col-12 d-none" id="announcementExistingImagesWrap">
            <label class="form-label">Current Attachments</label>
            <div id="announcementExistingImages" class="announcement-thumb-grid"></div>
          </div>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary px-4"><i class="bi bi-save me-1"></i> Save Announcement</button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="announcementEmployeePickerModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold"><i class="bi bi-people-fill me-2 text-primary"></i>Select Announcement Audience</h5>
          <small class="text-muted">Filter by branch or department, then choose the employees who should receive this announcement.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body pt-3">
        <div class="alert alert-light border small text-muted mb-3">
          If you leave everything unchecked, the announcement will be visible to all employees.
        </div>
        <div class="row g-3 mb-3">
          <div class="col-md-4">
            <label class="form-label">Branch</label>
            <select class="form-select" id="announcementEmployeeBranchFilter">
              <option value="">All Branch</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label">Department</label>
            <select class="form-select" id="announcementEmployeeDepartmentFilter">
              <option value="">All Department</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label">Search</label>
            <input type="text" class="form-control" id="announcementEmployeeSearch" placeholder="Search employee...">
          </div>
        </div>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" id="announcementSelectAllEmployees">
            <label class="form-check-label fw-semibold" for="announcementSelectAllEmployees">Select all visible employees</label>
          </div>
          <div class="text-muted small" id="announcementEmployeeSelectedCount">All employees</div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 announcement-employee-table">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="60" class="text-center">Pick</th>
                <th width="120">Code</th>
                <th>Employee</th>
                <th width="220">Department</th>
                <th width="220">Branch</th>
              </tr>
            </thead>
            <tbody id="announcementEmployeePickerTableBody"></tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn btn-primary px-4" id="btnApplyAnnouncementEmployees">
          <i class="bi bi-check2-circle me-1"></i> Apply Selection
        </button>
      </div>
    </div>
  </div>
</div>
@endsection

@section('scripts')
<script>
window.announcementRoutes = {
  load: @json(route('setup.announcements.load')),
  employees: @json(route('setup.announcements.employees')),
  store: @json(route('setup.announcements.store')),
  update: @json(route('setup.announcements.update')),
  delete: @json(route('setup.announcements.delete')),
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/setup/announcements.js') }}"></script>
@endsection
