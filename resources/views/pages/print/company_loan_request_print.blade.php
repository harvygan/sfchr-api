<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Company Loan Request Form #{{ $loan->id }}</title>
    <link rel="stylesheet" href="{{ asset('css/print/cash-advance-request.css') }}">
</head>
<body>
    @unless(($pdf_mode ?? false) || request()->boolean('preview'))
        <div class="vale-toolbar">
            <button type="button" onclick="window.close()">Close</button>
            <button type="button" onclick="window.print()">Print Company Loan Request Form</button>
        </div>
    @endunless

    <main class="vale-page">
        <section class="vale-form">
            <header class="vale-header">
                @if($settings->show_logo && $logo_exists && !empty($logo_data_uri))
                    <div class="vale-logo"><img src="{{ $logo_data_uri }}" alt="Company Logo"></div>
                @endif
                <div>
                    <h1>{{ $company['name'] }}</h1>
                    <p>{{ $company['address'] }}</p>
                    <p>Contact: {{ $company['contact'] }} <span>Email: <u>{{ $company['email'] }}</u></span></p>
                </div>
            </header>

            <h2>COMPANY LOAN REQUEST FORM</h2>

            <section class="vale-details">
                <div class="vale-detail-row">
                    <div class="vale-detail-column"><div class="vale-detail-field"><label>EMPLOYEE NAME:</label><strong>{{ $employee['name'] }}</strong></div></div>
                    <div class="vale-detail-column"><div class="vale-detail-field"><label>DATE REQUESTED:</label><strong>{{ optional($loan->created_at)->format('F d, Y') }}</strong></div></div>
                </div>
                <div class="vale-detail-row">
                    <div class="vale-detail-column"><div class="vale-detail-field"><label>COMPANY NAME:</label><strong>{{ $employee['company'] }}</strong></div></div>
                    <div class="vale-detail-column"><div class="vale-detail-field"><label>HIRED DATE:</label><strong>{{ $employee['hired_date'] }}</strong></div></div>
                </div>
                <div class="vale-detail-row">
                    <div class="vale-detail-column"><div class="vale-detail-field"><label>POSITION:</label><strong>{{ $employee['position'] }}</strong></div></div>
                    <div class="vale-detail-column"><div class="vale-detail-field"><label>COMPANY LOAN AMOUNT:</label><strong>{{ number_format((float) $loan->requested_amount, 2) }}</strong></div></div>
                </div>
            </section>

            <div class="vale-employee-signature">
                <label>EMPLOYEE SIGNATURE:</label>
                <strong></strong>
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
                        <div class="vale-payroll-value"><label>Approved Company Loan Amount:</label><span class="line">{{ $loan->approved_amount !== null ? number_format((float) $loan->approved_amount, 2) : '' }}</span></div>
                        <div class="vale-payroll-value"><label>Deduction Amount:</label><span class="line">{{ $payroll_charge ? number_format((float) $payroll_charge->deduction_per_payroll, 2) : '' }}</span></div>
                    </div>
                </div>
            </section>

            <section class="vale-signatories">
                <div>
                    <h3>VERIFIED BY:</h3>
                    <strong>{{ $verified_by }}</strong>
                    <span class="vale-signature-line"></span>
                    <p>{{ $settings->verified_by_label ?: 'HR/PAYROLL TEAM' }}</p>
                    <p>{{ $settings->verified_by_signature_label ?: 'Signature Over Printed Name' }}</p>
                </div>
                <div>
                    <h3>{{ $approval_heading ?? 'APPROVED BY:' }}</h3>
                    @if(!empty($approval_status_label))
                        <small style="display:block;font-size:8pt;font-weight:600;margin:2px 0;">{{ $approval_status_label }}</small>
                    @endif
                    <strong>{{ $approved_by }}</strong>
                    <span class="vale-signature-line"></span>
                    <p>{{ $settings->approved_by_label ?: 'DEPARTMENT APPROVER' }}</p>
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
