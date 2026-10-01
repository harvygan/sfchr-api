@php
  $section = $section ?? 'policies';
  $searchId = $searchId ?? '';
  $searchPlaceholder = $searchPlaceholder ?? 'Search...';
  $title = $title ?? 'Leave Credit Administration';
  $helper = $helper ?? 'Manage policies, employee overrides, yearly initialization, and audited adjustments.';
@endphp

<div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap gap-2 leave-credit-module-nav" data-leave-credit-section="{{ $section }}">
  <div>
    <h5 class="mb-0 fw-semibold leave-credit-module-nav__title">{{ $title }}</h5>
    <small class="text-muted leave-credit-module-nav__helper">{{ $helper }}</small>
  </div>
  <div class="leave-credit-module-nav__tools d-flex justify-content-end align-items-center flex-wrap gap-2">
      @if ($section === 'policies')
        @can('manage leave credit policies')
        <button type="button" class="btn btn-sm btn-primary" id="newLeaveCreditPolicyButton">
          <i class="fas fa-plus me-1"></i> New Policy
        </button>
        @endcan
      @elseif ($section === 'overrides')
        @can('assign leave credit policy')
        <button type="button" class="btn btn-sm btn-primary" id="assignLeaveCreditPolicyButton">
          <i class="fas fa-plus me-1"></i> Assign Override
        </button>
        @endcan
      @elseif ($section === 'adjustments')
        @can('adjust leave credits')
        <button type="button" class="btn btn-sm btn-primary" id="addLeaveCreditAdjustmentButton">
          <i class="fas fa-plus me-1"></i> Add Adjustment
        </button>
        @endcan
      @endif

      <label class="visually-hidden" for="{{ $searchId }}">{{ $searchPlaceholder }}</label>
      <input type="search" class="form-control form-control-sm leave-credit-module-nav__search"
             id="{{ $searchId }}" placeholder="{{ $searchPlaceholder }}" aria-label="{{ $searchPlaceholder }}" autocomplete="off">
  </div>
</div>
