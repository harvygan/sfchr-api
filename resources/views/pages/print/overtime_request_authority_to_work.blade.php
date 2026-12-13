<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Request for Overtime / Authority to Work</title>
    <style>
        @page { size: A4 portrait; margin: 14mm 18mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #171717; font-family: "Times New Roman", serif; font-size: 10.5pt; }
        .sheet + .sheet { page-break-before: always; }
        .letterhead { display: table; width: 100%; border-bottom: 3px double #222; padding-bottom: 2mm; }
        .letterhead .logo, .letterhead .identity-head { display: table-cell; vertical-align: middle; }
        .letterhead .logo { width: 23mm; }
        .letterhead img { width: 19mm; height: 19mm; object-fit: contain; }
        .letterhead h1 { margin: 0; font-family: "Old English Text MT", "Old English", "Times New Roman", serif; font-size: 22pt; font-weight: normal; line-height: 1; }
        .letterhead p { margin: 1mm 0 0; font: 8pt Arial, sans-serif; }
        h2 { text-align: center; margin: 6mm 0 9mm; font-size: 14pt; }
        .identity { margin-left: 7mm; width: 78%; border-collapse: collapse; }
        .identity th { width: 42mm; text-align: left; white-space: nowrap; }
        .identity .colon { width: 6mm; }
        .identity td { padding: 1mm 0; vertical-align: bottom; }
        .identity .value { border-bottom: 1px solid #333; }
        .rule { border-top: 1px solid #222; margin: 9mm 0 6mm; }
        .reason-title { font-weight: bold; }
        .reason { min-height: 37mm; margin-top: 2mm; white-space: pre-wrap; overflow-wrap: anywhere; }
        .time-row { width: 100%; border-collapse: collapse; }
        .time-row td { width: 50%; padding-right: 6mm; vertical-align: bottom; }
        .time-row strong { white-space: nowrap; }
        .time-row span { display: inline-block; min-width: 35mm; border-bottom: 1px solid #333; }
        .pay-row { width: 100%; margin: 7mm 0 9mm; font-weight: bold; text-align: center; }
        .pay-row td { width: 50%; }
        .pay-check { font-family: "DejaVu Sans", sans-serif; }
        .employee-signature { text-align: center; margin: 7mm 0 6mm auto; width: 50%; }
        .employee-signature .line { border-bottom: 1px solid #222; min-height: 6mm; }
        .employee-signature small { display: block; font-size: 9pt; }
        .signatories { width: 100%; border-collapse: collapse; }
        .signatories td { width: 50%; padding: 5mm 7mm 2mm 0; vertical-align: top; }
        .signatory { page-break-inside: avoid; }
        .signatory label { display: block; margin-bottom: 8mm; font-size: 11pt; }
        .signatory .person { display: inline-block; max-width: 100%; font-weight: bold; text-transform: uppercase; border-bottom: 1px solid #222; text-align: left; }
        .signatory .role { margin-top: 1mm; font-size: 9pt; font-style: italic; text-align: left; }
        .signatory .state { margin-top: 1mm; font: 8pt Arial, sans-serif; color: #555; text-align: left; }
        .signatory.approved { width: 50%; margin: 0; }
        .note { margin-top: 4mm; font-size: 8pt; }
        @media screen { body { background: #eee; padding: 10mm; } .sheet { width: 210mm; min-height: 297mm; margin: 0 auto 10mm; padding: 14mm 18mm; background: white; } }
    </style>
</head>
<body>
@foreach(range(1, max(1, (int) $settings->request_copy_count)) as $copy)
    <main class="sheet">
        <header class="letterhead">
            <div class="logo">@if($settings->show_logo && (!isset($logo_exists) || $logo_exists))
                <img src="{{ $logo_data_uri ?? asset('images/company-logo/sfclogo.png') }}" alt="College logo">
            @endif</div>
            <div class="identity-head">
                <h1>{{ $settings->company_name ?: 'St. Ferdinand College' }}</h1>
                <p>{{ $settings->company_address ?: 'Sta. Ana St., Ilagan, Isabela 3300' }} &nbsp; {{ $settings->company_contact ?: '(078) 624-2125' }}</p>
            </div>
        </header>

        <h2>REQUEST FOR OVERTIME/AUTHORITY TO WORK</h2>
        <table class="identity"><tbody>
            <tr><th>Name of Employee</th><td class="colon">:</td><td class="value">{{ $employeeDisplayName }}</td></tr>
            <tr><th>Department</th><td class="colon">:</td><td class="value">{{ $employee->department?->name ?? '' }}</td></tr>
            <tr><th>Date of Request</th><td class="colon">:</td><td class="value">{{ $request->datefiling ? \Carbon\Carbon::parse($request->datefiling)->format('F j, Y') : '' }}</td></tr>
        </tbody></table>

        <div class="rule"></div>
        <div class="reason-title">Reason for Overtime/Authority to work beyond regular working hours:</div>
        <div class="reason">{{ $request->purpose }}</div>

        <table class="time-row"><tr>
            <td><strong>Inclusive Dates:</strong> <span>{{ $request->dincfdate ? \Carbon\Carbon::parse($request->dincfdate)->format('F j, Y') : '' }}@if($request->dinctdate && $request->dinctdate !== $request->dincfdate) to {{ \Carbon\Carbon::parse($request->dinctdate)->format('F j, Y') }}@endif</span></td>
            <td><strong>Time Duration:</strong> <span>{{ $requestDuration > 0 ? number_format($requestDuration, 2) . ' hours' : '' }}</span></td>
        </tr></table>
        @php($printPayMode = $request->pay_mode ?: (($request->appreq ?? '0') == '1' ? 'with_pay' : null))
        <table class="pay-row"><tr>
            <td>With Pay ( @if($printPayMode === 'with_pay')<span class="pay-check">&#10003;</span>@else&nbsp;@endif )</td>
            <td>Without Pay ( @if($printPayMode === 'without_pay')<span class="pay-check">&#10003;</span>@else&nbsp;@endif )</td>
        </tr></table>
        <div class="rule"></div>
        <div class="employee-signature"><div class="line">{{ $employeeDisplayName }}</div><small>(Signature of Requesting Employee)</small></div>

        <table class="signatories"><tbody><tr><td>
            <div class="signatory">
                <label>Endorsed by:</label>
                <div class="person">{{ $endorsedBy?->full_name ?? '' }}</div>
                <div class="role">Dean/Principal/Head</div>
                <div class="state">{{ (int) ($request->appnoted ?? 0) === 1 ? ($endorsedAt ?? 'Date unavailable') : 'Pending endorsement' }}</div>
            </div>
        </td><td>
            <div class="signatory">
                <label>Noted by:</label>
                <div class="person">{{ $notedBy?->full_name ?? '' }}</div>
                <div class="role">Vice President for Administration</div>
                <div class="state">{{ (int) ($request->apphead ?? 0) === 1 ? ($notedAt ?? 'Date unavailable') : 'Pending notation' }}</div>
            </div>
        </td></tr><tr><td colspan="2">
            <div class="signatory approved">
                <label>Approved:</label>
                <div class="person">{{ $finalApprovedBy?->full_name ?? '' }}</div>
                <div class="role">President</div>
                <div class="state">{{ (int) ($request->appreq ?? 0) === 1 ? ($approvedAt ?? 'Date unavailable') : 'Pending approval' }}</div>
            </div>
        </td></tr></tbody></table>
        @if($settings->footer_notes)<div class="note">{{ $settings->footer_notes }}</div>@endif
    </main>
@endforeach
@include('pages.print.partials.overtime_auto_print')
</body>
</html>
