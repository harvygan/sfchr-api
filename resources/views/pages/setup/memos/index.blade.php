@extends('layouts.app')

@section('title', 'Memos')

@push('styles')
<style>
  .memo-status-badge,.memo-severity-badge{font-size:.75rem}
  .memo-table td,.memo-table th{vertical-align:middle}
  .memo-attachment-grid{display:flex;gap:6px;flex-wrap:wrap}
  .memo-attachment-grid img{width:46px;height:46px;object-fit:cover;border-radius:10px;border:1px solid rgba(15,23,42,.1)}
  .memo-attachment-grid video{width:46px;height:46px;object-fit:cover;border-radius:10px;border:1px solid rgba(15,23,42,.1);background:#0f172a}
  .memo-attachment-chip{display:inline-flex;align-items:center;gap:6px;padding:8px 10px;border-radius:10px;border:1px solid rgba(15,23,42,.1);background:#f8fafc;font-size:.85rem;color:#334155;text-decoration:none}
  .memo-attachment-trigger{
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
  .memo-attachment-trigger:hover{background:rgba(37,99,235,.1)}
  .memo-attachment-toolbar{
    display:flex;
    align-items:flex-start;
    gap:12px;
    flex-wrap:wrap;
    margin-bottom:12px;
  }
  .memo-attachment-empty{
    color:#64748b;
    font-size:.95rem;
    align-self:center;
  }
  .memo-attachment-list{
    display:flex;
    gap:10px;
    flex-wrap:wrap;
    align-items:flex-start;
    min-height:52px;
    flex:1 1 320px;
  }
  .memo-attachment-preview-item{position:relative;display:inline-flex}
  .memo-attachment-preview-link{
    display:block;
    width:180px;
    max-width:100%;
    border-radius:14px;
    overflow:hidden;
    border:1px solid rgba(15,23,42,.1);
    background:#0f172a;
  }
  .memo-attachment-preview-link img,
  .memo-attachment-preview-link video{
    display:block;
    width:100%;
    height:140px;
    object-fit:cover;
  }
  .memo-attachment-remove{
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
  .memo-attachment-remove:hover{background:#bb2d3b}
  .memo-description-preview{
    display:-webkit-box;
    -webkit-line-clamp:2;
    -webkit-box-orient:vertical;
    overflow:hidden;
    max-width:320px;
  }
  .memo-recipient-summary{
    min-height:38px;
    border:1px solid var(--bs-border-color);
    border-radius:.375rem;
    padding:.625rem .75rem;
    background:#f8fafc;
  }
  .memo-employee-table th,
  .memo-employee-table td{
    vertical-align:middle;
    white-space:nowrap;
  }
  .memo-employee-table tbody td:nth-child(3){
    white-space:normal;
  }
  .memo-upload-preview{
    min-height:88px;
    border:1px dashed rgba(15,23,42,.16);
    border-radius:16px;
    padding:16px;
    background:linear-gradient(180deg,#f8fafc 0%,#f1f5f9 100%);
  }
  .memo-conversation-history{
    max-height: 250px;
    overflow-y: auto;
    padding-right: 4px;
  }
  .memo-conversation-history::-webkit-scrollbar {
    width: 5px;
  }
  .memo-conversation-history::-webkit-scrollbar-thumb {
    background: rgba(0,0,0,0.1);
    border-radius: 10px;
  }
  .memo-chat-item{
    display:flex;
    flex-direction:column;
    gap:6px;
    max-width:86%;
  }
  .memo-chat-item.admin{
    align-self:flex-end;
  }
  .memo-chat-item.employee{
    align-self:flex-start;
  }
  .memo-chat-meta{
    font-size:.78rem;
    color:#64748b;
    font-weight:600;
  }
  .memo-chat-item.admin .memo-chat-meta{
    text-align:right;
  }
  .memo-chat-bubble{
    border-radius:18px;
    padding:12px 14px;
    line-height:1.45;
    white-space:pre-wrap;
    word-break:break-word;
    box-shadow:0 8px 20px rgba(15,23,42,.05);
  }
  .memo-chat-item.admin .memo-chat-bubble{
    background:#dbeafe;
    border:1px solid rgba(59,130,246,.16);
    color:#0f172a;
    border-top-right-radius:8px;
  }
  .memo-chat-item.employee .memo-chat-bubble{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    color:#1e293b;
    border-top-left-radius:8px;
  }
  .memo-chat-composer{
    display:flex;
    gap:12px;
    align-items:center;
    margin-top:14px;
  }
  .memo-chat-composer textarea{
    height: 38px;
    min-height: 38px;
    resize: none;
    padding-top: 8px;
  }
  .memo-chat-send{
    white-space:nowrap;
  }
  .memo-file-input{display:none}
  .memo-decision-controls .select2-container--default .select2-selection--single,
  .memo-decision-controls .form-control-sm {
    height: 31px !important;
    line-height: 31px !important;
  }
  .memo-decision-controls .select2-container--default .select2-selection--single .select2-selection__rendered {
    line-height: 29px !important;
  }
  .memo-decision-controls .select2-container--default .select2-selection--single .select2-selection__arrow {
    height: 29px !important;
  }
  .memo-filter-panel{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }
  .memo-filter-panel .form-select,
  .memo-filter-panel .form-control{
    height:38px;
  }
  .memo-filter-panel .select2-container{
    width:100% !important;
  }
  .memo-filter-panel .select2-selection--single{
    height:38px !important;
    border-color:var(--bs-border-color) !important;
    border-radius:.375rem !important;
  }
  .memo-filter-panel .select2-selection__rendered{
    line-height:36px !important;
    padding-left:12px !important;
  }
  .memo-filter-panel .select2-selection__arrow{
    height:36px !important;
  }
</style>
<link rel="stylesheet" href="{{ asset('css/setup/core_setup_pagination.css') }}?v={{ filemtime(public_path('css/setup/core_setup_pagination.css')) }}">
@endpush

@section('content')
<div id="memoManagementPage" class="page-section setup-core-pagination-page">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">Memo Management</h5>
        <small class="text-muted">Assign memos to employees, review responses, and decide account actions.</small>
      </div>

      <div class="d-flex align-items-center gap-2 flex-wrap">
        <input type="text" id="memoSearch" class="form-control form-control-sm table-search" placeholder="Search memos..." style="width:260px;">
        <button type="button" class="btn btn-outline-primary btn-sm px-3" id="btnManageMemoCategories">Offense Categories</button>
        <button type="button" class="btn btn-outline-primary btn-sm px-3" id="btnManageMemoSeverities">Severity Levels</button>
        <button type="button" class="btn btn-primary btn-sm px-3" id="btnCreateMemo">
          <i class="bi bi-plus-circle me-1"></i> New Memo
        </button>
      </div>
    </div>

    <div class="card-body p-3">
      <div class="memo-filter-panel" aria-label="Memo filters">
        <div class="row g-3 align-items-end">
          <div class="col-xl col-lg-4">
            <label class="form-label fw-semibold mb-1" for="memoCategoryFilter">Type of Offense</label>
            <select id="memoCategoryFilter" class="form-select">
              <option value="">All Types of Offense</option>
            </select>
          </div>
          <div class="col-xl col-lg-4">
            <label class="form-label fw-semibold mb-1" for="memoSeverityFilter">Severity</label>
            <select id="memoSeverityFilter" class="form-select">
              <option value="">All Severity</option>
            </select>
          </div>
          <div class="col-xl col-lg-4">
            <label class="form-label fw-semibold mb-1" for="memoStatusFilter">Status</label>
            <select id="memoStatusFilter" class="form-select">
              <option value="">All Status</option>
              <option value="pending">Pending</option>
              <option value="responded">Responded</option>
              <option value="approved">Approved</option>
              <option value="under_review">Under Review</option>
              <option value="suspended">Suspended</option>
              <option value="rejected">Rejected</option>
            </select>
          </div>
          <div class="col-xl col-lg-4">
            <label class="form-label fw-semibold mb-1" for="memoMonthFilter">Month</label>
            <select id="memoMonthFilter" class="form-select">
              <option value="">All Months</option>
              @foreach(range(1, 12) as $month)
                <option value="{{ $month }}">{{ date('F', mktime(0, 0, 0, $month, 1)) }}</option>
              @endforeach
            </select>
          </div>
          <div class="col-xl col-lg-4">
            <label class="form-label fw-semibold mb-1" for="memoYearFilter">Year</label>
            <select id="memoYearFilter" class="form-select">
              <option value="">All Years</option>
              @foreach(range(now()->year + 1, now()->year - 10) as $year)
                <option value="{{ $year }}">{{ $year }}</option>
              @endforeach
            </select>
          </div>
        </div>
      </div>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 memo-table w-100" id="memoTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th width="70">#</th>
              <th width="220">Employee</th>
              <th width="220">Title</th>
              <th width="180">Type of Offense</th>
              <th>Description</th>
              <th width="120" class="text-center">Severity</th>
              <th width="120" class="text-center">Response</th>
              <th width="140" class="text-center">Decision</th>
              <th width="170">Assigned</th>
              <th width="180" class="text-end">Action</th>
            </tr>
          </thead>
          <tbody></tbody>
        </table>
      </div>
      <div class="dt-bottom-host" data-table-host="memoTable" data-page-window="adjacent"></div>
    </div>
  </div>
</div>

<div class="modal fade" id="memoCreateModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <form id="memoCreateForm" class="modal-content border-0 shadow-lg" enctype="multipart/form-data">
      @csrf
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold"><i class="bi bi-file-earmark-text me-2 text-primary"></i>Create Memo</h5>
          <small class="text-muted">Assign one memo to one or many employees.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body pt-3">
        <div class="row g-3">
          <div class="col-md-8">
            <label class="form-label">Title</label>
            <input type="text" class="form-control" name="title" required>
          </div>
          <div class="col-md-4">
            <label class="form-label">Type of Offense</label>
            <select class="form-select" name="offense_category_id" required>
              <option value="">Select Type of Offense</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label">Severity</label>
            <select class="form-select" name="severity_level_id" required>
              <option value="">Select Severity</option>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label">Attachment Preview</label>
            <div id="memoAttachmentPreview" class="memo-upload-preview">
              <button type="button" class="memo-attachment-trigger" id="memoAttachmentTrigger">
                <i class="bi bi-paperclip"></i>
                <span>Choose Files</span>
              </button>
              <span class="memo-attachment-empty">No files selected. Maximum 100 MB per file.</span>
            </div>
            <input type="file" name="attachments[]" id="memoAttachmentsInput" class="memo-file-input" multiple>
          </div>
          <div class="col-12">
            <label class="form-label">Recipients</label>
            <div class="d-flex gap-2 flex-wrap align-items-start">
              <button type="button" class="btn btn-outline-primary" id="btnOpenMemoEmployeeModal">
                <i class="bi bi-people me-1"></i> Select Employees
              </button>
              <div class="flex-grow-1 memo-recipient-summary" id="memoRecipientSummary">
                No employees selected.
              </div>
            </div>
            <div id="memoSelectedEmployeeInputs"></div>
          </div>
          <div class="col-12">
            <label class="form-label">Description</label>
            <textarea class="form-control" name="description" rows="7" required></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary px-4"><i class="bi bi-send me-1"></i> Assign Memo</button>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="memoEmployeePickerModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content border-0 shadow-lg">
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold"><i class="bi bi-people-fill me-2 text-primary"></i>Select Memo Recipients</h5>
          <small class="text-muted">Filter by branch or department, then select employees one by one or all at once.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body pt-3">
        <div class="row g-3 mb-3">
          <div class="col-md-4">
            <label class="form-label">Branch</label>
            <select class="form-select" id="memoEmployeeBranchFilter">
              <option value="">All Branch</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label">Department</label>
            <select class="form-select" id="memoEmployeeDepartmentFilter">
              <option value="">All Department</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label">Search</label>
            <input type="text" class="form-control" id="memoEmployeeSearch" placeholder="Search employee...">
          </div>
        </div>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" id="memoSelectAllEmployees">
            <label class="form-check-label fw-semibold" for="memoSelectAllEmployees">Select all visible employees</label>
          </div>
          <div class="text-muted small" id="memoEmployeeSelectedCount">0 selected</div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 memo-employee-table">
            <thead class="table-light text-uppercase small">
              <tr>
                <th width="60" class="text-center">Pick</th>
                <th width="120">Code</th>
                <th>Employee</th>
                <th width="220">Department</th>
                <th width="220">Branch</th>
              </tr>
            </thead>
            <tbody id="memoEmployeePickerTableBody"></tbody>
          </table>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn btn-primary px-4" id="btnApplyMemoEmployees">
          <i class="bi bi-check2-circle me-1"></i> Apply Selection
        </button>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="memoDecisionModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <form id="memoDecisionForm" class="modal-content border-0 shadow-lg">
      @csrf
      <input type="hidden" name="memo_id" id="memoDecisionMemoId">
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold"><i class="bi bi-shield-check me-2 text-primary"></i>Memo Review & Decision</h5>
          <small class="text-muted">Review the employee response, then record an admin decision.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body pt-3">
        <div class="row g-3 mb-3">
          <div class="col-md-7">
            <div class="mb-3">
              <div class="small text-muted mb-1">Employee</div>
              <div class="fw-semibold" id="memoDecisionEmployee"></div>
            </div>
            <div class="mb-0">
              <div class="small text-muted mb-1">Memo</div>
              <div class="fw-semibold" id="memoDecisionTitle"></div>
            </div>
          </div>
          <div class="col-md-5">
            <div class="small text-muted mb-1">Attachments</div>
            <div class="border rounded-3 p-3 bg-light-subtle h-100" id="memoDecisionAttachments" style="min-height: 100px; max-height: 120px; overflow-y: auto;">No attachments uploaded.</div>
          </div>
        </div>
        <div class="mb-3 d-none">
          <div class="small text-muted mb-1">Employee Response Attachments</div>
          <div class="border rounded-3 p-3 bg-light-subtle" id="memoDecisionResponseAttachments">No response attachments uploaded.</div>
        </div>

        <div class="mb-3">
          <div class="small text-muted mb-1">Conversation</div>
          <div class="border rounded-3 p-3 bg-light-subtle">
            <div id="memoDecisionConversation" class="memo-conversation-history mb-3">No messages yet.</div>
            
            <div class="memo-decision-controls row g-2 mb-3 pt-3 border-top">
              <div class="col-md-6">
                <select class="form-select form-select-sm" name="decision_type" required>
                  <option value="">Select Decision</option>
                  <option value="approved">Approved</option>
                  <option value="under_review">Under Review</option>
                  <option value="suspended">Suspend Employee</option>
                  <option value="rejected">Disapproved</option>
                </select>
              </div>
              <div class="col-md-6">
                <input type="date" class="form-control form-control-sm" name="decided_at" readonly>
              </div>
              <div class="col-12 d-none" id="memoSuspensionDates">
                <div class="border rounded-3 p-2 bg-danger-subtle border-danger-subtle">
                  <div class="small fw-semibold text-danger mb-2">Suspension Period</div>
                  <div class="row g-2">
                    <div class="col-md-6">
                      <label class="form-label small text-muted mb-1">Start Date</label>
                      <input type="date" class="form-control form-control-sm" name="suspension_start_date">
                    </div>
                    <div class="col-md-6">
                      <label class="form-label small text-muted mb-1">End Date</label>
                      <input type="date" class="form-control form-control-sm" name="suspension_end_date">
                    </div>
                  </div>
                  <div class="small text-muted mt-2">
                    The employee account is restricted only within this date range. After the end date, access opens automatically.
                  </div>
                </div>
              </div>
            </div>

            <div class="memo-chat-composer">
              <textarea class="form-control" name="remarks" rows="1" placeholder="Type your reply, disapproval reason, or final decision message." required></textarea>
              <button type="submit" class="btn btn-primary px-4 memo-chat-send"><i class="fas fa-check-circle me-1"></i> Submit</button>
            </div>
          </div>
        </div>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="memoCategoriesModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="memoCategoryForm" class="modal-content border-0 shadow-lg">
      @csrf
      <input type="hidden" name="id">
      <div class="modal-header">
        <h5 class="modal-title fw-semibold">Manage Offense Categories</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-2 mb-3">
          <div class="col-md-4"><input class="form-control" name="name" placeholder="Name" required></div>
          <div class="col-md-3"><input class="form-control" name="code" placeholder="Code"></div>
          <div class="col-md-5"><input class="form-control" name="description" placeholder="Description"></div>
        </div>
        <button type="submit" class="btn btn-primary btn-sm mb-3">Save Category</button>
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle">
            <thead><tr><th>Name</th><th>Code</th><th>Status</th><th class="text-end">Action</th></tr></thead>
            <tbody id="memoCategoryBody"></tbody>
          </table>
        </div>
      </div>
    </form>
  </div>
</div>

<div class="modal fade" id="memoSeveritiesModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="memoSeverityForm" class="modal-content border-0 shadow-lg">
      @csrf
      <input type="hidden" name="id">
      <div class="modal-header">
        <h5 class="modal-title fw-semibold">Manage Severity Levels</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="row g-2 mb-3">
          <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Name</label>
            <input class="form-control" name="name" placeholder="Serious" required>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Code</label>
            <input class="form-control" name="code" placeholder="serious">
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Color</label>
            <select class="form-select" name="color">
              <option value="secondary">Gray</option><option value="info">Blue</option><option value="warning">Yellow</option>
              <option value="danger">Red</option><option value="success">Green</option><option value="primary">Primary</option><option value="dark">Dark</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Sort Order</label>
            <input type="number" class="form-control" name="sort_order" value="0" placeholder="Sort Order">
          </div>
        </div>
        <div class="small text-muted mb-3">Code is an optional internal label, such as serious. Sort Order controls the dropdown order; lower numbers appear first.</div>
        <button type="submit" class="btn btn-primary btn-sm mb-3">Save Severity</button>
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle">
            <thead><tr><th>Name</th><th>Color</th><th>Status</th><th class="text-end">Action</th></tr></thead>
            <tbody id="memoSeverityBody"></tbody>
          </table>
        </div>
      </div>
    </form>
  </div>
</div>
@endsection

@section('scripts')
<script>
window.memoRoutes = {
  load: @json(route('setup.memos.load')),
  employees: @json(route('setup.memos.employees')),
  store: @json(route('setup.memos.store')),
  decide: @json(route('setup.memos.decide')),
  delete: @json(route('setup.memos.delete')),
  categoriesLoad: @json(route('setup.memo-categories.load')),
  categoriesStore: @json(route('setup.memo-categories.store')),
  categoriesUpdate: @json(route('setup.memo-categories.update')),
  categoriesDelete: @json(route('setup.memo-categories.delete')),
  severitiesLoad: @json(route('setup.memo-severity-levels.load')),
  severitiesStore: @json(route('setup.memo-severity-levels.store')),
  severitiesUpdate: @json(route('setup.memo-severity-levels.update')),
  severitiesDelete: @json(route('setup.memo-severity-levels.delete')),
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script src="{{ asset('js/setup/memos.js') }}"></script>
@endsection
