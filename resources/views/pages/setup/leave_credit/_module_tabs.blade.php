@php
  $section = $section ?? 'policies';
  $tabsBelowFilters = $tabsBelowFilters ?? false;
@endphp

<div class="leave-credit-module-nav__toolbar{{ $tabsBelowFilters ? ' leave-credit-module-nav__toolbar--below-filters' : '' }}">
  <nav class="leave-credit-module-nav__tabs{{ $tabsBelowFilters ? ' leave-credit-module-nav__tabs--underlined' : '' }}" aria-label="Leave Credit Administration sections">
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
</div>
