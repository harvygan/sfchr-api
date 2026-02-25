<div class="rb-ribbon">

  {{-- =========================================================
      REPORTS
  ========================================================= --}}
  <section class="rb-page is-active" data-ribbon-page="reports">

    {{-- Other Reports --}}
    @canany(['view payroll','view payslip'])
    <div class="rb-group">
      <div class="rb-group-title">Other</div>
      <div class="rb-group-items">

        @can('view payroll')
        <a class="rb-tile" href="{{ route('report.payroll') }}">
          <i class="bi bi-receipt"></i><span>Payroll</span>
        </a>
        @endcan

        @can('view payslip')
        <a class="rb-tile" href="{{ route('report.payslip') }}">
          <i class="bi bi-file-earmark-text"></i><span>Payslip</span>
        </a>
        @endcan

      </div>
    </div>
    @endcanany

    {{-- Contribution --}}
    @can('view contribution')
    <div class="rb-group">
      <div class="rb-group-title">Contribution</div>
      <div class="rb-group-items">
        <a class="rb-tile" href="{{ route('report.contribution.contribution') }}">
          <i class="bi bi-people"></i><span>Contribution</span>
        </a>
        <a class="rb-tile" href="{{ route('report.contribution.summary.index') }}">
          <i class="bi bi-clipboard-data"></i><span>Summary</span>
        </a>
      </div>
    </div>
    @endcan

    {{-- DTR Post --}}
    @can('view dtr reports')
    <div class="rb-group">
      <div class="rb-group-title">DTR Post</div>
      <div class="rb-group-items">

        {{-- If you still use legacy view routes for these, keep url() --}}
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
    @endcan

    {{-- DTR Filling --}}
  
    <div class="rb-group">
      <div class="rb-group-title">DTR Filling</div>
      <div class="rb-group-items">

        {{-- you kept these legacy report routes in the cleaned routes --}}
        <a class="rb-tile" href="{{ route('report.DTRFilling.leave') }}">
          <i class="bi bi-calendar2-check"></i><span>Leave</span>
        </a>

        <a class="rb-tile" href="{{ route('report.DTRFilling.OfficialBusiness') }}">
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
 

    {{-- Employee Reports --}}
    @can('view employee reports')
    <div class="rb-group">
      <div class="rb-group-title">Employee</div>
      <div class="rb-group-items">

        <a class="rb-tile" href="{{ route('report.employee.birthday') }}">
          <i class="bi bi-cake2"></i><span>Birthday Of The Month</span>
        </a>

        <a class="rb-tile" href="{{ route('report.employee.information') }}">
          <i class="bi bi-info-circle"></i><span>Information</span>
        </a>

        {{-- if DeductionLeave is still just view() page, keep url --}}
        <a class="rb-tile" href="{{ url('/report/employee/DeductionLeave') }}">
          <i class="bi bi-file-minus"></i><span>Deduction Leave</span>
        </a>

      </div>
    </div>
    @endcan

    {{-- Leave Credit / Loan blocks are view-only pages (no permission in your routes yet).
         If you want them protected, add route middleware + create permissions, then wrap here. --}}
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
        <a class="rb-tile" href="{{ url('/report/loan/MonthlyPeriod') }}">
          <i class="bi bi-calendar-range"></i><span>Monthly Period</span>
        </a>
        <a class="rb-tile" href="{{ url('/report/loan/summary') }}">
          <i class="bi bi-clipboard-data"></i><span>Summary</span>
        </a>
      </div>
    </div>

  </section>


  {{-- =========================================================
      TRANSACTIONS
  ========================================================= --}}
  <section class="rb-page" data-ribbon-page="transactions">

    {{-- Employee Transactions --}}
    @can('view employee transactions')
    <div class="rb-group">
      <div class="rb-group-title">Employee</div>
      <div class="rb-group-items">
        <a class="rb-tile" href="{{ route('transaction.employee.adjustment_benefits.index') }}">
          <i class="bi bi-sliders"></i><span>Adjustment Benefits</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.employee.adjustment_deduction.index') }}">
          <i class="bi bi-percent"></i><span>Adjustment Deduction</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.employee.benefits.index') }}">
          <i class="bi bi-gift"></i><span>Benefits</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.employee.dtr_schedule.index') }}">
          <i class="bi bi-calendar-check"></i><span>DTR Schedule</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.employee.leave_credit.index') }}">
          <i class="bi bi-calendar2-week"></i><span>Leave Credit</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.employee.obligatory_deduction.index') }}">
          <i class="bi bi-shield-check"></i><span>Obligatory Deduction</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.employee.resign.index') }}">
          <i class="bi bi-person-dash"></i><span>Resign</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.employee.salary.index') }}">
          <i class="bi bi-cash-stack"></i><span>Salary</span>
        </a>
      </div>
    </div>
    @endcan

    {{-- Member Obligatory Deduction --}}
    @can('view contributions')
    <div class="rb-group">
      <div class="rb-group-title">Member Obligatory Deduction</div>
      <div class="rb-group-items">
        <a class="rb-tile" href="{{ route('transaction.member_obligatory_deduction.pagibig_contribution.index') }}">
          <i class="bi bi-house-heart"></i><span>Pag-IBIG Contribution</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.member_obligatory_deduction.philhealth_contribution_new.index') }}">
          <i class="bi bi-heart-pulse"></i><span>PhilHealth Contribution</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.member_obligatory_deduction.sss_new_contribution.index') }}">
          <i class="bi bi-shield"></i><span>SSS Contribution</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.member_obligatory_deduction.withholding_tax.index') }}">
          <i class="bi bi-receipt"></i><span>Withholding Tax</span>
        </a>
      </div>
    </div>
    @endcan

    {{-- Schedule --}}
    @can('view schedules')
    <div class="rb-group">
      <div class="rb-group-title">Schedule</div>
      <div class="rb-group-items">
        <a class="rb-tile" href="{{ route('transaction.schedule.dtr_monthly_schedule.index') }}">
          <i class="bi bi-calendar3"></i><span>DTR Monthly Schedule</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.schedule.schedule_of_benefits.index') }}">
          <i class="bi bi-journal-check"></i><span>Schedule of Benefits</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.schedule.schedule_of_deductions.index') }}">
          <i class="bi bi-journal-minus"></i><span>Schedule of Deductions</span>
        </a>
      </div>
    </div>
    @endcan

    {{-- Daily Time Record --}}
    @can('view dtr')
    <div class="rb-group">
      <div class="rb-group-title">Daily Time Record</div>
      <div class="rb-group-items">
        <a class="rb-tile" href="{{ route('transaction.daily_time_record.dtr_record.index') }}">
          <i class="bi bi-calendar-check"></i><span>DTR Record</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.daily_time_record.late_record.index') }}">
          <i class="bi bi-clock-history"></i><span>Late Record</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.daily_time_record.overtime_record.index') }}">
          <i class="bi bi-alarm"></i><span>Overtime</span>
        </a>
      </div>
    </div>
    @endcan

    {{-- DTR Filling --}}
    @can('view dtr')
    <div class="rb-group">
      <div class="rb-group-title">DTR Filing</div>
      <div class="rb-group-items">
        <a class="rb-tile" href="{{ route('transaction.dtr_filling.dtr_adjustment.index') }}">
          <i class="bi bi-sliders"></i><span>DTR Adjustment</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.dtr_filling.leave.index') }}">
          <i class="bi bi-calendar2-week"></i><span>Leave</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.dtr_filling.ob_time.index') }}">
          <i class="bi bi-briefcase"></i><span>OB Time</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.dtr_filling.overtime_claim.index') }}">
          <i class="bi bi-hourglass-split"></i><span>Overtime Claim</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.dtr_filling.overtime_request.index') }}">
          <i class="bi bi-send-check"></i><span>Overtime Request</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.dtr_filling.travel_order.index') }}">
          <i class="bi bi-truck"></i><span>Travel Order</span>
        </a>
      </div>
    </div>
    @endcan

    {{-- Payroll --}}
    @can('view payroll')
    <div class="rb-group">
      <div class="rb-group-title">Payroll</div>
      <div class="rb-group-items">
        <a class="rb-tile" href="{{ route('transaction.payroll.salary.index') }}">
          <i class="bi bi-cash-stack"></i><span>Salary</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.payroll.payroll_sheet.index') }}">
          <i class="bi bi-receipt-cutoff"></i><span>Payroll Sheet</span>
        </a>
        <a class="rb-tile" href="{{ route('transaction.payroll.other_benefits.index') }}">
          <i class="bi bi-gift"></i><span>Other Benefits</span>
        </a>
      </div>
    </div>
    @endcan

    {{-- Other --}}
    @canany(['view holidays','view loans'])
    <div class="rb-group">
      <div class="rb-group-title">Other</div>
      <div class="rb-group-items">

        @can('view holidays')
        <a class="rb-tile" href="{{ route('transaction.holiday.index') }}">
          <i class="bi bi-calendar-event"></i><span>Holiday</span>
        </a>
        @endcan

        @can('view loans')
        <a class="rb-tile" href="{{ route('transaction.loan.index') }}">
          <i class="bi bi-bank"></i><span>Loan</span>
        </a>
        @endcan

      </div>
    </div>
    @endcanany

  </section>


  {{-- =========================================================
      SETUP
  ========================================================= --}}
  <section class="rb-page" data-ribbon-page="setup">

    @canany(['view setup','view roles','view users'])
    <div class="rb-group">
      <div class="rb-group-title">Setup</div>
      <div class="rb-group-items">

        {{-- Setup pages (shared permission) --}}
        @can('view attendance')
          <a class="rb-tile" href="{{ route('setup.attendance.index') }}">
            <i class="bi bi-calendar2-check"></i><span>Attendance</span>
          </a>
        @endcan
        
        @can('view setup')
          <a class="rb-tile" href="{{ route('setup.benefits.index') }}">
            <i class="bi bi-heart-pulse"></i><span>Benefits</span>
          </a>

          <a class="rb-tile" href="{{ route('setup.branch.index') }}">
            <i class="bi bi-diagram-3"></i><span>Branch</span>
          </a>

          <a class="rb-tile" href="{{ route('setup.deduction.index') }}">
            <i class="bi bi-percent"></i><span>Deduction</span>
          </a>

          <a class="rb-tile" href="{{ route('setup.department.index') }}">
            <i class="bi bi-building"></i><span>Department</span>
          </a>

          <a class="rb-tile" href="{{ route('setup.employee.index') }}">
            <i class="bi bi-person-vcard"></i><span>Employee Info</span>
          </a>

          <a class="rb-tile" href="{{ route('setup.positions.index') }}">
            <i class="bi bi-briefcase"></i><span>Position</span>
          </a>

          <a class="rb-tile" href="{{ route('setup.salarygrade.index') }}">
            <i class="bi bi-bar-chart-steps"></i><span>Salary Grade</span>
          </a>
        @endcan

        {{-- Role/User pages (separate permissions) --}}
        @can('view roles')
          <a class="rb-tile" href="{{ route('setup.userlevel.index') }}">
            <i class="bi bi-shield-lock"></i><span>User Level</span>
          </a>
        @endcan

        @can('view users')
          <a class="rb-tile" href="{{ route('setup.username.index') }}">
            <i class="bi bi-person-badge"></i><span>Username</span>
          </a>
        @endcan

      </div>
    </div>
    @endcanany

  </section>

</div>