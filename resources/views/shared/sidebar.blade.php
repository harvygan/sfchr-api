<aside class="app-sidebar">

    {{-- BRAND --}}
    <div class="brand">
        <p class="title">HRMIS</p>
        <p class="sub">Payroll System</p>
    </div>

    <nav class="nav">

        {{-- DASHBOARD --}}
        <a href="{{ url('/dashboard') }}" class="active">
            <i class="bi bi-house"></i>
            <span>Dashboard</span>
        </a>

        {{-- REPORTS (MAIN GROUP) --}}
        <div class="nav-group open">
            <button class="nav-toggle" type="button">
                <i class="bi bi-bar-chart"></i>
                <span>Reports</span>
                <i class="bi bi-chevron-down chev"></i>
            </button>

            <div class="nav-sub">

                {{-- CONTRIBUTION --}}
                <div class="nav-group">
                    <button class="nav-toggle sub" type="button">
                        <span>Contribution</span>
                        <i class="bi bi-chevron-down chev"></i>
                    </button>
                    <div class="nav-sub">
                        <a href="#">Contribution</a>
                        <a href="#">Summary</a>
                    </div>
                </div>

                {{-- DTR --}}
                <div class="nav-group">
                    <button class="nav-toggle sub" type="button">
                        <span>DTR</span>
                        <i class="bi bi-chevron-down chev"></i>
                    </button>
                    <div class="nav-sub">
                        <a href="#">DTR Filling</a>
                        <a href="#">DTR Post</a>
                    </div>
                </div>

                {{-- LEAVE --}}
                <a href="#">Leave</a>

                {{-- OFFICIAL BUSINESS --}}
                <a href="#">Official Business</a>

                {{-- OVERTIME --}}
                <div class="nav-group">
                    <button class="nav-toggle sub" type="button">
                        <span>Overtime</span>
                        <i class="bi bi-chevron-down chev"></i>
                    </button>
                    <div class="nav-sub">
                        <a href="#">Overtime Claim</a>
                        <a href="#">Overtime Request</a>
                        <a href="#">Overtime Salary</a>
                    </div>
                </div>

                {{-- TRAVEL ORDER --}}
                <a href="#">Travel Order</a>

                {{-- PAYROLL --}}
                <div class="nav-group">
                    <button class="nav-toggle sub" type="button">
                        <span>Payroll</span>
                        <i class="bi bi-chevron-down chev"></i>
                    </button>
                    <div class="nav-sub">
                        <a href="#">Deduction Salary</a>
                        <a href="#">Leave Credit</a>
                    </div>
                </div>

                {{-- EMPLOYEE --}}
                <div class="nav-group">
                    <button class="nav-toggle sub" type="button">
                        <span>Employee</span>
                        <i class="bi bi-chevron-down chev"></i>
                    </button>
                    <div class="nav-sub">
                        <a href="#">Birthday of the Month</a>
                        <a href="#">Deduction Leave</a>
                    </div>
                </div>

            </div>
        </div>

        {{-- TRANSACTIONS --}}
        <div class="nav-group">
            <button class="nav-toggle" type="button">
                <i class="bi bi-credit-card"></i>
                <span>Transactions</span>
                <i class="bi bi-chevron-down chev"></i>
            </button>

            <div class="nav-sub">
                <a href="#">Employee</a>
                <a href="#">Schedule</a>
                <a href="#">Member Obligatory Deduction</a>
            </div>
        </div>

        {{-- SETUP --}}
        <div class="nav-group">
            <button class="nav-toggle" type="button">
                <i class="bi bi-gear"></i>
                <span>Setup</span>
                <i class="bi bi-chevron-down chev"></i>
            </button>

            <div class="nav-sub">
                <a href="#">Attendance</a>
                <a href="#">Benefits</a>
                <a href="#">Department</a>
                <a href="#">Position</a>
                <a href="#">Salary Grade</a>
            </div>
        </div>

    </nav>
</aside>
