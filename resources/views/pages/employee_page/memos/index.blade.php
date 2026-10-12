@extends('layouts.app')

@section('title', 'My Memos')

@push('styles')
<style>
  #employeeMemoSearch{
    width:280px;
  }

  .employee-memo-filters{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    border-radius:12px;
    padding:14px;
    margin-bottom:14px;
  }

  .employee-memo-filter-row{
    display:grid;
    grid-template-columns:1fr 1fr 0.9fr 0.9fr;
    gap:14px;
    align-items:end;
  }

  .employee-memo-filters .form-select{
    height:38px;
  }

  #employeeMemoTable{
    width:max-content !important;
    min-width:100%;
    margin:0 !important;
  }

  #employeeMemoTable th,
  #employeeMemoTable td{
    white-space:nowrap;
    vertical-align:middle;
    font-size:.92rem;
  }

  #employeeMemoTable tbody td:nth-child(3),
  #employeeMemoTable tbody td:nth-child(7),
  #employeeMemoTable tbody td:nth-child(8){
    white-space:normal;
  }

  .employee-memo-attachment-list{
    display:flex;
    gap:10px;
    flex-wrap:wrap;
  }

  .employee-memo-attachment-chip{
    display:inline-flex;
    align-items:center;
    gap:6px;
    padding:8px 12px;
    border:1px solid rgba(15,23,42,.12);
    border-radius:10px;
    background:#fff;
    color:#334155;
    text-decoration:none;
    font-size:.9rem;
  }

  .employee-memo-attachment-chip:hover{
    color:#0f172a;
    border-color:rgba(37,99,235,.35);
    background:#eff6ff;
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

  .employee-memo-chat-item{
    display:flex;
    flex-direction:column;
    gap:6px;
    max-width:86%;
  }
  .employee-memo-chat-item.admin{ align-self:flex-start; }
  .employee-memo-chat-item.employee{ align-self:flex-end; }
  .employee-memo-chat-meta{
    font-size:.78rem;
    color:#64748b;
    font-weight:600;
  }
  .employee-memo-chat-item.employee .employee-memo-chat-meta{ text-align:right; }
  .employee-memo-chat-bubble{
    border-radius:18px;
    padding:12px 14px;
    line-height:1.45;
    white-space:pre-wrap;
    word-break:break-word;
    box-shadow:0 8px 20px rgba(15,23,42,.05);
  }
  .employee-memo-chat-item.admin .employee-memo-chat-bubble{
    background:#f8fafc;
    border:1px solid rgba(15,23,42,.08);
    color:#1e293b;
    border-top-left-radius:8px;
  }
  .employee-memo-chat-item.employee .employee-memo-chat-bubble{
    background:#dbeafe;
    border:1px solid rgba(59,130,246,.16);
    color:#0f172a;
    border-top-right-radius:8px;
  }

  @media (max-width: 991.98px){
    .employee-memo-filter-row{
      grid-template-columns:repeat(2, minmax(0, 1fr));
    }
  }

  @media (max-width: 575.98px){
    #employeeMemoSearch{
      width:100%;
    }

    .employee-memo-filter-row{
      grid-template-columns:1fr;
    }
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
    min-width:120px;
  }
</style>
<link rel="stylesheet" href="{{ asset('assets/css/employee_page/employee-filing-list-pages.css') }}?v={{ filemtime(public_path('assets/css/employee_page/employee-filing-list-pages.css')) }}">
@endpush

