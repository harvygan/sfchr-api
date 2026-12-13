<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $title ?? 'Payslip' }}</title>
    <style>
        @page { size: 8.5in 13in; margin: 0.36in 0.12in 0.33in 0.54in; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; background: #fff; color: #000; font: 11px "Times New Roman", Times, serif; }
        .payslip-page { width: 7.84in; margin: 0 auto; }
        .company-details { position: relative; padding: 17px 22px 15px; border-top: 2px solid #000; border-bottom: 2px solid #000; line-height: 1.25; }
        .company-logo { position: absolute; top: 8px; right: 22px; width: 58px; height: 44px; object-fit: contain; }
        .company-name { font-weight: 700; }
        .company-address, .company-email { margin-top: 2px; }
        .title-and-employee { border-bottom: 2px solid #000; }
        .payslip-title { margin: 16px 0 1px; text-align: center; font-size: 13px; font-weight: 700; }
        .period { margin-bottom: 14px; text-align: center; font-size: 11px; font-weight: 700; text-transform: uppercase; }
        .employee-details { width: 100%; padding: 0 22px 14px; border-collapse: collapse; }
        .employee-details td { width: 50%; padding: 3px 12px 3px 0; vertical-align: top; }
        .label { font-weight: 700; }
        .summary-grid { width: 100%; border-collapse: separate; border-spacing: 7px 0; margin-top: 14px; table-layout: fixed; }
        .summary-grid > tbody > tr > td { width: 50%; padding: 0; vertical-align: top; }
        .summary-card { width: 100%; }
        .section-heading { position: relative; margin: 0; padding: 5px 12px 3px; border-bottom: 1px solid #000; text-align: center; font-weight: 700; }
        .line-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .line-table td { min-height: 18px; padding: 3px 8px; line-height: 1.2; vertical-align: top; }
        .line-table .amount { width: 76px; text-align: right; white-space: nowrap; }
        .total-row { width: 100%; min-height: 23px; margin-top: 3px; padding: 5px 8px; border-top: 1px solid #000; border-bottom: 1px solid #000; font-weight: 700; }
        .total-row .amount { float: right; text-align: right; }
        .net-pay { width: calc(50% - 7px); margin: 22px 7px 0 0; }
        .employer-note { margin: 8px 8px 0; font-size: 10px; line-height: 1.25; }
        .employee-id { margin-top: 2px; }
        tr { page-break-inside: avoid; break-inside: avoid; }
        @media screen {
            body { padding: 18px; background: #f3f4f6; }
            .payslip-page { min-height: 10in; padding: 0.35in; background: #fff; box-shadow: 0 2px 12px rgba(0,0,0,.15); }
        }
        @media print {
            html, body { width: 8.5in; }
            body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>
@php
    $money = static fn ($value): string => number_format((float) ($value ?? 0), 2);
    $coverageLabels = [
        'cutoff' => 'Regular Cut-Off',
        'weekly' => 'Weekly',
        'custom' => 'Custom Coverage',
    ];
    $breakdown = $utility_breakdown ?? ['earnings' => [], 'deductions' => []];
    $employerContributions = collect($breakdown['deductions'] ?? [])->sum('employer_amount');
    $coverageFrom = $period['coverage_from'] ?? null;
    $coverageTo = $period['coverage_to'] ?? null;
@endphp

<section class="payslip-page">
    <header class="company-details">
        @if (!empty($settings['show_logo']) && !empty($settings['logo_url']))
            <img class="company-logo" src="{{ $settings['logo_url'] }}" alt="Company logo">
        @endif
        <div class="company-name">{{ $settings['company_name'] ?? 'St. Ferdinand College' }}</div>
        @if (!empty($settings['company_address']))
            <div class="company-address">{{ $settings['company_address'] }}</div>
        @endif
        @if (filled($settings['support_email'] ?? null))
            <div class="company-email">{{ $settings['support_email'] }}</div>
        @endif
    </header>

    <div class="title-and-employee">
        <div class="payslip-title">PAYSLIP</div>
        <div class="period">{{ $period['month_label'] }} {{ $period['year'] }} — {{ $period['title'] }}</div>
        <table class="employee-details">
            <tr>
                <td><span class="label">Name of Employee:</span> {{ $employee['name'] ?: '—' }}</td>
                <td><span class="label">Employee No.:</span> {{ $employee['code'] ?: '—' }}</td>
            </tr>
            <tr>
                <td><span class="label">Payroll Period:</span> {{ $period['title'] }}</td>
                <td><span class="label">Coverage:</span> {{ $coverageLabels[$period['coverage_type']] ?? $period['coverage_type'] }}</td>
            </tr>
            <tr>
                <td><span class="label">Coverage From:</span> {{ $coverageFrom ? \Illuminate\Support\Carbon::parse($coverageFrom)->format('F j, Y') : '—' }}</td>
                <td><span class="label">Coverage To:</span> {{ $coverageTo ? \Illuminate\Support\Carbon::parse($coverageTo)->format('F j, Y') : '—' }}</td>
            </tr>
        </table>
    </div>

    <table class="summary-grid">
        <tr>
            <td>
                <div class="summary-card">
                    <div class="section-heading">Gross Pay</div>
                    <table class="line-table">
                        @forelse ($breakdown['earnings'] ?? [] as $earning)
                            <tr><td>{{ $earning['label'] }}</td><td class="amount">{{ $money($earning['amount'] ?? 0) }}</td></tr>
                        @empty
                            <tr><td colspan="2">—</td></tr>
                        @endforelse
                    </table>
                    <div class="total-row">TOTAL GROSS PAY <span class="amount">{{ $money($summary['gross_pay'] ?? 0) }}</span></div>
                </div>
            </td>
            <td>
                <div class="summary-card">
                    <div class="section-heading">Deductions</div>
                    <table class="line-table">
                        @forelse ($breakdown['deductions'] ?? [] as $deduction)
                            <tr><td>{{ $deduction['label'] }}</td><td class="amount">{{ $money($deduction['amount'] ?? 0) }}</td></tr>
                        @empty
                            <tr><td colspan="2">—</td></tr>
                        @endforelse
                    </table>
                    <div class="total-row">TOTAL DEDUCTIONS <span class="amount">{{ $money($summary['total_deductions'] ?? 0) }}</span></div>
                    @if (abs((float) $employerContributions) >= 0.00001)
                        <div class="employer-note">Employer contributions (not deducted from net pay): {{ $money($employerContributions) }}</div>
                    @endif
                </div>
            </td>
        </tr>
    </table>

    <div class="total-row net-pay">NET PAY <span class="amount">{{ $money($summary['net_pay'] ?? 0) }}</span></div>
</section>
</body>
</html>
