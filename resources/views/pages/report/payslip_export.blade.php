<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>{{ $title ?? 'Payslip Template' }}</title>
<style>
    @page { size: A4 landscape; margin: 8mm; }
    body { font-family: "Times New Roman", Times, serif; font-size: 11pt; color: #000; }
    table { border-collapse: collapse; }
    .sheet { width: 100%; border-right: 2px solid #002cff; margin-bottom: 24px; page-break-after: always; }
    .sheet:last-child { page-break-after: auto; }
    .top { border-bottom: 1px solid #000; }
    .company-name { font-weight: bold; font-size: 12pt; }
    .copy-label { color: #f00; font-weight: bold; font-style: italic; text-align: center; }
    .bold { font-weight: bold; }
    .center { text-align: center; }
    .right { text-align: right; }
    .section { font-weight: bold; text-align: center; padding-top: 6px; }
    .line-amount { text-align: right; min-width: 90px; }
    .green-mark { color: #008000; font-weight: bold; }
    .summary { font-weight: bold; border-top: 1px solid #000; }
    .charges th { background: #000; color: #fff; border: 1px solid #000; text-align: center; font-weight: bold; }
    .charges td { border: 1px solid #000; height: 18px; }
    .signature-line { border-bottom: 1px solid #000; }
    .support-note { font-style: italic; }
    .support-email { color: #f00; font-weight: bold; text-align: center; }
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

    $amountFor = function (array $lines, array $needles, array $excludedNeedles = []): float {
        foreach ($lines as $line) {
            $label = strtolower((string) ($line['label'] ?? ''));
            if (collect($excludedNeedles)->contains(fn (string $needle): bool => str_contains($label, strtolower($needle)))) {
                continue;
            }
            foreach ($needles as $needle) {
                if (str_contains($label, strtolower($needle))) {
                    return (float) ($line['amount'] ?? 0);
                }
            }
        }

        return 0.0;
    };

    $lineCells = function (string $label, $value = null, bool $mark = true, bool $showNumericZero = false) use ($money) {
        $display = is_numeric($value)
            ? ($showNumericZero ? number_format((float) $value, 2) : $money($value))
            : (trim((string) ($value ?? '')) ?: '#N/A');
        return '<td>' . e($label) . '</td><td>:</td><td class="green-mark">' . ($mark ? "'" : '') . '</td><td class="line-amount">' . e($display) . '</td>';
    };
@endphp

@forelse($slips as $slip)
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
<table class="sheet" cellpadding="2" cellspacing="0">
    <tr class="top">
        <td colspan="5" rowspan="2">
            <table cellpadding="0" cellspacing="0">
                <tr>
                    @if(($settings['show_logo'] ?? true) && !empty($settings['logo_url']))
                        <td style="width:54px;"><img src="{{ $settings['logo_url'] }}" alt="Logo" style="width:46px;height:46px;object-fit:contain;"></td>
                    @endif
                    <td>
                        <div class="company-name">{{ $plain($slip['branch_name'] ?? null, 'Unassigned Branch') }}</div>
                        <div class="bold">{{ $plain($slip['branch_address'] ?? null, 'No branch address recorded') }}</div>
                    </td>
                </tr>
            </table>
        </td>
        <td colspan="4" class="copy-label">{{ $plain($settings['copy_label'] ?? null, 'OFFICE COPY') }}</td>
        <td colspan="3"></td>
    </tr>
    <tr class="top"><td colspan="7"></td></tr>
    <tr>
        <td>Name of employee</td><td>:</td><td colspan="4" class="bold">{{ $plain($slip['employee_name'] ?? null) }}</td>
        <td>Department</td><td>:</td><td colspan="4" class="bold">{{ $plain($slip['department_name'] ?? null) }}</td>
    </tr>
    <tr class="top">
        <td>Employee No.</td><td>:</td><td colspan="4" class="bold">{{ $plain($slip['employee_no'] ?? null) }}</td>
        <td>Position</td><td>:</td><td colspan="4" class="bold">{{ $plain($slip['position_name'] ?? null) }}</td>
    </tr>

    <tr><td colspan="12">&nbsp;</td></tr>
    <tr>
        {!! $lineCells('Pay out Period', $slip['pay_out_period'] ?? null, false) !!}
        <td colspan="4" class="section">Gross Pay</td>
        <td colspan="4" class="section">DEDUCTIONS</td>
    </tr>
    <tr>
        {!! $lineCells('Cut-off Period', $slip['cutoff_period'] ?? null, false) !!}
        {!! $lineCells('Semi Monthly Basic Pay', $salary) !!}
        {!! $lineCells('SSS Contribution', $amountFor($deductions, ['sss contribution', 'sss contri'], ['loan'])) !!}
    </tr>
    <tr>
        {!! $lineCells('Monthly Salary', $slip['monthly_salary'] ?? 0) !!}
        {!! $lineCells('Paid Leave Used') !!}
        {!! $lineCells('PHILHEALTH Contribution', $amountFor($deductions, ['philhealth'])) !!}
    </tr>
    <tr>
        {!! $lineCells('Basic Pay (Semi-monthly)', $slip['semi_monthly_salary'] ?? 0) !!}
        {!! $lineCells('Overtime Pay', $overtime) !!}
        {!! $lineCells('PAGIBIG Contribution', $amountFor($deductions, ['pagibig', 'pag-ibig'], ['loan'])) !!}
    </tr>
    <tr>
        {!! $lineCells('Daily Rate', $slip['daily_rate'] ?? 0) !!}
        {!! $lineCells('RD - Overtime Pay') !!}
        {!! $lineCells('SSS Salary Loan', $amountFor($deductions, ['sss salary loan'])) !!}
    </tr>
    <tr>
        <td colspan="4" class="section">Regular Days</td>
        {!! $lineCells('Night Shift Pay') !!}
        {!! $lineCells('SSS Calamity Loan', $amountFor($deductions, ['sss calamity'])) !!}
    </tr>
    <tr>
        {!! $lineCells('Days Worked', $slip['attendance']['days_worked'] ?? 0, true, true) !!}
        {!! $lineCells('Night Shift Overtime Pay') !!}
        {!! $lineCells('Pag-IBIG Multi-Purpose Loan', $amountFor($deductions, ['hdmf salary', 'pagibig multi-purpose loan', 'pag-ibig multi-purpose loan'])) !!}
    </tr>
    <tr>
        {!! $lineCells('Leave Used', $slip['attendance']['leave_used'] ?? 0, true, true) !!}
        {!! $lineCells('Regular Holiday Pay') !!}
        {!! $lineCells('HDMF Calamity Loan', $amountFor($deductions, ['hdmf calamity'])) !!}
    </tr>
    <tr>
        {!! $lineCells('Overtime per Hour', $slip['attendance']['overtime_per_hour'] ?? 0, true, true) !!}
        {!! $lineCells('SNW Holiday Pay') !!}
        {!! $lineCells('Jewelry', $amountFor($deductions, ['jewelry'])) !!}
    </tr>
    <tr>
        {!! $lineCells('RD - Overtime per Hour', $slip['attendance']['rest_day_overtime_per_hour'] ?? 0, true, true) !!}
        {!! $lineCells('R - Holiday Overtime Pay') !!}
        {!! $lineCells('Cash Advance / Vale', $amountFor($deductions, ['cash advance', 'vale', 'bale'])) !!}
    </tr>
    <tr>
        {!! $lineCells('Night Shift', $slip['attendance']['night_shift_hours'] ?? 0, true, true) !!}
        {!! $lineCells('SNW - Holiday Overtime Pay') !!}
        {!! $lineCells('Retention', $amountFor($deductions, ['retention'])) !!}
    </tr>
    <tr>
        {!! $lineCells('Night Shift Overtime', $slip['attendance']['night_shift_overtime_hours'] ?? 0, true, true) !!}
        {!! $lineCells('RH x Rest Day Pay') !!}
        {!! $lineCells('Charge', $amountFor($deductions, ['charge'])) !!}
    </tr>
    <tr>
        <td colspan="4" class="section">Holidays</td>
        {!! $lineCells('SNW x Rest Day Pay') !!}
        {!! $lineCells('Other Charges', $amountFor($deductions, ['other'])) !!}
    </tr>
    <tr>
        {!! $lineCells('Regular Holiday Worked') !!}
        {!! $lineCells('Meal Allowance', $amountFor($earnings, ['meal'])) !!}
        {!! $lineCells('Improper Uniform', $amountFor($deductions, ['uniform'])) !!}
    </tr>
    <tr>
        {!! $lineCells('SNW - Holiday Worked') !!}
        {!! $lineCells('Days Worked Adjustment') !!}
        <td colspan="2" class="bold">Total Deductions</td><td>:</td><td colspan="1" class="summary right">{{ $money($slip['deductions_total'] ?? 0) }}</td>
    </tr>
    <tr>
        {!! $lineCells('R - Holiday - Overtime') !!}
        {!! $lineCells('Adjustment', $amountFor($earnings, ['adjustment'])) !!}
        <td colspan="4"></td>
    </tr>
    <tr>
        {!! $lineCells('SNW - Holiday - Overtime') !!}
        {!! $lineCells('Service Charge', $serviceCharge) !!}
        <td colspan="4"></td>
    </tr>
    <tr>
        {!! $lineCells('RH x Rest Day Worked') !!}
        {!! $lineCells('Lates', $lateDeduction > 0 ? -1 * $lateDeduction : 0) !!}
        <td colspan="4"></td>
    </tr>
    <tr>
        {!! $lineCells('SNW x Rest Day Worked') !!}
        {!! $lineCells('Undertime', $undertimeDeduction > 0 ? -1 * $undertimeDeduction : 0) !!}
        <td colspan="4"></td>
    </tr>
    <tr>
        <td colspan="4"></td>
        <td colspan="2" class="bold right">Total Gross Pay</td><td>:</td><td class="summary right">{{ $money($slip['earnings_total'] ?? 0) }}</td>
        <td colspan="4"></td>
    </tr>
    <tr>
        <td colspan="4"></td>
        <td colspan="2" class="bold right">Net Pay</td><td>:</td><td class="summary right">{{ $money($slip['net_amount'] ?? 0) }}</td>
        <td colspan="4"></td>
    </tr>

    <tr><td colspan="12">&nbsp;</td></tr>
    <tr>
        <td colspan="2"></td>
        <td colspan="8">
            <table class="charges" width="100%" cellpadding="2" cellspacing="0">
                <tr>
                    <th>Date</th><th>Add./Exist</th><th>Deduction</th><th>Balance</th><th>Remarks</th>
                </tr>
                @forelse($otherCharges as $charge)
                    <tr>
                        <td class="center">{{ $slip['pay_out_period'] ?? '' }}</td>
                        <td></td>
                        <td class="right">({{ number_format((float) ($charge['amount'] ?? 0), 2) }})</td>
                        <td></td>
                        <td>{{ $charge['label'] ?? 'OTHER CHARGES' }}</td>
                    </tr>
                @empty
                    <tr><td>&nbsp;</td><td></td><td></td><td></td><td class="center bold">OTHER CHARGES</td></tr>
                @endforelse
                @for($i = count($otherCharges); $i < 3; $i++)
                    <tr><td>&nbsp;</td><td></td><td></td><td></td><td></td></tr>
                @endfor
            </table>
        </td>
        <td colspan="2"></td>
    </tr>

    <tr><td colspan="12">&nbsp;</td></tr>
    <tr>
        <td colspan="4">Generated by:</td>
        <td colspan="4"></td>
        <td colspan="4">Received by : <span class="signature-line">&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;</span></td>
    </tr>
    <tr>
        <td colspan="4" class="bold">{{ $plain($settings['generated_by_name'] ?? $settings['prepared_by_name'] ?? null, '') }}</td>
        <td colspan="4"></td>
        <td colspan="4">Date : <span class="signature-line">&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;</span></td>
    </tr>
    <tr>
        <td colspan="4">{{ $plain($settings['generated_by_position'] ?? $settings['prepared_by_position'] ?? null, '') }}</td>
        <td colspan="4"></td>
        <td colspan="4"></td>
    </tr>
    <tr><td colspan="12">&nbsp;</td></tr>
    <tr>
        <td colspan="4">Company:</td>
        <td colspan="4"></td>
        <td colspan="4" rowspan="3" class="support-note">
            Should verification is needed to determine the authenticity of the information stated in this document, please contact the following:<br>
            <div class="support-email">{{ $plain($settings['support_email'] ?? null, 'hrsupport@adgi.ph') }}</div>
        </td>
    </tr>
    <tr>
        <td colspan="4" class="bold">{{ $plain($settings['company_name'] ?? null, '') }}</td>
        <td colspan="4"></td>
    </tr>
    <tr>
        <td colspan="4">Location: {{ $plain($settings['company_address'] ?? null, '') }}</td>
        <td colspan="4"></td>
    </tr>
</table>
@empty
<table class="sheet" cellpadding="6" cellspacing="0">
    <tr>
        <td class="company-name">{{ $plain($settings['company_name'] ?? null, 'A&D GROUP INCORPORATED') }}</td>
    </tr>
    <tr>
        <td>No payslip records found for the selected filters.</td>
    </tr>
</table>
@endforelse
</body>
</html>
