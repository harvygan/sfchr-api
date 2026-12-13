<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>Overtime Request Form</title>
    <link rel="stylesheet" href="{{ asset('css/print/overtime-forms.css') }}">
</head>
<body class="ot-print ot-request-print ot-template-b">
@foreach(range(1, max(1, $settings->request_copy_count)) as $copy)
    @if($loop->odd)<main class="ot-page">@endif
    <section class="ot-slip ot-slip-b">
        @include('pages.print.partials.overtime_header')
        <div class="ot-b-info">
            <div><b>NAME:</b><span>{{ $employeeDisplayName }}</span></div>
            <div><b>COMPANY &amp; POSITION:</b><span>{{ $employee->branchDetail?->name }} / {{ $employee->position?->title }}</span></div>
        </div>
        <h2>OVERTIME FORM</h2>
        @include('pages.print.partials.overtime_rows', ['rows' => $rows, 'totalHours' => number_format(collect($rows)->sum(fn ($row) => (float) $row['hours']), 2)])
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
