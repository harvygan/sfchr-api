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
    width:100% !important;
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
</style>
@endpush

@section('content')
<div class="page-section" id="employee_memos_page" role="tabpanel">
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

      <div class="employee-memo-filters">
        <div class="employee-memo-filter-row">
          <div>
            <label class="form-label fw-semibold mb-1">Severity</label>
            <select id="employeeMemoSeverityFilter" class="form-select">
              <option value="">All Severity</option>
              <option value="info">Info</option>
              <option value="warning">Warning</option>
              <option value="violation">Violation</option>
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

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 w-100" id="employeeMemoTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th style="width:70px;">No.</th>
              <th style="width:120px;" class="text-center">Severity</th>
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
  </div>
</div>

<div class="modal fade" id="employeeMemoResponseModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form id="employeeMemoResponseForm" class="modal-content border-0 shadow-lg">
      @csrf
      <input type="hidden" name="memo_id" id="employeeMemoResponseId">
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold"><i class="bi bi-reply-fill me-2 text-primary"></i>Respond to Memo</h5>
          <small class="text-muted">Your response will be reviewed by the admin before a final decision is recorded.</small>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body pt-4">
        <div class="mb-3">
          <div class="small text-muted mb-1">Memo Title</div>
          <div class="fw-semibold" id="employeeMemoResponseTitle"></div>
        </div>
        <div class="mb-3">
          <div class="small text-muted mb-1">Memo Description</div>
          <div class="border rounded-3 bg-light-subtle p-3" id="employeeMemoResponseDescription"></div>
        </div>
        <div>
          <label class="form-label">Your Response</label>
          <textarea class="form-control" name="response_text" rows="6" placeholder="Type your explanation or response here..." required></textarea>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary px-4"><i class="bi bi-send me-1"></i> Submit Response</button>
      </div>
    </form>
  </div>
</div>
@endsection

@section('scripts')
<script>
window.employeeMemoRoutes = {
  list: @json(route('employee_page.memos.list')),
  respond: @json(route('employee_page.memos.respond')),
  acknowledge: @json(route('employee_page.memos.acknowledge')),
};
</script>
<script src="{{ asset('js/employee_page/memos.js') }}"></script>
@endsection