@section('content')
<div class="page-section employee-filing-list-page" id="employee_memos_page" role="tabpanel">
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div>
        <h5 class="mb-0 fw-semibold">My Memos</h5>
        <small class="text-muted">Review assigned memos, submit your response, and track the admin decision history.</small>
      </div>

      <input
        type="text"
        id="employeeMemoSearch"
        class="form-control form-control-sm table-search"
        placeholder="Search memos..."
      >
    </div>

    <div class="card-body p-3">
      <div id="employeeMemoSuspensionBanner" class="alert alert-danger d-none mb-3"></div>
      <div id="employeeMemoActionBanner" class="alert alert-warning d-none mb-3"></div>

      <div class="employee-memo-filters employee-other-list-filters">
        <div class="employee-memo-filter-row employee-other-list-filter-row">
          <div>
            <label class="form-label fw-semibold mb-1">Type of Offense</label>
            <select id="employeeMemoCategoryFilter" class="form-select">
              <option value="">All Types of Offense</option>
            </select>
          </div>

          <div>
            <label class="form-label fw-semibold mb-1">Severity</label>
            <select id="employeeMemoSeverityFilter" class="form-select">
              <option value="">All Severity</option>
            </select>
          </div>

          <div>
            <label class="form-label fw-semibold mb-1">Status</label>
            <select id="employeeMemoStatusFilter" class="form-select">
              <option value="">All Status</option>
              <option value="pending">Pending</option>
              <option value="responded">Responded</option>
              <option value="approved">Approved</option>
              <option value="under_review">Under Review</option>
              <option value="suspended">Suspended</option>
              <option value="rejected">Rejected</option>
            </select>
          </div>

          <div>
            <label class="form-label fw-semibold mb-1">Date From</label>
            <input type="date" id="employeeMemoDateFrom" class="form-control">
          </div>

          <div>
            <label class="form-label fw-semibold mb-1">Date To</label>
            <input type="date" id="employeeMemoDateTo" class="form-control">
          </div>
        </div>
      </div>

      <div class="employee-filing-table-shell">
        <div class="table-responsive">
          <div class="table-scroll">
            <table class="table table-hover align-middle mb-0 w-100" id="employeeMemoTable">
              <thead class="table-light text-uppercase small">
                <tr>
                  <th style="width:70px;">No.</th>
                  <th style="width:120px;" class="text-center">Severity</th>
                  <th style="width:170px;">Type of Offense</th>
                  <th style="min-width:220px;">Title</th>
                  <th style="width:140px;" class="text-center">Status</th>
                  <th style="width:170px;">Assigned</th>
                  <th style="width:130px;" class="text-center">Attachment</th>
                  <th style="min-width:220px;">My Response</th>
                  <th style="min-width:220px;">Admin Decision</th>
                  <th style="width:150px;" class="text-center">Action</th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
        <div class="dt-bottom-host" data-table-host="employeeMemoTable" data-page-window="adjacent"></div>
      </div>
    </div>
  </div>
</div>

<div class="modal fade" id="employeeMemoResponseModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <form id="employeeMemoResponseForm" class="modal-content border-0 shadow-lg" enctype="multipart/form-data">
      @csrf
      <input type="hidden" name="memo_id" id="employeeMemoResponseId">
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold"><i class="bi bi-reply-fill me-2 text-primary"></i>Respond to Memo</h5>
          <small class="text-muted">Your response will be reviewed by the admin before a final decision is recorded.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body pt-3">
        <div class="row g-3 mb-3">
          <div class="col-md-7">
            <div class="mb-0">
              <div class="small text-muted mb-1">Memo Title</div>
              <div class="fw-semibold" id="employeeMemoResponseTitle"></div>
            </div>
          </div>
          <div class="col-md-5">
            <div class="small text-muted mb-1">Attachments</div>
            <div class="border rounded-3 p-3 bg-light-subtle h-100" id="employeeMemoResponseAttachments" style="min-height: 100px; max-height: 120px; overflow-y: auto;">No attachments uploaded.</div>
          </div>
        </div>

        <div class="mb-3">
          <div class="small text-muted mb-1">Conversation</div>
          <div class="border rounded-3 bg-light-subtle p-3">
            <div id="employeeMemoConversation" class="memo-conversation-history">No messages yet.</div>
            <div class="memo-chat-composer border-top pt-3">
              <textarea class="form-control" name="response_text" rows="1" placeholder="Type your explanation or response here..." required></textarea>
              <button type="submit" class="btn btn-primary px-4 memo-chat-send"><i class="fas fa-paper-plane me-1"></i> Submit</button>
            </div>
            <div class="mt-3">
              <label class="form-label small fw-semibold">Attachments <span class="text-danger">*</span></label>
              <input type="file" class="form-control form-control-sm" name="attachments[]" id="employeeMemoResponseFiles" multiple required>
              <div class="form-text">Required. PDF, image, DOC/DOCX, XLS/XLSX, or TXT. Maximum 100 MB per file.</div>
              <div id="employeeMemoSelectedFiles" class="small text-muted mt-2"></div>
            </div>
          </div>
        </div>
        <div class="mb-3 d-none">
          <div class="small text-muted mb-1">Submitted Response Attachments</div>
          <div class="border rounded-3 p-3 bg-light-subtle" id="employeeMemoSubmittedAttachments">No response attachments uploaded.</div>
        </div>
      </div>
      </div>
    </form>
  </div>
</div>
@endsection

@section('scripts')
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}?v={{ filemtime(public_path('js/setup/leave_credit_datatable_footer.js')) }}"></script>
<script>
window.employeeMemoRoutes = {
  list: @json(route('employee_page.memos.list')),
  respond: @json(route('employee_page.memos.respond')),
  acknowledge: @json(route('employee_page.memos.acknowledge')),
};
</script>
<script src="{{ asset('js/employee_page/memos.js') }}"></script>
@endsection
