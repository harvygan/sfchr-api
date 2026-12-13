@php
    $paperSize = in_array($settings->paper_size, ['letter', 'legal', 'a4'], true) ? $settings->paper_size : 'letter';
    $paperDimensions = [
        'letter' => ['8.5in', '11in'],
        'legal' => ['8.5in', '14in'],
        'a4' => ['8.27in', '11.69in'],
    ];
    [$paperWidth, $paperHeight] = $paperDimensions[$paperSize];
    $advanceAmount = $filing->approved_advance_amount ?? $filing->requested_amount;
    $printAmount = static fn ($amount): string => $amount === null ? '' : number_format((float) $amount, 2);
    $isThirteenthMonth = $filing->benefit_type === 'thirteenth_month';
    $isBonus = $filing->benefit_type === 'bonus';
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>13th Month Advance Form - {{ $filing->employee_name_snapshot }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; color: #111; font: 11pt/1.35 Arial, sans-serif; background: #eef1f5; }
        .print-toolbar { display:flex; justify-content:flex-end; gap:8px; padding:16px; background:#eef1f5; }
        .print-toolbar button { border:0; border-radius:6px; padding:10px 16px; color:#fff; background:#1769d2; font-size:14px; cursor:pointer; }
        .print-toolbar .close-button { border:1px solid #667085; color:#344054; background:#fff; }
        .sheet { width:{{ $paperWidth }}; min-height:{{ $paperHeight }}; margin:0 auto 24px; padding:.42in .55in; background:#fff; }
        h1 { margin:0 0 18px; font-size:15pt; line-height:1.2; }
        .body-copy { margin:0 0 16px; padding-left:12px; text-align:justify; font-size:12pt; }
        .benefit-choice { display:inline-flex; align-items:baseline; gap:4px; white-space:nowrap; }
        .choice-box { display:inline-flex; align-items:center; justify-content:center; width:12px; height:12px; border:1px solid #111; font-size:9pt; font-weight:700; line-height:1; vertical-align:baseline; }
        .computation, .employee-signature, .signatories { width:100%; border-collapse:collapse; table-layout:fixed; }
        .computation { margin-top:10px; }
        .computation td { height:38px; padding:6px 9px; border:1px solid #222; vertical-align:middle; }
        .computation .label { font-weight:700; }
        .computation .expected-label,
        .computation .expected-value { vertical-align:top; }
        .amount-value { white-space:nowrap; }
        .amount-value .currency { display:inline-block; min-width:18px; font-weight:700; }
        .employee-signature td { height:76px; padding:7px 9px; border:1px solid #222; vertical-align:top; }
        .employee-signature .label,
        .signatories .label { display:block; font-weight:700; }
        .employee-signature .employee-name { padding-top:21px; text-align:center; font-weight:700; }
        .employee-signature .signature-line { height:47px; border-bottom:1px solid #222; }
        .signatories td { height:86px; padding:6px 9px; border:1px solid #222; vertical-align:top; }
        .signatories .label { min-height:23px; }
        .signatories .name { margin-top:17px; text-align:center; font-weight:700; text-decoration:underline; }
        .signatories .title { text-align:center; }
        .footer-note { margin-top:10px; font-size:9pt; }
        .bottom-rule { margin-top:18px; border:0; border-top:2px solid #222; }
        @page { size:{{ $paperSize }} portrait; margin:.35in; }
        @media print {
            body { background:#fff; }
            .print-toolbar { display:none; }
            .sheet { width:auto; min-height:0; margin:0; padding:0; }
        }
        @media screen and (max-width: 850px) {
            .sheet { width:100%; min-height:0; margin:0; padding:24px; }
            .body-copy { font-size:11pt; }
            .computation td { padding:5px; font-size:10pt; }
            .signatories td { padding:6px 5px; font-size:9.5pt; }
        }
        @media screen and (max-width: 575px) {
            .sheet { padding:18px 12px; }
            .body-copy { padding-left:0; }
            .computation td { padding:4px 3px; font-size:8.5pt; }
            .employee-signature td { padding:6px; font-size:9pt; }
            .signatories td { padding:5px 3px; font-size:8pt; }
            .signatories .name { margin-top:12px; }
        }
    </style>
</head>
<body>
    @unless(request()->boolean('preview'))
        <div class="print-toolbar">
            <button type="button" class="close-button" onclick="window.close()">Close</button>
            <button type="button" onclick="window.print()">Print 13th Month Advance Form</button>
        </div>
    @endunless

    <main class="sheet">
        <h1>TO WHOM IT MAY CONCERN:</h1>
        <p class="body-copy">
            This is to acknowledge that I partially advanced my
            <span class="benefit-choice"><span class="choice-box">{{ $isThirteenthMonth ? 'X' : '' }}</span> 13<sup>th</sup> month</span>
            / <span class="benefit-choice"><span class="choice-box">{{ $isBonus ? 'X' : '' }}</span> Bonus</span>
            pay as per computation below, and for this I authorize the SFC EMPLOYEES ASSOCIATION (SFCEA), INC. to receive/get the said amount from the school on my behalf.
        </p>

        <table class="computation" aria-label="13th month advance computation">
            <colgroup><col style="width:28%"><col style="width:22%"><col style="width:28%"><col style="width:22%"></colgroup>
            <tbody>
                <tr>
                    <td class="label">Monthly Salary:</td>
                    <td class="amount-value"><span class="currency">P</span>{{ $printAmount($figures['monthly_salary']) }}</td>
                    <td class="label" rowspan="2">Amount to be advanced:</td>
                    <td class="amount-value" rowspan="2"><span class="currency">P</span>{{ $printAmount($advanceAmount) }}</td>
                </tr>
                <tr>
                    <td class="label expected-label" rowspan="3">Expected half 13<sup>th</sup> month pay/Bonus:</td>
                    <td class="amount-value expected-value" rowspan="3"><span class="currency">P</span>{{ $printAmount($figures['expected_half_benefit']) }}</td>
                </tr>
                <tr>
                    <td class="label">Interest:</td>
                    <td class="amount-value"><span class="currency">P</span>{{ $printAmount($figures['interest_amount']) }}</td>
                </tr>
                <tr>
                    <td class="label">Net:</td>
                    <td class="amount-value"><span class="currency">P</span>{{ $printAmount($figures['net_amount']) }}</td>
                </tr>
            </tbody>
        </table>

        <table class="employee-signature" aria-label="Employee signature">
            <colgroup><col style="width:50%"><col style="width:50%"></colgroup>
            <tbody><tr>
                <td><span class="label">NAME:</span><div class="employee-name">{{ $filing->employee_name_snapshot }}</div></td>
                <td><span class="label">SIGNATURE:</span><div class="signature-line"></div></td>
            </tr></tbody>
        </table>

        <table class="signatories" aria-label="Signatories">
            <colgroup><col style="width:33.333%"><col style="width:33.333%"><col style="width:33.333%"></colgroup>
            <tbody><tr>
                <td>
                    <span class="label">{{ $settings->certified_correct_label }}</span>
                    <div class="name">{{ $settings->certified_correct_name }}</div>
                    <div class="title">{{ $settings->certified_correct_title }}</div>
                </td>
                <td>
                    <span class="label">{{ $settings->funds_available_label }}</span>
                    <div class="name">{{ $settings->funds_available_name }}</div>
                    <div class="title">{{ $settings->funds_available_title }}</div>
                </td>
                <td>
                    <span class="label">{{ $settings->approved_label }}</span>
                    <div class="name">{{ $settings->approved_name }}</div>
                    <div class="title">{{ $settings->approved_title }}</div>
                </td>
            </tr></tbody>
        </table>

        @if($settings->footer_notes)
            <footer class="footer-note">{{ $settings->footer_notes }}</footer>
        @endif
        <hr class="bottom-rule">
    </main>

    @if($settings->auto_print && !request()->boolean('preview'))
        <script>window.addEventListener('load', () => window.print());</script>
    @endif
</body>
</html>
