@php
    $capacity = $layout['capacity'];
    $usedRows = count($rows);
    $percentages = $layout['column_percentages'];
@endphp
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        @page { size: letter portrait; margin: .75in .7in; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #111; font-family: Tahoma, Arial, sans-serif; font-size: 11pt; }
        .report { width: 100%; text-align: center; }
        .company-title, .report-title { width: 100%; margin: 0; font-weight: bold; white-space: nowrap; overflow: visible; text-align: center; }
        .company-title { font-size: 18pt; line-height: 22.2pt; height: 22.2pt; }
        .report-title { font-size: 18pt; line-height: 22.2pt; height: 22.2pt; }
        .header-gap { height: 0; }
        .report-table { width: 100%; border-collapse: collapse; table-layout: fixed; text-align: left; }
        .report-table col:nth-child(1) { width: {{ $percentages['B'] }}%; }
        .report-table col:nth-child(2) { width: {{ $percentages['C'] }}%; }
        .report-table col:nth-child(3) { width: {{ $percentages['D'] }}%; }
        .report-table col:nth-child(4) { width: {{ $percentages['E'] }}%; }
        .report-table th, .report-table td { border: 1px solid #111; padding: 0 4pt; vertical-align: bottom; line-height: 15.6pt; height: 15.6pt; }
        .report-table th { height: 14.4pt; line-height: 14.4pt; font-size: 10pt; font-weight: bold; text-align: center; white-space: nowrap; }
        .report-table td.type { text-align: center; }
        .report-table td.amount { text-align: right; white-space: nowrap; }
        .report-table tr.reserved-detail-row td { border: 1px solid #111; }
        .report-table tr.total td { height: 15pt; line-height: 15pt; font-weight: bold; border-top: 1px solid #111; border-bottom: 3px double #111; }
        .report-table tr.total td:first-child { text-align: right; }
        .signature-grid { width: 100%; border-collapse: collapse; table-layout: fixed; text-align: left; page-break-inside: avoid; }
        .signature-grid td { width: 50%; border: 0; padding: 0; vertical-align: bottom; }
        .signature-grid .before-prepared td { height: 29.4pt; line-height: 0; }
        .signature-grid .label td { height: 14.4pt; line-height: 14.4pt; }
        .signature-grid .label-to-name td { height: 28.8pt; line-height: 0; }
        .signature-grid .name td { height: 14.4pt; line-height: 14.4pt; font-weight: bold; }
        .signature-grid .position td { height: 14.4pt; line-height: 14.4pt; font-size: 10pt; }
        .signature-grid .section-gap td { height: 28.8pt; line-height: 0; }
    </style>
</head>
<body>
<div class="report">
    <div class="company-title">{{ $settings['company_name'] ?? 'A&D GROUP INCORPORATED' }}</div>
    <div class="report-title">{{ $settings['report_title'] ?? 'Retention Payroll Deduction Summary' }}</div>
    <div class="header-gap"></div>

    <table class="report-table">
        <colgroup><col><col><col><col></colgroup>
        <thead><tr>@foreach($headers as $header)<th>{{ $header }}</th>@endforeach</tr></thead>
        <tbody>
        @foreach($rows as $row)
            <tr class="employee-detail-row">
                <td>{{ $row['employee_no'] }}</td>
                <td>{{ $row['employee_name'] }}</td>
                <td class="type">{{ $row['retention_type'] }}</td>
                <td class="amount">{{ number_format($row['amount'], 2) }}</td>
            </tr>
        @endforeach
        @for($slot = $usedRows; $slot < $capacity; $slot++)
            <tr class="reserved-detail-row"><td></td><td></td><td></td><td></td></tr>
        @endfor
        </tbody>
        <tfoot><tr class="total"><td colspan="3">TOTAL</td><td class="amount">{{ number_format($total, 2) }}</td></tr></tfoot>
    </table>

    <table class="signature-grid">
        <tr class="before-prepared"><td colspan="2"></td></tr>
        <tr class="label"><td>{{ $settings['prepared_label'] ?? 'Prepared by:' }}</td><td>{{ $settings['checked_label'] ?? 'Checked by:' }}</td></tr>
        <tr class="label-to-name"><td colspan="2"></td></tr>
        <tr class="name"><td>{{ $settings['prepared_name'] ?? '' }}</td><td>{{ $settings['checked_name'] ?? '' }}</td></tr>
        <tr class="position"><td>{{ $settings['prepared_position'] ?? '' }}</td><td>{{ $settings['checked_position'] ?? '' }}</td></tr>
        <tr class="section-gap"><td colspan="2"></td></tr>
        <tr class="label"><td>{{ $settings['reviewed_label'] ?? 'Reviewed by:' }}</td><td>{{ $settings['approved_label'] ?? 'Approved by:' }}</td></tr>
        <tr class="label-to-name"><td colspan="2"></td></tr>
        <tr class="name"><td>{{ $settings['reviewed_name'] ?? '' }}</td><td>{{ $settings['approved_name'] ?? '' }}</td></tr>
        <tr class="position"><td>{{ $settings['reviewed_position'] ?? '' }}</td><td>{{ $settings['approved_position'] ?? '' }}</td></tr>
    </table>
</div>
</body>
</html>
