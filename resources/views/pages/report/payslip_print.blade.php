<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>{{ $title ?? 'Payslip' }}</title>

<style>
/* Matches the supplied workbook: Folio paper, portrait, and its print margins. */
@page { size: 8.5in 13in; margin: 0.36in 0.12in 0.33in 0.54in; }
* { box-sizing: border-box; }
html, body {
    margin: 0;
    padding: 0;
    background: #fff;
    color: #000;
    font-family: "Times New Roman", Times, serif;
    font-size: 11px;
}
.payslip-page {
    width: 7.84in;
    min-height: 12.31in;
    margin: 0 auto;
    page-break-after: always;
    break-after: page;
}
.payslip-page:last-child { page-break-after: auto; break-after: auto; }
.company-details {
    position: relative;
    padding: 17px 22px 15px;
    border-top: 2px solid #000;
    border-bottom: 2px solid #000;
    line-height: 1.25;
}
.company-logo {
    position: absolute;
    top: 8px;
    right: 22px;
    width: 58px;
    height: 44px;
    object-fit: contain;
}
.company-details .label { display: inline-block; width: 235px; font-weight: 700; }
.title-and-employee { border-bottom: 2px solid #000; }
.payslip-title { margin: 16px 0 1px; text-align: center; font-size: 13px; font-weight: 700; }
.period { margin-bottom: 14px; text-align: center; font-size: 11px; font-weight: 700; text-transform: uppercase; }
.employee-details { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; padding: 0 22px 14px; }
.field-row { display: grid; grid-template-columns: 235px 8px minmax(0, 1fr); min-height: 18px; line-height: 1.25; }
.field-label { font-weight: 700; }
.field-value { font-weight: 600; }
.summary-band { }
.attendance-band { border-bottom: 2px solid #000; }
.pay-band { padding-top: 14px; }
.summary-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 7%; }
.summary-card { min-width: 0; }
.section-heading,
.subheading { position: relative; margin: 0; padding: 5px 22px 3px; text-align: center; font-size: 11px; font-weight: 700; }
.section-heading span,
.subheading span { position: absolute; right: 22px; }
.line-row { display: grid; grid-template-columns: minmax(0, 1fr) 8px 74px; min-height: 18px; align-items: center; line-height: 1.15; }
.line-row > span:first-child { padding-left: 22px; }
.line-row .amount { padding-right: 22px; text-align: right; }
.line-row.spacer-row { visibility: hidden; }
.total-row { display: grid; grid-template-columns: minmax(0, 1fr) 8px 74px; min-height: 23px; align-items: center; border-top: 1px solid #000; border-bottom: 1px solid #000; font-weight: 700; }
.total-row > span:first-child { padding-left: 22px; }
.total-row .amount { padding-right: 22px; text-align: right; }
.footer-note { margin: 28px 0 0; padding: 7px 22px 0; border-top: 2px solid #000; text-align: center; font-size: 10px; font-style: italic; line-height: 1.25; }
.support-email { color: #f00; font-weight: 700; }
.generated-by { margin: 20px 0 0; text-align: center; line-height: 1.35; }
.generated-by .label { font-weight: 700; }
.generated-by .name { margin-top: 16px; font-weight: 700; }
.electronic-note { margin: 17px 22px 0; text-align: center; font-weight: 700; }
.footer-company { margin-top: 17px; text-align: center; font-weight: 700; }
.net-pay { width: calc((100% - 7%) / 2); margin: 24px 0 0; }
@media screen {
    body { padding: 18px; background: #f3f4f6; }
    .payslip-page { background: #fff; box-shadow: 0 2px 12px rgba(0, 0, 0, .15); }
}
@media print {
    html, body { width: 8.5in; min-height: 13in; }
    body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
}
</style>
</head>
<body>
@php
    $settings = $settings ?? [];

    $plain = function ($value, string $fallback = ''): string {
        $text = trim((string) ($value ?? ''));
        return $text !== '' ? $text : $fallback;
    };

    $money = function ($value, bool $showZero = false): string {
        $amount = (float) ($value ?? 0);
        if (!$showZero && abs($amount) < 0.00001) {
            return '';
        }

        return number_format($amount, 2);
    };

    $number = function ($value, bool $showZero = false): string {
        $amount = (float) ($value ?? 0);
        if (!$showZero && abs($amount) < 0.00001) {
            return '';
        }

        return number_format($amount, 2);
    };

    $line = function (string $label, $value = null, bool $showZero = false) use ($number): string {
        $display = is_numeric($value) ? $number($value, $showZero) : trim((string) ($value ?? ''));

        return '<div class="line-row"><span>' . e($label) . '</span><span>:</span><span class="amount">' . e($display) . '</span></div>';
    };

    $metric = function (string $label, $value = null) use ($line): string {
        return $line($label, $value, false);
    };
@endphp

@forelse($slips as $slip)
@php
    $earnings = $slip['earnings'] ?? [];
    $deductions = $slip['deductions'] ?? [];
    $attendance = $slip['attendance'] ?? [];

    $earningBuckets = [
        'regular' => 0.0,
        'overtime' => 0.0,
        'night' => 0.0,
        'holiday' => 0.0,
        'service' => 0.0,
        'adjustment' => 0.0,
        'allowance' => 0.0,
    ];
    foreach ($earnings as $earning) {
        $label = strtolower((string) ($earning['label'] ?? ''));
        $amount = (float) ($earning['amount'] ?? 0);
        $bucket = match (true) {
            str_contains($label, 'basic salary') => 'regular',
            str_contains($label, 'service charge') => 'service',
            str_contains($label, 'adjustment') => 'adjustment',
            str_contains($label, 'holiday') || str_contains($label, 'snw') => 'holiday',
            str_contains($label, 'night') => 'night',
            str_contains($label, 'overtime') || str_contains($label, ' ot') => 'overtime',
            str_contains($label, 'meal') || str_contains($label, 'allowance') => 'allowance',
            default => 'allowance',
        };
        $earningBuckets[$bucket] += $amount;
    }
    $regularDaysPay = round($earningBuckets['regular'], 2);
    $overtimePay = round($earningBuckets['overtime'], 2);
    $nightShiftPay = round($earningBuckets['night'], 2);
    $holidayPay = round($earningBuckets['holiday'], 2);
    $serviceCharge = round($earningBuckets['service'], 2);
    $adjustments = round($earningBuckets['adjustment'], 2);
    $allowances = round($earningBuckets['allowance'], 2);

    $deductionBuckets = [
        'contributions' => 0.0,
        'loans' => 0.0,
        'cash_advance' => 0.0,
        'retention' => 0.0,
        'payables' => 0.0,
        'other' => 0.0,
    ];
    foreach ($deductions as $deduction) {
        $label = strtolower((string) ($deduction['label'] ?? ''));
        $amount = (float) ($deduction['amount'] ?? 0);
        $bucket = match (true) {
            str_contains($label, 'loan') => 'loans',
            str_contains($label, 'cash advance') => 'cash_advance',
            str_contains($label, 'retention') => 'retention',
            str_contains($label, 'payable') || str_contains($label, 'vale') || str_contains($label, 'jewelry') || str_contains($label, 'charge') => 'payables',
            str_contains($label, 'sss') || str_contains($label, 'philhealth') || str_contains($label, 'pagibig') || str_contains($label, 'pag-ibig') || str_contains($label, 'withholding') || str_contains($label, 'tax') => 'contributions',
            default => 'other',
        };
        $deductionBuckets[$bucket] += $amount;
    }
    $governmentContributions = round($deductionBuckets['contributions'], 2);
    $governmentLoans = round($deductionBuckets['loans'], 2);
    $cashAdvance = round($deductionBuckets['cash_advance'], 2);
    $retention = round($deductionBuckets['retention'], 2);
    $payables = round($deductionBuckets['payables'], 2);
    $otherDeductions = round($deductionBuckets['other'], 2);

    $lateMinutes = (int) ($attendance['late_minutes'] ?? 0);
    $undertimeMinutes = (int) ($attendance['undertime_minutes'] ?? 0);
    $lateUndertime = ($lateMinutes + $undertimeMinutes) > 0
        ? number_format(($lateMinutes + $undertimeMinutes) / 60, 2)
        : '';
    $period = strtoupper($plain($slip['print_period'] ?? null, $slip['cutoff_period'] ?? ($slip['period_display'] ?? '')));
@endphp
<section class="payslip-page">
    <div class="company-details">
        @if(($settings['show_logo'] ?? true) && !empty($settings['logo_url']))
            <img class="company-logo" src="{{ $settings['logo_url'] }}" alt="Company Logo">
        @endif
        <div><span class="label">Subsidiary Name</span>: {{ $plain($slip['branch_name'] ?? null, 'Unassigned Branch') }}</div>
        <div><span class="label">Subsidiary Address</span>: {{ $plain($slip['branch_address'] ?? null, 'No branch address recorded') }}</div>
    </div>

    <div class="title-and-employee">
        <div class="payslip-title">PAYSLIP</div>
        <div class="period">{{ $period }}</div>

        <div class="employee-details">
            <div>
                <div class="field-row"><span class="field-label">Name of Employee</span><span>:</span><span class="field-value">{{ $plain($slip['employee_name'] ?? null) }}</span></div>
                <div class="field-row"><span class="field-label">Daily Rate</span><span>:</span><span class="field-value">{{ $money($slip['daily_rate'] ?? 0, true) }}</span></div>
                <div class="field-row"><span class="field-label">Monthly Rate</span><span>:</span><span class="field-value">{{ $money($slip['monthly_salary'] ?? 0, true) }}</span></div>
            </div>
            <div>
                <div class="field-row"><span class="field-label">Department</span><span>:</span><span class="field-value">{{ $plain($slip['department_name'] ?? null) }}</span></div>
                <div class="field-row"><span class="field-label">Position</span><span>:</span><span class="field-value">{{ $plain($slip['position_name'] ?? null) }}</span></div>
                <div class="field-row"><span class="field-label">Employee No.</span><span>:</span><span class="field-value">{{ $plain($slip['employee_no'] ?? null) }}</span></div>
            </div>
        </div>
    </div>

    <div class="summary-band attendance-band">
    <div class="summary-grid">
        <div class="summary-card">
            <div class="section-heading">Regular Days <span>DAYS</span></div>
            {!! $metric('Days Worked', $attendance['days_worked'] ?? null) !!}
            {!! $metric('Paid Leave', $attendance['leave_used'] ?? null) !!}

            <div class="subheading">Overtime/Undertime <span>HRS</span></div>
            {!! $metric('Regular Overtime', $attendance['regular_overtime_hours'] ?? null) !!}
            {!! $metric('Rest Day Overtime', $attendance['rest_day_overtime_hours'] ?? null) !!}
            {!! $metric('Night Shift Overtime', $attendance['night_shift_overtime_hours'] ?? null) !!}
            {!! $line('Lates/Undertime', $lateUndertime) !!}

            <div class="subheading">Night Shift Differential <span>HRS</span></div>
            {!! $metric('Hours Covered', $attendance['night_shift_hours'] ?? null) !!}
        </div>

        <div class="summary-card">
            <div class="section-heading">Holidays <span>HRS</span></div>
            {!! $metric('Regular Holiday Premium', $attendance['regular_holiday_hours'] ?? null) !!}
            {!! $metric('Regular Holiday - Worked', $attendance['regular_holiday_worked_hours'] ?? null) !!}
            {!! $metric('Special Holiday - Worked', $attendance['special_holiday_worked_hours'] ?? null) !!}
            {!! $metric('Regular Holiday - Overtime', $attendance['regular_holiday_overtime_hours'] ?? null) !!}
            {!! $metric('Special Holiday - Overtime', $attendance['special_holiday_overtime_hours'] ?? null) !!}
            {!! $metric('Regular Holiday x Rest Day Worked', $attendance['regular_holiday_rest_day_hours'] ?? null) !!}
            {!! $metric('Special Holiday x Rest Day Worked', $attendance['special_holiday_rest_day_hours'] ?? null) !!}
        </div>
    </div>
    </div>

    <div class="summary-band pay-band">
    <div class="summary-grid">
        <div class="summary-card">
            <div class="section-heading">Gross Pay</div>
            {!! $line('Regular Days', $regularDaysPay) !!}
            {!! $line('Overtime/Undertime', $overtimePay) !!}
            {!! $line('Night Shift Differential', $nightShiftPay) !!}
            {!! $line('Holidays', $holidayPay) !!}
            {!! $line('Allowances', $allowances) !!}
            {!! $line('Adjustments', $adjustments) !!}
            {!! $line('Service Charge', $serviceCharge) !!}
            <div class="total-row"><span>TOTAL GROSS PAY</span><span>:</span><span class="amount">{{ $money($slip['earnings_total'] ?? 0, true) }}</span></div>
        </div>

        <div class="summary-card">
            <div class="section-heading">Deductions</div>
            {!! $line('SSS, Philhealth, Pagibig Contributions', $governmentContributions) !!}
            {!! $line('Government Loans', $governmentLoans) !!}
            {!! $line('Cash Advance', $cashAdvance) !!}
            {!! $line('Retention', $retention) !!}
            {!! $line('Payables', $payables) !!}
            {!! $line('Other Charges', $otherDeductions) !!}
            <div class="line-row spacer-row"><span></span><span></span><span class="amount"></span></div>
            <div class="total-row"><span>TOTAL DEDUCTIONS</span><span>:</span><span class="amount">{{ $money($slip['deductions_total'] ?? 0, true) }}</span></div>
        </div>
    </div>
    </div>

    <div class="total-row net-pay">
        <span>NET PAY</span><span>:</span><span class="amount">{{ $money($slip['net_amount'] ?? 0, true) }}</span>
    </div>

    <div class="footer-note">Should verification be needed to determine the authenticity of the information stated in this document, please contact the following: <span class="support-email">{{ $plain($settings['support_email'] ?? null, 'hrsupport@adgi.ph') }}</span></div>

    <div class="generated-by">
        <div class="label">Generated by:</div>
        <div class="name">{{ $plain($settings['generated_by_name'] ?? $settings['prepared_by_name'] ?? null) }}</div>
        <div>{{ $plain($settings['generated_by_position'] ?? $settings['prepared_by_position'] ?? null) }}</div>
    </div>

    <div class="electronic-note">This payslip is generated electronically by the company’s payroll system and is deemed official without the need for manual authorization.</div>
    <div class="footer-company">{{ $plain($settings['company_name'] ?? null, 'A&D GROUP INCORPORATED') }} &nbsp;&nbsp; {{ $plain($settings['company_address'] ?? null, 'Buenavista, Santiago City') }}</div>
</section>
@empty
<section class="payslip-page"><strong>No payslip records found for the selected filters.</strong></section>
@endforelse

<script src="{{ asset('js/report/payslip_print.js') }}"></script>
</body>
</html>
