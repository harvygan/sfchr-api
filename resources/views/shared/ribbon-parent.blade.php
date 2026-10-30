@php
    $path = request()->path();
    $authUser = Auth::user();
    $isEmployeeContext = $authUser instanceof \App\Models\UserManagement\UserModel
        && $authUser->hasValidEmployeeContext();
    $isBackOfficeContext = $authUser instanceof \App\Models\UserManagement\UserModel
        && $authUser->hasValidBackOfficeContext();
    $userFullname = trim((string) ($authUser->fullname ?? 'User'));
    $userInitials = collect(preg_split('/\s+/', $userFullname, -1, PREG_SPLIT_NO_EMPTY))
        ->take(2)
        ->map(fn ($part) => strtoupper(substr($part, 0, 1)))
        ->implode('') ?: 'U';
    $userPhotoUrl = null;
    $employeeAnnouncementHasUnseen = false;
    $employeeMemoHasUnread = false;
    $employeeFilingHasUnread = false;
    $employeeApprovalHasPending = false;
    $employeeAtdAuthorizationHasUnread = false;
    $employeeProfile = null;
    $employeeApprovalCounts = [
        'leave' => 0,
        'travel_pass' => 0,
        'travel_order' => 0,
        'official_business' => 0,
        'overtime_request' => 0,
        'overtime_claim' => 0,
        'atd_authorization' => 0,
        'employee_retention_requests' => 0,
        'cash_advance_requests' => 0,
        'government_loan_requests' => 0,
        'retention_withdrawal_requests' => 0,
        'service_charge' => 0,
        'total' => 0,
    ];
    $backOfficeNotificationState = [
        'has_unread' => false,
        'categories' => [],
    ];

    if ($isEmployeeContext) {
        $employeeRecord = \App\Models\EmployeeModel::query()
            ->with([
                'eminfo.sexDetail',
                'eminfo.civilStatus',
                'department',
                'position',
                'branchDetail',
                'supervisor',
            ])
            ->find($authUser->employee_id);

        if ($employeeRecord) {
            $employeeProfile = $employeeRecord;
            $userPhotoUrl = $employeeRecord->eminfo?->photo_url;
        }

        $employeeApprovalCounts = app(\App\Services\Employee\ApprovalNotificationService::class)
            ->pendingApprovalCounts($authUser);
        $employeeApprovalHasPending = ($employeeApprovalCounts['total'] ?? 0) > 0;

        $employeeFilingNotificationState = app(\App\Services\Employee\FilingNotificationService::class)
            ->state($authUser);
        $employeeFilingHasUnread = (bool) ($employeeFilingNotificationState['tabs']['filling'] ?? false);

        $employeeOtherNotificationState = app(\App\Services\Employee\OtherNotificationService::class)
            ->state($authUser);
        $employeeAnnouncementHasUnseen = (bool) ($employeeOtherNotificationState['categories']['announcements']['has_unread'] ?? false);
        $employeeMemoHasUnread = (bool) ($employeeOtherNotificationState['categories']['memos']['has_unread'] ?? false);
        $employeeAtdAuthorizationHasUnread = (bool) ($employeeOtherNotificationState['categories']['atd_authorization']['has_unread'] ?? false);
    }

    if ($isBackOfficeContext) {
        $backOfficeNotificationState = app(\App\Services\BackOfficeNotificationService::class)
            ->state($authUser);
    }

    $backOfficeNotificationHasUnread = (bool) ($backOfficeNotificationState['has_unread'] ?? false);
    $backOfficeTransactionsHaveUnread = (bool) ($backOfficeNotificationState['transactions_has_unread'] ?? $backOfficeNotificationHasUnread);
    $backOfficeUtilitiesHaveUnread = (bool) ($backOfficeNotificationState['utilities_has_unread'] ?? $backOfficeNotificationHasUnread);

    $activeRibbon = match (true) {
        $path === 'dashboard' => null,
        str_starts_with($path, 'setup') => 'setup',
        str_starts_with($path, 'report/payroll') => 'utilities',
        str_starts_with($path, 'report/payslip') => 'utilities',
        str_starts_with($path, 'report/activitylogs') => 'utilities',
        str_starts_with($path, 'report/company-issued-items') => 'utilities',
        str_starts_with($path, 'report/account-charges') => 'utilities',
        str_starts_with($path, 'report/retention') => 'utilities',
        str_starts_with($path, 'report/cash-advance') => 'utilities',
        str_starts_with($path, 'report/company-loans') => 'utilities',
        str_starts_with($path, 'transaction/employee-account-charges') => 'utilities',
        str_starts_with($path, 'transaction/account-charge') => 'utilities',
        str_starts_with($path, 'transaction/member_obligatory_deduction') => 'utilities',
        str_starts_with($path, 'transaction/holiday') => 'utilities',
        str_starts_with($path, 'transaction/loan') => 'utilities',
        str_starts_with($path, 'transaction/company-loans') => 'utilities',
        str_starts_with($path, 'transaction/government-loans') => 'utilities',
        str_starts_with($path, 'transaction/cash-advance') => 'utilities',
        str_starts_with($path, 'transaction/retention-requests') => 'utilities',
        str_starts_with($path, 'transaction/retention-withdrawals') => 'utilities',
        str_starts_with($path, 'transaction') => 'transactions',
        str_starts_with($path, 'report') => 'reports',
        str_starts_with($path, 'employee_page/dashboard') => 'employee-dashboard',
        str_starts_with($path, 'employee_page/filling') => 'filling',
        str_starts_with($path, 'employee_page/memos') => 'employee-others',
        str_starts_with($path, 'employee_page/announcements') => 'employee-others',
        str_starts_with($path, 'employee_page/approval') => 'approval',
        str_starts_with($path, 'employee_page/retention-approvals') => 'employee-others',
        str_starts_with($path, 'employee_page/issued-items') => 'employee-others',
        str_starts_with($path, 'employee_page/employee-pay-slip') => 'employee-others',
        str_starts_with($path, 'employee_page/payables') => 'employee-others',
        str_starts_with($path, 'employee_page/retention') => 'employee-others',
        str_starts_with($path, 'employee_page/employee-mydtr') => 'employee-others',
        default => null,
    };

    $hasRibbonPage = !in_array($activeRibbon, [null, 'employee-dashboard'], true);
    $employeeProfileInfo = $employeeProfile?->eminfo;
    $employeePhotoUrl = $employeeProfileInfo?->photo_url;
    $employeeDisplayName = trim((string) ($employeeProfile?->full_name ?? $userFullname)) ?: $userFullname;
    $employeeAddress = collect([
        $employeeProfileInfo?->street,
        $employeeProfileInfo?->barangay,
        $employeeProfileInfo?->municipality,
        $employeeProfileInfo?->province,
        $employeeProfileInfo?->zipcode,
    ])->filter(fn ($value) => filled($value))->implode(', ');
