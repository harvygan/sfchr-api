<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Government Loan Application - {{ $loan->application_reference ?: ('ID ' . $loan->id) }}</title>
    <link rel="stylesheet" href="{{ asset('css/print/employee-filing-form.css') }}">
</head>
<body>
    @unless(($pdf_mode ?? false) || request()->boolean('preview'))
        <nav class="application-toolbar" aria-label="Print controls">
            <button type="button" onclick="window.print()">Print Government Loan Application</button>
        </nav>
    @endunless

    <main class="application-sheet">
        <article class="application-form">
            <header class="application-header">
                @if(($show_logo ?? true) && $logo_exists && !empty($logo_data_uri))
                    <div class="application-logo-cell">
                        <img src="{{ $logo_data_uri }}" alt="Company logo">
                    </div>
                @endif
                <div class="application-company">
                    <h1>{{ $company_name }}</h1>
                    @if(filled($company_address))<p>{{ $company_address }}</p>@endif
                    <p>
                        @if(filled($company_contact))Contact: {{ $company_contact }}@endif
                        @if(filled($company_contact) && filled($company_email)) &nbsp;&nbsp; @endif
                        @if(filled($company_email))Email: {{ $company_email }}@endif
                    </p>
                </div>
            </header>

            <h2 class="application-title">GOVERNMENT LOAN APPLICATION</h2>

            <section class="application-section">
                <h3 class="application-section-title">Applicant Information</h3>
                <table class="application-fields">
                    <colgroup><col class="field-label"><col class="field-value"><col class="field-label"><col class="field-value"></colgroup>
                    <tbody>
                        <tr>
                            <th>EMPLOYEE NAME:</th><td>{{ $employee_name ?: '—' }}</td>
                            <th>APPLICATION REFERENCE:</th><td>{{ $loan->application_reference ?: ('ID ' . $loan->id) }}</td>
                        </tr>
                        <tr>
                            <th>COMPANY / DEPARTMENT:</th><td>{{ $branch_name ?: '—' }} / {{ $department_name ?: '—' }}</td>
                            <th>APPLICATION DATE:</th><td>{{ optional($loan->application_date)->format('F d, Y') ?: '—' }}</td>
                        </tr>
                        <tr>
                            <th>POSITION:</th><td>{{ $employee?->displayPositionTitle() ?: '—' }}</td>
                            <th>FILED AT:</th><td>{{ optional($loan->filed_at)->format('F d, Y h:i A') ?: '—' }}</td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <section class="application-section">
                <h3 class="application-section-title">Loan Details</h3>
                <table class="application-fields">
                    <colgroup><col class="field-label"><col class="field-value"><col class="field-label"><col class="field-value"></colgroup>
                    <tbody>
                        <tr>
                            <th>GOVERNMENT AGENCY:</th><td>{{ $loan->agency?->name ?: '—' }}</td>
                            <th>LOAN TYPE:</th><td>{{ $loan->loanType?->name ?: '—' }}</td>
                        </tr>
                        <tr>
                            <th>REQUESTED PRINCIPAL:</th><td>&#8369;{{ number_format((float) $loan->requested_principal, 2) }}</td>
                            @if($loan->approved_principal !== null)
                                <th>APPROVED PRINCIPAL:</th><td>&#8369;{{ number_format((float) $loan->approved_principal, 2) }}</td>
                            @else
                                <th></th><td></td>
                            @endif
                        </tr>
                    </tbody>
                </table>
                @if(filled($loan->employee_remarks))
                    <div class="application-notes">
                        <h4>Employee Remarks</h4>
                        <p>{{ $loan->employee_remarks }}</p>
                    </div>
                @endif
            </section>

            @if($loan->department_approved_at || $loan->departmentApprover || $loan->employer_certified_at || $loan->employerCertifier || filled($loan->agency_status) || $loan->agency_approved_at || filled($loan->official_loan_reference) || filled($loan->rejection_reason) || filled($loan->cancellation_reason) || filled($loan->certification_reference) || filled($loan->certification_remarks))
                <section class="application-section">
                    <h3 class="application-section-title">Approval and Processing</h3>
                    <table class="application-fields">
                        <colgroup><col class="field-label"><col class="field-value"><col class="field-label"><col class="field-value"></colgroup>
                        <tbody>
                            @if($loan->department_approved_at || $loan->departmentApprover)
                                <tr>
                                    @if($loan->department_approved_at)<th>DEPARTMENT APPROVED:</th><td>{{ $loan->department_approved_at->format('F d, Y h:i A') }}</td>@else<th></th><td></td>@endif
                                    @if($loan->departmentApprover)<th>DEPARTMENT APPROVER:</th><td>{{ $department_approver_name }}</td>@else<th></th><td></td>@endif
                                </tr>
                            @endif
                            @if($loan->employer_certified_at || $loan->employerCertifier)
                                <tr>
                                    @if($loan->employer_certified_at)<th>EMPLOYER CERTIFIED:</th><td>{{ $loan->employer_certified_at->format('F d, Y h:i A') }}</td>@else<th></th><td></td>@endif
                                    @if($loan->employerCertifier)<th>CERTIFIED BY:</th><td>{{ $certifier_name }}</td>@else<th></th><td></td>@endif
                                </tr>
                            @endif
                            @if(filled($loan->agency_status) || $loan->agency_approved_at)
                                <tr>
                                    @if(filled($loan->agency_status))<th>AGENCY STATUS:</th><td>{{ ucwords(str_replace('_', ' ', $loan->agency_status)) }}</td>@else<th></th><td></td>@endif
                                    @if($loan->agency_approved_at)<th>AGENCY DECISION DATE:</th><td>{{ $loan->agency_approved_at->format('F d, Y') }}</td>@else<th></th><td></td>@endif
                                </tr>
                            @endif
                            @if(filled($loan->official_loan_reference))
                                <tr><th>OFFICIAL LOAN REFERENCE:</th><td colspan="3">{{ $loan->official_loan_reference }}</td></tr>
                            @endif
                            @if(filled($loan->certification_reference) || filled($loan->certification_remarks))
                                <tr>
                                    @if(filled($loan->certification_reference))<th>CERTIFICATION REFERENCE:</th><td>{{ $loan->certification_reference }}</td>@else<th></th><td></td>@endif
                                    @if(filled($loan->certification_remarks))<th>CERTIFICATION REMARKS:</th><td>{{ $loan->certification_remarks }}</td>@else<th></th><td></td>@endif
                                </tr>
                            @endif
                            @if(filled($loan->rejection_reason))
                                <tr><th>REJECTION REASON:</th><td colspan="3">{{ $loan->rejection_reason }}</td></tr>
                            @endif
                            @if(filled($loan->cancellation_reason))
                                <tr><th>CANCELLATION REASON:</th><td colspan="3">{{ $loan->cancellation_reason }}</td></tr>
                            @endif
                        </tbody>
                    </table>
                </section>
            @endif
        </article>
    </main>
</body>
</html>
