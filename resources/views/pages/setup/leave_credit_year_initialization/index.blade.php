@extends('layouts.app')

@section('title', 'Leave Credit Year Initialization')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/setup/leave_credit_administration.css') }}?v={{ filemtime(public_path('css/setup/leave_credit_administration.css')) }}">
<style>
  #leaveCreditYearInitialization { display: block; }
  body:has(#leaveCreditYearInitialization) { height: auto; overflow-x: hidden; overflow-y: auto; }
  body:has(#leaveCreditYearInitialization) .wrapper { height: auto; min-height: calc(100vh - var(--rb-fixed-h)); overflow: visible; }
  body:has(#leaveCreditYearInitialization) .content { overflow: visible; }
  #leaveCreditYearInitialization .initialization-panel { padding: .85rem 1.25rem; margin-bottom: .5rem; }
  #leaveCreditYearInitialization .year-strip { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem .7rem; }
  #leaveCreditYearInitialization .initialization-list-card .card-header { padding: .65rem 1rem; }
  #leaveCreditYearInitialization .initialization-list-card .card-body { padding: .75rem 1rem 1rem; overflow: visible; }
  #leaveCreditYearInitialization .initialization-note { padding: .5rem .75rem; margin-bottom: .65rem; }
  #leaveCreditYearInitialization .dt-scroll-body { overflow-x: auto !important; overflow-y: auto !important; overscroll-behavior: contain; }
  #leaveCreditYearInitialization .initialization-table { min-width: 1180px; }
  #leaveCreditYearInitialization .initialization-table th,
  #leaveCreditYearInitialization .initialization-table td { padding: .65rem .75rem; vertical-align: middle; }
  #leaveCreditYearInitialization .initialization-table thead th { white-space: nowrap; }
  #leaveCreditYearInitialization .initialization-employee { min-width: 220px; }
  #leaveCreditYearInitialization .initialization-year { min-width: 110px; }
  #leaveCreditYearInitialization .initialization-policy { min-width: 210px; }
  #leaveCreditYearInitialization .initialization-status { min-width: 210px; }
  #leaveCreditYearInitialization .initialization-opening { min-width: 190px; }
  #leaveCreditYearInitialization .initialization-row-actions { min-width: 120px; }
  #leaveCreditYearInitialization .cell-title { font-weight: 600; }
  #leaveCreditYearInitialization .cell-secondary { color: var(--bs-secondary-color, #6c757d); font-size: .875rem; line-height: 1.4; }
  #leaveCreditYearInitialization .dt-bottom .dt-info,
  #leaveCreditYearInitialization .dt-bottom .dt-length,
  #leaveCreditYearInitialization .dt-bottom .dt-paging { margin: 0; }
  #leaveCreditYearInitialization .dt-bottom .dt-layout-start { display: flex; flex-wrap: wrap; align-items: center; gap: 1rem; }
  #leaveCreditYearInitialization .preview-grid dt { color: var(--bs-secondary-color); font-weight: 500; }
  #leaveCreditYearInitialization .preview-grid dd { font-weight: 600; }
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
  ])
  <div class="card-body p-3">
  <div class="initialization-panel">
    <div class="year-strip small">
      <span class="text-muted fw-semibold text-uppercase">Credit Year</span>
      <span class="badge text-bg-primary" id="initializationCreditYear">{{ $creditYear }}</span>
      <span class="text-muted">Current calendar year only. Monthly and Annual Upfront policies are supported.</span>
    </div>
  </div>

    <div class="leave-credit-table-heading"><h5>Employee Initialization Status</h5></div>
      <div class="alert alert-light border small initialization-note">Preview is read-only. Initialization creates one leave-credit record and one immutable yearly snapshot; existing initialized years are never changed.</div>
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
  </div>
  </div>

  <div class="modal fade" id="leaveCreditYearInitializationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header">
          <div><h5 class="modal-title">Leave Credit Initialization Preview</h5><small class="text-muted">Review the frozen values before confirming.</small></div>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body" id="leaveCreditYearInitializationPreview"></div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="button" class="btn btn-outline-danger d-none" id="resetLeaveCreditYearInitialization">Reset Initialization</button>
          <button type="button" class="btn btn-primary" id="confirmLeaveCreditYearInitialization">Initialize</button>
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
<script src="{{ asset('js/setup/leave_credit_year_initialization.js') }}"></script>
@endsection
