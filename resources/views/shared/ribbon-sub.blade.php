<div class="rb-ribbon">

{{-- REPORTS RIBBON --}}
<section class="rb-page is-active" data-ribbon-page="reports">

  {{-- Report (root files) --}}
  <div class="rb-group">
    <div class="rb-group-title">Other</div>
    <div class="rb-group-items">
      <a class="rb-tile" href="{{ url('/report/payroll') }}">
        <i class="bi bi-receipt"></i><span>Payroll</span>
      </a>
      <a class="rb-tile" href="{{ url('/report/payslip') }}">
        <i class="bi bi-file-earmark-text"></i><span>Payslip</span>
      </a>
    </div>
  </div>

  {{-- Contribution --}}
  <div class="rb-group">
    <div class="rb-group-title">Contribution</div>
    <div class="rb-group-items">
      <a class="rb-tile" href="{{ url('/report/contribution/contribution') }}">
        <i class="bi bi-people"></i><span>Contribution</span>
      </a>
      <a class="rb-tile" href="{{ url('/report/contribution/summary') }}">
        <i class="bi bi-clipboard-data"></i><span>Summary</span>
      </a>
    </div>
  </div>
  
   {{-- DTR Post --}}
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

  {{-- DTR Filling --}}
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


  {{-- Employee --}}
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

  {{-- Leave Credit (folder) --}}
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

  {{-- Loan --}}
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

  {{-- TRANSACTIONS RIBBON --}}
<section class="rb-page" data-ribbon-page="transactions">
  {{-- EMPLOYEE --}}
  <div class="rb-group">
    <div class="rb-group-title">Employee</div>
    <div class="rb-group-items">

      <a class="rb-tile" href="{{ url('/transaction/employee/adjustment_benefits') }}">
        <i class="bi bi-sliders"></i><span>Adjustment Benefits</span>
      </a>

      <a class="rb-tile" href="{{ url('/transaction/employee/adjustment_deduction') }}">
        <i class="bi bi-percent"></i><span>Adjustment Deduction</span>
      </a>

      <a class="rb-tile" href="{{ url('/transaction/employee/benefits') }}">
        <i class="bi bi-gift"></i><span>Benefits</span>
      </a>

      <a class="rb-tile" href="{{ url('/transaction/employee/dtr_schedule') }}">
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

  {{-- MEMBER OBLIGATORY DEDUCTION --}}
  <div class="rb-group">
    <div class="rb-group-title">Member Obligatory Deduction</div>
    <div class="rb-group-items">

      <a class="rb-tile" href="{{ url('/transaction/member_obligatory_deduction/pagibig_contribution') }}">
        <i class="bi bi-house-heart"></i><span>Pag-IBIG Contribution</span>
      </a>

      <a class="rb-tile" href="{{ url('/transaction/member_obligatory_deduction/philhealth_contribution_new') }}">
        <i class="bi bi-heart-pulse"></i><span>PhilHealth Contribution</span>
      </a>

      <a class="rb-tile" href="{{ url('/transaction/member_obligatory_deduction/sss_new_contribution') }}">
        <i class="bi bi-shield"></i><span>SSS Contribution</span>
      </a>

      <a class="rb-tile" href="{{ url('/transaction/member_obligatory_deduction/withholding_tax') }}">
        <i class="bi bi-receipt"></i><span>Withholding Tax</span>
      </a>

    </div>
  </div>

  {{-- SCHEDULE --}}
  <div class="rb-group">
    <div class="rb-group-title">Schedule</div>
    <div class="rb-group-items">

      <a class="rb-tile" href="{{ url('/transaction/schedule/dtr_monthly_schedule') }}">
        <i class="bi bi-calendar3"></i><span>DTR Monthly Schedule</span>
      </a>

      <a class="rb-tile" href="{{ url('/transaction/schedule/schedule_of_benefits') }}">
        <i class="bi bi-journal-check"></i><span>Schedule of Benefits</span>
      </a>

      <a class="rb-tile" href="{{ url('/transaction/schedule/schedule_of_deductions') }}">
        <i class="bi bi-journal-minus"></i><span>Schedule of Deductions</span>
      </a>

    </div>
  </div>
  
  {{-- TRANSACTIONS RIBBON --}}
