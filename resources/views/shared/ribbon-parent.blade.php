
@php
    $path = request()->path();

    $activeRibbon =
        str_starts_with($path, 'setup') ? 'setup' :
        (str_starts_with($path, 'report') ? 'reports' :
        (str_starts_with($path, 'transaction') ? 'transactions' :
        (str_starts_with($path, 'employee_page/filling') ? 'filling' :
        (str_starts_with($path, 'employee_page/approval') ? 'approval' :
        'setup'))));
@endphp

<header class="rb">

  {{-- TOP BAR --}}
  <div class="rb-top">
    {{-- LEFT: brand --}}
    <a class="rb-brand" href="{{ url('/dashboard') }}">
      <span class="rb-brand-mark"><i class="bi bi-grid-1x2-fill"></i></span>
      <span class="rb-brand-text">HRMIS PAYROLL SYSTEM</span>
    </a>

    {{-- CENTER: tabs --}}
    <nav class="rb-tabs" role="tablist" aria-label="Ribbon Tabs">
    
        <!-- <button class="rb-tab" type="button" data-ribbon="dashboard" role="tab">
        <i class="bi bi-speedometer2"></i><span>Dashboard</span>
      </button> -->

     @can('setup')
    <button class="rb-tab {{ $activeRibbon === 'setup' ? 'is-active' : '' }}" type="button" data-ribbon="setup" role="tab">
      <i class="bi bi-gear"></i><span>Setup</span>
    </button>
    @endcan

    @can('reports')
    <button class="rb-tab {{ $activeRibbon === 'reports' ? 'is-active' : '' }}" type="button" data-ribbon="reports" role="tab">
      <i class="bi bi-bar-chart"></i><span>Reports</span>
    </button>
    @endcan

    @can('transaction')
    <button class="rb-tab {{ $activeRibbon === 'transactions' ? 'is-active' : '' }}" type="button" data-ribbon="transactions" role="tab">
      <i class="bi bi-credit-card"></i><span>Transactions</span>
    </button>
    @endcan

    @hasrole('employee')
    <button class="rb-tab {{ $activeRibbon === 'filling' ? 'is-active' : '' }}" type="button" data-ribbon="filling" role="tab">
      <i class="bi bi-folder"></i><span>Filling</span>
    </button>

    <button
        class="rb-tab {{ request()->routeIs('employee_page.employee_mydtr.*') ? 'is-active' : '' }}"
        type="button"
        role="tab"
        onclick="window.location='{{ route('employee_page.employee_mydtr.index') }}'">
        <i class="bi bi-clock-history"></i><span>MyDTR</span>
    </button>


    <button
        class="rb-tab {{ request()->routeIs('employee_page.employee_pay_slip.*') ? 'is-active' : '' }}"
        type="button"
        role="tab"
        onclick="window.location='{{ route('employee_page.employee_pay_slip.index') }}'">
        <i class="bi bi-receipt"></i><span>PaySlip</span>
    </button>



    <button class="rb-tab {{ $activeRibbon === 'approval' ? 'is-active' : '' }}" type="button" data-ribbon="approval" role="tab">
      <i class="bi bi-check"></i><span>Approval</span>
    </button>
    @endhasrole

    </nav>

    {{-- RIGHT: user --}}
    <div class="rb-right">
        <!-- @can('employee approval travel order')
        <a class="rb-tile" href="{{ route('employee_page.approval.travel_order.index') }}">
            <i class="bi bi-globe"></i><span>Travel Order Approval</span>
        </a>
        @endcan

        @can('employee approval leave')
        <a class="rb-tile" href="{{ route('employee_page.approval.leave.index') }}">
            <i class="bi bi-calendar2-check"></i><span>Leave Approval</span>
        </a>
        @endcan

        @can('employee approval official business')
        <a class="rb-tile" href="{{ route('employee_page.approval.official_business.index') }}">
            <i class="bi bi-briefcase"></i><span>Official Business Approval</span>
        </a>
        @endcan

        @can('employee approval overtime request')
        <a class="rb-tile" href="{{ route('employee_page.approval.overtime_request.index') }}">
            <i class="bi bi-clock-history"></i><span>Overtime Request Approval</span>
        </a>
        @endcan

        @can('employee approval overtime claim')
        <a class="rb-tile" href="{{ route('employee_page.approval.overtime_claim.index') }}">
            <i class="bi bi-cash-stack"></i><span>Overtime Claim Approval</span>
        </a>
        @endcan -->

      <div class="rb-user">
        <button class="rb-userbtn" type="button" id="rbUserBtn" aria-haspopup="true" aria-expanded="false">
          <span class="rb-avatar">
            {{ strtoupper(substr(Auth::user()->fullname ?? 'A', 0, 1)) }}
          </span>
          <span class="rb-username">{{ Auth::user()->fullname }}</span>
          <i class="bi bi-caret-down-fill"></i>
        </button>

        <div class="rb-menu" id="rbUserMenu">
          <a href="#"><i class="bi bi-person"></i> Profile</a>
          <a href="#"><i class="bi bi-lock"></i> Change Password</a>
          <div class="rb-sep"></div>
          <form action="{{ route('api-get-logout') }}" method="POST" class="m-0">
            @csrf
            <button type="submit" class="rb-logout-btn">
              <i class="bi bi-box-arrow-right"></i> Logout
            </button>
          </form>
        </div>
      </div>
    </div>
  </div>

 
  <button class="rb-toggle" id="rbToggle" type="button" aria-label="Collapse ribbon">
    <i class="bi bi-chevron-up" id="rbToggleIcon"></i>
  </button>

  {{-- SUB RIBBON (MUST BE INSIDE HEADER) --}}
  @include('shared.ribbon-sub')

</header>