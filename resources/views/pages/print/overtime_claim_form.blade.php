<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>Overtime Claim Form</title>
    <link rel="stylesheet" href="{{ asset('css/print/overtime-forms.css') }}">
</head>
<body class="ot-print">
@foreach(range(1, max(1, $settings->claim_copy_count)) as $copy)
    @if($loop->odd)<main class="ot-page">@endif
    <section class="ot-slip ot-slip-b">
        @include('pages.print.partials.overtime_header')
        <div class="ot-b-info">
            <div><b>NAME:</b><span>{{ $employee->full_name }}</span></div>
            <div><b>COMPANY &amp; POSITION:</b><span>{{ $employee->branchDetail?->name }} / {{ $employee->position?->title }}</span></div>
        </div>
        <h2>OVERTIME CLAIM FORM</h2>
        @include('pages.print.partials.overtime_rows', ['rows' => $rows, 'totalHours' => $totalHours])
        @include('pages.print.partials.overtime_signature', [
            'name' => $request->department_approver_source !== null ? $request->notedBy?->full_name : $request->approvedBy?->full_name,
            'position' => $request->department_approver_source !== null ? 'DEPARTMENT APPROVER' : ($settings->request_template_type === 'template_a' ? 'GENERAL MANAGER' : 'OPERATIONS MANAGER'),
        ])
    </section>
    @if($loop->even || $loop->last)</main>@endif
@endforeach
@include('pages.print.partials.overtime_auto_print')
</body>
</html>
