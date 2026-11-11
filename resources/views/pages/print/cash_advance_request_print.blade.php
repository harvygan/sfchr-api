<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Vale Request Form #{{ $cashAdvance->id }}</title>
    <link rel="stylesheet" href="{{ asset('css/print/cash-advance-request.css') }}">
</head>
<body>
    @unless(request()->boolean('preview'))
        <div class="vale-toolbar">
            <button type="button" onclick="window.close()">Close</button>
            <button type="button" onclick="window.print()">Print Vale Request Form</button>
        </div>
    @endunless

    <main class="vale-page">
        <section class="vale-form">
            <header class="vale-header">
                @if($settings->show_logo && $logo_exists)
                    <img src="{{ asset('images/company-logo/dgi logo.png') }}" alt="Company Logo">
                @endif
                <div>
                    <h1>{{ $company['name'] }}</h1>
                    <p>{{ $company['address'] }}</p>
                    <p>Contact: {{ $company['contact'] }} <span>Email: <u>{{ $company['email'] }}</u></span></p>
                </div>
            </header>

            <h2>VALE REQUEST FORM</h2>

            <section class="vale-details">
                <div><label>EMPLOYEE NAME:</label><strong>{{ $employee['name'] }}</strong></div>
                <div><label>DATE REQUESTED:</label><strong>{{ optional($cashAdvance->requested_at)->format('F d, Y') }}</strong></div>
                <div><label>COMPANY NAME:</label><strong>{{ $employee['company'] }}</strong></div>
                <div><label>HIRED DATE:</label><strong>{{ $employee['hired_date'] }}</strong></div>
                <div><label>POSITION:</label><strong>{{ $employee['position'] }}</strong></div>
                <div><label>VALE AMOUNT:</label><strong>{{ number_format((float) $cashAdvance->requested_amount, 2) }}</strong></div>
            </section>

            <div class="vale-employee-signature">
                <label>EMPLOYEE SIGNATURE:</label>
                <strong>@if($employee_signature_url)<img src="{{ $employee_signature_url }}" alt="Employee Signature">@endif</strong>
            </div>

            <section class="vale-payroll">
                <h3>This Portion is for HR/Payroll Use Only</h3>
                <div class="vale-payroll-grid">
                    <div>
                        <div>Existing Balance:</div>
                        <div><i class="box">{{ $existing_balance <= 0 ? 'X' : '' }}</i> None</div>
                        <div><i class="box">{{ $existing_balance > 0 ? 'X' : '' }}</i> Yes, amount: <span class="line">{{ $existing_balance > 0 ? number_format($existing_balance, 2) : '' }}</span></div>
                    </div>
                    <div>
                        <div class="vale-payroll-value"><label>Approved VALE Amount:</label><span class="line">{{ $cashAdvance->approved_amount !== null ? number_format((float) $cashAdvance->approved_amount, 2) : '' }}</span></div>
                        <div class="vale-payroll-value"><label>Deduction Amount:</label><span class="line">{{ $cashAdvance->employeeAccountCharge ? number_format((float) $cashAdvance->employeeAccountCharge->deduction_per_payroll, 2) : '' }}</span></div>
                    </div>
                </div>
            </section>

            <section class="vale-signatories">
                <div>
                    <h3>VERIFIED BY:</h3>
                    <strong>{{ $verified_by }}</strong>
                    <span class="vale-signature-line"></span>
                    <p>{{ $settings->verified_by_label ?: 'HR/PAYROLL-TEAM LEAD' }}</p>
                    <p>{{ $settings->verified_by_signature_label ?: 'Signature Over Printed Name' }}</p>
                </div>
                <div>
                    <h3>APPROVED BY:</h3>
                    <strong>{{ $approved_by }}</strong>
                    <span class="vale-signature-line"></span>
                    <p>{{ $approved_by_position ?: ($settings->approved_by_label ?: 'OPERATIONS MANAGER') }}</p>
                    <p>{{ $settings->approved_by_signature_label ?: 'Signature Over Printed Name' }}</p>
                </div>
                <div>
                    <h3>NOTED BY:</h3>
                    <strong class="vale-signature-line">{{ $settings->noted_by_name ?: 'AR. ARMANDO S. TAN / EDINA L. TAN' }}</strong>
                    <p>{{ $settings->noted_by_label ?: 'PRESIDENT/VICE PRESIDENT' }}</p>
                    <p>{{ $settings->noted_by_signature_label ?: 'Signature Over Printed Name' }}</p>
                </div>
            </section>

            @if($settings->footer_notes)
                <footer>{{ $settings->footer_notes }}</footer>
            @endif
        </section>
    </main>

    @if($settings->auto_print && !request()->boolean('preview'))
        <script>window.addEventListener('load', () => window.print());</script>
    @endif
</body>
</html>
