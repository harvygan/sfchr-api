@php
    $path = request()->path();

    $activeRibbon =
        str_starts_with($path, 'setup') ? 'setup' :
        (str_starts_with($path, 'report') ? 'reports' :
        (str_starts_with($path, 'transaction') ? 'transactions' :
        (str_starts_with($path, 'employee_page/dashboard') ? 'employee-dashboard' :
        (str_starts_with($path, 'employee_page/filling') ? 'filling' :
        (str_starts_with($path, 'employee_page/approval') ? 'approval' :
        'setup')))));
@endphp

<div class="rb-ribbon">

    <div class="rb-pages">
  {{-- REPORTS --}}
  @unlessrole('employee')
  <section class="rb-page {{ $activeRibbon === 'reports' ? 'is-active' : '' }}" data-ribbon-page="reports">

    <div class="rb-group">
      <div class="rb-group-title">Other</div>
      <div class="rb-group-items">
        <a class="rb-tile" href="{{ url('/report/payroll') }}">
          <i class="bi bi-receipt"></i><span>Payroll</span>
        </a>
        <a class="rb-tile" href="{{ url('/report/payslip') }}">
          <i class="bi bi-file-earmark-text"></i><span>Payslip</span>
        </a>
        @can('report activity logs view')
        <a class="rb-tile" href="{{ url('/report/activitylogs') }}">
          <i class="bi bi-journal-text"></i><span>Activity Logs</span>
        </a>
        @endcan
      </div>
    </div>

    <div class="rb-group">
      <div class="rb-group-title">Contribution</div>
      <div class="rb-group-items">
        <a class="rb-tile" href="{{ url('/report/contribution') }}">
          <i class="bi bi-people"></i><span>Contribution</span>
        </a>
        <a class="rb-tile" href="{{ url('/report/contribution/summary') }}">
          <i class="bi bi-clipboard-data"></i><span>Summary</span>
        </a>
      </div>
    </div>

    <div class="rb-group">
      <div class="rb-group-title">DTR Post</div>
      <div class="rb-group-items">
        <a class="rb-tile" href="{{ url('/report/DTRPost/DeductionSalary') }}">
          <i class="bi bi-cash-coin"></i><span>Deduction Salary</span>
        </a>
        <a class="rb-tile" href="{{ url('/report/DTRPost/LeaveCredit') }}">
          <i class="bi bi-journal-check"></i><span>Leave Credit</span>
        </a>
        <a class="rb-tile" href="{{ url('/report/DTRPost/OvertimeSalary') }}">
          <i class="bi bi-clock-history"></i><span>Overtime Salary</span>
        </a>
        <a class="rb-tile" href="{{ url('/report/DTRPost/DTRLateSummary') }}">
          <i class="bi bi-clock"></i><span>DTR Late Summary</span>
        </a>
      </div>
    </div>

    <div class="rb-group">
      <div class="rb-group-title">DTR Filling</div>
      <div class="rb-group-items">
        <a class="rb-tile" href="{{ url('/report/DTRFilling/leave') }}">
          <i class="bi bi-calendar2-check"></i><span>Leave</span>
        </a>
        <a class="rb-tile" href="{{ url('/report/DTRFilling/OfficialBusiness') }}">
          <i class="bi bi-briefcase"></i><span>Official Business</span>
        </a>
        <a class="rb-tile" href="{{ url('/report/DTRFilling/OverTimeClaim') }}">
          <i class="bi bi-alarm"></i><span>Overtime Claim</span>
        </a>
        <a class="rb-tile" href="{{ url('/report/DTRFilling/OverTimeRequest') }}">
          <i class="bi bi-send-check"></i><span>Overtime Request</span>
        </a>
        <a class="rb-tile" href="{{ url('/report/DTRFilling/TravelOrder') }}">
          <i class="bi bi-car-front"></i><span>Travel Order</span>
        </a>
      </div>
    </div>

    <div class="rb-group">
      <div class="rb-group-title">Employee</div>
      <div class="rb-group-items">
        <a class="rb-tile" href="{{ url('/report/employee/BirthdayOfTheMonth') }}">
          <i class="bi bi-cake2"></i><span>Birthday Of The Month</span>
        </a>
        <a class="rb-tile" href="{{ url('/report/employee/DeductionLeave') }}">
          <i class="bi bi-file-minus"></i><span>Deduction Leave</span>
        </a>
        <a class="rb-tile" href="{{ url('/report/employee/information') }}">
          <i class="bi bi-info-circle"></i><span>Information</span>
        </a>
      </div>
    </div>

    <div class="rb-group">
      <div class="rb-group-title">Leave Credit</div>
      <div class="rb-group-items">
        <a class="rb-tile" href="{{ url('/report/LeaveCredit/individual') }}">
          <i class="bi bi-person"></i><span>Individual</span>
        </a>
        <a class="rb-tile" href="{{ url('/report/LeaveCredit/monitoring') }}">
          <i class="bi bi-graph-up"></i><span>Monitoring</span>
        </a>
        <a class="rb-tile" href="{{ url('/report/LeaveCredit/monthly') }}">
          <i class="bi bi-calendar-month"></i><span>Monthly</span>
        </a>
        <a class="rb-tile" href="{{ url('/report/LeaveCredit/summary') }}">
          <i class="bi bi-clipboard-data"></i><span>Summary</span>
        </a>
      </div>
    </div>

    <div class="rb-group">
      <div class="rb-group-title">Loan</div>
      <div class="rb-group-items">
        <a class="rb-tile" href="{{ url('/report/loan/branch') }}">
          <i class="bi bi-diagram-2"></i><span>Branch</span>
        </a>
        <a class="rb-tile" href="{{ url('/report/loan/individual') }}">
          <i class="bi bi-person"></i><span>Individual</span>
        </a>
        <a class="rb-tile" href="{{ url('/report/loan/monthlyPeriod') }}">
          <i class="bi bi-calendar-range"></i><span>Monthly Period</span>
        </a>
        <a class="rb-tile" href="{{ url('/report/loan/summary') }}">
          <i class="bi bi-clipboard-data"></i><span>Summary</span>
        </a>
      </div>
    </div>

  </section>

  {{-- TRANSACTIONS --}}
  <section class="rb-page {{ $activeRibbon === 'transactions' ? 'is-active' : '' }}" data-ribbon-page="transactions">

    <div class="rb-group">
      <div class="rb-group-title">Employee</div>
      <div class="rb-group-items">
        <a class="rb-tile" href="{{ url('/transaction/employee/adjustment_benefits') }}">
          <i class="bi bi-sliders"></i><span>Adjustment Benefits</span>
        </a>
        <a class="rb-tile" href="{{ url('/transaction/employee/adjustment_deductions') }}">
          <i class="bi bi-percent"></i><span>Adjustment Deduction</span>
        </a>
        <a class="rb-tile" href="{{ url('/transaction/employee/benefits') }}">
          <i class="bi bi-gift"></i><span>Benefits</span>
        </a>
        <a class="rb-tile" href="{{ url('/transaction/employee/dtr-schedule') }}">
          <i class="bi bi-calendar-check"></i><span>DTR Schedule</span>
        </a>
        <a class="rb-tile" href="{{ url('/transaction/employee/leave_credit') }}">
          <i class="bi bi-calendar2-week"></i><span>Leave Credit</span>
        </a>
        <a class="rb-tile" href="{{ url('/transaction/employee/obligatory_deduction') }}">
          <i class="bi bi-shield-check"></i><span>Obligatory Deduction</span>
        </a>
        <a class="rb-tile" href="{{ url('/transaction/employee/resign') }}">
          <i class="bi bi-person-dash"></i><span>Resign</span>
        </a>
        <a class="rb-tile" href="{{ url('/transaction/employee/salary') }}">
          <i class="bi bi-cash-stack"></i><span>Salary</span>
        </a>
      </div>
    </div>

    <div class="rb-group">
      <div class="rb-group-title">Schedule</div>
      <div class="rb-group-items">
        @can('transched dtrmonthsched')
        <a class="rb-tile" href="{{ url('/transaction/schedule/dtr_monthly_schedule') }}">
          <i class="bi bi-calendar3"></i><span>DTR Monthly Schedule</span>
        </a>
        @endCan

        @can('transaction schedule of benefits view')
        <a class="rb-tile" href="{{ url('/transaction/schedule/schedule_of_benefits') }}">
          <i class="bi bi-journal-check"></i><span>Schedule of Benefits</span>
        </a>
        @endCan

        @can('transched deducsched')
          <a class="rb-tile" href="{{ url('/transaction/schedule/schedule_of_deductions') }}">
            <i class="bi bi-journal-minus"></i><span>Schedule of Deductions</span>
          </a>
        @endCan
      </div>
    </div>

    <div class="rb-group">
      <div class="rb-group-title">Daily Time Record</div>
      <div class="rb-group-items">
        <a class="rb-tile" href="{{ url('/transaction/daily_time_record/dtr_record') }}">
          <i class="bi bi-calendar-check"></i><span>DTR Record</span>
        </a>
        <a class="rb-tile" href="{{ url('/transaction/daily_time_record/late_record') }}">
          <i class="bi bi-clock-history"></i><span>Late Record</span>
        </a>
        <a class="rb-tile" href="{{ url('/transaction/daily_time_record/overtime_record') }}">
          <i class="bi bi-alarm"></i><span>Overtime</span>
        </a>
      </div>
    </div>

    <div class="rb-group">
      <div class="rb-group-title">DTR Filing</div>
      <div class="rb-group-items">
        <a class="rb-tile" href="{{ url('/transaction/dtr_filling/dtr_adjustment') }}">
          <i class="bi bi-sliders"></i><span>DTR Adjustment</span>
        </a>
        <a class="rb-tile" href="{{ url('/transaction/dtr_filling/leave') }}">
          <i class="bi bi-calendar2-week"></i><span>Leave</span>
        </a>
        <a class="rb-tile" href="{{ url('/transaction/dtr_filling/ob_time') }}">
          <i class="bi bi-briefcase"></i><span>OB Time</span>
        </a>
        <a class="rb-tile" href="{{ url('/transaction/dtr_filling/overtime_claim') }}">
          <i class="bi bi-hourglass-split"></i><span>Overtime Claim</span>
        </a>
        <a class="rb-tile" href="{{ url('/transaction/dtr_filling/overtime_request') }}">
          <i class="bi bi-send-check"></i><span>Overtime Request</span>
        </a>
        <a class="rb-tile" href="{{ url('/transaction/dtr_filling/travel_order') }}">
          <i class="bi bi-truck"></i><span>Travel Order</span>
        </a>
      </div>
    </div>

    <div class="rb-group">
      <div class="rb-group-title">Payroll</div>
      <div class="rb-group-items">
        <a class="rb-tile" href="{{ url('/transaction/payroll/salary') }}">
          <i class="bi bi-cash-stack"></i><span>Salary</span>
        </a>
        <a class="rb-tile" href="{{ url('/transaction/payroll/payroll_sheet') }}">
          <i class="bi bi-receipt-cutoff"></i><span>Payroll Sheet</span>
        </a>
        <a class="rb-tile" href="{{ url('/transaction/payroll/other_benefits') }}">
          <i class="bi bi-gift"></i><span>Other Benefits</span>
        </a>
      </div>
    </div>

    <div class="rb-group">
      <div class="rb-group-title">Other</div>
      <div class="rb-group-items">
        @can('transother oblideduc')
        <a class="rb-tile" href="{{ url('/transaction/member_obligatory_deduction') }}">
          <i class="bi bi-calendar-event"></i><span>Obligatory Deduction</span>
        </a>
        @endCan
        @can('transother holiday')
        <a class="rb-tile" href="{{ url('/transaction/holiday') }}">
          <i class="bi bi-calendar-event"></i><span>Holiday</span>
        </a>
        @endCan
        <a class="rb-tile" href="{{ url('/transaction/loan') }}">
          <i class="bi bi-bank"></i><span>Loan</span>
        </a>
      </div>
    </div>

  </section>

  {{-- SETUP --}}
  <section class="rb-page {{ $activeRibbon === 'setup' ? 'is-active' : '' }}" data-ribbon-page="setup">

    <div class="rb-group">
      <div class="rb-group-title">Setup</div>
      <div class="rb-group-items">
        @can('view attendance')
        <a class="rb-tile" href="{{ url('/setup/attendance') }}">
          <i class="bi bi-calendar2-check"></i><span>Attendance</span>
        </a>
        @endCan

        @can('view benefit')
        <a class="rb-tile" href="{{ url('/setup/benefits') }}">
          <i class="bi bi-heart-pulse"></i><span>Benefits</span>
        </a>
        @endCan

        @can('view branch')
        <a class="rb-tile" href="{{ url('/setup/branch') }}">
          <i class="bi bi-diagram-3"></i><span>Branch</span>
        </a>
        @endCan

        @can('view deduction')
        <a class="rb-tile" href="{{ url('setup/deduction') }}">
          <i class="bi bi-percent"></i><span>Deduction</span>
        </a>
        @endCan

        @can('view department')
        <a class="rb-tile" href="{{ url('setup/department') }}">
          <i class="bi bi-building"></i><span>Department</span>
        </a>
        @endCan

        @can('view employee')
        <a class="rb-tile" href="{{ url('setup/employee') }}">
          <i class="bi bi-person-vcard"></i><span>Employee Info</span>
        </a>
        @endCan

        @can('view position')
        <a class="rb-tile" href="{{ url('setup/positions') }}">
          <i class="bi bi-briefcase"></i><span>Position</span>
        </a>
        @endCan

        @can('view salarygrade')
        <a class="rb-tile" href="{{ url('/setup/salarygrade') }}">
          <i class="bi bi-bar-chart-steps"></i><span>Salary Grade</span>
        </a>
        @endCan

        @can('view roles')
        <a class="rb-tile" href="{{ url('setup/userLevel') }}">
          <i class="bi bi-shield-lock"></i><span>User Level</span>
        </a>
        @endCan

        @can('view users')
        <a class="rb-tile" href="{{ url('setup/username') }}">
          <i class="bi bi-person-badge"></i><span>Username</span>
        </a>
        @endCan
      </div>

    </div>

  </section>
  @endunlessrole





