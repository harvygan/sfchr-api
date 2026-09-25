@extends('layouts.app')

@section('title', 'Leave Credit Adjustments')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/setup/leave_credit_administration.css') }}?v={{ filemtime(public_path('css/setup/leave_credit_administration.css')) }}">
<style>
  #leaveCreditAdjustments { display: block; }
  body:has(#leaveCreditAdjustments) { height: auto; overflow-x: hidden; overflow-y: auto; }
  body:has(#leaveCreditAdjustments) .wrapper { height: auto; min-height: calc(100vh - var(--rb-fixed-h)); overflow: visible; }
  body:has(#leaveCreditAdjustments) .content { overflow: visible; }
  #leaveCreditAdjustments .adjustment-list-card .card-header { padding: .65rem 1rem; }
  #leaveCreditAdjustments .adjustment-list-card .card-body { padding: .65rem .85rem .8rem; overflow: visible; }
  #leaveCreditAdjustments .adjustment-snapshot-select2 + .select2 { width: 100% !important; }
  #leaveCreditAdjustments .adjustment-snapshot-select2 + .select2 .select2-selection--single {
    height: 38px;
    border-color: var(--bs-border-color);
    border-radius: .375rem;
  }
  #leaveCreditAdjustments .adjustment-snapshot-select2 + .select2 .select2-selection__rendered { line-height: 36px; }
  #leaveCreditAdjustments .adjustment-snapshot-select2 + .select2 .select2-selection__arrow { height: 36px; }
  #leaveCreditAdjustments .dt-scroll-body { overflow-x: auto !important; overflow-y: auto !important; overscroll-behavior: contain; }
  #leaveCreditAdjustments .adjustment-table { min-width: 1150px; }
  #leaveCreditAdjustments .adjustment-table th,
  #leaveCreditAdjustments .adjustment-table td { padding: .5rem .65rem; font-size: .9rem; vertical-align: middle; }
  #leaveCreditAdjustments .adjustment-table thead th {
    background: #f8fafc;
    color: #1f2937;
    border-bottom: 1px solid #cbd5e1;
    font-size: .84rem;
    font-weight: 700;
    letter-spacing: normal;
    white-space: nowrap;
  }
  #leaveCreditAdjustments .adjustment-employee { min-width: 210px; }
  #leaveCreditAdjustments .adjustment-year { min-width: 170px; }
  #leaveCreditAdjustments .adjustment-amount { min-width: 175px; }
  #leaveCreditAdjustments .adjustment-effective { min-width: 270px; }
  #leaveCreditAdjustments .adjustment-posted { min-width: 210px; }
  #leaveCreditAdjustments .adjustment-actions { min-width: 115px; }
  #leaveCreditAdjustments .cell-title { font-weight: 600; }
  #leaveCreditAdjustments .cell-secondary { color: var(--bs-secondary-color, #6c757d); font-size: .8rem; line-height: 1.3; }
  #leaveCreditAdjustments .dt-bottom .dt-info,
  #leaveCreditAdjustments .dt-bottom .dt-length,
  #leaveCreditAdjustments .dt-bottom .dt-paging { margin: 0; }
  #leaveCreditAdjustments .dt-bottom .dt-layout-start { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
  #leaveCreditAdjustments .adjustment-preview-grid dt { color: var(--bs-secondary-color); font-weight: 500; }
  #leaveCreditAdjustments .adjustment-preview-grid dd { font-weight: 600; }
  #leaveCreditAdjustments .delta-positive { color: var(--bs-success); }
  #leaveCreditAdjustments .delta-negative { color: var(--bs-danger); }
</style>
@endpush

@section('content')
<div id="leaveCreditAdjustments" class="page-section leave-credit-page">
  <div class="card border-0 shadow-sm leave-credit-page-card adjustment-list-card">
  @include('pages.setup.leave_credit._module_nav', [
    'section' => 'adjustments',
    'searchId' => 'leaveCreditAdjustmentSearch',
    'searchPlaceholder' => 'Search adjustments...',
    'title' => 'Leave Credit Adjustments',
    'helper' => 'Post audited balance corrections and review adjustment history.',
    'tabsBelow' => true,
  ])
  <div class="card-body p-3">
  <div class="leave-credit-filter-panel" aria-label="Leave credit adjustment filters">
    <div class="leave-credit-filter-grid">
      <div class="leave-credit-filter-field">
        <label class="form-label" for="leaveCreditAdjustmentBranchFilter">Branch</label>
        <select class="form-select leave-credit-filter-select2" id="leaveCreditAdjustmentBranchFilter">
          <option value="">All Branch</option>
          @foreach ($branches as $branch)
            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="leave-credit-filter-field">
        <label class="form-label" for="leaveCreditAdjustmentDepartmentFilter">Department</label>
        <select class="form-select leave-credit-filter-select2" id="leaveCreditAdjustmentDepartmentFilter">
          <option value="">All Department</option>
          @foreach ($departments as $department)
            <option value="{{ $department->id }}">{{ $department->name }}</option>
          @endforeach
        </select>
      </div>
    </div>
      </div>

      @include('pages.setup.leave_credit._module_tabs', ['section' => 'adjustments', 'tabsBelowFilters' => true])
      <div class="leave-credit-table-shell adjustment-table-shell">
      <table class="table table-hover adjustment-table mb-0" id="leaveCreditAdjustmentsTable">
        <thead class="table-light text-uppercase small"><tr>
          <th class="adjustment-employee">Employee</th>
          <th class="adjustment-year">Credit Year / Source</th>
          <th class="adjustment-amount">Adjustment</th>
          <th class="adjustment-effective">Effective Date / Reason</th>
          <th class="adjustment-posted">Posted / Status</th>
          <th class="text-end adjustment-actions">Actions</th>
        </tr></thead>
        <tbody id="leaveCreditAdjustmentsBody"></tbody>
        </table>
      <div class="dt-bottom-host" data-table-host="leaveCreditAdjustmentsTable"></div>
      </div>
  </div>
  </div>

  <div class="modal fade" id="leaveCreditAdjustmentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
      <form class="modal-content" id="leaveCreditAdjustmentForm">
        @csrf
        <div class="modal-header">
          <div><h5 class="modal-title">Add Leave Credit Adjustment</h5><small class="text-muted">Enter a signed delta, preview the authoritative result, then confirm.</small></div>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-7">
              <label class="form-label fw-semibold" for="adjustmentSnapshot">Employee / Initialized Year</label>
              <select class="form-select adjustment-snapshot-select2" id="adjustmentSnapshot" name="snapshot_id" required>
                <option value="">Select initialized employee/year...</option>
              </select>
              <div class="form-text">Both valid Legacy Monthly and policy-source snapshots are eligible.</div>
            </div>
            <div class="col-md-5">
              <label class="form-label fw-semibold" for="adjustmentEffectiveDate">Effective Date</label>
              <input class="form-control" type="date" id="adjustmentEffectiveDate" name="effective_date" value="{{ $today }}" max="{{ $today }}" required>
              <div class="form-text">Current-year backdating is allowed; future dates are not.</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold" for="adjustmentVlAmount">VL Adjustment</label>
              <input class="form-control" id="adjustmentVlAmount" name="vl_amount" value="0.000" inputmode="decimal" required>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold" for="adjustmentSlAmount">SL Adjustment</label>
              <input class="form-control" id="adjustmentSlAmount" name="sl_amount" value="0.000" inputmode="decimal" required>
            </div>
            <div class="col-md-4 d-none" id="adjustmentSilField">
              <label class="form-label fw-semibold" for="adjustmentSilAmount">SIL Adjustment</label>
              <input class="form-control" id="adjustmentSilAmount" name="sil_amount" value="0.000" inputmode="decimal" required disabled>
              <div class="form-text">Available only for SIL-aware initialized years.</div>
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold" for="adjustmentReason">Reason</label>
              <textarea class="form-control" id="adjustmentReason" name="reason" rows="3" maxlength="1000" required></textarea>
            </div>
          </div>
          <div class="alert alert-danger d-none mt-3 mb-0" id="leaveCreditAdjustmentErrors"></div>
          <div class="border rounded-3 bg-light p-3 mt-3 d-none" id="leaveCreditAdjustmentPreview"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="button" class="btn btn-outline-primary" id="previewLeaveCreditAdjustment">Preview</button>
          <button type="button" class="btn btn-primary d-none" id="confirmLeaveCreditAdjustment" disabled>Post Adjustment</button>
        </div>
      </form>
    </div>
  </div>

  <div class="modal fade" id="leaveCreditAdjustmentReversalModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
      <form class="modal-content" id="leaveCreditAdjustmentReversalForm">
        @csrf
        <div class="modal-header">
          <div><h5 class="modal-title">Reverse Leave Credit Adjustment</h5><small class="text-muted">The original remains unchanged. A dated inverse ledger entry will be created.</small></div>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div id="leaveCreditAdjustmentOriginal" class="small"></div>
          <div class="mt-3">
            <label class="form-label fw-semibold" for="adjustmentReversalReason">Reversal Reason</label>
            <textarea class="form-control" id="adjustmentReversalReason" name="reason" rows="3" maxlength="1000" required></textarea>
          </div>
          <div class="alert alert-danger d-none mt-3 mb-0" id="leaveCreditAdjustmentReversalErrors"></div>
          <div class="border rounded-3 bg-light p-3 mt-3 d-none" id="leaveCreditAdjustmentReversalPreview"></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="button" class="btn btn-outline-primary" id="previewLeaveCreditAdjustmentReversal">Preview Reversal</button>
          <button type="button" class="btn btn-danger d-none" id="confirmLeaveCreditAdjustmentReversal" disabled>Reverse Adjustment</button>
        </div>
      </form>
    </div>
  </div>
</div>
@endsection

@section('scripts')
<script>
window.leaveCreditAdjustmentConfig = {
  csrfToken: @json(csrf_token()),
  currentYear: @json($currentYear),
  today: @json($today),
  adjustments: @json($adjustments),
  targets: @json($targets),
  routes: {
    preview: @json(route('setup.leave-credit-adjustments.preview')),
    store: @json(route('setup.leave-credit-adjustments.store')),
    reversalPreview: @json(route('setup.leave-credit-adjustments.reversal-preview', ['adjustment' => '__ADJUSTMENT__'])),
    reverse: @json(route('setup.leave-credit-adjustments.reverse', ['adjustment' => '__ADJUSTMENT__']))
  }
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_viewport.js') }}"></script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}"></script>
<script src="{{ asset('js/setup/leave_credit_adjustments.js') }}"></script>
@endsection
