@php
    $path = request()->path();
    $authUser = Auth::user();
    $userFullname = trim((string) ($authUser->fullname ?? 'User'));
    $userInitials = collect(preg_split('/\s+/', $userFullname, -1, PREG_SPLIT_NO_EMPTY))
        ->take(2)
        ->map(fn ($part) => strtoupper(substr($part, 0, 1)))
        ->implode('') ?: 'U';
    $userPhotoUrl = $authUser?->employee?->eminfo?->photo_url;

    $activeRibbon = match (true) {
        $path === 'dashboard' => null,
        str_starts_with($path, 'setup') => 'setup',
        str_starts_with($path, 'transaction') => 'transactions',
        str_starts_with($path, 'report') => 'reports',
        str_starts_with($path, 'employee_page/dashboard') => 'employee-dashboard',
        str_starts_with($path, 'employee_page/filling') => 'filling',
        str_starts_with($path, 'employee_page/approval') => 'approval',
        str_starts_with($path, 'employee_page/issued-items') => 'employee-issued-items',
        str_starts_with($path, 'employee_page/employee-pay-slip') => 'employee-payslip',
        str_starts_with($path, 'employee_page/employee-mydtr') => 'employee-mydtr',
        default => null,
    };

    $hasRibbonPage = !in_array($activeRibbon, [null, 'employee-dashboard', 'employee-mydtr', 'employee-payslip', 'employee-issued-items'], true);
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
            <span class="rb-tab-label rb-tab-label--full">Dashboard</span>
            <span class="rb-tab-label rb-tab-label--short">Dash</span>
            </button>

            <button class="rb-tab {{ $activeRibbon === 'filling' ? 'is-active' : '' }}" type="button" data-ribbon="filling" role="tab">
              <span class="rb-tab-label rb-tab-label--full">Filling</span>
              <span class="rb-tab-label rb-tab-label--short">File</span>
            </button>

            <button
                class="rb-tab {{ request()->routeIs('employee_page.employee_mydtr.*') ? 'is-active' : '' }}"
                type="button"
                data-ribbon="employee-mydtr"
                role="tab"
                onclick="window.location='{{ route('employee_page.employee_mydtr.index') }}'">
               <span class="rb-tab-label rb-tab-label--full">MyDTR</span>
               <span class="rb-tab-label rb-tab-label--short">DTR</span>
            </button>

            <button
                class="rb-tab {{ request()->routeIs('employee_page.employee_pay_slip.*') ? 'is-active' : '' }}"
                type="button"
                data-ribbon="employee-payslip"
                role="tab"
                onclick="window.location='{{ route('employee_page.employee_pay_slip.index') }}'">
            <span class="rb-tab-label rb-tab-label--full">PaySlip</span>
            <span class="rb-tab-label rb-tab-label--short">Slip</span>
            </button>

            <button
                class="rb-tab {{ request()->routeIs('employee_page.employee_issued_items.*') ? 'is-active' : '' }}"
                type="button"
                data-ribbon="employee-issued-items"
                role="tab"
                onclick="window.location='{{ route('employee_page.employee_issued_items.index') }}'">
            <span class="rb-tab-label rb-tab-label--full">Issued Items</span>
            <span class="rb-tab-label rb-tab-label--short">Items</span>
            </button>

            <button class="rb-tab {{ $activeRibbon === 'approval' ? 'is-active' : '' }}" type="button" data-ribbon="approval" role="tab">
              <span class="rb-tab-label rb-tab-label--full">Approval</span>
              <span class="rb-tab-label rb-tab-label--short">Approve</span>
            </button>
            @endhasrole
        </nav>

        <div class="rb-right">
            <div class="rb-user">
                <button class="rb-userbtn" type="button" id="rbUserBtn" aria-haspopup="true" aria-expanded="false">
                    <span class="rb-avatar" aria-hidden="true">
                        @if($userPhotoUrl)
                            <img src="{{ $userPhotoUrl }}" alt="{{ $userFullname }}">
                        @else
                            {{ $userInitials }}
                        @endif
                    </span>
                    <span class="rb-username">{{ $userFullname }}</span>
                    <span class="rb-user-caret" aria-hidden="true"></span>
                </button>

                <div class="rb-menu" id="rbUserMenu">
                    <a href="javascript:void(0);"
                       class="rb-menu-link"
                       id="rbChangePasswordBtn"
                       data-bs-toggle="modal"
                       data-bs-target="#changePasswordModal">
                        <i class="bi bi-key"></i> Change Password
                    </a>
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
