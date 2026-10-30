<div class="rb-ribbon {{ $hasRibbonPage ? '' : 'is-closed' }}">
  <div class="rb-pages">
    @if($isBackOfficeContext)
    <section class="rb-page {{ $activeRibbon === 'reports' ? 'is-active' : '' }}" data-ribbon-page="reports">

      <div class="rb-group rb-group--balanced">
        <div class="rb-group-title">Contribution</div>
        <div class="rb-group-items">
          @can('view contribution report')
          <a class="rb-tile" href="{{ url('/report/contribution') }}">
            <i class="fi-rr-users" data-rb-icon="/images/report-icons/contribution.png"></i><span>Contribution</span>
          </a>
          @endcan
          @can('view contribution summary report')
          <a class="rb-tile" href="{{ url('/report/contribution/summary') }}">
            <i class="fi-rr-chart-pie-alt" data-rb-icon="/images/report-icons/summary.png"></i><span>Summary</span>
          </a>
          @endcan
        </div>
      </div>

      <div class="rb-group rb-group--hero">
        <div class="rb-group-title">DTR Post</div>
        <div class="rb-group-items">
          @can('report dtrpost deduction salary')
          <a class="rb-tile rb-tile--hero" href="{{ url('/report/DTRPost/DeductionSalary') }}">
            <i class="fi-rr-money-bills" data-rb-icon="/images/report-icons/deduction salary.png"></i><span>Deduction Salary</span>
          </a>
          @endcan
          @can('report dtrpost leave credit')
          <a class="rb-tile" href="{{ url('/report/DTRPost/LeaveCredit') }}">
            <i class="fi-rr-document" data-rb-icon="/images/setup-icon/leave credit.png"></i><span>Leave Credit</span>
          </a>
          @endcan
          @can('report dtrpost overtime salary')
          <a class="rb-tile" href="{{ url('/report/DTRPost/OvertimeSalary') }}">
            <i class="fi-rr-time-check" data-rb-icon="/images/report-icons/overtime salary.png"></i><span>Overtime Salary</span>
          </a>
          @endcan
          @can('report dtrpost late summary')
          <a class="rb-tile" href="{{ url('/report/DTRPost/DTRLateSummary') }}">
            <i class="fi-rr-clock" data-rb-icon="/images/report-icons/late summary.png"></i><span>DTR Late Summary</span>
          </a>
          @endcan
        </div>
      </div>

      <div class="rb-group rb-group--hero">
        <div class="rb-group-title">DTR Filing</div>
        <div class="rb-group-items">
          @can('report leave')
          <a class="rb-tile" href="{{ url('/report/DTRFilling/leave') }}">
            <i class="fi-rr-calendar-day" data-rb-icon="/images/transaction-icons/leave.png"></i><span>Leave</span>
          </a>
          @endcan
          @can('report official business')
          <a class="rb-tile" href="{{ url('/report/DTRFilling/OfficialBusiness') }}">
            <i class="fi-rr-briefcase" data-rb-icon="/images/transaction-icons/official business time.png"></i><span>Official Business</span>
          </a>
          @endcan
          @can('report overtime claim')
          <a class="rb-tile" href="{{ url('/report/DTRFilling/OverTimeClaim') }}">
            <i class="fi-rr-alarm-clock" data-rb-icon="/images/transaction-icons/overtime claim.png"></i><span>Overtime Claim</span>
          </a>
          @endcan
          @can('report overtime request')
          <a class="rb-tile" href="{{ url('/report/DTRFilling/OverTimeRequest') }}">
            <i class="fi-rr-badge-check" data-rb-icon="/images/transaction-icons/overtime.png"></i><span>Overtime Request</span>
          </a>
          @endcan
          @can('report travel pass view')<a class="rb-tile" href="{{ url('/report/DTRFilling/TravelPass') }}">
            <i class="fi-rr-plane-alt" data-rb-icon="/images/transaction-icons/travel order.png"></i><span>Travel Pass</span>
          </a>@endcan
        </div>
      </div>

      <div class="rb-group rb-group--balanced">
        <div class="rb-group-title">Employee</div>
        <div class="rb-group-items">
          @can('report employee birthday of the month')
          <a class="rb-tile" href="{{ url('/report/employee/BirthdayOfTheMonth') }}">
            <i class="fi-rr-gift" data-rb-icon="/images/report-icons/birthday.png"></i><span>Birthday Of The Month</span>
          </a>
          @endcan
          @can('report employee deduction leave')
          <a class="rb-tile" href="{{ url('/report/employee/DeductionLeave') }}">
            <i class="fi-rr-document" data-rb-icon="/images/report-icons/deduction leave.png"></i><span>Deduction Leave</span>
          </a>
          @endcan
          @can('report employee information')
          <a class="rb-tile" href="{{ url('/report/employee/information') }}">
            <i class="fi-rr-comment-alt" data-rb-icon="/images/report-icons/employee information.png"></i><span>Information</span>
          </a>
          @endcan
        </div>
      </div>

      <div class="rb-group rb-group--hero">
        <div class="rb-group-title">Leave Credit</div>
        <div class="rb-group-items">
          @can('report leave credit individual')
          <a class="rb-tile rb-tile--hero" href="{{ url('/report/LeaveCredit/individual') }}">
            <i class="fi-rr-user" data-rb-icon="/images/report-icons/individual leave credit.png"></i><span>Individual</span>
          </a>
          @endcan
          @can('report leave credit monitoring')
          <a class="rb-tile" href="{{ url('/report/LeaveCredit/monitoring') }}">
            <i class="fi-rr-chart-line-up"></i><span>Monitoring</span>
          </a>
          @endcan
          @can('report leave credit monthly')
          <a class="rb-tile" href="{{ url('/report/LeaveCredit/monthly') }}">
            <i class="fi-rr-calendar-lines"></i><span>Monthly</span>
          </a>
          @endcan
          @can('report leave credit summary')
          <a class="rb-tile" href="{{ url('/report/LeaveCredit/summary') }}">
            <i class="fi-rr-clipboard-list"></i><span>Summary</span>
          </a>
          @endcan
          @can('report leave credit individual')
          <a class="rb-tile" href="{{ url('/report/LeaveCredit/monetization-history') }}">
            <i class="fi-rr-money" data-rb-icon="/images/report-icons/monetization.png"></i><span>Monetization</span>
          </a>
          @endcan
        </div>
      </div>

      <div class="rb-group rb-group--hero">
        <div class="rb-group-title">Loan</div>
        <div class="rb-group-items">
          @can('report loan branch')
          <a class="rb-tile rb-tile--hero" href="{{ url('/report/loan/branch') }}">
            <i class="fi-rr-bank" data-rb-icon="/images/report-icons/loan branch.png"></i><span>Branch</span>
          </a>
          @endcan
          @can('report loan individual')
          <a class="rb-tile" href="{{ url('/report/loan/individual') }}">
            <i class="fi-rr-user"></i><span>Individual</span>
          </a>
          @endcan
          @can('report loan monthly period')
          <a class="rb-tile" href="{{ url('/report/loan/monthlyPeriod') }}">
            <i class="fi-rr-calendar-lines"></i><span>Monthly Period</span>
          </a>
          @endcan
          @can('report loan summary')
          <a class="rb-tile" href="{{ url('/report/loan/summary') }}">
            <i class="fi-rr-chart-pie-alt"></i><span>Summary</span>
          </a>
          @endcan
        </div>
      </div>

    </section>

    <section class="rb-page {{ $activeRibbon === 'utilities' ? 'is-active' : '' }}" data-ribbon-page="utilities">

      <div class="rb-group rb-group--hero">
        <div class="rb-group-title">Payroll Reports</div>
        <div class="rb-group-items">
          @can('report payroll view')
          <a class="rb-tile rb-tile--hero" href="{{ url('/report/payroll') }}">
            <i class="fi-rr-wallet" data-rb-icon="/images/transaction-icons/payroll salary.png"></i><span>Payroll</span>
          </a>
          @endcan
          @can('report payroll compliance view')
          <a class="rb-tile" href="{{ route('report.payroll.compliance.index') }}">
            <i class="fi-rr-file-spreadsheet" data-rb-icon="/images/report-icons/payroll compliance.png"></i><span>Payroll Compliance</span>
          </a>
          @endcan
          @can('report payslip view')
          <a class="rb-tile" href="{{ url('/report/payslip') }}">
            <i class="fi-rr-file-invoice-dollar" data-rb-icon="/images/report-icons/payslip.png"></i><span>Payslip</span>
          </a>
          @endcan
          @can('report activity logs view')
          <a class="rb-tile" href="{{ url('/report/activitylogs') }}">
            <i class="fi-rr-clipboard-list"></i><span>Activity Logs</span>
          </a>
          @endcan
        </div>
      </div>

      <div class="rb-group rb-group--balanced">
        <div class="rb-group-title">Employee Records</div>
        <div class="rb-group-items">
          @can('report company issued items')
          <a class="rb-tile" href="{{ url('/report/company-issued-items/monitoring') }}">
            <i class="fi-rr-box-open" data-rb-icon="/images/report-icons/report issued item.png"></i><span>Issued Items</span>
          </a>
          @endcan
          @can('transaction employee account charges view')
          <a class="rb-tile" href="{{ route('report.account_charges.index') }}">
            <i class="fi-rr-receipt" data-rb-icon="/images/transaction-icons/account charges.png"></i><span>Account Charges</span>
          </a>
          @endcan
          @can('report retention view')
          <a class="rb-tile" href="{{ route('report.retention.index') }}">
            <i class="fi-rr-piggy-bank" data-rb-icon="/images/ribbon-icons/payroll.png"></i><span>Retention</span>
          </a>
          @endcan
          @can('report cash advance view')
          <a class="rb-tile" href="{{ route('report.cash_advance.index') }}">
            <i class="fi-rr-money-bill-wave" data-rb-icon="/images/transaction-icons/cash advance.png"></i><span>Cash Advance</span>
          </a>
          @endcan
          @can('report company loans view')
          <a class="rb-tile" href="{{ route('report.company_loans.index') }}">
            <i class="fi-rr-hand-holding-usd" data-rb-icon="/images/report-icons/company loans.png"></i><span>Company Loans</span>
          </a>
          @endcan
        </div>
      </div>

      <div class="rb-group rb-group--balanced">
        <div class="rb-group-title">Transaction Tools</div>
        <div class="rb-group-items">
          @can('transother oblideduc')
          <a class="rb-tile" href="{{ url('/transaction/member_obligatory_deduction') }}">
            <i class="fi-rr-shield-check" data-rb-icon="/images/transaction-icons/employee obligatory deduction.png"></i><span>Obligatory Deduction</span>
          </a>
          @endCan
          @can('transother holiday')
          <a class="rb-tile" href="{{ url('/transaction/holiday') }}">
            <i class="fi-rr-calendar-day" data-rb-icon="/images/transaction-icons/holiday.png"></i><span>Holiday</span>
          </a>
          @endCan
          @can('transaction company loans')
          <a class="rb-tile" data-live-notification-category="company_loans" href="{{ route('transaction.loan.index') }}">
            <i class="fi-rr-hand-holding-usd" data-rb-icon="/images/report-icons/company loans.png"></i><span>Company Loans</span>
            @if($backOfficeNotificationState['categories']['company_loans']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="company_loans" aria-label="New Company Loan requests"></span>
            @endif
          </a>
          @endcan
          @canany(['transaction general charge atd file', 'transaction general charge atd cancel', 'transaction general charge setup manage'])
          <a class="rb-tile" data-live-notification-category="general_charge_atd" href="{{ route('transaction.account_charge.index') }}">
            <i class="fi-rr-file-signature" data-rb-icon="/images/transaction-icons/account charge.png"></i><span>Account Charge</span>
            @if($backOfficeNotificationState['categories']['general_charge_atd']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="general_charge_atd" aria-label="Pending Account Charge requests"></span>
            @endif
          </a>
          @endcanany
          @can('transaction government loan manage')
          <a class="rb-tile" data-live-notification-category="government_loan" href="{{ url('/transaction/government-loans') }}">
            <i class="fi-rr-landmark" data-rb-icon="/images/transaction-icons/loan.png"></i><span>Government Loans</span>
            @if($backOfficeNotificationState['categories']['government_loan']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="government_loan" aria-label="New government loan filings"></span>
            @endif
          </a>
          @endcan
          @can('transaction cash advance')
          <a class="rb-tile" data-live-notification-category="cash_advance" href="{{ url('/transaction/cash-advance') }}">
            <i class="fi-rr-money-bill-wave" data-rb-icon="/images/transaction-icons/cash advance.png"></i><span>Cash Advance</span>
            @if($backOfficeNotificationState['categories']['cash_advance']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="cash_advance" aria-label="New cash advance filings"></span>
            @endif
            </a>
          @endcan
          @can('transaction retention requests view')
          <a class="rb-tile" data-live-notification-category="retention_requests" href="{{ route('transaction.retention_requests.index') }}">
            <i class="fi-rr-piggy-bank" data-rb-icon="/images/ribbon-icons/payroll.png"></i><span>Retention Requests</span>
            @if($backOfficeNotificationState['categories']['retention_requests']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="retention_requests" aria-label="New retention requests"></span>
            @endif
          </a>
          @endcan
          @can('transaction retention withdrawals')
          <a class="rb-tile" data-live-notification-category="retention_withdrawals" href="{{ route('transaction.retention_withdrawals.index') }}">
            <i class="fi-rr-hand-holding-usd" data-rb-icon="/images/transaction-icons/employee obligatory deduction.png"></i><span>Retention Withdrawal Requests</span>
            @if($backOfficeNotificationState['categories']['retention_withdrawals']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="retention_withdrawals" aria-label="New retention withdrawal requests"></span>
            @endif
          </a>
          @endcan
        </div>
      </div>

    </section>

    <section class="rb-page {{ $activeRibbon === 'transactions' ? 'is-active' : '' }}" data-ribbon-page="transactions">

      <div class="rb-group rb-group--hero">
        <div class="rb-group-title">Employee</div>
        <div class="rb-group-items">
          @can('view employee salary')
          <a class="rb-tile rb-tile--hero" href="{{ url('/transaction/employee/salary') }}">
            <i class="fi-rr-money-bills" data-rb-icon="/images/transaction-icons/employee salary.png"></i><span>Salary</span>
          </a>
          @endcan
          @can('view adjustment benefit')
          <a class="rb-tile" href="{{ url('/transaction/employee/adjustment_benefits') }}">
            <i class="fi-rr-settings" data-rb-icon="/images/transaction-icons/adjustment benefit.png"></i><span>Adjustment Benefits</span>
          </a>
          @endcan
          @can('view adjustment deduction')
          <a class="rb-tile" href="{{ url('/transaction/employee/adjustment_deductions') }}">
            <i class="fi-rr-badge-percent" data-rb-icon="/images/transaction-icons/adjustment deduction.png"></i><span>Adjustment Deduction</span>
          </a>
          @endcan
          @can('view employee benefits')
          <a class="rb-tile" href="{{ url('/transaction/employee/benefits') }}">
            <i class="fi-rr-gift" data-rb-icon="/images/transaction-icons/employee-benefit.png"></i><span>Benefits</span>
          </a>
          @endcan
          @can('view dtr schedule')
          <a class="rb-tile" href="{{ url('/transaction/employee/dtr-schedule') }}">
            <i class="fi-rr-calendar-clock" data-rb-icon="/images/transaction-icons/employee dtr schedule.png"></i><span>DTR Schedule</span>
          </a>
          @endcan
          @can('view leave credit')
          <a class="rb-tile" href="{{ url('/transaction/employee/leave_credit') }}">
            <i class="fi-rr-calendar-lines" data-rb-icon="/images/transaction-icons/employee leave credit.png"></i><span>Leave Credit</span>
          </a>
          @endcan
          @can('view obligatory deduction')
          <a class="rb-tile" href="{{ url('/transaction/employee/obligatory_deduction') }}">
            <i class="fi-rr-shield-check" data-rb-icon="/images/transaction-icons/employee obligatory deduction.png"></i><span>Obligatory Deduction</span>
          </a>
          @endcan
          @can('transaction company issued items')
          <a class="rb-tile" href="{{ url('/transaction/company-issued-items') }}">
            <i class="fi-rr-box-open" data-rb-icon="/images/transaction-icons/transaction issue items.png"></i><span>Issued Items</span>
          </a>
          @endcan
          @can('view per employee deduction')
          <a class="rb-tile" href="{{ url('/transaction/employee/per_employee_deduction') }}">
            <i class="fi-rr-user-add" data-rb-icon="/images/transaction-icons/employee obligatory deduction.png"></i><span>Per Employee Deduction</span>
          </a>
          @endcan
          @can('view employee resign')
          <a class="rb-tile" href="{{ url('/transaction/employee/resign') }}">
            <i class="fi-rr-user" data-rb-icon="/images/transaction-icons/employee resign.png"></i><span>Resign</span>
          </a>
          @endcan
        </div>
      </div>

      <div class="rb-group rb-group--hero">
        <div class="rb-group-title">Schedule</div>
        <div class="rb-group-items">
          @can('transched dtrmonthsched')
          <a class="rb-tile" href="{{ url('/transaction/schedule/dtr_monthly_schedule') }}">
            <i class="fi-rr-calendar-lines" data-rb-icon="/images/transaction-icons/monthly schedule.png"></i><span>Monthly Schedule</span>
          </a>
          @endCan

          @can('transaction schedule of benefits view')
          <a class="rb-tile" href="{{ url('/transaction/schedule/schedule_of_benefits') }}">
            <i class="fi-rr-document" data-rb-icon="/images/transaction-icons/benefit schedule.png"></i><span>Benefits Schedule</span>
          </a>
          @endCan

          @can('transched deducsched')
          <a class="rb-tile" href="{{ url('/transaction/schedule/schedule_of_deductions') }}">
            <i class="fi-rr-document" data-rb-icon="/images/transaction-icons/deduction schedule.png"></i><span>Deductions Schedule</span>
          </a>
          @endCan
        </div>
      </div>

      <div class="rb-group rb-group--hero">
        <div class="rb-group-title">Daily Time Record</div>
        <div class="rb-group-items">
          @can('transdtr dtrrecord')
          <a class="rb-tile rb-tile--hero" href="{{ url('/transaction/daily_time_record/dtr_record') }}">
            <i class="fi-rr-time-past" data-rb-icon="/images/transaction-icons/dtr record.png"></i><span>DTR Record</span>
          </a>
          @endcan
          @can('transdtr monitoring view')
          <a class="rb-tile" href="{{ url('/transaction/daily_time_record/monitoring') }}">
            <i class="fi-rr-chart-line-up"></i><span>Monitoring</span>
          </a>
          @endcan
          @can('transact late record view')
          <a class="rb-tile" href="{{ url('/transaction/daily_time_record/late_record') }}">
            <i class="fi-rr-alarm-clock" data-rb-icon="/images/transaction-icons/late record.png"></i><span>Late Record</span>
          </a>
          @endcan
          @can('transact overtime record view')
          <a class="rb-tile" href="{{ url('/transaction/daily_time_record/overtime_record') }}">
            <i class="fi-rr-time-check" data-rb-icon="/images/transaction-icons/overtime.png"></i><span>Overtime</span>
          </a>
          @endcan
        </div>
      </div>

      <div class="rb-group rb-group--hero">
        <div class="rb-group-title">DTR Filing</div>
        <div class="rb-group-items">
          @can('transact dtr adjustment view')
          <a class="rb-tile rb-tile--hero" href="{{ url('/transaction/dtr_filling/dtr_adjustment') }}">
            <i class="fi-rr-settings" data-rb-icon="/images/transaction-icons/dtr adjustment.png"></i><span>DTR Adjustment</span>
          </a>
          @endcan
          @can('transaction leave')
          <a class="rb-tile" data-live-notification-category="leave" href="{{ url('/transaction/dtr_filling/leave') }}">
            <i class="fi-rr-calendar-lines" data-rb-icon="/images/transaction-icons/leave.png"></i><span>Leave</span>
            @if($backOfficeNotificationState['categories']['leave']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="leave" aria-label="Pending HR leave approvals"></span>
            @endif
          </a>
          @endcan
          @can('transaction official business')
          <a class="rb-tile" data-live-notification-category="official_business" href="{{ url('/transaction/dtr_filling/ob_time') }}">
            <i class="fi-rr-briefcase" data-rb-icon="/images/transaction-icons/official business time.png"></i><span>OB Time</span>
            @if($backOfficeNotificationState['categories']['official_business']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="official_business" aria-label="New official business filings"></span>
            @endif
          </a>
          @endcan
          @can('transaction overtime claim')
          <a class="rb-tile" data-live-notification-category="overtime_claim" href="{{ url('/transaction/dtr_filling/overtime_claim') }}">
            <i class="fi-rr-time-check" data-rb-icon="/images/transaction-icons/overtime claim.png"></i><span>Overtime Claim</span>
            @if($backOfficeNotificationState['categories']['overtime_claim']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="overtime_claim" aria-label="Pending HR overtime claim approvals"></span>
            @endif
          </a>
          @endcan
          @can('view overtime request transaction')
          <a class="rb-tile" data-live-notification-category="overtime_request" href="{{ url('/transaction/dtr_filling/overtime_request') }}">
            <i class="fi-rr-badge-check" data-rb-icon="/images/transaction-icons/overtime.png"></i><span>Overtime Request</span>
            @if($backOfficeNotificationState['categories']['overtime_request']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="overtime_request" aria-label="Pending HR overtime request approvals"></span>
            @endif
          </a>
          @endcan
          @can('transaction travel order')
          <a class="rb-tile" data-live-notification-category="travel_order" href="{{ url('/transaction/dtr_filling/travel_order') }}">
            <i class="fi-rr-globe" data-rb-icon="/images/transaction-icons/travel order.png"></i><span>Travel Order</span>
            @if($backOfficeNotificationState['categories']['travel_order']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="travel_order" aria-label="New travel order filings"></span>
            @endif
          </a>
          @endcan
          @can('transaction travel pass view')<a class="rb-tile" data-live-notification-category="travel_pass" href="{{ url('/transaction/dtr_filling/travel_pass') }}">
            <i class="fi-rr-truck-side" data-rb-icon="/images/transaction-icons/travel order.png"></i><span>Travel Pass</span>
            @if($backOfficeNotificationState['categories']['travel_pass']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="travel_pass" aria-label="New travel pass filings"></span>
            @endif
          </a>@endcan
          @can('transaction service charge filing view')
          <a class="rb-tile" data-live-notification-category="service_charge" href="{{ route('transaction.dtr_filling.service_charge.index') }}">
            <i class="fi-rr-money-bill-wave" data-rb-icon="/images/transaction-icons/cash advance.png"></i><span>Service Charge</span>
            @if($backOfficeNotificationState['categories']['service_charge']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="service_charge" aria-label="New service charge filings"></span>
            @endif
          </a>
          @endcan
        </div>
      </div>

      <div class="rb-group rb-group--hero">
        <div class="rb-group-title">Payroll</div>
        <div class="rb-group-items">
          @can('transaction payroll salary')
          <a class="rb-tile rb-tile--hero" href="{{ url('/transaction/payroll/salary') }}">
            <i class="fi-rr-wallet" data-rb-icon="/images/transaction-icons/payroll salary.png"></i><span>Salary</span>
          </a>
          @endcan
          @can('view payroll sheet')
          <a class="rb-tile" href="{{ url('/transaction/payroll/payroll_sheet') }}">
            <i class="fi-rr-document"></i><span>Payroll Sheet</span>
          </a>
          @endcan
          @can('view payroll other benefits')
          <a class="rb-tile" href="{{ url('/transaction/payroll/other_benefits') }}">
            <i class="fi-rr-gift" data-rb-icon="/images/transaction-icons/other benefits.png"></i><span>Other Benefits</span>
          </a>
          @endcan
        </div>
      </div>

    </section>

    <section class="rb-page {{ $activeRibbon === 'setup' ? 'is-active' : '' }}" data-ribbon-page="setup">
      @php($coreSetupHasSalaryGrade = auth()->user()?->can('view salarygrade') ?? false)
      <div class="rb-group {{ $coreSetupHasSalaryGrade ? 'rb-group--hero' : 'rb-group--balanced' }}">
        <div class="rb-group-title">Core Setup</div>
        <div class="rb-group-items">
          @can('view salarygrade')
          <a class="rb-tile {{ $coreSetupHasSalaryGrade ? 'rb-tile--hero' : '' }}" href="{{ url('/setup/salarygrade') }}">
            <i class="fi-rr-chart-histogram" data-rb-icon="/images/ribbon-icons/payroll.png"></i><span>Salary Grade</span>
          </a>
          @endCan
          @can('view attendance')
          <a class="rb-tile" href="{{ url('/setup/attendance') }}">
            <i class="fi-rr-calendar-day" data-rb-icon="/images/setup-icon/attendance.png"></i><span>Attendance</span>
          </a>
          @endCan
          @can('view benefit')
          <a class="rb-tile" href="{{ url('/setup/benefits') }}">
            <i class="fi-rr-gift" data-rb-icon="/images/setup-icon/benefit.png"></i><span>Benefits</span>
          </a>
          @endCan
          @can('view deduction')
          <a class="rb-tile" href="{{ url('setup/deduction') }}">
            <i class="fi-rr-badge-percent" data-rb-icon="/images/setup-icon/deduction.png"></i><span>Deduction</span>
          </a>
          @endCan
          @can('view company issued items')
          <a class="rb-tile" href="{{ url('setup/company-issued-items') }}">
            <i class="fi-rr-box-open" data-rb-icon="/images/setup-icon/setup issued item.png"></i><span>Company Issued Items</span>
          </a>
          @endcan
          @can('view memos')
          <a class="rb-tile" href="{{ url('setup/memos') }}">
            <i class="fi-rr-clipboard-list" data-rb-icon="/images/setup-icon/memo.png"></i><span>Memos</span>
          </a>
          @endcan
          @can('view announcements')
          <a class="rb-tile" href="{{ url('setup/announcements') }}">
            <i class="fi-rr-comment-alt" data-rb-icon="/images/setup-icon/announcement.png"></i><span>Announcements</span>
          </a>
          @endcan
          @canany(['view leave credit policies', 'assign leave credit policy', 'initialize leave credits', 'adjust leave credits'])
          <a class="rb-tile" href="{{ auth()->user()?->can('view leave credit policies')
            ? route('setup.leave-credit-policies.index')
            : (auth()->user()?->can('assign leave credit policy')
              ? route('setup.leave-credit-policy-overrides.index')
              : (auth()->user()?->can('initialize leave credits')
                ? route('setup.leave-credit-year-initialization.index')
                : route('setup.leave-credit-adjustments.index'))) }}">
            <i class="fi-rr-calendar-day" data-rb-icon="/images/setup-icon/leave credit.png"></i><span>Leave Credit</span>
          </a>
          @endcanany
          @can('view events')
          <a class="rb-tile" href="{{ route('setup.events.index') }}">
            <i class="fi-rr-calendar" data-rb-icon="/images/setup-icon/events.png"></i><span>Events</span>
          </a>
          @endcan
        </div>
      </div>

      @canany(['view branch', 'view department', 'view position', 'view approver setup', 'view account'])
      <div class="rb-group rb-group--hero">
        <div class="rb-group-title">Organization</div>
        <div class="rb-group-items">
          @can('view branch')
          <a class="rb-tile rb-tile--hero" href="{{ url('/setup/branch') }}">
            <i class="fi-rr-building" data-rb-icon="/images/setup-icon/branch.png"></i><span>Branch</span>
          </a>
          @endCan
          @can('view department')
          <a class="rb-tile" href="{{ url('setup/department') }}">
            <i class="fi-rr-building" data-rb-icon="/images/setup-icon/department.png"></i><span>Department</span>
          </a>
          @endCan
          @can('view account')
          <a class="rb-tile" href="{{ route('setup.account.index') }}">
            <i class="fi-rr-layer-group" data-rb-icon="/images/setup-icon/account.png"></i><span>Account</span>
          </a>
          @endCan
          @can('view position')
          <a class="rb-tile" href="{{ url('setup/positions') }}">
            <i class="fi-rr-briefcase" data-rb-icon="/images/setup-icon/position.png"></i><span>Position</span>
          </a>
          @endCan
          @can('view approver setup')
          <a class="rb-tile" href="{{ url('setup/approver-setup') }}">
            <i class="fi-rr-user-check" data-rb-icon="/images/setup-icon/approved.png"></i><span>Approver Setup</span>
          </a>
          @endCan
        </div>
      </div>
      @endcanany

      @canany(['view employee', 'view roles', 'view users'])
      <div class="rb-group rb-group--hero">
        <div class="rb-group-title">People & Access</div>
        <div class="rb-group-items">
          @can('view employee')
          <a class="rb-tile rb-tile--hero" href="{{ url('setup/employee') }}">
            <i class="fi-rr-user" data-rb-icon="/images/setup-icon/employeeinformation.png"></i><span>Employee Info</span>
          </a>
          @endCan
          @can('view roles')
          <a class="rb-tile" href="{{ url('setup/userLevel') }}">
            <i class="fi-rr-shield-check" data-rb-icon="/images/setup-icon/userlevel.png"></i><span>User Level</span>
          </a>
          @endCan
          @can('view users')
          <a class="rb-tile" href="{{ url('setup/username') }}">
            <i class="fi-rr-user" data-rb-icon="/images/setup-icon/username.png"></i><span>Username</span>
          </a>
          @endCan
        </div>
      </div>
      @endcanany
    </section>
    @endif

    @if($isEmployeeContext)
    @if($isEmployeeContext)
    <section class="rb-page {{ $activeRibbon === 'filling' ? 'is-active' : '' }}" data-ribbon-page="filling">
      <div class="rb-group rb-group--hero">
        <div class="rb-group-title">Leave</div>
        <div class="rb-group-items">
          @can('view employee leave')
          <a class="rb-tile rb-tile--hero" data-live-notification-category="filing_leave" href="{{ url('/employee_page/filling/leave') }}">
            <i class="fi-rr-calendar-day" data-rb-icon="/images/transaction-icons/leave.png"></i><span>Leave</span>
            @if($employeeFilingNotificationState['categories']['filing_leave']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="filing_leave" aria-label="Updated leave filing status"></span>
            @endif
          </a>
          @endcan
          @can('employee travel pass filing')<a class="rb-tile" data-live-notification-category="filing_travel_pass" href="{{ route('employee_page.filling.travel_pass.index') }}">
            <i class="fi-rr-plane" data-rb-icon="/images/transaction-icons/travel order.png"></i><span>Travel Pass</span>
            @if($employeeFilingNotificationState['categories']['filing_travel_pass']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="filing_travel_pass" aria-label="Updated travel pass filing status"></span>
            @endif
          </a>@endcan
          @can('view employee official business')
          <a class="rb-tile" data-live-notification-category="filing_official_business" href="{{ url('/employee_page/filling/official_business/index') }}">
            <i class="fi-rr-briefcase" data-rb-icon="/images/transaction-icons/official business time.png"></i><span>Official Business</span>
            @if($employeeFilingNotificationState['categories']['filing_official_business']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="filing_official_business" aria-label="Updated official business filing status"></span>
            @endif
          </a>
          @endcan
        </div>
      </div>

      <div class="rb-group rb-group--balanced">
        <div class="rb-group-title">Overtime</div>
        <div class="rb-group-items">
          @can('view employee overtime request')
          <a class="rb-tile" data-live-notification-category="filing_overtime_request" href="{{ url('/employee_page/filling/overtime_request/index') }}">
            <i class="fi-rr-time-past" data-rb-icon="/images/transaction-icons/overtime.png"></i><span>Overtime Request</span>
            @if($employeeFilingNotificationState['categories']['filing_overtime_request']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="filing_overtime_request" aria-label="Updated overtime request status"></span>
            @endif
          </a>
          @endcan
          @can('view employee overtime claim')
          <a class="rb-tile" data-live-notification-category="filing_overtime_claim" href="{{ url('/employee_page/filling/overtime_claim') }}">
            <i class="fi-rr-money-bills" data-rb-icon="/images/transaction-icons/overtime claim.png"></i><span>Overtime Claim</span>
            @if($employeeFilingNotificationState['categories']['filing_overtime_claim']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="filing_overtime_claim" aria-label="Updated overtime claim status"></span>
            @endif
          </a>
          @endcan
        </div>
      </div>

      <div class="rb-group rb-group--balanced">
        <div class="rb-group-title">Others</div>
        <div class="rb-group-items">
          @can('view employee cash advance')
          <a class="rb-tile" data-live-notification-category="filing_cash_advance" href="{{ url('/employee_page/filling/cash_advance') }}">
            <i class="fi-rr-money-bill-wave" data-rb-icon="/images/transaction-icons/cash advance.png"></i><span>Cash Advance</span>
            @if($employeeFilingNotificationState['categories']['filing_cash_advance']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="filing_cash_advance" aria-label="Updated cash advance status"></span>
            @endif
          </a>
          @endcan
          @can('view employee company loans')
          <a class="rb-tile" data-live-notification-category="filing_company_loan" href="{{ route('employee_page.filling.company_loans.index') }}">
            <i class="fi-rr-hand-holding-usd" data-rb-icon="/images/report-icons/company loans.png"></i><span>Company Loans</span>
            @if($employeeFilingNotificationState['categories']['filing_company_loan']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="filing_company_loan" aria-label="Updated Company Loan request status"></span>
            @endif
          </a>
          @endcan
          @can('employee retention filing')
          <a class="rb-tile" data-live-notification-category="filing_retention" href="{{ route('employee_page.filling.retention.index') }}">
            <i class="fi-rr-piggy-bank" data-rb-icon="/images/ribbon-icons/payroll.png"></i><span>Retention Filing</span>
            @if($employeeFilingNotificationState['categories']['filing_retention']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="filing_retention" aria-label="Updated retention filing status"></span>
            @endif
          </a>
          @endcan
          @canany(['employee government loan filing', 'employee government loan view'])
          <a class="rb-tile" data-live-notification-category="filing_government_loan" href="{{ route('employee_page.filling.government_loans.index') }}">
            <i class="fi-rr-landmark" data-rb-icon="/images/transaction-icons/loan.png"></i><span>Government Loan</span>
            @if($employeeFilingNotificationState['categories']['filing_government_loan']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="filing_government_loan" aria-label="Updated government loan status"></span>
            @endif
          </a>
          @endcanany
          @can('employee retention withdrawal filing')
          <a class="rb-tile" data-live-notification-category="filing_retention_withdrawal" href="{{ route('employee_page.filling.retention_withdrawal.index') }}">
            <i class="fi-rr-hand-holding-usd" data-rb-icon="/images/transaction-icons/retention withdrawal.png"></i><span>Retention Withdrawal</span>
            @if($employeeFilingNotificationState['categories']['filing_retention_withdrawal']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="filing_retention_withdrawal" aria-label="Updated retention withdrawal status"></span>
            @endif
          </a>
          @endcan
          @can('employee service charge filing view')
          <a class="rb-tile" data-live-notification-category="filing_service_charge" href="{{ route('employee_page.filling.service_charge.index') }}">
            <i class="fi-rr-money-bill-wave" data-rb-icon="/images/transaction-icons/service charge.png"></i><span>Service Charge Filing</span>
            @if($employeeFilingNotificationState['categories']['filing_service_charge']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="filing_service_charge" aria-label="Updated service charge filing status"></span>
            @endif
          </a>
          @endcan
        </div>
      </div>
    </section>
    @endif

    <section class="rb-page {{ $activeRibbon === 'approval' ? 'is-active' : '' }}" data-ribbon-page="approval">
      <div class="rb-group rb-group--hero">
        <div class="rb-group-title">Leave</div>
        <div class="rb-group-items">
          @can('employee approval leave')
          <a class="rb-tile rb-tile--hero" data-live-notification-category="leave" href="{{ route('employee_page.approval.leave.index') }}">
            <i class="fi-rr-calendar-day" data-rb-icon="/images/transaction-icons/leave.png"></i><span>Leave</span>
            @if(($employeeApprovalCounts['leave'] ?? 0) > 0)
              <span class="rb-tile-dot" data-notification-dot-category="leave" aria-label="Pending leave approvals"></span>
            @endif
          </a>
          @endcan
          @can('employee travel pass approvals view')
          <a class="rb-tile" data-live-notification-category="travel_pass" href="{{ route('employee_page.approval.travel_pass.index') }}">
            <i class="fi-rr-globe" data-rb-icon="/images/transaction-icons/travel order.png"></i><span>Travel Pass</span>
            @if(($employeeApprovalCounts['travel_pass'] ?? 0) > 0)
              <span class="rb-tile-dot" data-notification-dot-category="travel_pass" aria-label="Pending travel pass approvals"></span>
            @endif
          </a>
          @endcan
          @can('employee approval travel order')
          <a class="rb-tile" data-live-notification-category="travel_order" href="{{ route('employee_page.approval.travel_order.index') }}">
            <i class="fi-rr-plane" data-rb-icon="/images/transaction-icons/travel order.png"></i><span>Travel Order</span>
            @if(($employeeApprovalCounts['travel_order'] ?? 0) > 0)
              <span class="rb-tile-dot" data-notification-dot-category="travel_order" aria-label="Pending travel order approvals"></span>
            @endif
          </a>
          @endcan
          @can('employee approval official business')
          <a class="rb-tile" data-live-notification-category="official_business" href="{{ route('employee_page.approval.official_business.index') }}">
            <i class="fi-rr-briefcase" data-rb-icon="/images/transaction-icons/official business time.png"></i><span>Official Business</span>
            @if(($employeeApprovalCounts['official_business'] ?? 0) > 0)
              <span class="rb-tile-dot" data-notification-dot-category="official_business" aria-label="Pending official business approvals"></span>
            @endif
          </a>
          @endcan
        </div>
      </div>

      <div class="rb-group rb-group--balanced">
        <div class="rb-group-title">Overtime</div>
        <div class="rb-group-items">
          @can('employee approval overtime request')
          <a class="rb-tile" data-live-notification-category="overtime_request" href="{{ route('employee_page.approval.overtime_request.index') }}">
            <i class="fi-rr-time-past" data-rb-icon="/images/transaction-icons/overtime.png"></i><span>Overtime Request</span>
            @if(($employeeApprovalCounts['overtime_request'] ?? 0) > 0)
              <span class="rb-tile-dot" data-notification-dot-category="overtime_request" aria-label="Pending overtime request approvals"></span>
            @endif
          </a>
          @endcan
          @can('employee approval overtime claim')
          <a class="rb-tile" data-live-notification-category="overtime_claim" href="{{ route('employee_page.approval.overtime_claim.index') }}">
            <i class="fi-rr-money-bills" data-rb-icon="/images/transaction-icons/overtime claim.png"></i><span>Overtime Claim</span>
            @if(($employeeApprovalCounts['overtime_claim'] ?? 0) > 0)
              <span class="rb-tile-dot" data-notification-dot-category="overtime_claim" aria-label="Pending overtime claim approvals"></span>
            @endif
          </a>
          @endcan
        </div>
      </div>

      <div class="rb-group rb-group--balanced">
        <div class="rb-group-title">Others</div>
        <div class="rb-group-items">
          @can('operations manager retention approvals view')
          <a class="rb-tile" data-live-notification-category="employee_retention_requests" href="{{ route('employee_page.approval.retention_requests.index') }}">
            <i class="fi-rr-user-check" data-rb-icon="/images/transaction-icons/employee obligatory deduction.png"></i><span>Employee Retention Requests</span>
            @if(($employeeApprovalCounts['employee_retention_requests'] ?? 0) > 0)
              <span class="rb-tile-dot" data-notification-dot-category="employee_retention_requests" aria-label="Pending employee retention requests"></span>
            @endif
          </a>
          @endcan
          @can('employee general charge approvals view')
          <a class="rb-tile" data-live-notification-category="general_charge_requests" href="{{ route('employee_page.approval.account_charge_requests.index') }}">
            <i class="fi-rr-file-invoice-dollar" data-rb-icon="/images/transaction-icons/account charge.png"></i><span>Account Charge Approvals</span>
            @if(($employeeApprovalCounts['general_charge_requests'] ?? 0) > 0)
              <span class="rb-tile-dot" data-notification-dot-category="general_charge_requests" aria-label="Pending Account Charge approvals"></span>
            @endif
          </a>
          @endcan
          @can('operations manager retention withdrawal approvals view')
          <a class="rb-tile" data-live-notification-category="retention_withdrawal_requests" href="{{ route('employee_page.approval.retention_withdrawals.index') }}">
            <i class="fi-rr-hand-holding-usd" data-rb-icon="/images/transaction-icons/retention withdrawal.png"></i><span>Retention Withdrawals</span>
            @if(($employeeApprovalCounts['retention_withdrawal_requests'] ?? 0) > 0)
              <span class="rb-tile-dot" data-notification-dot-category="retention_withdrawal_requests" aria-label="Pending retention withdrawal requests"></span>
            @endif
          </a>
          @endcan
          @can('operations manager cash advance approvals view')
          <a class="rb-tile" data-live-notification-category="cash_advance_requests" href="{{ route('employee_page.approval.cash_advance_requests.index') }}">
            <i class="fi-rr-hand-holding-usd" data-rb-icon="/images/transaction-icons/cash advance.png"></i><span>Cash Advance Request</span>
            @if(($employeeApprovalCounts['cash_advance_requests'] ?? 0) > 0)
              <span class="rb-tile-dot" data-notification-dot-category="cash_advance_requests" aria-label="Pending cash advance requests"></span>
            @endif
          </a>
          @endcan
          @can('employee company loan approvals view')
          <a class="rb-tile" data-live-notification-category="company_loan_requests" href="{{ route('employee_page.approval.company_loans.index') }}">
            <i class="fi-rr-hand-holding-usd" data-rb-icon="/images/report-icons/company loans.png"></i><span>Company Loan Request</span>
            @if(($employeeApprovalCounts['company_loan_requests'] ?? 0) > 0)
              <span class="rb-tile-dot" data-notification-dot-category="company_loan_requests" aria-label="Pending Company Loan requests"></span>
            @endif
          </a>
          @endcan
          {{-- Government Loan Requests approval tile retained for future workflow restoration.
          @can('employee government loan approvals view')
          <a class="rb-tile" data-live-notification-category="government_loan_requests" href="{{ route('employee_page.approval.government_loans.index') }}">
            <i class="fi-rr-landmark" data-rb-icon="/images/transaction-icons/loan.png"></i><span>Government Loan Requests</span>
            @if(($employeeApprovalCounts['government_loan_requests'] ?? 0) > 0)
              <span class="rb-tile-dot" data-notification-dot-category="government_loan_requests" aria-label="Pending Government Loan requests"></span>
            @endif
          </a>
          @endcan
          --}}
          @can('employee service charge approval view')
          <a class="rb-tile" data-live-notification-category="service_charge" href="{{ route('employee_page.approval.service_charge.index') }}">
            <i class="fi-rr-money-bill-wave" data-rb-icon="/images/transaction-icons/service charge.png"></i><span>Service Charge</span>
            @if(($employeeApprovalCounts['service_charge'] ?? 0) > 0)
              <span class="rb-tile-dot" data-notification-dot-category="service_charge" aria-label="Pending service charge approvals"></span>
            @endif
          </a>
          @endcan
        </div>
      </div>
    </section>

    @if($isEmployeeContext)
    <section class="rb-page {{ $activeRibbon === 'employee-others' ? 'is-active' : '' }}" data-ribbon-page="employee-others">
      <div class="rb-group rb-group--hero">
        <div class="rb-group-title">Others</div>
        <div class="rb-group-items">
          @can('view employee announcements')
          <a class="rb-tile rb-tile--hero rb-tile--hero-wide" data-live-notification-category="announcements" href="{{ route('employee_page.announcements.index') }}">
            <i class="fi-rr-comment-alt" data-rb-icon="/images/setup-icon/announcement.png"></i><span>Announcements</span>
            @if($employeeAnnouncementHasUnseen)
              <span class="rb-tile-dot" data-notification-dot-category="announcements" aria-label="Unread announcements"></span>
            @endif
          </a>
          @endcan
          @can('view employee memos')
          <a class="rb-tile" data-live-notification-category="memos" href="{{ route('employee_page.memos.index') }}">
            <i class="fi-rr-clipboard-list" data-rb-icon="/images/setup-icon/memo.png"></i><span>Memos</span>
            @if($employeeMemoHasUnread)
              <span class="rb-tile-dot" data-notification-dot-category="memos" aria-label="Unread memos"></span>
            @endif
          </a>
          @endcan
          @can('view employee payables')
          <a class="rb-tile" href="{{ route('employee_page.payables.index') }}">
            <i class="fi-rr-receipt" data-rb-icon="/images/transaction-icons/employee obligatory deduction.png"></i><span>Payables</span>
          </a>
          @endcan
          @can('view employee retention')
          <a class="rb-tile" href="{{ route('employee_page.retention.index') }}">
            <i class="fi-rr-piggy-bank" data-rb-icon="/images/ribbon-icons/payroll.png"></i><span>Retention</span>
          </a>
          @endcan
          <a class="rb-tile" data-live-notification-category="atd_authorization" href="{{ route('employee_page.retention_approvals.index') }}">
            <i class="fi-rr-file-signature" data-rb-icon="/images/ribbon-icons/payroll.png"></i><span>Authorization to Deduct</span>
            @if($employeeOtherNotificationState['categories']['atd_authorization']['has_unread'] ?? false)
              <span class="rb-tile-dot" data-notification-dot-category="atd_authorization" aria-label="Pending Authorization to Deduct requests"></span>
            @endif
          </a>
          @can('employee government loan view')
          <a class="rb-tile" href="{{ route('employee_page.filling.government_loans.index') }}">
            <i class="fi-rr-landmark" data-rb-icon="/images/transaction-icons/loan.png"></i><span>Government Loans</span>
          </a>
          @endcan
          @can('view employee issued items')
          <a class="rb-tile" href="{{ route('employee_page.employee_issued_items.index') }}">
            <i class="fi-rr-box-open" data-rb-icon="/images/transaction-icons/transaction issue items.png"></i><span>Issued Items</span>
          </a>
          @endcan
          @can('employee payslip.view')
          <a class="rb-tile" href="{{ route('employee_page.employee_pay_slip.index') }}">
            <i class="fi-rr-file-invoice-dollar" data-rb-icon="/images/report-icons/payslip.png"></i><span>PaySlip</span>
          </a>
          @endcan
          @can('employee_page.mydtr.view')
          <a class="rb-tile" href="{{ route('employee_page.employee_mydtr.index') }}">
            <i class="fi-rr-calendar-clock" data-rb-icon="/images/transaction-icons/dtr record.png"></i><span>MyDTR</span>
          </a>
          @endcan
        </div>
      </div>
    </section>
    @endif
    @endif
  </div>
</div>
