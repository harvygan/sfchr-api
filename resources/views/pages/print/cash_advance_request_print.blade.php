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
                <div><label>PURPOSE:</label><strong>{{ $cashAdvance->purpose_name_snapshot ?: $cashAdvance->purpose }}</strong></div>
                @if($cashAdvance->purpose_specify)<div><label>SPECIFY:</label><strong>{{ $cashAdvance->purpose_specify }}</strong></div>@endif
            </section>
            <div class="vale-employee-signature">
                <label>EMPLOYEE SIGNATURE:</label>
                <strong>@if($employee_signature_url)<img src="{{ $employee_signature_url }}" alt="Employee Signature">@else{{ $employee['name'] }}@endif</strong>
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
                        <div class="vale-payroll-value"><label>Planned Payments:</label><span class="line">{{ $charge?->number_of_payments ?: '' }}</span></div>
                        <div class="vale-payroll-value"><label>Additional Deduction:</label><span class="line">{{ $charge && $charge->additional_recurring_deduction > 0 ? number_format((float) $charge->additional_recurring_deduction, 2) : '' }}</span></div>
                        <div class="vale-payroll-value"><label>Effective Recurring Deduction:</label><span class="line">{{ $charge ? number_format((float) $charge->deduction_per_payroll + (float) $charge->additional_recurring_deduction, 2) : '' }}</span></div>
                        <div class="vale-payroll-value"><label>Additional Effective Cut-off:</label><span class="line">{{ $additionalEffectiveCutoffLabel ?? '' }}</span></div>
                        <div class="vale-payroll-value"><label>Coverage:</label><span class="line">{{ $charge?->cashAdvanceCoverageLabel() }}</span></div>
                        <div class="vale-payroll-value"><label>Payable Term:</label><span class="line">{{ $charge?->cash_advance_payable_term_months ? $charge->cash_advance_payable_term_months . ' months' : '' }}</span></div>
                        <div class="vale-payroll-value"><label>Start Deduction:</label><span class="line">{{ $charge?->startCutoffLabel() }}</span></div>
                        <div class="vale-payroll-value"><label>End Deduction:</label><span class="line">{{ $charge?->endCutoffLabel() }}</span></div>
                        <div class="vale-payroll-value"><label>Deduction Frequency:</label><span class="line">{{ $charge?->deductionFrequencyLabel() }}</span></div>
                        <div class="vale-payroll-value"><label>Protected Take-Home:</label><span class="line">₱500.00 minimum; full deduction or skip</span></div>
                    </div>
                </div>
            </section>
            <section class="vale-signatories">
                <div><h3>VERIFIED BY:</h3><strong>{{ $verified_by }}</strong><span></span><p>HR/PAYROLL-TEAM LEAD</p><p>Signature Over Printed Name</p></div>
                @if($cashAdvance->usesDepartmentApproverWorkflow())
                    <div><h3>APPROVED BY:</h3><strong>{{ $approved_by_department }}</strong><span></span><p>DEPARTMENT APPROVER</p><p>Signature Over Printed Name</p></div>
                @else
                    <div><h3>CHECKED BY:</h3><strong>{{ $checked_by ?: $operations_manager }}</strong><span></span><p>DEPARTMENT APPROVER</p><p>Signature Over Printed Name</p></div>
                    <div><h3>APPROVED BY:</h3><strong>{{ $approved_by_manager_gm }}</strong><span></span><p>MANAGER / GM</p><p>Signature Over Printed Name</p></div>
                @endif
                <div><h3>NOTED BY:</h3><strong>{{ $noted_by }}</strong><span></span><p>PRESIDENT/VICE PRESIDENT</p><p>Signature Over Printed Name</p></div>
            </section>
            @if($settings->footer_notes)<footer>{{ $settings->footer_notes }}</footer>@endif
        </section>
    </main>
    @if($settings->auto_print && !request()->boolean('preview'))<script>window.addEventListener('load', () => window.print());</script>@endif
</body>
</html>
