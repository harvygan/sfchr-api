@extends('layouts.app')

@section('title', 'Leave Credit Year Initialization')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/setup/leave_credit_administration.css') }}?v={{ filemtime(public_path('css/setup/leave_credit_administration.css')) }}">
<style>
  #leaveCreditYearInitialization { display: block; }
  body:has(#leaveCreditYearInitialization) { height: auto; overflow-x: hidden; overflow-y: auto; }
  body:has(#leaveCreditYearInitialization) .wrapper { height: auto; min-height: calc(100vh - var(--rb-fixed-h)); overflow: visible; }
  body:has(#leaveCreditYearInitialization) .content { overflow: visible; }
  #leaveCreditYearInitialization .initialization-panel { padding: 14px; margin-bottom: 14px; border-radius: 12px; }
  #leaveCreditYearInitialization .year-strip { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem .7rem; }
  #leaveCreditYearInitialization .initialization-list-card .card-header { padding: .65rem 1rem; }
  #leaveCreditYearInitialization .initialization-list-card .card-body { padding: .65rem .85rem .8rem; overflow: visible; }
  #leaveCreditYearInitialization .initialization-note { padding: .45rem .65rem; margin: .5rem 0 0; }
  #leaveCreditYearInitialization .dt-scroll-body { overflow-x: auto !important; overflow-y: auto !important; overscroll-behavior: contain; }
  #leaveCreditYearInitialization .initialization-table { min-width: 1060px; }
  #leaveCreditYearInitialization .initialization-table th,
  #leaveCreditYearInitialization .initialization-table td { padding: .5rem .65rem; font-size: .9rem; vertical-align: middle; }
  #leaveCreditYearInitialization .initialization-table thead th {
    background: #f8fafc;
    color: #1f2937;
    border-bottom: 1px solid #cbd5e1;
    font-size: .84rem;
    font-weight: 700;
    letter-spacing: normal;
    white-space: nowrap;
  }
  #leaveCreditYearInitialization .initialization-employee { min-width: 220px; }
  #leaveCreditYearInitialization .initialization-year { min-width: 110px; }
  #leaveCreditYearInitialization .initialization-policy { min-width: 210px; }
  #leaveCreditYearInitialization .initialization-status { min-width: 210px; }
  #leaveCreditYearInitialization .initialization-opening { min-width: 190px; }
  #leaveCreditYearInitialization .initialization-row-actions { min-width: 120px; }
  #leaveCreditYearInitialization .cell-title { font-weight: 600; }
  #leaveCreditYearInitialization .cell-secondary { color: var(--bs-secondary-color, #6c757d); font-size: .8rem; line-height: 1.3; }
  #leaveCreditYearInitialization .dt-bottom .dt-info,
  #leaveCreditYearInitialization .dt-bottom .dt-length,
  #leaveCreditYearInitialization .dt-bottom .dt-paging { margin: 0; }
  #leaveCreditYearInitialization .dt-bottom .dt-layout-start { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
  #leaveCreditYearInitializationModal .modal-content {
    max-height: calc(100dvh - 2rem);
    overflow: hidden;
    border: 0;
    border-radius: 1rem;
    box-shadow: 0 1rem 3rem rgba(15, 23, 42, .18);
  }
  #leaveCreditYearInitializationModal .modal-header,
  #leaveCreditYearInitializationModal .modal-footer { flex: 0 0 auto; background: #fff; }
  #leaveCreditYearInitializationModal .modal-header { gap: .9rem; padding: 1rem 1.25rem; }
  #leaveCreditYearInitializationModal .modal-header-copy { min-width: 0; flex: 1 1 auto; }
  #leaveCreditYearInitializationModal .modal-title { font-weight: 650; }
  #leaveCreditYearInitializationModal .modal-heading-icon,
  #leaveCreditYearInitializationModal .preview-section-icon {
    display: inline-flex;
    flex: 0 0 auto;
    align-items: center;
    justify-content: center;
    color: #0d6efd;
    background: #edf4ff;
  }
  #leaveCreditYearInitializationModal .modal-heading-icon { width: 42px; height: 42px; border-radius: 12px; }
  #leaveCreditYearInitializationModal .modal-body {
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    padding: 1rem 1.25rem;
    background: #f5f8fc;
  }
  #leaveCreditYearInitializationModal .modal-footer { gap: .5rem; padding: .8rem 1.25rem; }
  #leaveCreditYearInitializationModal .preview-summary {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    padding: .8rem .9rem;
    margin-bottom: .7rem;
    border: 1px solid #dbeafe;
    border-radius: .85rem;
    background: linear-gradient(110deg, #f1f6ff, #fff);
  }
  #leaveCreditYearInitializationModal .preview-summary-employee { display: flex; align-items: center; gap: .8rem; min-width: 0; }
  #leaveCreditYearInitializationModal .preview-summary-avatar {
    display: inline-flex; align-items: center; justify-content: center; flex: 0 0 auto;
    width: 44px; height: 44px; border-radius: 12px; color: #fff; background: #0d6efd;
  }
  #leaveCreditYearInitializationModal .preview-summary-name { color: #26364b; font-size: 1.05rem; font-weight: 700; }
  #leaveCreditYearInitializationModal .preview-summary-meta,
  #leaveCreditYearInitializationModal .preview-eyebrow { color: #64748b; font-size: .75rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
  #leaveCreditYearInitializationModal .preview-summary-year { display: flex; align-items: center; gap: .8rem; flex: 0 0 auto; }
  #leaveCreditYearInitializationModal .preview-summary-year strong { display: block; color: #0d6efd; font-size: 1.35rem; line-height: 1.2; }
  #leaveCreditYearInitializationModal .preview-panels { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; gap: .65rem; }
  #leaveCreditYearInitializationModal .preview-panel,
  #leaveCreditYearInitializationModal .manual-opening-panel {
    min-width: 0; padding: .75rem; border: 1px solid #e7edf4; border-radius: .85rem; background: #fff;
  }
  #leaveCreditYearInitializationModal .preview-panel-heading { display: flex; align-items: center; gap: .55rem; margin-bottom: .55rem; color: #26364b; font-weight: 650; }
  #leaveCreditYearInitializationModal .preview-section-icon { width: 30px; height: 30px; border-radius: 9px; font-size: .85rem; }
  #leaveCreditYearInitializationModal .preview-detail-list { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; gap: .45rem; margin: 0; }
  #leaveCreditYearInitializationModal .preview-detail { min-width: 0; padding: .45rem .55rem; border: 1px solid #edf1f5; border-radius: .65rem; background: #fbfcfe; }
  #leaveCreditYearInitializationModal .preview-detail:last-child:nth-child(odd) { grid-column: 1 / -1; }
  #leaveCreditYearInitializationModal .preview-detail-list:has(> .preview-detail:only-child) .preview-detail { grid-column: 1 / -1; }
  #leaveCreditYearInitializationModal .preview-detail-value { color: #334155; font-weight: 600; overflow-wrap: anywhere; }
  #leaveCreditYearInitializationModal .manual-opening-panel { margin-top: .7rem; }
  #leaveCreditYearInitializationModal .manual-opening-heading { display: flex; align-items: center; gap: .55rem; margin-bottom: .25rem; color: #26364b; font-weight: 650; }
  #leaveCreditYearInitializationModal .manual-opening-heading .preview-section-icon { width: 32px; height: 32px; }
  @media (max-width: 767.98px) {
    #leaveCreditYearInitializationModal .modal-dialog { margin: .5rem; }
    #leaveCreditYearInitializationModal .modal-content { max-height: calc(100dvh - 1rem); }
    #leaveCreditYearInitializationModal .modal-header,
    #leaveCreditYearInitializationModal .modal-body { padding-right: 1rem; padding-left: 1rem; }
    #leaveCreditYearInitializationModal .preview-panels { grid-template-columns: minmax(0, 1fr); }
    #leaveCreditYearInitializationModal .preview-summary { align-items: flex-start; flex-direction: column; }
    #leaveCreditYearInitializationModal .preview-summary-year { width: 100%; justify-content: space-between; }
  }
  @media (max-width: 420px) {
    #leaveCreditYearInitializationModal .preview-detail-list { grid-template-columns: minmax(0, 1fr); }
    #leaveCreditYearInitializationModal .manual-opening-panel .row > [class*="col-"] { width: 100%; }
  }
