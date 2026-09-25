@extends('layouts.app')

@section('title', 'Leave Credit Policies')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/setup/leave_credit_administration.css') }}?v={{ filemtime(public_path('css/setup/leave_credit_administration.css')) }}">
<style>
  #leaveCreditPolicies {
    display: block;
  }
  body:has(#leaveCreditPolicies) {
    height: auto;
    overflow-x: hidden;
    overflow-y: auto;
  }
  body:has(#leaveCreditPolicies) .wrapper {
    height: auto;
    min-height: calc(100vh - var(--rb-fixed-h));
    overflow: visible;
  }
  body:has(#leaveCreditPolicies) .content {
    overflow: visible;
  }
  body:has(#leaveCreditPolicies).modal-open {
    overflow: hidden;
  }
  #leaveCreditPolicies .policy-management-panel,
  #leaveCreditPolicies .policy-list-card {
    flex: none;
  }
  #leaveCreditPolicies .policy-management-panel {
    margin-bottom: 14px;
    padding: 14px;
    border-color: rgba(15, 23, 42, .08) !important;
    border-radius: 12px;
  }
  #leaveCreditPolicies .policy-default-controls .btn,
  #leaveCreditPolicies .policy-default-controls .form-select {
    min-height: 34px;
  }
  #leaveCreditPolicies .policy-default-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(420px, 560px);
    align-items: center;
    gap: .75rem 1.5rem;
    margin-top: 0;
  }
  #leaveCreditPolicies .policy-default-overview {
    min-width: 0;
  }
  #leaveCreditPolicies .policy-default-summary {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    min-width: 0;
    gap: .25rem .5rem;
  }
  #leaveCreditPolicies .policy-default-label {
    color: var(--bs-secondary-color, #6c757d);
    font-size: .8rem;
    font-weight: 600;
    letter-spacing: .02em;
    text-transform: uppercase;
  }
  #leaveCreditPolicies .policy-default-name {
    font-weight: 600;
    font-size: .92rem;
  }
  #leaveCreditPolicies .policy-default-controls {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: end;
    gap: .65rem;
  }
  #leaveCreditPolicies .policy-default-field {
    display: block;
    width: 100%;
    max-width: 100%;
    min-width: 0;
  }
  #leaveCreditPolicies .policy-default-field .form-label {
    display: block;
    margin: 0 0 .35rem !important;
    color: #334155;
    font-size: .84rem;
    font-weight: 600;
  }
  #leaveCreditPolicies .policy-default-field .form-select {
    width: 100%;
    min-height: 40px;
  }
  #leaveCreditPolicies .policy-default-field .select2-container {
    width: 100% !important;
    min-width: 0;
  }
  #leaveCreditPolicies .policy-default-field .select2-selection--single {
    height: 40px;
    border: 1px solid var(--bs-border-color);
    border-radius: .55rem;
    background: #fff;
  }
  #leaveCreditPolicies .policy-default-field .select2-selection__rendered {
    padding-left: .75rem;
    line-height: 38px;
  }
  #leaveCreditPolicies .policy-default-field .select2-selection__arrow {
    height: 38px;
    right: .25rem;
  }
  #leaveCreditPolicies .policy-default-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .5rem;
    padding-bottom: 1px;
  }
  #leaveCreditPolicies .policy-default-actions .btn {
    padding: .35rem .65rem;
    font-size: .82rem;
  }
  #leaveCreditPolicies .policy-phase-note {
    margin-top: .45rem;
    font-size: .78rem;
  }
  #leaveCreditPolicies .policy-default-warning {
    padding: .5rem .75rem;
    margin-top: .6rem !important;
  }
  #leaveCreditPolicies .card-body {
    flex: none;
    min-height: auto;
    overflow: visible;
  }
  #leaveCreditPolicies .policy-list-card {
    margin-bottom: 0;
  }
  #leaveCreditPolicies .policy-list-card .card-header {
    padding: .65rem 1rem;
  }
  #leaveCreditPolicies .policy-list-card .card-body {
    padding: .65rem .85rem .8rem;
  }
  #leaveCreditPolicies .policy-legacy-notice {
    padding: .45rem .65rem;
    margin-bottom: .5rem !important;
  }
  #leaveCreditPolicies .policy-table-responsive {
    flex: 0 0 auto;
    height: auto;
    max-height: none;
    overflow: hidden;
    border-radius: 10px 10px 0 0;
  }
  #leaveCreditPolicies .dt-scroll {
    flex: 0 0 auto;
    min-height: auto;
  }
  #leaveCreditPolicies .dt-scroll-body {
    overflow-x: auto !important;
    overflow-y: auto !important;
    overscroll-behavior: contain;
  }
  #leaveCreditPolicies .dt-bottom {
    flex: 0 0 auto;
    width: 100%;
    min-width: 0;
    box-sizing: border-box;
    padding: 8px 10px;
    background: #fff;
    border: 1px solid #e9ecef;
    border-top: 1px solid rgba(15, 23, 42, .08);
    border-radius: 0 0 10px 10px;
  }
  #leaveCreditPolicies .dt-bottom .dt-info,
  #leaveCreditPolicies .dt-bottom .dt-length,
  #leaveCreditPolicies .dt-bottom .dt-paging {
    margin: 0;
  }
  #leaveCreditPolicies .dt-bottom .dt-layout-cell {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: .5rem;
    font-size: .8rem;
  }
  #leaveCreditPolicies .dt-bottom {
    padding: 8px 10px;
    border: 0;
    border-radius: 0;
  }
  #leaveCreditPolicies .dt-bottom .dt-layout-row {
    margin-top: 0 !important;
    width: 100%;
    min-width: 0;
  }
  #leaveCreditPolicies .dt-bottom .dt-info,
  #leaveCreditPolicies .dt-bottom .dt-length,
  #leaveCreditPolicies .dt-bottom .dt-paging {
    font-size: .8rem;
  }
  #leaveCreditPolicies .dt-bottom .dt-length select {
    width: 70px;
    min-width: 70px;
    height: 38px;
    padding: 0 30px 0 12px;
    border-radius: 8px;
    font-size: 14px;
  }
  #leaveCreditPolicies .dt-bottom .dt-paging-button {
    min-width: 34px;
    min-height: 34px;
    margin-left: .1rem !important;
    padding: 0 .5rem !important;
    border: 1px solid transparent;
    border-radius: 8px;
    background: #fff;
    color: #475569;
    font-size: 14px;
  }
  #leaveCreditPolicies .dt-bottom .dt-paging-button:hover:not(.disabled):not(.current) {
    background: #f8fafc;
    border-color: rgba(15, 23, 42, .1);
    color: #111827;
  }
  #leaveCreditPolicies .dt-bottom .dt-paging-button.current {
    border-color: rgba(15, 23, 42, .14);
    color: #111827;
  }
  #leaveCreditPolicies .dt-bottom .dt-layout-start {
    justify-content: flex-start;
  }
  #leaveCreditPolicies .dt-bottom .dt-layout-end {
    justify-content: flex-end;
  }
  #leaveCreditPolicies .policy-table th,
  #leaveCreditPolicies .policy-table td { vertical-align: middle; }
  #leaveCreditPolicies .policy-table .policy-name { min-width: 160px; }
  #leaveCreditPolicies .policy-table .policy-accrual { min-width: 175px; }
  #leaveCreditPolicies .policy-table .policy-effectivity { min-width: 145px; }
  #leaveCreditPolicies .policy-table .policy-carryover { min-width: 155px; }
  #leaveCreditPolicies .policy-table .policy-status { min-width: 165px; }
  #leaveCreditPolicies .policy-table .policy-actions { min-width: 78px; }
  #leaveCreditPolicies .policy-action-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    padding: 0;
  }
  #leaveCreditPolicies .policy-table th,
  #leaveCreditPolicies .policy-table td {
    padding: .5rem .65rem;
    font-size: .9rem;
  }
  #leaveCreditPolicies .policy-table thead th {
    background: #f8fafc;
    color: #1f2937;
    border-bottom: 1px solid #cbd5e1;
    white-space: nowrap;
    font-size: .84rem;
    font-weight: 700;
    letter-spacing: normal;
  }
  #leaveCreditPolicies .policy-table {
    min-width: 1040px;
  }
  #leaveCreditPolicies .policy-cell-title {
    font-weight: 600;
  }
  #leaveCreditPolicies .policy-cell-secondary {
    color: var(--bs-secondary-color, #6c757d);
    font-size: .8rem;
    line-height: 1.3;
  }
  #leaveCreditPolicies .policy-status-list {
    display: flex;
    flex-wrap: wrap;
    gap: .35rem;
    align-items: center;
  }
  #leaveCreditPolicies .policy-status-list .badge {
    font-size: .7rem;
    line-height: 1.25;
  }
  #leaveCreditPolicies .form-help { font-size: .82rem; }
  #leaveCreditPolicyModal .carryover-limit-wrap.is-hidden,
  #leaveCreditPolicyModal .annual-options.is-hidden,
  #leaveCreditPolicyModal .configured-month-wrap.is-hidden,
  #leaveCreditPolicyModal .monetization-options.is-hidden,
  #leaveCreditPolicyModal #leaveCreditPolicyDtrConversionOptions.is-hidden { display: none; }

  #leaveCreditPolicyModal .modal-content {
    overflow: hidden;
    border: 0;
    border-radius: 1rem;
    box-shadow: 0 1rem 3rem rgba(15, 23, 42, .18);
  }
  #leaveCreditPolicyModal .modal-header,
  #leaveCreditPolicyModal .modal-footer {
    flex: 0 0 auto;
    background: #fff;
  }
  #leaveCreditPolicyModal .modal-header {
    align-items: center;
    gap: .9rem;
    padding: 1rem 1.25rem;
  }
  #leaveCreditPolicyModal .modal-body {
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    padding: 1.1rem 1.25rem;
    background: #f5f8fc;
  }
  #leaveCreditPolicyModal .modal-footer {
    gap: .5rem;
    padding: .8rem 1.25rem;
  }
  #leaveCreditPolicyModal .modal-heading-icon,
  #leaveCreditPolicyModal .policy-section-icon {
    display: inline-flex;
    flex: 0 0 auto;
    align-items: center;
    justify-content: center;
    color: #0d6efd;
    background: #edf4ff;
  }
  #leaveCreditPolicyModal .modal-heading-icon {
    width: 42px;
    height: 42px;
    border-radius: 12px;
    font-size: 1rem;
  }
  #leaveCreditPolicyModal .modal-heading-copy {
    flex: 1 1 auto;
    min-width: 0;
  }
  #leaveCreditPolicyModal .modal-heading-copy .modal-title {
    font-weight: 650;
  }
  #leaveCreditPolicyModal .policy-form-section {
    padding: 1rem;
    margin-bottom: .9rem;
    border: 1px solid #e7edf4;
    border-radius: .85rem;
    background: #fff;
  }
  #leaveCreditPolicyModal .policy-form-section:last-of-type {
    margin-bottom: 0;
  }
  #leaveCreditPolicyModal .policy-form-section-heading {
    display: flex;
    align-items: center;
    gap: .55rem;
    margin-bottom: .85rem;
    color: #26364b;
    font-weight: 650;
  }
  #leaveCreditPolicyModal .policy-section-icon {
    width: 30px;
    height: 30px;
    border-radius: 9px;
    font-size: .85rem;
  }
  #leaveCreditPolicyModal .form-label {
    margin-bottom: .35rem;
    color: #344256;
    font-size: .9rem;
    font-weight: 600;
  }
  #leaveCreditPolicyModal .form-control,
  #leaveCreditPolicyModal .form-select {
    min-height: 40px;
    border-radius: .55rem;
  }
  #leaveCreditPolicyModal .select2-container {
    width: 100% !important;
  }
  #leaveCreditPolicyModal .select2-container .select2-selection--single {
    display: flex;
    align-items: center;
    height: 40px;
    border: 1px solid var(--bs-border-color);
    border-radius: .55rem;
    background: #fff;
  }
  #leaveCreditPolicyModal .select2-container .select2-selection__rendered {
    overflow: hidden;
    padding: 0 2rem 0 .75rem;
    color: #495057;
    line-height: 38px;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  #leaveCreditPolicyModal .select2-container .select2-selection__arrow {
    height: 38px;
    right: .35rem;
  }
  #leaveCreditPolicyModal .select2-container--focus .select2-selection--single {
    border-color: #86b7fe;
    box-shadow: 0 0 0 .2rem rgba(13, 110, 253, .16);
  }
  #leaveCreditPolicyModal textarea.form-control {
    min-height: 74px;
  }
  #leaveCreditPolicyModal .form-text {
    line-height: 1.4;
  }
  #leaveCreditPolicyModal .policy-section-description {
    margin: -.2rem 0 .85rem;
    color: #6b7280;
    font-size: .84rem;
  }
  #leaveCreditPolicyModal .policy-checkbox-list {
    display: flex;
    flex-wrap: wrap;
    gap: .5rem 1rem;
  }
  #leaveCreditPolicyModal .policy-checkbox-list .form-check {
    margin: 0;
  }

  @media (max-width: 991.98px) {
    #leaveCreditPolicies .policy-default-layout {
      grid-template-columns: 1fr;
      align-items: start;
      gap: .8rem;
    }
    #leaveCreditPolicies .policy-management-panel {
      padding-right: 1rem;
      padding-left: 1rem;
    }
    #leaveCreditPolicies .policy-default-summary {
      min-width: 0;
    }
    #leaveCreditPolicies .policy-default-controls {
      grid-template-columns: minmax(0, 1fr) auto;
    }
    #leaveCreditPolicies .policy-default-controls .form-select {
      min-width: 0;
    }
  }
  @media (max-width: 575.98px) {
    #leaveCreditPolicies .policy-default-controls {
      grid-template-columns: 1fr;
    }
    #leaveCreditPolicies .policy-default-field {
      width: 100%;
    }
    #leaveCreditPolicies .policy-default-actions .btn {
      flex: 1 1 130px;
    }
    #leaveCreditPolicyModal .modal-header {
      padding: .85rem 1rem;
    }
    #leaveCreditPolicyModal .modal-body {
      padding: .85rem;
    }
    #leaveCreditPolicyModal .modal-footer {
      padding: .75rem .85rem;
    }
    #leaveCreditPolicyModal .policy-form-section {
      padding: .85rem;
    }
  }
