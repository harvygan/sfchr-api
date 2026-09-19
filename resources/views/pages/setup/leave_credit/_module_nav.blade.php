@php
  $section = $section ?? 'policies';
  $searchId = $searchId ?? '';
  $searchPlaceholder = $searchPlaceholder ?? 'Search...';
  $title = $title ?? 'Leave Credit Administration';
  $helper = $helper ?? 'Manage policies, employee overrides, yearly initialization, and audited adjustments.';
@endphp

<div class="leave-credit-module-nav" data-leave-credit-section="{{ $section }}">
  <div class="leave-credit-module-nav__heading">
    <div>
      <h5 class="leave-credit-module-nav__title">{{ $title }}</h5>
      <p class="leave-credit-module-nav__helper">{{ $helper }}</p>
    </div>
  </div>

  <div class="leave-credit-module-nav__toolbar">
    <nav class="leave-credit-module-nav__tabs" aria-label="Leave Credit Administration sections">
      @can('view leave credit policies')
      <a href="{{ route('setup.leave-credit-policies.index') }}"
         class="btn btn-sm {{ $section === 'policies' ? 'btn-primary' : 'btn-outline-secondary' }}"
         @if ($section === 'policies') aria-current="page" @endif>Policies</a>
      @endcan
      @can('assign leave credit policy')
      <a href="{{ route('setup.leave-credit-policy-overrides.index') }}"
         class="btn btn-sm {{ $section === 'overrides' ? 'btn-primary' : 'btn-outline-secondary' }}"
         @if ($section === 'overrides') aria-current="page" @endif>Employee Overrides</a>
      @endcan
      @can('initialize leave credits')
      <a href="{{ route('setup.leave-credit-year-initialization.index') }}"
         class="btn btn-sm {{ $section === 'initialization' ? 'btn-primary' : 'btn-outline-secondary' }}"
         @if ($section === 'initialization') aria-current="page" @endif>Year Initialization</a>
      @endcan
      @can('adjust leave credits')
      <a href="{{ route('setup.leave-credit-adjustments.index') }}"
         class="btn btn-sm {{ $section === 'adjustments' ? 'btn-primary' : 'btn-outline-secondary' }}"
         @if ($section === 'adjustments') aria-current="page" @endif>Adjustments</a>
      @endcan
    </nav>

    <div class="leave-credit-module-nav__tools">
      <label class="visually-hidden" for="{{ $searchId }}">{{ $searchPlaceholder }}</label>
      <input type="search" class="form-control form-control-sm leave-credit-module-nav__search"
             id="{{ $searchId }}" placeholder="{{ $searchPlaceholder }}" aria-label="{{ $searchPlaceholder }}" autocomplete="off">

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
    </div>
  </div>
</div>