@hasrole('employee')
  <section class="rb-page {{ $activeRibbon === 'employee-dashboard' ? 'is-active' : '' }}" data-ribbon-page="employee-dashboard">

    <div class="rb-group">
      <div class="rb-group-title">Overview</div>
      <div class="rb-group-items">
        <a class="rb-tile" href="{{ route('employee_page.dashboard') }}">
          <i class="bi bi-house-door"></i><span>Dashboard</span>
        </a>
      </div>
    </div>

  </section>

  <section class="rb-page {{ $activeRibbon === 'filling' ? 'is-active' : '' }}" data-ribbon-page="filling">

    <div class="rb-group">
      <div class="rb-group-title">Leave</div>
      <div class="rb-group-items">

        <a class="rb-tile" href="{{ url('/employee_page/filling/leave') }}">
          <i class="bi bi-calendar-x"></i><span>Leave</span>
        </a>

        <a class="rb-tile" href="{{ url('/employee_page/filling/travel_order') }}">
          <i class="bi bi-airplane"></i><span>Travel Order</span>
        </a>

        <a class="rb-tile" href="{{ url('/employee_page/filling/official_business/index') }}">
          <i class="bi bi-briefcase"></i><span>Official Business</span>
        </a>

      </div>
    </div>

    <div class="rb-group">
      <div class="rb-group-title">Overtime</div>
      <div class="rb-group-items">

        <a class="rb-tile" href="{{ url('/employee_page/filling/overtime_request/index') }}">
          <i class="bi bi-clock-history"></i><span>Overtime Request</span>
        </a>

        <a class="rb-tile" href="{{ url('/employee_page/filling/overtime_claim') }}">
          <i class="bi bi-cash-stack"></i><span>Overtime Claim</span>
        </a>

      </div>
    </div>

  </section>


  <section class="rb-page {{ $activeRibbon === 'approval' ? 'is-active' : '' }}" data-ribbon-page="approval">

    <div class="rb-group">
      <div class="rb-group-title">Leave</div>
      <div class="rb-group-items">

        @can('employee approval leave')
        <a class="rb-tile" href="{{ route('employee_page.approval.leave.index') }}">
            <i class="bi bi-calendar2-check"></i><span>Leave</span>
        </a>
        @endcan

        @can('employee approval travel order')
        <a class="rb-tile" href="{{ route('employee_page.approval.travel_order.index') }}">
            <i class="bi bi-globe"></i><span>Travel Order</span>
        </a>
        @endcan

        @can('employee approval official business')
        <a class="rb-tile" href="{{ route('employee_page.approval.official_business.index') }}">
            <i class="bi bi-briefcase"></i><span>Official Business</span>
        </a>
        @endcan

      </div>
    </div>

    <div class="rb-group">
      <div class="rb-group-title">Overtime</div>
      <div class="rb-group-items">

        @can('employee approval overtime request')
        <a class="rb-tile" href="{{ route('employee_page.approval.overtime_request.index') }}">
            <i class="bi bi-clock-history"></i><span>Overtime Request</span>
        </a>
        @endcan

        @can('employee approval overtime claim')
        <a class="rb-tile" href="{{ route('employee_page.approval.overtime_claim.index') }}">
            <i class="bi bi-cash-stack"></i><span>Overtime Claim</span>
        </a>
        @endcan

      </div>
    </div>

  </section>
@endhasrole

</div>