</style>
@endpush

@section('content')
<div id="leaveCreditPolicies" class="page-section leave-credit-page">
  <div class="card border-0 shadow-sm leave-credit-page-card policy-list-card">
    @include('pages.setup.leave_credit._module_nav', [
      'section' => 'policies',
      'searchId' => 'leaveCreditPolicySearch',
      'searchPlaceholder' => 'Search policies...',
      'title' => 'Leave Credit Policies',
      'helper' => 'Manage leave-credit policies and the company default.',
      'tabsBelow' => true,
    ])
    <div class="card-body p-3">
      <div class="policy-management-panel">
        <div class="policy-default-layout">
          <div class="policy-default-overview">
            <div class="policy-default-summary">
              <span class="policy-default-label">Company Default</span>
              @if ($defaultPolicy)
                <span class="policy-default-name" id="companyDefaultPolicyName">{{ $defaultPolicy->name }}</span>
                <span class="badge text-bg-success" id="companyDefaultPolicyBadge">{{ $defaultPolicy->accrual_method === 'annual_upfront' ? 'Annual Upfront Default' : 'Monthly Default' }}</span>
              @else
                <span class="policy-default-name" id="companyDefaultPolicyName">No Default Policy</span>
                <span class="badge text-bg-secondary" id="companyDefaultPolicyBadge">Not configured</span>
              @endif
            </div>
            <div class="text-muted policy-phase-note">Employee overrides and year initialization are managed in their dedicated module sections.</div>
          </div>

          @can('manage leave credit policies')
          <div class="policy-default-controls">
            <div class="policy-default-field">
              <label class="form-label form-label-sm fw-semibold mb-0" for="companyDefaultPolicy">Default policy</label>
              <select class="form-select form-select-sm leave-credit-policy-default-select" id="companyDefaultPolicy">
                <option value="">No Default Policy</option>
                @foreach ($policies as $policy)
                  @if ($policy['is_active'] && in_array($policy['accrual_method'], [\App\Models\LeaveCreditPolicy::ACCRUAL_MONTHLY, \App\Models\LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT], true))
                    <option value="{{ $policy['id'] }}" @selected($defaultPolicyId === $policy['id'])>{{ $policy['name'] }}</option>
                  @endif
                @endforeach
              </select>
            </div>
            <div class="policy-default-actions">
              <button type="button" class="btn btn-sm btn-outline-primary" id="saveCompanyDefaultButton">Save Default</button>
              <button type="button" class="btn btn-sm btn-outline-secondary" id="clearCompanyDefaultButton" @disabled($defaultPolicyId === null)>Clear Default</button>
            </div>
          </div>
          @endcan
        </div>

        @if ($defaultPolicy && (!$defaultPolicy->is_active || !in_array($defaultPolicy->accrual_method, [\App\Models\LeaveCreditPolicy::ACCRUAL_MONTHLY, \App\Models\LeaveCreditPolicy::ACCRUAL_ANNUAL_UPFRONT], true)))
          <div class="alert alert-warning small policy-default-warning mb-0">The stored default is not an eligible active policy. Clear it before configuring a new default.</div>
        @endif
      </div>

      @include('pages.setup.leave_credit._module_tabs', ['section' => 'policies', 'tabsBelowFilters' => true])

      <div class="leave-credit-table-shell policy-table-responsive">
        <table class="table table-hover policy-table mb-0" id="leaveCreditPoliciesTable">
          <thead class="table-light text-uppercase small">
            <tr>
              <th class="policy-name">Policy</th>
              <th class="policy-accrual">Accrual / Credits</th>
              <th class="policy-effectivity">Effectivity</th>
              <th class="policy-carryover">Carryover</th>
              <th class="policy-status">Status / Default</th>
              <th class="text-end policy-actions">Actions</th>
            </tr>
          </thead>
          <tbody id="leaveCreditPoliciesBody"></tbody>
        </table>
        <div class="dt-bottom-host" data-table-host="leaveCreditPoliciesTable"></div>
      </div>
    </div>
  </div>
