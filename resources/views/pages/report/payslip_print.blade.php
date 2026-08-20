<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>{{ $title ?? 'Payslip' }}</title>

<style>
@page{
    size:8.5in 14in;
    margin:0.18in;
}

*{
    box-sizing:border-box;
}

body{
    margin:0;
    font-family:"Times New Roman", Times, serif;
    font-size:8.5px;
    color:#000;
    background:#fff;
}

.payslip-page{
    width:8.14in;
    min-height:5.18in;
    margin:0 auto;
    border:1px solid #000;
    padding:0.08in 0.10in;
    page-break-after:auto;
    break-inside:avoid;
    overflow:hidden;
}

.payslip-page:not(:last-child){
    page-break-after:always;
    break-after:page;
}

.top-line{
    display:flex;
    align-items:flex-start;
    justify-content:space-between;
    border-bottom:1px solid #000;
    padding-bottom:2px;
}

.company{
    display:flex;
    gap:6px;
    align-items:flex-start;
}

.company-logo{
    width:28px;
    height:22px;
    object-fit:contain;
}

.company-name{
    font-weight:bold;
    font-size:10px;
    line-height:1.1;
}

.company-address{
    font-weight:bold;
    margin-top:1px;
}

.copy-label{
    color:#f00;
    font-weight:bold;
    font-style:italic;
    padding-right:0.45in;
    font-size:8.5px;
}

.employee-grid{
    display:grid;
    grid-template-columns: 1.1fr 0.9fr;
    gap:10px;
    padding:1px 0 2px;
    border-bottom:1px solid #000;
}

.field-row{
    display:grid;
    grid-template-columns:92px 7px 1fr;
    line-height:1.1;
}

.field-label,
.field-value{
    font-weight:bold;
}

.main-grid{
    display:grid;
    grid-template-columns: 31% 32% 37%;
    gap:4px;
    padding-top:5px;
}

.section-title{
    text-align:center;
    font-weight:bold;
    margin:3px 0 1px;
}

.line-row{
    display:grid;
    grid-template-columns: 104px 6px 54px;
    column-gap:2px;
    min-height:10.7px;
    line-height:1.05;
    align-items:center;
}

.line-row .amount{
    text-align:right;
}

.line-separator{
    text-align:center;
    font-weight:bold;
}

.summary-row{
    display:grid;
    grid-template-columns: 104px 6px 54px;
    column-gap:2px;
    line-height:1.05;
    font-weight:bold;
    align-items:center;
}

.summary-row .amount{
    border-top:1px solid #000;
    text-align:right;
}

.charges-table{
    width:64%;
    margin:6px auto 0;
    border-collapse:collapse;
    font-size:8.5px;
}

.charges-table th{
    background:#000;
    color:#fff;
    border:1px solid #000;
    padding:1px 3px;
    text-align:center;
    font-weight:bold;
}

.charges-table td{
    border:1px solid #000;
    padding:1px 3px;
    height:12px;
}

.text-right{
    text-align:right;
}

.text-center{
    text-align:center;
}

.signatures{
    display:grid;
    grid-template-columns: 41% 8% 51%;
    gap:8px;
    margin-top:7px;
}

.signature-block{
    min-height:34px;
}

.signature-block + .signature-block{
    margin-top:10px;
}

.signature-label{
    margin-bottom:10px;
}

.signature-name{
    font-weight:bold;
}

.received-line{
    border-bottom:1px solid #000;
    display:inline-block;
    min-width:108px;
}

.support-block{
    width:100%;
    max-width:3.65in;
    justify-self:end;
    overflow:hidden;
}

.support-note{
    font-style:italic;
    margin-top:5px;
    line-height:1.1;
    white-space:normal;
    overflow-wrap:break-word;
    word-break:normal;
}

.support-email{
    color:#f00;
    font-weight:bold;
    text-align:center;
}

@media print{
    html,
    body{
        width:8.5in;
        min-height:14in;
    }

    body{
        -webkit-print-color-adjust:exact;
        print-color-adjust:exact;
    }

    .payslip-page:not(:last-child){
        break-after:page;
    }
}

@media screen{
    body{
        padding:16px;
        background:#f5f5f5;
    }

    .payslip-page{
        box-shadow:0 2px 12px rgba(0,0,0,.15);
    }
}
</style>
</head>
<body>
@php
    $settings = $settings ?? [];

    $money = function ($value): string {
        $amount = (float) ($value ?? 0);
        return abs($amount) < 0.00001 ? '#N/A' : number_format($amount, 2);
    };

    $plain = function ($value, string $fallback = '#N/A'): string {
        $text = trim((string) ($value ?? ''));
        return $text !== '' ? $text : $fallback;
    };

    $amountFor = function (array $lines, array $needles): float {
        foreach ($lines as $line) {
            $label = strtolower((string) ($line['label'] ?? ''));
            foreach ($needles as $needle) {
                if (str_contains($label, strtolower($needle))) {
                    return (float) ($line['amount'] ?? 0);
                }
            }
        }

        return 0.0;
    };

    $line = function (string $label, $value = null, bool $mark = true, bool $showNumericZero = false) use ($money) {
        $display = is_numeric($value)
            ? ($showNumericZero ? number_format((float) $value, 2) : $money($value))
            : (trim((string) ($value ?? '')) ?: '#N/A');
        return '<div class="line-row"><span>' . e($label) . '</span><span class="line-separator">:</span><span class="amount">' . e($display) . '</span></div>';
    };
