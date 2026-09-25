@extends('layouts.app')

@section('title', 'Employee Policy Overrides')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/setup/leave_credit_administration.css') }}?v={{ filemtime(public_path('css/setup/leave_credit_administration.css')) }}">
<style>
  #leaveCreditPolicyOverrides { display: block; }
  body:has(#leaveCreditPolicyOverrides) { height: auto; overflow-x: hidden; overflow-y: auto; }
  body:has(#leaveCreditPolicyOverrides) .wrapper { height: auto; min-height: calc(100vh - var(--rb-fixed-h)); overflow: visible; }
  body:has(#leaveCreditPolicyOverrides) .content { overflow: visible; }
  #leaveCreditPolicyOverrides .override-list-card .card-header { padding: .65rem 1rem; }
  #leaveCreditPolicyOverrides .override-list-card .card-body { padding: .65rem .85rem .8rem; overflow: visible; }
  #leaveCreditPolicyOverrides .override-table-shell { overflow: hidden; }
  #leaveCreditPolicyOverrides .dt-scroll-body { overflow-x: auto !important; overflow-y: auto !important; overscroll-behavior: contain; }
  #leaveCreditPolicyOverrides .override-table { min-width: 1080px; }
  #leaveCreditPolicyOverrides .override-table th,
  #leaveCreditPolicyOverrides .override-table td { padding: .5rem .65rem; font-size: .9rem; vertical-align: middle; }
  #leaveCreditPolicyOverrides .override-table thead th {
    background: #f8fafc;
    color: #1f2937;
    border-bottom: 1px solid #cbd5e1;
    font-size: .84rem;
    font-weight: 700;
    letter-spacing: normal;
    white-space: nowrap;
  }
  #leaveCreditPolicyOverrides .override-employee { min-width: 210px; }
  #leaveCreditPolicyOverrides .override-policy { min-width: 190px; }
  #leaveCreditPolicyOverrides .override-year { min-width: 125px; }
  #leaveCreditPolicyOverrides .override-resolution { min-width: 210px; }
  #leaveCreditPolicyOverrides .override-assigned { min-width: 175px; }
  #leaveCreditPolicyOverrides .override-row-actions { min-width: 160px; }
  #leaveCreditPolicyOverrides .cell-title { font-weight: 600; }
  #leaveCreditPolicyOverrides .cell-secondary { color: var(--bs-secondary-color, #6c757d); font-size: .8rem; line-height: 1.3; }
  #leaveCreditPolicyOverrides .status-list { display: flex; flex-wrap: wrap; gap: .3rem; align-items: center; }
  #leaveCreditPolicyOverrides .dt-bottom .dt-info,
  #leaveCreditPolicyOverrides .dt-bottom .dt-length,
  #leaveCreditPolicyOverrides .dt-bottom .dt-paging { margin: 0; }
  #leaveCreditPolicyOverrides .dt-bottom .dt-layout-start { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
  #leaveCreditPolicyOverrides .modal-dialog-scrollable .modal-body { overflow-y: auto; }
  #leaveCreditPolicyOverrides .preview-box { padding: .65rem .75rem; border: 1px solid var(--bs-border-color); border-radius: .5rem; background: var(--bs-tertiary-bg, #f8f9fa); }
</style>
@endpush

@section('content')
<div id="leaveCreditPolicyOverrides" class="page-section leave-credit-page">
  <div class="card border-0 shadow-sm leave-credit-page-card override-list-card">
    @include('pages.setup.leave_credit._module_nav', [
      'section' => 'overrides',
      'searchId' => 'leaveCreditPolicyOverrideSearch',
      'searchPlaceholder' => 'Search overrides...',
      'title' => 'Employee Policy Overrides',
      'helper' => 'Assign employee-specific leave-credit policies when needed.',
      'tabsBelow' => true,
    ])
    <div class="card-body p-3">
      <div class="leave-credit-filter-panel" aria-label="Employee policy override filters">
        <div class="leave-credit-filter-grid">
          <div class="leave-credit-filter-field">
            <label class="form-label" for="leaveCreditPolicyOverrideBranchFilter">Branch</label>
            <select class="form-select leave-credit-filter-select2" id="leaveCreditPolicyOverrideBranchFilter">
              <option value="">All Branch</option>
              @foreach ($branches as $branch)
                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
              @endforeach
            </select>
          </div>
          <div class="leave-credit-filter-field">
            <label class="form-label" for="leaveCreditPolicyOverrideDepartmentFilter">Department</label>
            <select class="form-select leave-credit-filter-select2" id="leaveCreditPolicyOverrideDepartmentFilter">
              <option value="">All Department</option>
              @foreach ($departments as $department)
                <option value="{{ $department->id }}">{{ $department->name }}</option>
              @endforeach
            </select>
          </div>
        </div>
      </div>
      @include('pages.setup.leave_credit._module_tabs', ['section' => 'overrides', 'tabsBelowFilters' => true])
      <div class="leave-credit-table-shell override-table-shell">
        <table class="table table-hover override-table mb-0" id="leaveCreditPolicyOverridesTable">
          <thead class="table-light text-uppercase small"><tr>
            <th class="override-employee">Employee</th>
            <th class="override-policy">Override Policy</th>
            <th class="override-year">Effective From</th>
            <th class="override-resolution">Resolved / Status</th>
            <th class="override-assigned">Assigned</th>
            <th class="text-end override-row-actions">Actions</th>
          </tr></thead>
          <tbody id="leaveCreditPolicyOverridesBody"></tbody>
        </table>
        <div class="dt-bottom-host" data-table-host="leaveCreditPolicyOverridesTable"></div>
      </div>
    </div>
  </div>

  <div class="modal fade" id="leaveCreditPolicyOverrideModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
      <form class="modal-content" id="leaveCreditPolicyOverrideForm">
        @csrf
        <div class="modal-header">
          <div><h5 class="modal-title" id="leaveCreditPolicyOverrideModalTitle">Assign Employee Policy Override</h5><small class="text-muted">This action does not initialize or change a leave-credit year.</small></div>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" id="leaveCreditPolicyAssignmentId">
          <div class="alert alert-info small">Existing initialized leave-credit years are not changed. This override applies only when an uninitialized year on or after the effective year is prepared.</div>
          <div class="row g-3">
            <div class="col-md-5">
              <label class="form-label fw-semibold" for="overrideEmployee">Employee</label>
              <select class="form-select" name="employee_id" id="overrideEmployee" required></select>
              <div class="form-text" id="overrideEmployeeHelp">Only active employees without an override are available for new assignments.</div>
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold" for="overridePolicy">Policy</label>
              <select class="form-select" name="policy_id" id="overridePolicy" required></select>
              <div class="form-text">Only active Monthly or Annual Upfront policies are operationally assignable.</div>
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold" for="overrideEffectiveYear">Effective From Year</label>
              <input type="number" class="form-control" name="effective_from_year" id="overrideEffectiveYear" min="{{ $currentYear }}" max="2100" value="{{ $currentYear }}" required>
            </div>
            <div class="col-12"><div class="preview-box small" id="overridePreview">Select an employee and policy to preview the future resolution.</div></div>
          </div>
          <div class="alert alert-danger d-none mt-3 mb-0" id="leaveCreditPolicyOverrideErrors"></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save Override</button></div>
      </form>
    </div>
  </div>
</div>
@endsection

@section('scripts')
<script>
window.leaveCreditPolicyOverrideConfig = {
  csrfToken: @json(csrf_token()),
  assignments: @json($assignments),
  employees: @json($employees),
  policies: @json($policies),
  companyDefault: @json($defaultPolicy),
  currentYear: @json($currentYear),
  routes: {
    store: @json(route('setup.leave-credit-policy-overrides.store')),
    update: @json(route('setup.leave-credit-policy-overrides.update', ['assignment' => '__ASSIGNMENT__'])),
    clear: @json(route('setup.leave-credit-policy-overrides.clear', ['assignment' => '__ASSIGNMENT__']))
  }
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_viewport.js') }}"></script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}"></script>
<script src="{{ asset('js/setup/leave_credit_policy_overrides.js') }}"></script>
@endsection