</div>

@can('manage leave credit policies')
<div class="modal fade" id="leaveCreditPolicyModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form class="modal-content" id="leaveCreditPolicyForm">
      @csrf
      <div class="modal-header">
        <span class="modal-heading-icon" aria-hidden="true"><i class="fas fa-calendar-check"></i></span>
        <div class="modal-heading-copy"><h5 class="modal-title mb-1" id="leaveCreditPolicyModalTitle">New Leave Credit Policy</h5><small class="text-muted">Policy definitions only; employee assignment and year initialization are deferred.</small></div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <input type="hidden" name="id" id="leaveCreditPolicyId">
        <div class="alert alert-info small" id="leaveCreditPolicyEditWarning">Saving does not silently change initialized snapshots. After saving, you may explicitly apply eligible operational settings to a selected credit year.</div>
        <section class="policy-form-section">
          <div class="policy-form-section-heading"><span class="policy-section-icon" aria-hidden="true"><i class="fas fa-sliders-h"></i></span><span>Policy setup</span></div>
        <div class="row g-3">
          <div class="col-md-8"><label class="form-label fw-semibold" for="leaveCreditPolicyName">Policy Name</label><input class="form-control" name="name" id="leaveCreditPolicyName" maxlength="100" required></div>
          <div class="col-md-4"><label class="form-label fw-semibold" for="leaveCreditPolicyActive">Status</label><select class="form-select" name="is_active" id="leaveCreditPolicyActive" required><option value="1">Active</option><option value="0">Inactive</option></select></div>
          <div class="col-12"><label class="form-label" for="leaveCreditPolicyDescription">Description <span class="text-muted fw-normal">(optional)</span></label><textarea class="form-control" name="description" id="leaveCreditPolicyDescription" rows="2" maxlength="5000"></textarea></div>
          <div class="col-md-6"><label class="form-label fw-semibold" for="leaveCreditPolicyAccrual">Accrual Strategy</label><select class="form-select" name="accrual_method" id="leaveCreditPolicyAccrual" required><option value="monthly">Monthly</option><option value="annual_upfront">Annual Upfront</option></select><div class="form-text form-help" id="monthlyHelp">Credits accrue monthly beginning from the configured effectivity.</div><div class="form-text form-help d-none" id="annualHelp">Annual grants are posted at the resolved effectivity month, with the selected proration applied.</div></div>
          <div class="col-md-3"><label class="form-label fw-semibold" id="vlAmountLabel" for="leaveCreditPolicyVlAmount">Monthly VL Credit</label><input class="form-control" name="vl_credit_amount" id="leaveCreditPolicyVlAmount" inputmode="decimal" required placeholder="0.000"><div class="form-text form-help">Up to 3 decimal places.</div></div>
          <div class="col-md-3"><label class="form-label fw-semibold" id="slAmountLabel" for="leaveCreditPolicySlAmount">Monthly SL Credit</label><input class="form-control" name="sl_credit_amount" id="leaveCreditPolicySlAmount" inputmode="decimal" required placeholder="0.000"><div class="form-text form-help">Up to 3 decimal places.</div></div>
          <div class="col-md-3"><label class="form-label fw-semibold" id="silAmountLabel" for="leaveCreditPolicySilAmount">Monthly SIL Credit</label><input class="form-control" name="sil_credit_amount" id="leaveCreditPolicySilAmount" inputmode="decimal" required placeholder="0.000"><div class="form-text form-help">Up to 3 decimal places.</div></div>
          <div class="col-md-6"><label class="form-label fw-semibold" for="leaveCreditPolicyEffectivity">Effectivity Basis</label><select class="form-select" name="effectivity_basis" id="leaveCreditPolicyEffectivity" required><option value="calendar_year">Calendar Year</option><option value="hire_month">Hire Month</option><option value="configured_month">Configured Month</option></select><div class="form-text form-help" id="effectivityHelp">Calendar Year policies begin in January.</div></div>
          <div class="col-md-6 configured-month-wrap is-hidden" id="configuredMonthWrap"><label class="form-label fw-semibold" for="leaveCreditPolicyMonth">Effectivity Month</label><select class="form-select" name="effectivity_month" id="leaveCreditPolicyMonth"><option value="">Select month...</option>@foreach (range(1, 12) as $month)<option value="{{ $month }}">{{ date('F', mktime(0, 0, 0, $month, 1)) }}</option>@endforeach</select><div class="form-text form-help">Configured Month requires a month from 1 to 12.</div></div>
          <div class="col-md-6 annual-options is-hidden" id="annualOptions"><label class="form-label fw-semibold" for="leaveCreditPolicyProration">Annual Proration</label><select class="form-select" name="annual_proration_method" id="leaveCreditPolicyProration"><option value="">Select proration...</option><option value="full_grant">Full Grant</option><option value="remaining_months">Remaining Months</option></select><div class="form-text form-help">Remaining Months uses the inclusive remaining-month formula and rounds half-up to 3 decimals.</div></div>
        </div>
        </section>
        <section class="policy-form-section">
        <div class="policy-form-section-heading"><span class="policy-section-icon" aria-hidden="true"><i class="fas fa-share"></i></span><span>Carryover</span></div>
        <p class="policy-section-description">Configure Vacation Leave, Sick Leave, and Service Incentive Leave independently. Carryover later uses prior-year Remaining, not Available.</p>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label fw-semibold" for="leaveCreditPolicyVlCarryover">VL Carryover</label><select class="form-select carryover-mode" name="vl_carryover_mode" id="leaveCreditPolicyVlCarryover" data-limit-target="leaveCreditPolicyVlLimit" required><option value="disabled">Disabled</option><option value="unlimited">Unlimited</option><option value="capped">Capped</option></select><div class="mt-2 carryover-limit-wrap is-hidden" id="leaveCreditPolicyVlLimitWrap"><label class="form-label small" for="leaveCreditPolicyVlLimit">VL Cap</label><input class="form-control" name="vl_carryover_limit" id="leaveCreditPolicyVlLimit" inputmode="decimal" placeholder="0.000"></div></div>
          <div class="col-md-6"><label class="form-label fw-semibold" for="leaveCreditPolicySlCarryover">SL Carryover</label><select class="form-select carryover-mode" name="sl_carryover_mode" id="leaveCreditPolicySlCarryover" data-limit-target="leaveCreditPolicySlLimit" required><option value="disabled">Disabled</option><option value="unlimited">Unlimited</option><option value="capped">Capped</option></select><div class="mt-2 carryover-limit-wrap is-hidden" id="leaveCreditPolicySlLimitWrap"><label class="form-label small" for="leaveCreditPolicySlLimit">SL Cap</label><input class="form-control" name="sl_carryover_limit" id="leaveCreditPolicySlLimit" inputmode="decimal" placeholder="0.000"></div></div>
          <div class="col-md-6"><label class="form-label fw-semibold" for="leaveCreditPolicySilCarryover">SIL Carryover</label><select class="form-select carryover-mode" name="sil_carryover_mode" id="leaveCreditPolicySilCarryover" data-limit-target="leaveCreditPolicySilLimit" required><option value="disabled">Disabled</option><option value="unlimited">Unlimited</option><option value="capped">Capped</option></select><div class="mt-2 carryover-limit-wrap is-hidden" id="leaveCreditPolicySilLimitWrap"><label class="form-label small" for="leaveCreditPolicySilLimit">SIL Cap</label><input class="form-control" name="sil_carryover_limit" id="leaveCreditPolicySilLimit" inputmode="decimal" placeholder="0.000"></div></div>
        </div>
        </section>
        <section class="policy-form-section">
        <div class="policy-form-section-heading"><span class="policy-section-icon" aria-hidden="true"><i class="fas fa-coins"></i></span><span>Remaining Leave Value</span></div>
        <p class="policy-section-description">Select which nonnegative Remaining balances contribute to the informational daily-salary value. This setting is separate from monetization and is frozen in each new yearly snapshot.</p>
        <div class="policy-checkbox-list">
          <div class="form-check"><input type="hidden" name="remaining_value_eligible_vl" value="0"><input class="form-check-input" type="checkbox" name="remaining_value_eligible_vl" id="leaveCreditPolicyValueVl" value="1" checked><label class="form-check-label" for="leaveCreditPolicyValueVl">Vacation Leave (VL)</label></div>
          <div class="form-check"><input type="hidden" name="remaining_value_eligible_sl" value="0"><input class="form-check-input" type="checkbox" name="remaining_value_eligible_sl" id="leaveCreditPolicyValueSl" value="1" checked><label class="form-check-label" for="leaveCreditPolicyValueSl">Sick Leave (SL)</label></div>
          <div class="form-check"><input type="hidden" name="remaining_value_eligible_sil" value="0"><input class="form-check-input" type="checkbox" name="remaining_value_eligible_sil" id="leaveCreditPolicyValueSil" value="1" checked><label class="form-check-label" for="leaveCreditPolicyValueSil">Service Incentive Leave (SIL)</label></div>
        </div>
        </section>
        <section class="policy-form-section">
        <div class="d-flex align-items-center justify-content-between gap-3 flex-wrap">
          <div class="flex-grow-1">
            <div class="policy-form-section-heading mb-1"><span class="policy-section-icon" aria-hidden="true"><i class="fas fa-clock"></i></span><span>DTR Leave Credit Conversion</span></div>
            <p class="policy-section-description mb-0">When enabled, eligible Leave Credit buckets are frozen in each employee year snapshot. Each late/undertime posting uses exactly one selected eligible bucket. When disabled, late/undertime remains Salary mode.</p>
          </div>
          <div class="form-check form-switch align-self-center"><input type="hidden" name="dtr_leave_credit_conversion_enabled" value="0"><input class="form-check-input" type="checkbox" role="switch" name="dtr_leave_credit_conversion_enabled" id="leaveCreditPolicyDtrConversionEnabled" value="1"><label class="form-check-label fw-semibold" for="leaveCreditPolicyDtrConversionEnabled">Enabled</label></div>
        </div>
        <div class="row g-3 mt-1" id="leaveCreditPolicyDtrConversionOptions">
          <div class="col-12"><span class="form-label fw-semibold d-block">Eligible Leave Credit Buckets</span><div class="d-flex flex-wrap gap-4"><div class="form-check"><input type="hidden" name="dtr_leave_credit_conversion_eligible_vl" value="0"><input class="form-check-input dtr-conversion-eligible" type="checkbox" name="dtr_leave_credit_conversion_eligible_vl" id="leaveCreditPolicyDtrConversionVl" value="1"><label class="form-check-label" for="leaveCreditPolicyDtrConversionVl">Vacation Leave (VL)</label></div><div class="form-check"><input type="hidden" name="dtr_leave_credit_conversion_eligible_sl" value="0"><input class="form-check-input dtr-conversion-eligible" type="checkbox" name="dtr_leave_credit_conversion_eligible_sl" id="leaveCreditPolicyDtrConversionSl" value="1"><label class="form-check-label" for="leaveCreditPolicyDtrConversionSl">Sick Leave (SL)</label></div><div class="form-check"><input type="hidden" name="dtr_leave_credit_conversion_eligible_sil" value="0"><input class="form-check-input dtr-conversion-eligible" type="checkbox" name="dtr_leave_credit_conversion_eligible_sil" id="leaveCreditPolicyDtrConversionSil" value="1"><label class="form-check-label" for="leaveCreditPolicyDtrConversionSil">Service Incentive Leave (SIL)</label></div></div><div class="form-text form-help">One frozen eligible set is copied into each new snapshot. Each posting still selects exactly one eligible bucket.</div></div>
        </div>
        </section>
        <section class="policy-form-section">
        <div class="d-flex align-items-center justify-content-between gap-3 flex-wrap">
          <div class="flex-grow-1">
            <div class="policy-form-section-heading mb-1"><span class="policy-section-icon" aria-hidden="true"><i class="fas fa-money-bill-wave"></i></span><span>Leave Credit Monetization</span></div>
            <p class="policy-section-description mb-0">Evaluate the selected Available leave-credit buckets once per credit year at the annual cutoff and send the frozen result through payroll.</p>
          </div>
          <div class="form-check form-switch align-self-center"><input type="hidden" name="monetization_enabled" value="0"><input class="form-check-input" type="checkbox" role="switch" name="monetization_enabled" id="leaveCreditPolicyMonetizationEnabled" value="1"><label class="form-check-label fw-semibold" for="leaveCreditPolicyMonetizationEnabled">Enabled</label></div>
        </div>
        <div class="row g-3 mt-1 monetization-options is-hidden" id="leaveCreditPolicyMonetizationOptions">
          <div class="col-md-3"><label class="form-label fw-semibold" for="leaveCreditPolicyMonetizationMonth">Annual Monetization Month</label><select class="form-select" name="monetization_cutoff_month" id="leaveCreditPolicyMonetizationMonth"><option value="">Select month...</option>@foreach (range(1, 12) as $month)<option value="{{ $month }}">{{ date('F', mktime(0, 0, 0, $month, 1)) }}</option>@endforeach</select></div>
          <div class="col-md-3"><label class="form-label fw-semibold" for="leaveCreditPolicyMonetizationCutoff">Payroll Cutoff</label><select class="form-select" name="monetization_payroll_cutoff" id="leaveCreditPolicyMonetizationCutoff"><option value="">Select cutoff...</option><option value="1">15th Cutoff</option><option value="2">30th Cutoff</option></select><div class="form-text form-help">One annual evaluation for this month and payroll cutoff.</div></div>
          <div class="col-md-6"><label class="form-label fw-semibold" for="leaveCreditPolicyMonetizationClassification">Payroll Classification</label><select class="form-select" name="monetization_classification" id="leaveCreditPolicyMonetizationClassification"><option value="">Select classification...</option>@foreach (\App\Support\Leave\LeaveMonetizationClassification::labels() as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
          <div class="col-12"><span class="form-label fw-semibold d-block">Eligible Buckets</span><div class="d-flex flex-wrap gap-4"><div class="form-check"><input type="hidden" name="monetization_eligible_vl" value="0"><input class="form-check-input monetization-eligible" type="checkbox" name="monetization_eligible_vl" id="leaveCreditPolicyMonetizationVl" value="1"><label class="form-check-label" for="leaveCreditPolicyMonetizationVl">Vacation Leave (VL)</label></div><div class="form-check"><input type="hidden" name="monetization_eligible_sl" value="0"><input class="form-check-input monetization-eligible" type="checkbox" name="monetization_eligible_sl" id="leaveCreditPolicyMonetizationSl" value="1"><label class="form-check-label" for="leaveCreditPolicyMonetizationSl">Sick Leave (SL)</label></div><div class="form-check"><input type="hidden" name="monetization_eligible_sil" value="0"><input class="form-check-input monetization-eligible" type="checkbox" name="monetization_eligible_sil" id="leaveCreditPolicyMonetizationSil" value="1"><label class="form-check-label" for="leaveCreditPolicyMonetizationSil">Service Incentive Leave (SIL)</label></div></div></div>
        </div>
        </section>
        <div class="alert alert-danger d-none mt-3 mb-0" id="leaveCreditPolicyErrors"></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary" id="saveLeaveCreditPolicyButton">Save Policy</button></div>
    </form>
  </div>
</div>
@endcan

@can('manage leave credit policies')
<div class="modal fade" id="leaveCreditOperationalSettingsModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <div><h5 class="modal-title">Apply Operational Settings</h5><small class="text-muted" id="leaveCreditOperationalSettingsPolicyName"></small></div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="small text-muted">This is an operational-settings amendment, not reinitialization. Opening, carryover, rates/grants, Remaining units, Available units, adjustments, historical consumption, DTR conversions, and monetization events are not rewritten.</p>
        <div class="row g-3 align-items-end">
          <div class="col-md-4"><label class="form-label fw-semibold" for="leaveCreditOperationalSettingsYear">Credit Year</label><input class="form-control" type="number" id="leaveCreditOperationalSettingsYear" min="2000" max="2100" required></div>
          <div class="col-md-8"><button type="button" class="btn btn-outline-primary" id="previewLeaveCreditOperationalSettingsButton">Preview Eligible Snapshots</button></div>
        </div>
        <div class="alert alert-light border small mt-3 mb-0" id="leaveCreditOperationalSettingsSummary">Choose a credit year and preview before applying.</div>
        <div class="small mt-3 d-none" id="leaveCreditOperationalSettingsLocked"></div>
        <div class="mt-3"><label class="form-label fw-semibold" for="leaveCreditOperationalSettingsReason">Apply Reason</label><textarea class="form-control" id="leaveCreditOperationalSettingsReason" rows="2" maxlength="1000" placeholder="Example: HR updated 2026 DTR and RLV eligibility"></textarea><div class="form-text">Required for the audit trail.</div></div>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="button" class="btn btn-primary" id="applyLeaveCreditOperationalSettingsButton" disabled>Apply Operational Settings</button></div>
    </div>
  </div>
</div>
@endcan
@endsection

@section('scripts')
<script>
window.leaveCreditPolicyConfig = {
  csrfToken: @json(csrf_token()),
  policies: @json($policies),
  defaultPolicyId: @json($defaultPolicyId),
  canManage: @can('manage leave credit policies') true @else false @endcan,
  routes: {
    store: @json(route('setup.leave-credit-policies.store')),
    update: @json(route('setup.leave-credit-policies.update', ['policy' => '__POLICY__'])),
    operationalPreview: @json(route('setup.leave-credit-policies.operational-settings.preview', ['policy' => '__POLICY__'])),
    operationalApply: @json(route('setup.leave-credit-policies.operational-settings.apply', ['policy' => '__POLICY__'])),
    setDefault: @json(route('setup.leave-credit-policies.set-default', ['policy' => '__POLICY__'])),
    clearDefault: @json(route('setup.leave-credit-policies.clear-default'))
  }
};
</script>
<script src="{{ asset('js/setup/leave_credit_datatable_viewport.js') }}"></script>
<script src="{{ asset('js/setup/leave_credit_datatable_footer.js') }}"></script>
<script src="{{ asset('js/setup/leave_credit_policies.js') }}"></script>
@endsection
