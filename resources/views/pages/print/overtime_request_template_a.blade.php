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
            <div><b>NAME:</b><span>{{ $employee->full_name }}</span></div>
            <div><b>DATE:</b><span>{{ $request->datefiling ? \Carbon\Carbon::parse($request->datefiling)->format('m/d/Y') : '' }}</span></div>
            <div class="wide"><b>COMPANY &amp; POSITION:</b><span>{{ $employee->branchDetail?->name }} / {{ $employee->position?->title }}</span></div>
        </div>
        <h2>OVERTIME FORM<small>(Gas Group)</small></h2>
        <div class="ot-purpose"><b>PURPOSE:</b><p>{{ $request->purpose }}</p></div>
        <div class="ot-timeout"><b>TIME OUT:</b><span>{{ ($request->ot_end_at ?: $request->pmout ?: $request->amout) ? \Carbon\Carbon::parse($request->ot_end_at ?: $request->pmout ?: $request->amout)->format('h:i A') : '' }}</span></div>
        @include('pages.print.partials.overtime_signature', [
            'name' => $request->department_approver_source !== null ? $request->notedBy?->full_name : $request->approvedBy?->full_name,
            'position' => $request->department_approver_source !== null ? 'DEPARTMENT APPROVER' : 'GENERAL MANAGER',
        ])
    </section>
    @if($loop->even || $loop->last)</main>@endif
@endforeach
@include('pages.print.partials.overtime_auto_print')
</body>
</html>