@endphp

@foreach($slips as $slip)
@php
    $earnings = $slip['earnings'] ?? [];
    $deductions = $slip['deductions'] ?? [];
    $otherCharges = $slip['other_charges'] ?? [];
    $salary = $amountFor($earnings, ['basic salary']);
    $overtime = $amountFor($earnings, ['overtime']);
    $serviceCharge = $amountFor($earnings, ['service charge']);
    $lateDeduction = $amountFor($deductions, ['late']);
    $undertimeDeduction = $amountFor($deductions, ['undertime']);
@endphp
<section class="payslip-page">
    <div class="top-line">
        <div class="company">
            @if(($settings['show_logo'] ?? true) && !empty($settings['logo_url']))
                <img class="company-logo" src="{{ $settings['logo_url'] }}" alt="Company Logo">
            @endif
            <div>
                <div class="company-name">{{ $plain($settings['company_name'] ?? null, 'A&D GROUP INCORPORATED') }}</div>
                <div class="company-address">{{ $plain($settings['company_address'] ?? null, 'Buenavista, Santiago City') }}</div>
            </div>
        </div>
        <div class="copy-label">{{ $plain($settings['copy_label'] ?? null, 'OFFICE COPY') }}</div>
    </div>

    <div class="employee-grid">
        <div>
            <div class="field-row">
                <span class="field-label">Name of employee</span>
                <span>:</span>
                <span class="field-value">{{ $plain($slip['employee_name'] ?? null) }}</span>
            </div>
            <div class="field-row">
                <span class="field-label">Employee No.</span>
                <span>:</span>
                <span class="field-value">{{ $plain($slip['employee_no'] ?? null) }}</span>
            </div>
        </div>
        <div>
            <div class="field-row">
                <span class="field-label">Department</span>
                <span>:</span>
                <span class="field-value">{{ $plain($slip['department_name'] ?? null) }}</span>
            </div>
            <div class="field-row">
                <span class="field-label">Position</span>
                <span>:</span>
                <span class="field-value">{{ $plain($slip['position_name'] ?? null) }}</span>
            </div>
        </div>
    </div>

    <div class="main-grid">
        <div>
            {!! $line('Pay out Period', $slip['pay_out_period'] ?? null, false) !!}
            {!! $line('Cut-off Period', $slip['cutoff_period'] ?? null, false) !!}
            {!! $line('Monthly Salary', $slip['monthly_salary'] ?? 0) !!}
            {!! $line('Basic Pay (Semi-monthly)', $slip['semi_monthly_salary'] ?? 0) !!}
            {!! $line('Daily Rate', $slip['daily_rate'] ?? 0) !!}

            <div class="section-title">Regular Days</div>
            {!! $line('Days Worked', $slip['attendance']['days_worked'] ?? 0, true, true) !!}
            {!! $line('Leave Used', $slip['attendance']['leave_used'] ?? 0, true, true) !!}
            {!! $line('Overtime per Hour', $slip['attendance']['overtime_per_hour'] ?? 0, true, true) !!}
            {!! $line('RD - Overtime per Hour', $slip['attendance']['rest_day_overtime_per_hour'] ?? 0, true, true) !!}
            {!! $line('Night Shift', $slip['attendance']['night_shift_hours'] ?? 0, true, true) !!}
            {!! $line('Night Shift Overtime', $slip['attendance']['night_shift_overtime_hours'] ?? 0, true, true) !!}

            <div class="section-title">Holidays</div>
            {!! $line('Regular Holiday Worked') !!}
            {!! $line('SNW - Holiday Worked') !!}
            {!! $line('R - Holiday - Overtime') !!}
            {!! $line('SNW - Holiday - Overtime') !!}
            {!! $line('RH x Rest Day Worked') !!}
            {!! $line('SNW x Rest Day Worked') !!}
        </div>

        <div>
            <div class="section-title">Gross Pay</div>
            {!! $line('Semi Monthly Basic Pay', $salary) !!}
            {!! $line('Paid Leave Used') !!}
            {!! $line('Overtime Pay', $overtime) !!}
            {!! $line('RD - Overtime Pay') !!}
            {!! $line('Night Shift Pay') !!}
            {!! $line('Night Shift Overtime Pay') !!}
            {!! $line('Regular Holiday Pay') !!}
            {!! $line('SNW Holiday Pay') !!}
            {!! $line('R - Holiday Overtime Pay') !!}
            {!! $line('SNW - Holiday Overtime Pay') !!}
            {!! $line('RH x Rest Day Pay') !!}
            {!! $line('SNW x Rest Day Pay') !!}
            {!! $line('Meal Allowance', $amountFor($earnings, ['meal'])) !!}
            {!! $line('Days Worked Adjustment') !!}
            {!! $line('Adjustment', $amountFor($earnings, ['adjustment'])) !!}
            {!! $line('Service Charge', $serviceCharge) !!}
            {!! $line('Lates', $lateDeduction > 0 ? -1 * $lateDeduction : 0) !!}
            {!! $line('Undertime', $undertimeDeduction > 0 ? -1 * $undertimeDeduction : 0) !!}

            <div class="summary-row">
                <span>Total Gross Pay</span>
                <span>:</span>
                <span class="amount">{{ $money($slip['earnings_total'] ?? 0) }}</span>
            </div>
            <div class="summary-row">
                <span>Net Pay</span>
                <span>:</span>
                <span class="amount">{{ $money($slip['net_amount'] ?? 0) }}</span>
            </div>
        </div>

        <div>
            <div class="section-title">DEDUCTIONS</div>
            {!! $line('SSS Contribution', $amountFor($deductions, ['sss contribution', 'sss contri'])) !!}
            {!! $line('PHILHEALTH Contribution', $amountFor($deductions, ['philhealth'])) !!}
            {!! $line('PAGIBIG Contribution', $amountFor($deductions, ['pagibig', 'pag-ibig'])) !!}
            {!! $line('SSS Salary Loan', $amountFor($deductions, ['sss salary loan'])) !!}
            {!! $line('SSS Calamity Loan', $amountFor($deductions, ['sss calamity'])) !!}
            {!! $line('HDMF Salary Loan', $amountFor($deductions, ['hdmf salary'])) !!}
            {!! $line('HDMF Calamity Loan', $amountFor($deductions, ['hdmf calamity'])) !!}
            {!! $line('Jewelry', $amountFor($deductions, ['jewelry'])) !!}
            {!! $line('Vale', $amountFor($deductions, ['vale'])) !!}
            {!! $line('Retention', $amountFor($deductions, ['retention'])) !!}
            {!! $line('Charge', $amountFor($deductions, ['charge'])) !!}
            {!! $line('Other Charges', $amountFor($deductions, ['other'])) !!}
            {!! $line('Improper Uniform', $amountFor($deductions, ['uniform'])) !!}
            <div class="summary-row">
                <span>Total Deductions</span>
                <span>:</span>
                <span class="amount">{{ $money($slip['deductions_total'] ?? 0) }}</span>
            </div>
        </div>
    </div>

    <table class="charges-table">
        <thead>
            <tr>
                <th>Date</th>
                <th>Add./Exist</th>
                <th>Deduction</th>
                <th>Balance</th>
                <th>Remarks</th>
            </tr>
        </thead>
        <tbody>
            @forelse($otherCharges as $charge)
                <tr>
                    <td class="text-center">{{ $slip['pay_out_period'] ?? '' }}</td>
                    <td></td>
                    <td class="text-right">({{ number_format((float) ($charge['amount'] ?? 0), 2) }})</td>
                    <td></td>
                    <td>{{ $charge['label'] ?? 'OTHER CHARGES' }}</td>
                </tr>
            @empty
                <tr><td>&nbsp;</td><td></td><td></td><td></td><td class="text-center fw-bold">OTHER CHARGES</td></tr>
            @endforelse
            @for($i = count($otherCharges); $i < 3; $i++)
                <tr><td>&nbsp;</td><td></td><td></td><td></td><td></td></tr>
            @endfor
        </tbody>
    </table>

    <div class="signatures">
        <div>
            <div class="signature-block">
                <div class="signature-label">Prepared by:</div>
                <div class="signature-name">{{ $plain($settings['prepared_by_name'] ?? null, '') }}</div>
                <div>{{ $plain($settings['prepared_by_position'] ?? null, '') }}</div>
            </div>
            <div class="signature-block">
                <div class="signature-label">Approved by:</div>
                <div class="signature-name">{{ $plain($settings['approved_by_name'] ?? null, '') }}</div>
                <div>{{ $plain($settings['approved_by_position'] ?? null, '') }}</div>
            </div>
        </div>

        <div></div>

        <div class="support-block">
            <div>Received by : <span class="received-line">&nbsp;</span></div>
            <div>Date : <span class="received-line">&nbsp;</span></div>

                <div class="support-note">
                    Should verification be needed to determine the authenticity of the<br>
                    information stated in this document, please contact the following:
                </div>
            <div class="support-email">{{ $plain($settings['support_email'] ?? null, 'hrsupport@adgi.ph') }}</div>
        </div>
    </div>
</section>
@endforeach

<script src="{{ asset('js/report/payslip_print.js') }}"></script>
</body>
</html>