</style>
@endpush

@section('content')
<div id="leaveCreditYearInitialization" class="page-section leave-credit-page">
  <div class="card border-0 shadow-sm leave-credit-page-card initialization-list-card">
    @include('pages.setup.leave_credit._module_nav', [
      'section' => 'initialization',
      'searchId' => 'leaveCreditYearInitializationSearch',
      'searchPlaceholder' => 'Search employees...',
      'title' => 'Leave Credit Year Initialization',
      'helper' => "Review and initialize the current year's leave credits per employee.",
      'tabsBelow' => true,
    ])
    <div class="card-body p-3">
      <div class="leave-credit-filter-panel" aria-label="Leave credit year initialization filters">
        <div class="leave-credit-filter-grid">
          <div class="leave-credit-filter-field">
            <label class="form-label" for="leaveCreditYearInitializationBranchFilter">Branch</label>
            <select class="form-select leave-credit-filter-select2" id="leaveCreditYearInitializationBranchFilter">
              <option value="">All Branch</option>
              @foreach ($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="leave-credit-filter-field">
            <label class="form-label" for="leaveCreditYearInitializationDepartmentFilter">Department</label>
            <select class="form-select leave-credit-filter-select2" id="leaveCreditYearInitializationDepartmentFilter">
              <option value="">All Department</option>
              @foreach ($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>
        </div>
      </div>
      @include('pages.setup.leave_credit._module_tabs', ['section' => 'initialization', 'tabsBelowFilters' => true])
      <div class="leave-credit-table-shell initialization-table-shell">
        <table class="table table-hover initialization-table mb-0" id="leaveCreditYearInitializationTable">
          <thead class="table-light text-uppercase small"><tr>
            <th class="initialization-employee">Employee</th>
            <th class="initialization-year">Credit Year</th>
            <th class="initialization-policy">Resolved Policy</th>
            <th class="initialization-status">Initialization Status</th>
            <th class="initialization-opening">Opening / Carryover</th>
            <th class="text-end initialization-row-actions">Actions</th>
          </tr></thead>
          <tbody id="leaveCreditYearInitializationBody"></tbody>
        </table>
        <div class="dt-bottom-host" data-table-host="leaveCreditYearInitializationTable"></div>
      </div>
    </div>
  </div>

  <div class="modal fade" id="leaveCreditYearInitializationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header">
          <span class="modal-heading-icon" aria-hidden="true"><i class="fas fa-calendar-check"></i></span>
          <div class="modal-header-copy"><h5 class="modal-title mb-1">Leave Credit Initialization Preview</h5><small class="text-muted">Review the employee’s policy, balances, and opening values before confirming.</small></div>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body" id="leaveCreditYearInitializationPreview"></div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><i class="fas fa-times me-1" aria-hidden="true"></i>Close</button>
          <button type="button" class="btn btn-outline-danger d-none" id="resetLeaveCreditYearInitialization"><i class="fas fa-rotate-left me-1" aria-hidden="true"></i>Reset Initialization</button>
          <button type="button" class="btn btn-success" id="confirmLeaveCreditYearInitialization"><i class="fas fa-check me-1" aria-hidden="true"></i>Initialize</button>
        </div>
      </div>
    </div>
  </div>
</div>
@endsection

@section('scripts')
<script>
window.leaveCreditYearInitializationConfig = {
  csrfToken: @json(csrf_token()),
  creditYear: @json($creditYear),
  rows: @json($rows),
  routes: {
    preview: @json(route('setup.leave-credit-year-initialization.preview', ['employee' => '__EMPLOYEE__'])),
    previewInput: @json(route('setup.leave-credit-year-initialization.preview-input', ['employee' => '__EMPLOYEE__'])),
    initialize: @json(route('setup.leave-credit-year-initialization.initialize', ['employee' => '__EMPLOYEE__'])),
    reset: @json(route('setup.leave-credit-year-initialization.reset', ['employee' => '__EMPLOYEE__']))
  }
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_viewport.js') }}"></script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}"></script>
<script src="{{ asset('js/setup/leave_credit_year_initialization.js') }}"></script>
@endsection
