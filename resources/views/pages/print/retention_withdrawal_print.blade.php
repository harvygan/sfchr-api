<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Retention Withdrawal Form #{{ $withdrawal->id }}</title>
    <link rel="stylesheet" href="{{ asset('css/print/retention-withdrawal-form.css') }}">
</head>
<body>
    @unless(request()->boolean('preview'))
        <div class="withdrawal-toolbar">
            <button type="button" onclick="window.close()">Close</button>
            <button type="button" onclick="window.print()">Print Retention Withdrawal Form</button>
        </div>
    @endunless
    <main class="withdrawal-page">
        <section class="withdrawal-form">
            <header class="withdrawal-header">
                @if($settings->show_logo && $logo_exists)
                    <img src="{{ asset('images/company-logo/dgi logo.png') }}" alt="Company Logo">
                @endif
                <div>
                    <h1>{{ $company['name'] }}</h1>
                    <p>{{ $company['address'] }}</p>
                    <p>Contact: {{ $company['contact'] }} <span>Email: <u>{{ $company['email'] }}</u></span></p>
                </div>
            </header>
            <h2>RETENTION WITHDRAWAL FORM</h2>
            <section class="withdrawal-details">
                <div><label>EMPLOYEE NAME:</label><strong>{{ $employee['name'] }}</strong></div>
                <div><label>DATE REQUESTED:</label><strong>{{ $dates['requested'] }}</strong></div>
                <div><label>COMPANY NAME:</label><strong>{{ $employee['company'] }}</strong></div>
                <div><label>POSITION:</label><strong>{{ $employee['position'] }}</strong></div>
                <div><label>RETENTION AMOUNT:</label><strong>{{ number_format((float) $withdrawal->requested_amount, 2) }}</strong></div>
                <div><label>RETENTION SOURCE:</label><strong>{{ $retention_source['reference'] ?: '—' }}</strong></div>
                <div><label>BALANCE BEFORE WITHDRAWAL:</label><strong>{{ number_format((float) ($retention_source['balance'] ?? $withdrawal->current_balance_at_request), 2) }}</strong></div>
            </section>
            <section class="withdrawal-options">
                <div>
                    <p><i class="box">{{ $withdrawal->withdrawal_type === 'continue_retention' ? 'X' : '' }}</i> CONTINUE RETENTION</p>
                    <p><i class="box">{{ $withdrawal->withdrawal_type === 'end_retention' ? 'X' : '' }}</i> END RETENTION</p>
                </div>
                <div>
                    <h3>DEDUCTION SCHEDULE</h3>
                    <p><label>COVERAGE:</label><span>{{ $dates['coverage'] ?: '—' }}</span></p>
                    <p><label>PERIODS:</label><span>{{ $dates['periods'] ?: '—' }}</span></p>
                    @if($withdrawal->withdrawal_type === 'end_retention')
                        <p><label>EFFECTIVE RETENTION END:</label><span>{{ $dates['effective_end_label'] ?: $dates['effective_end'] }}</span></p>
                    @else
                        <p><label>DEDUCTION START DATE:</label><span>{{ $dates['deduction_start'] }}</span></p>
                        <p><label>DEDUCTION END DATE:</label><span>{{ $dates['deduction_end'] }}</span></p>
                    @endif
                </div>
            </section>
            <div class="employee-signature"><label>EMPLOYEE SIGNATURE:</label><span></span></div>
            <section class="withdrawal-signatories">
                <div><h3>VERIFIED BY:</h3><strong>{{ $verified_by }}</strong><span></span><p>HR/PAYROLL-TEAM LEAD</p><p>Signature Over Printed Name</p></div>
                <div><h3>APPROVED BY:</h3><strong>{{ $operations_manager }}</strong><span></span><p>DEPARTMENT APPROVER</p><p>Signature Over Printed Name</p></div>
                <div><h3>NOTED BY:</h3><strong>{{ $noted_by }}</strong><span></span><p>PRESIDENT/VICE PRESIDENT</p><p>Signature Over Printed Name</p></div>
            </section>
            @if($settings->footer_notes)<footer>{{ $settings->footer_notes }}</footer>@endif
        </section>
    </main>
    @if($settings->auto_print && !request()->boolean('preview'))<script>window.addEventListener('load', () => window.print());</script>@endif
</body>
</html>
