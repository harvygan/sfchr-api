@php
    $path = request()->path();
    $authUser = Auth::user();
    $userFullname = trim((string) ($authUser->fullname ?? 'User'));
    $userInitials = collect(preg_split('/\s+/', $userFullname, -1, PREG_SPLIT_NO_EMPTY))
        ->take(2)
        ->map(fn ($part) => strtoupper(substr($part, 0, 1)))
        ->implode('') ?: 'U';
    $userPhotoUrl = $authUser?->employee?->eminfo?->photo_url;
    $employeeAnnouncementHasUnseen = false;
    $employeeApprovalHasPending = false;
    $employeeApprovalCounts = [
        'leave' => 0,
        'travel_order' => 0,
        'official_business' => 0,
        'overtime_request' => 0,
        'overtime_claim' => 0,
        'total' => 0,
    ];

    if ($authUser?->hasRole('employee')) {
        $employeeRecord = $authUser->employee instanceof \App\Models\EmployeeModel
            ? $authUser->employee
            : \App\Models\EmployeeModel::query()
                ->where('id', $authUser->employee_id ?? 0)
                ->orWhere('accname', $authUser->username ?? '')
                ->first();

        if ($employeeRecord) {
            $employeeAnnouncementHasUnseen = \App\Models\Announcement::query()
                ->where('is_active', true)
                ->where(function ($query) use ($employeeRecord) {
                    $query->whereDoesntHave('views', function ($viewQuery) use ($employeeRecord) {
                        $viewQuery->where('employee_id', $employeeRecord->id);
                    })->orWhereHas('views', function ($viewQuery) use ($employeeRecord) {
                        $viewQuery->where('employee_id', $employeeRecord->id)
                            ->whereColumn('seen_at', '<', 'announcements.updated_at');
                    });
                })
                ->exists();
        }

        $employeeApprovalCounts = app(\App\Services\Employee\ApprovalNotificationService::class)
            ->pendingApprovalCounts($authUser);
        $employeeApprovalHasPending = ($employeeApprovalCounts['total'] ?? 0) > 0;
    }

    $activeRibbon = match (true) {
        $path === 'dashboard' => null,
        str_starts_with($path, 'setup') => 'setup',
        str_starts_with($path, 'transaction') => 'transactions',
        str_starts_with($path, 'report') => 'reports',
        str_starts_with($path, 'employee_page/dashboard') => 'employee-dashboard',
        str_starts_with($path, 'employee_page/filling') => 'filling',
        str_starts_with($path, 'employee_page/memos') => 'employee-memos',
        str_starts_with($path, 'employee_page/announcements') => 'employee-announcements',
        str_starts_with($path, 'employee_page/approval') => 'approval',
        str_starts_with($path, 'employee_page/issued-items') => 'employee-issued-items',
        str_starts_with($path, 'employee_page/employee-pay-slip') => 'employee-payslip',
        str_starts_with($path, 'employee_page/payables') => 'employee-payables',
        str_starts_with($path, 'employee_page/employee-mydtr') => 'employee-mydtr',
        default => null,
    };

    $hasRibbonPage = !in_array($activeRibbon, [null, 'employee-dashboard', 'employee-mydtr', 'employee-payslip', 'employee-payables', 'employee-issued-items', 'employee-memos', 'employee-announcements'], true);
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
            <span class="rb-tab-label rb-tab-label--short">Dashboard</span>
            </button>

            <button class="rb-tab {{ $activeRibbon === 'filling' ? 'is-active' : '' }}" type="button" data-ribbon="filling" role="tab">
              <span class="rb-tab-label rb-tab-label--full">Filling</span>
              <span class="rb-tab-label rb-tab-label--short">File</span>
            </button>

            <button
                class="rb-tab {{ request()->routeIs('employee_page.memos.*') ? 'is-active' : '' }}"
                type="button"
                data-ribbon="employee-memos"
                role="tab"
                onclick="window.location='{{ route('employee_page.memos.index') }}'">
            <span class="rb-tab-label rb-tab-label--full">Memos</span>
            <span class="rb-tab-label rb-tab-label--short">Memo</span>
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

            @can('view employee payables')
            <button
                class="rb-tab {{ request()->routeIs('employee_page.payables.*') ? 'is-active' : '' }}"
                type="button"
                data-ribbon="employee-payables"
                role="tab"
                onclick="window.location='{{ route('employee_page.payables.index') }}'">
            <span class="rb-tab-label rb-tab-label--full">Payables</span>
            <span class="rb-tab-label rb-tab-label--short">Pay</span>
            </button>
            @endcan

            <button
                class="rb-tab {{ request()->routeIs('employee_page.employee_issued_items.*') ? 'is-active' : '' }}"
                type="button"
                data-ribbon="employee-issued-items"
                role="tab"
                onclick="window.location='{{ route('employee_page.employee_issued_items.index') }}'">
            <span class="rb-tab-label rb-tab-label--full">Issued Items</span>
            <span class="rb-tab-label rb-tab-label--short">Item</span>
            </button>

            <button class="rb-tab {{ $activeRibbon === 'approval' ? 'is-active' : '' }}" type="button" data-ribbon="approval" role="tab">
              <span class="rb-tab-label rb-tab-label--full">Approval</span>
              <span class="rb-tab-label rb-tab-label--short">Approval</span>
              @if($employeeApprovalHasPending)
                  <span class="rb-tab-dot" aria-label="Pending approvals"></span>
              @endif
            </button>

            <button
                class="rb-tab {{ request()->routeIs('employee_page.announcements.*') ? 'is-active' : '' }}"
                type="button"
                data-ribbon="employee-announcements"
                role="tab"
                onclick="window.location='{{ route('employee_page.announcements.index') }}'">
            <span class="rb-tab-label rb-tab-label--full">Announcements</span>
            <span class="rb-tab-label rb-tab-label--short">News</span>
            @if($employeeAnnouncementHasUnseen)
                <span class="rb-tab-dot" aria-label="Unread announcements"></span>
            @endif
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