@endphp

<header
    class="rb {{ $hasRibbonPage ? '' : 'rb--menu-closed' }}"
    data-active-ribbon="{{ $activeRibbon }}">

    <div class="rb-top">
        <a class="rb-brand" href="{{ $isEmployeeContext ? route('employee_page.dashboard') : url('/dashboard') }}">
            <span class="rb-brand-text">HR MANAGEMENT</span>
        </a>

        <nav class="rb-tabs" role="tablist" aria-label="Ribbon Tabs">
            @if($isBackOfficeContext)
            @can('setup')
                <button class="rb-tab {{ $activeRibbon === 'setup' ? 'is-active' : '' }}" type="button" data-ribbon="setup" role="tab">
                    <span>Setup</span>
                </button>
            @endcan

            @can('transaction')
                <button class="rb-tab {{ $activeRibbon === 'transactions' ? 'is-active' : '' }}" type="button" data-ribbon="transactions" role="tab">
                  <span>Transactions</span>
                  @if($backOfficeTransactionsHaveUnread)
                      <span class="rb-tab-dot" data-notification-tab-dot="transactions" aria-label="New employee filings or pending HR approvals"></span>
                  @endif
                </button>
            @endcan

            @can('reports')
                <button class="rb-tab {{ $activeRibbon === 'reports' ? 'is-active' : '' }}" type="button" data-ribbon="reports" role="tab">
                  <span>Reports</span>
                </button>
            @endcan

            @canany(['transaction', 'reports'])
                <button class="rb-tab {{ $activeRibbon === 'utilities' ? 'is-active' : '' }}" type="button" data-ribbon="utilities" role="tab">
                  <span>Utilities</span>
                  @if($backOfficeUtilitiesHaveUnread)
                      <span class="rb-tab-dot" data-notification-tab-dot="utilities" aria-label="New employee filings or pending HR approvals"></span>
                  @endif
                </button>
            @endcanany
            @endif



            @if($isEmployeeContext)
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
              <span class="rb-tab-label rb-tab-label--full">Filing</span>
              <span class="rb-tab-label rb-tab-label--short">File</span>
              @if($employeeFilingHasUnread)
                  <span class="rb-tab-dot" data-notification-tab-dot="filling" aria-label="Updated filing statuses"></span>
              @endif
            </button>
            @can('approval')
            <button class="rb-tab {{ $activeRibbon === 'approval' ? 'is-active' : '' }}" type="button" data-ribbon="approval" role="tab">
              <span class="rb-tab-label rb-tab-label--full">Approval</span>
              <span class="rb-tab-label rb-tab-label--short">Approval</span>
              @if($employeeApprovalHasPending)
                  <span class="rb-tab-dot" aria-label="Pending approvals" data-notification-tab-dot="approval"></span>
              @endif
            </button>
            @endcan

            <button class="rb-tab {{ $activeRibbon === 'employee-others' ? 'is-active' : '' }}" type="button" data-ribbon="employee-others" role="tab">
              <span class="rb-tab-label rb-tab-label--full">Others</span>
              <span class="rb-tab-label rb-tab-label--short">Other</span>
              @if($employeeAnnouncementHasUnseen || $employeeMemoHasUnread || $employeeAtdAuthorizationHasUnread)
                  <span class="rb-tab-dot" data-notification-tab-dot="employee-others" aria-label="New announcements, memos, or Authorization to Deduct requests"></span>
              @endif
            </button>
            @endif
        </nav>

        <div class="rb-right">
            <div class="rb-user">
                <button class="rb-userbtn" type="button" id="rbUserBtn" aria-haspopup="true" aria-expanded="false">
                    <span class="rb-avatar" aria-hidden="true" id="rbAvatarContainer">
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
                    @if($employeeProfile)
                    <a href="javascript:void(0);"
                       class="rb-menu-link"
                       id="rbProfileBtn"
                       data-bs-toggle="modal"
                       data-bs-target="#employeeProfileModal">
                        <i class="bi bi-person-circle"></i> Profile
                    </a>
                    @endif
                    <a href="#appThemeModal"
                       class="rb-menu-link"
                       id="rbThemeSettingsBtn"
                       data-bs-toggle="modal"
                       data-bs-target="#appThemeModal"
                       aria-haspopup="dialog"
                       aria-controls="appThemeModal">
                        <i class="bi bi-palette"></i> Theme Settings
                    </a>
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
        document.addEventListener('DOMContentLoaded', () => {
            window.requestAnimationFrame(() => {
                const ribbonRoot = document.querySelector('.rb[data-active-ribbon]');
                const activeRibbon = ribbonRoot?.dataset.activeRibbon;

                if (!activeRibbon) {
                    return;
                }

                document.querySelectorAll('.rb-tab[data-ribbon]').forEach((tab) => {
                    tab.classList.toggle('is-active', tab.dataset.ribbon === activeRibbon);
                });
                document.querySelectorAll('.rb-page[data-ribbon-page]').forEach((page) => {
                    page.classList.toggle('is-active', page.dataset.ribbonPage === activeRibbon);
                });

                const activeRibbonPage = ribbonRoot.querySelector(
                    `.rb-page[data-ribbon-page="${CSS.escape(activeRibbon)}"]`
                );
                const hasRibbonPage = Boolean(activeRibbonPage);

                ribbonRoot.classList.toggle('rb--menu-closed', !hasRibbonPage);
                ribbonRoot.querySelector('.rb-ribbon')?.classList.toggle('is-closed', !hasRibbonPage);
                document.documentElement.style.setProperty('--rb-fixed-h', `${ribbonRoot.offsetHeight}px`);
                localStorage.setItem('rb.active', activeRibbon);
            });
        });

        window.changePasswordConfig = {
            csrfToken: @json(csrf_token()),
            route: @json(route('change-password.update'))
        };
        window.employeeProfileConfig = {
            photoUpdateRoute: @json(route('employee_page.profile.photo.update')),
            initials: @json($userInitials)
        };
    </script>
    <script src="{{ asset('js/shared/change-password.js') }}"></script>
    <script src="{{ asset('js/shared/employee-profile.js') }}"></script>
    @if($isBackOfficeContext || $isEmployeeContext)
        <script>
            window.backOfficeNotificationPilotConfig = {
                notificationStatusUrl: @json($isBackOfficeContext
                    ? route('backoffice.notifications.status')
                    : ($isEmployeeContext
                        ? route('employee_page.notifications.status')
                        : null)),
                pollIntervalMs: 5000
            };
        </script>
        <script src="{{ asset('js/shared/backoffice-notification-pilot.js') }}"></script>
    @endif
@endpush

@if($employeeProfile)
    @include('pages.employee_page.profile.index')
@endif
