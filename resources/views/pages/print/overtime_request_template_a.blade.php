<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>Overtime Request Form</title>
    <link rel="stylesheet" href="{{ asset('css/print/overtime-forms.css') }}">
</head>
<body class="ot-print ot-request-print ot-template-a">
@foreach(range(1, max(1, $settings->request_copy_count)) as $copy)
    @if($loop->odd)<main class="ot-page">@endif
    <section class="ot-slip ot-slip-a">
        @include('pages.print.partials.overtime_header')
        <div class="ot-a-info">
            <div><b>NAME:</b><span>{{ $employeeDisplayName }}</span></div>
            <div><b>DATE:</b><span>{{ $rows[0]['date'] ?? ($request->dincfdate ? \Carbon\Carbon::parse($request->dincfdate)->format('m/d/Y') : '') }}</span></div>
            <div class="wide"><b>COMPANY &amp; POSITION:</b><span>{{ $employee->branchDetail?->name }} / {{ $employee->position?->title }}</span></div>
        </div>
        <h2>OVERTIME FORM</h2>
        <div class="ot-purpose"><b>PURPOSE:</b><p>{{ $request->purpose }}</p></div>
        <div class="ot-timeout"><b>TIME OUT:</b><span>{{ ($request->ot_end_at ?: $request->pmout ?: $request->amout) ? \Carbon\Carbon::parse($request->ot_end_at ?: $request->pmout ?: $request->amout)->format('h:i A') : '' }}</span></div>
        @include('pages.print.partials.overtime_request_signature', [
            'name' => $approver?->full_name,
            'display_name' => $approverDisplayName,
            'position' => $approverPosition,
            'approval_heading' => $approvalHeading,
            'approval_status_label' => $approvalStatusLabel,
        ])
    </section>
    @if($loop->even || $loop->last)</main>@endif
@endforeach
@include('pages.print.partials.overtime_auto_print')
</body>
</html>
