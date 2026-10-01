@php
  $section = $section ?? 'policies';
@endphp

<ul class="nav nav-tabs leave-credit-module-tabs mb-3" aria-label="Leave Credit Administration sections">
      @can('view leave credit policies')
        <li class="nav-item">
          <a href="{{ route('setup.leave-credit-policies.index') }}"
             class="nav-link{{ $section === 'policies' ? ' active' : '' }}"
             @if ($section === 'policies') aria-current="page" @endif>Policies</a>
        </li>
      @endcan
      @can('assign leave credit policy')
        <li class="nav-item">
          <a href="{{ route('setup.leave-credit-policy-overrides.index') }}"
             class="nav-link{{ $section === 'overrides' ? ' active' : '' }}"
             @if ($section === 'overrides') aria-current="page" @endif>Employee Overrides</a>
        </li>
      @endcan
      @can('initialize leave credits')
        <li class="nav-item">
          <a href="{{ route('setup.leave-credit-year-initialization.index') }}"
             class="nav-link{{ $section === 'initialization' ? ' active' : '' }}"
             @if ($section === 'initialization') aria-current="page" @endif>Year Initialization</a>
        </li>
      @endcan
      @can('adjust leave credits')
        <li class="nav-item">
          <a href="{{ route('setup.leave-credit-adjustments.index') }}"
             class="nav-link{{ $section === 'adjustments' ? ' active' : '' }}"
             @if ($section === 'adjustments') aria-current="page" @endif>Adjustments</a>
        </li>
      @endcan
</ul>
