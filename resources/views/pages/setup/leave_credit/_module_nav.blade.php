@php
  $section = $section ?? 'policies';
  $searchId = $searchId ?? '';
  $searchPlaceholder = $searchPlaceholder ?? 'Search...';
  $title = $title ?? 'Leave Credit Administration';
  $helper = $helper ?? 'Manage policies, employee overrides, yearly initialization, and audited adjustments.';
  $tabsBelow = $tabsBelow ?? false;
@endphp

<div class="leave-credit-module-nav" data-leave-credit-section="{{ $section }}">
  <div class="leave-credit-module-nav__heading">
    <div>
      <h5 class="leave-credit-module-nav__title">{{ $title }}</h5>
      <p class="leave-credit-module-nav__helper">{{ $helper }}</p>
    </div>
    <div class="leave-credit-module-nav__tools">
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

  @unless ($tabsBelow)
    @include('pages.setup.leave_credit._module_tabs', ['section' => $section])
  @endunless
</div>
