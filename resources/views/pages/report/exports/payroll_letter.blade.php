<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
@page { size: letter portrait; margin: .75in .25in .75in .25in; }
body { margin: 0; color: #000; font-family: Tahoma, DejaVu Sans, Arial, sans-serif; font-size: 10px; }
.letter { width: 100%; }
.header { width: 100%; border-collapse: collapse; margin: 0; }
.header td { border: 0; padding: 0; vertical-align: middle; }
.logo-cell { vertical-align: middle; }
.logo-cell img { display: block; width: 90px; height: 64px; object-fit: contain; }
.company-cell { width: 80%; padding-left: 2px !important; }
.company-name { font-size: 22px; font-weight: 700; line-height: 1.08; }
.company-detail { font-size: 9px; line-height: 1.2; }
.spacer-1 { height: 10px; }
.meta { border-collapse: collapse; width: 100%; line-height: 1.15; }
.meta td { padding: 1px 0; vertical-align: top; }
.date-row { height: 19px; }
.subject-row { min-height: 18px; }
.recipient-row { height: 21px; }
.body-row { height: 34px; vertical-align: top !important; }
.letter-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 10px; }
.letter-table { margin-top: 2px; }
.letter-table thead { display: table-header-group; }
.letter-table tr { page-break-inside: avoid; }
.letter-table th, .letter-table td { border: 1px solid #000; padding: 2px 3px; line-height: 1.1; vertical-align: middle; }
.letter-table th { background: #fff; color: #000; font-weight: 700; text-align: center; }
.letter-table th:nth-child(1), .letter-table td:nth-child(1) { text-align: center; }
.letter-table th:nth-child(6), .letter-table td:nth-child(6) { text-align: right; }
.letter-table th:nth-child(7), .letter-table td:nth-child(7) { text-align: center; }
.department td { font-weight: 700; text-align: left !important; }
.letter-totals { width: 50.5%; margin: 0 0 0 auto; border-collapse: collapse; table-layout: fixed; }
.letter-totals td { width: 76%; border: 1px solid #000; padding: 2px 3px; line-height: 1.1; text-align: right; }
.letter-totals td.amount { width: 24%; padding-right: 6px; white-space: nowrap; }
.letter-totals .total-final td { font-weight: 700; border-bottom: 2px double #000; }
.closing { margin: 13px 0 0; }
.prepared { margin-top: 20px; page-break-inside: avoid; }
.signature-label { margin: 0; }
.signature-name { margin-top: 20px; font-weight: 700; }
.signature-position { margin-top: 2px; font-size: 8px; }
.reviewed-approved { width: 100%; border-collapse: collapse; margin-top: 18px; page-break-inside: avoid; }
.reviewed-approved td { width: 50%; border: 0; padding: 0; vertical-align: top; }
</style>
</head>
<body>
@php
    $layout = $layout ?? \App\Services\Report\PayrollLetterLayoutSpec::definition();
    $logoAreaWidth = $layout['pdf_logo_width'];
    $address = trim((string) ($settings['address'] ?? ''));
    if ($address !== '' && !str_starts_with(strtolower($address), 'office:')) $address = 'Office: ' . $address;
    $contact = trim((string) ($settings['contact_number'] ?? ''));
    if ($contact !== '' && !str_starts_with(strtolower($contact), 'contact:')) $contact = 'Contact: ' . $contact;
    $email = trim((string) ($settings['email'] ?? ''));
    if ($email !== '' && !str_starts_with(strtolower($email), 'email:')) $email = 'Email: ' . $email;
@endphp
<div class="letter">
    <table class="header"><tr>
        <td class="logo-cell" style="width: {{ $logoAreaWidth }};">@if(!empty($settings['logo_data_uri']))<img src="{{ $settings['logo_data_uri'] }}" alt="Company logo">@endif</td>
        <td class="company-cell" style="width: calc(100% - {{ $logoAreaWidth }});">
            <div class="company-name">{{ $settings['company_name'] ?? '' }}</div>
            @if(($settings['show_address'] ?? false) && $address !== '')<div class="company-detail">{{ $address }}</div>@endif
            @if(($settings['show_contact_number'] ?? false) && $contact !== '')<div class="company-detail">{{ $contact }}</div>@endif
            @if(($settings['show_email'] ?? false) && $email !== '')<div class="company-detail">{{ $email }}</div>@endif
        </td>
    </tr></table>
    <div class="spacer-1"></div>
    <table class="meta">
        <tr class="date-row"><td>{{ $letter_date ?? '' }}</td></tr>
        @php $subjectText = (string) ($subject ?? ''); $subjectParts = [$subjectText, '']; if (mb_strlen($subjectText) > 105) { $subjectCut = mb_strrpos(mb_substr($subjectText, 0, 105), ' '); $subjectCut = $subjectCut === false ? 105 : $subjectCut; $subjectParts = [mb_substr($subjectText, 0, $subjectCut), ltrim(mb_substr($subjectText, $subjectCut))]; } @endphp
        <tr class="subject-row"><td><b>Subject:</b> {{ $subjectParts[0] }}</td></tr>
        @if($subjectParts[1] !== '')<tr class="subject-row"><td>{{ ltrim($subjectParts[1]) }}</td></tr>@endif
        <tr class="recipient-row"><td><b>To:</b> {{ $settings['recipient'] ?? '' }}</td></tr>
        <tr class="body-row"><td>{!! nl2br(e($body ?? '')) !!}</td></tr>
    </table>
    <table class="letter-table">
        <colgroup>@foreach($layout['columns'] as $column)<col style="width: {{ $layout['pdf_widths'][$column] }};">@endforeach</colgroup>
        <thead><tr><th>No.</th><th>Employee ID.</th><th>Employee Name</th><th>Position</th><th>Account Number</th><th>Amount</th><th>Thru</th></tr></thead>
        <tbody>
        @php $number = 1; $department = null; $groupedRows = []; foreach ($rows as $row) $groupedRows[(string) ($row['department'] ?? 'Unassigned')][] = $row; $presentationRows = array_merge(...array_values($groupedRows ?: [[]])); @endphp
        @foreach($presentationRows as $row)
            @if($department !== ($row['department'] ?? 'Unassigned')) @php $department = $row['department'] ?? 'Unassigned'; @endphp<tr class="department"><td colspan="7">DEPARTMENT: {{ $department }}</td></tr>@endif
            <tr><td>{{ $number++ }}</td><td>{{ $row['employee_no'] }}</td><td>{{ $row['employee_name'] }}</td><td>{{ $row['position'] }}</td><td>{{ $row['account_no'] }}</td><td>{{ number_format((float) ($row['amount'] ?? 0), 2) }}</td><td>{{ $thru ?? 'ATM' }}</td></tr>
        @endforeach
        </tbody>
    </table>
    <table class="letter-totals">
        <tr><td>GRAND TOTAL SALARY</td><td class="amount">{{ number_format((float) ($total ?? 0), 2) }}</td></tr>
        <tr class="total-final"><td>TOTAL {{ $thru ?? 'ATM' }} SALARY</td><td class="amount">{{ number_format((float) ($total ?? 0), 2) }}</td></tr>
    </table>
    <p class="closing">{{ $settings['closing'] ?? 'Thank you.' }}</p>
    <div class="prepared"><p class="signature-label">{{ $settings['prepared_by_label'] ?? 'Prepared by:' }}</p><p class="signature-name">{{ $settings['prepared_by_name'] ?? '' }}</p><p class="signature-position">{{ $settings['prepared_by_position'] ?? '' }}</p></div>
    <table class="reviewed-approved"><tr>
        <td><p class="signature-label">{{ $settings['reviewed_by_label'] ?? 'Reviewed by:' }}</p><p class="signature-name">{{ $settings['reviewed_by_name'] ?? '' }}</p><p class="signature-position">{{ $settings['reviewed_by_position'] ?? '' }}</p></td>
        <td><p class="signature-label">{{ $settings['approved_by_label'] ?? 'Approved by:' }}</p><p class="signature-name">{{ $settings['approved_by_name'] ?? '' }}</p><p class="signature-position">{{ $settings['approved_by_position'] ?? '' }}</p></td>
    </tr></table>
    @if(!empty($settings['footer_notes']))<p>{{ $settings['footer_notes'] }}</p>@endif
</div>
</body>
</html>
