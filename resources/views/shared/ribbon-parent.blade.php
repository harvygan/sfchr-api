@php
    $path = request()->path();

    $activeRibbon = match (true) {
        $path === 'dashboard' => null,
        str_starts_with($path, 'setup') => 'setup',
        str_starts_with($path, 'transaction') => 'transactions',
        str_starts_with($path, 'report') => 'reports',
        str_starts_with($path, 'employee_page/dashboard') => 'employee-dashboard',
        str_starts_with($path, 'employee_page/filling') => 'filling',
        str_starts_with($path, 'employee_page/approval') => 'approval',
        str_starts_with($path, 'employee_page/employee-pay-slip') => 'employee-payslip',
        str_starts_with($path, 'employee_page/employee-mydtr') => 'employee-mydtr',
        default => null,
    };

    $hasRibbonPage = !in_array($activeRibbon, [null, 'employee-dashboard', 'employee-mydtr', 'employee-payslip'], true);
@endphp

<header class="rb {{ $hasRibbonPage ? '' : 'rb--menu-closed' }}">

    <div class="rb-top">
        <a class="rb-brand" href="{{ url('/dashboard') }}">
            <span class="rb-brand-text">PAYROLL SYSTEM</span>
        </a>

        <nav class="rb-tabs" role="tablist" aria-label="Ribbon Tabs">
            @can('setup')
                <button class="rb-tab {{ $activeRibbon === 'setup' ? 'is-active' : '' }}" type="button" data-ribbon="setup" role="tab">
                    <span>Setup</span>
                </button>
            @endcan

             @can('transaction')
                <button class="rb-tab {{ $activeRibbon === 'transactions' ? 'is-active' : '' }}" type="button" data-ribbon="transactions" role="tab">
              <span>Transactions</span>
                </button>
            @endcan

            @can('reports')
                <button class="rb-tab {{ $activeRibbon === 'reports' ? 'is-active' : '' }}" type="button" data-ribbon="reports" role="tab">
                  <span>Reports</span>
                </button>
            @endcan



            @hasrole('employee')
            <button
                class="rb-tab {{ request()->routeIs('employee_page.dashboard') ? 'is-active' : '' }}"
                type="button"
                data-ribbon="employee-dashboard"
                role="tab"
                onclick="window.location='{{ route('employee_page.dashboard') }}'">
                <i class="fi-rr-house-chimney"></i><span>Dashboard</span>
            </button>

            <button class="rb-tab {{ $activeRibbon === 'filling' ? 'is-active' : '' }}" type="button" data-ribbon="filling" role="tab">
                <i class="fi-rr-folder-open"></i><span>Filling</span>
            </button>

            <button
                class="rb-tab {{ request()->routeIs('employee_page.employee_mydtr.*') ? 'is-active' : '' }}"
                type="button"
                data-ribbon="employee-mydtr"
                role="tab"
                onclick="window.location='{{ route('employee_page.employee_mydtr.index') }}'">
                <i class="fi-rr-calendar-lines"></i><span>MyDTR</span>
            </button>

            <button
                class="rb-tab {{ request()->routeIs('employee_page.employee_pay_slip.*') ? 'is-active' : '' }}"
                type="button"
                data-ribbon="employee-payslip"
                role="tab"
                onclick="window.location='{{ route('employee_page.employee_pay_slip.index') }}'">
                <i class="fi-rr-wallet"></i><span>PaySlip</span>
            </button>

            <button class="rb-tab {{ $activeRibbon === 'approval' ? 'is-active' : '' }}" type="button" data-ribbon="approval" role="tab">
                <i class="fi-rr-badge-check"></i><span>Approval</span>
            </button>
            @endhasrole
        </nav>

        <div class="rb-right">
            <div class="rb-user">
                <button class="rb-userbtn" type="button" id="rbUserBtn" aria-haspopup="true" aria-expanded="false">
          <span class="rb-avatar">
            {{ strtoupper(substr(Auth::user()->fullname ?? 'A', 0, 1)) }}
          </span>
                    <span class="rb-username">{{ Auth::user()->fullname }}</span>
                    <i class="fi-rr-angle-small-down"></i>
                </button>

                <div class="rb-menu" id="rbUserMenu">
                    <a href="#"><i class="fi-rr-user"></i> Profile</a>
                    <a href="javascript:void(0);"
                       id="rbChangePasswordBtn"
                       data-bs-toggle="modal"
                       data-bs-target="#changePasswordModal">
                        <i class="fi-rr-shield-check"></i> Change Password
                    </a>
                    <div class="rb-sep"></div>
                    <form action="{{ route('api-get-logout') }}" method="POST" class="m-0">
                        @csrf
                        <button type="submit" class="rb-logout-btn">
                            <i class="fi-rr-arrow-right-to-bracket"></i> Logout
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <button class="rb-toggle" id="rbToggle" type="button" aria-label="Collapse ribbon">
        <i class="fi-rr-angle-small-up" id="rbToggleIcon"></i>
    </button>

    @include('shared.ribbon-sub')
</header>

@push('scripts')
    <script>
        window.changePasswordConfig = {
            csrfToken: @json(csrf_token()),
            route: @json(route('change-password.update'))
        };
    </script>
    <script src="{{ asset('js/shared/change-password.js') }}"></script>
@endpush