<section class="rb-page" data-ribbon-page="transactions">

  {{-- DAILY TIME RECORD --}}
  <div class="rb-group">
    <div class="rb-group-title">Daily Time Record</div>
    <div class="rb-group-items">

      <a class="rb-tile" href="{{ url('/transaction/daily_time_record/dtr_record') }}">
        <i class="bi bi-calendar-check"></i><span>DTR Record</span>
      </a>

      <a class="rb-tile" href="{{ url('/transaction/daily_time_record/late_record') }}">
        <i class="bi bi-clock-history"></i><span>Late Record</span>
      </a>

      <a class="rb-tile" href="{{ url('/transaction/daily_time_record/overtime') }}">
        <i class="bi bi-alarm"></i><span>Overtime</span>
      </a>

    </div>
  </div>

  {{-- DTR FILING --}}
  <div class="rb-group">
    <div class="rb-group-title">DTR Filing</div>
    <div class="rb-group-items">

      <a class="rb-tile" href="{{ url('/transaction/dtr_filing/dtr_adjustment') }}">
        <i class="bi bi-sliders"></i><span>DTR Adjustment</span>
      </a>

      <a class="rb-tile" href="{{ url('/transaction/dtr_filing/leave') }}">
        <i class="bi bi-calendar2-week"></i><span>Leave</span>
      </a>

      <a class="rb-tile" href="{{ url('/transaction/dtr_filing/ob_time') }}">
        <i class="bi bi-briefcase"></i><span>OB Time</span>
      </a>

      <a class="rb-tile" href="{{ url('/transaction/dtr_filing/overtime_claim') }}">
        <i class="bi bi-hourglass-split"></i><span>Overtime Claim</span>
      </a>

      <a class="rb-tile" href="{{ url('/transaction/dtr_filing/overtime_request') }}">
        <i class="bi bi-send-check"></i><span>Overtime Request</span>
      </a>

      <a class="rb-tile" href="{{ url('/transaction/dtr_filing/travel_order') }}">
        <i class="bi bi-truck"></i><span>Travel Order</span>
      </a>

    </div>
  </div>

  {{-- PAYROLL --}}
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

  {{-- Other --}}
  <div class="rb-group">
    <div class="rb-group-title">Other</div>
    <div class="rb-group-items">

      <a class="rb-tile" href="{{ url('/transaction/schedule/holiday') }}">
        <i class="bi bi-calendar-event"></i><span>Holiday</span>
      </a>

      <a class="rb-tile" href="{{ url('/transaction/schedule/loan') }}">
        <i class="bi bi-bank"></i><span>Loan</span>
      </a>

    </div>
  </div>

</section>


</section>


 {{-- SETUP RIBBON --}}
<section class="rb-page" data-ribbon-page="setup">

  <div class="rb-group">
    <div class="rb-group-title">Setup</div>

    <div class="rb-group-items">

      <a class="rb-tile" href="{{ url('/setup/attendance') }}">
        <i class="bi bi-calendar2-check"></i>
        <span>Attendance</span>
      </a>

      <a class="rb-tile" href="{{ url('/setup/benefits/index') }}">
        <i class="bi bi-heart-pulse"></i>
        <span>Benefits</span>
      </a>

      <a class="rb-tile" href="{{ url('/setup/branch') }}">
        <i class="bi bi-diagram-3"></i>
        <span>Branch</span>
      </a>

      <a class="rb-tile" href="{{ url('/setup/deduction/index') }}">
        <i class="bi bi-percent"></i>
        <span>Deduction</span>
      </a>

      <a class="rb-tile" href="{{ url('setup/department') }}">
        <i class="bi bi-building"></i>
        <span>Department</span>
      </a>

      <a class="rb-tile" href="{{ url('/setup/employee/index') }}">
        <i class="bi bi-person-vcard"></i>
        <span>Employee Info</span>
      </a>

      <a class="rb-tile" href="{{ url('/setup/positions/index') }}">
        <i class="bi bi-briefcase"></i>
        <span>Position</span>
      </a>

      <a class="rb-tile" href="{{ url('/setup/salaryGrade/index') }}">
        <i class="bi bi-bar-chart-steps"></i>
        <span>Salary Grade</span>
      </a>

      <a class="rb-tile" href="{{ url('/setup/userLevel') }}">
        <i class="bi bi-shield-lock"></i>
        <span>User Level</span>
      </a>

      <a class="rb-tile" href="{{ url('/setup/username') }}">
        <i class="bi bi-person-badge"></i>
        <span>Username</span>
      </a>

    </div>
  </div>

</section>


</div>
