<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Retention Request Form - {{ $request->reference_no }}</title>
    <link rel="stylesheet" href="{{ asset('css/print/retention-request-form.css') }}?v={{ filemtime(public_path('css/print/retention-request-form.css')) }}">
</head>
<body>
    @unless(request()->boolean('preview'))
        <div class="rrf-toolbar">
            <button type="button" onclick="window.close()">Close</button>
            <button type="button" onclick="window.print()">Print</button>
        </div>
    @endunless
    <main class="rrf-sheet">
        <section class="rrf-form">
            <header class="rrf-header">
                @if($logo_exists)
                    <img class="rrf-logo" src="{{ asset('images/company-logo/dgi logo.png') }}" alt="Company Logo">
                @endif
                <div>
                    <div class="rrf-company-name">{{ $company['name'] }}</div>
                    <div>{{ $company['address'] }}</div>
                    <div>Contact: {{ $company['contact'] }} &nbsp; Email: <u>{{ $company['email'] }}</u></div>
                </div>
            </header>

            <h1>RETENTION REQUEST FORM</h1>

            <section class="rrf-details">
                <div class="rrf-column">
                    <div><span>EMPLOYEE NAME:</span><strong>{{ $employee['name'] }}</strong></div>
                    <div><span>COMPANY NAME:</span><strong>{{ $employee['company'] }}</strong></div>
                    <div><span>{{ $retention['method'] === 'percentage' ? 'RETENTION PERCENTAGE:' : 'AMOUNT PER CUT-OFF:' }}</span><strong>{{ $retention['method'] === 'percentage' ? number_format((float) $retention['percentage'], 4).'%' : number_format($retention['amount'], 2) }}</strong></div>
                </div>
                <div class="rrf-column">
                    <div><span>DATE REQUESTED:</span><strong>{{ $retention['requested_at'] }}</strong></div>
                    <div><span>POSITION:</span><strong>{{ $employee['position'] }}</strong></div>
                </div>
            </section>

            <section class="rrf-middle">
                <div class="rrf-types">
                    <div><span class="rrf-checkbox {{ $retention['type'] === 'mandatory' ? 'checked' : '' }}"></span> MANDATORY</div>
                    <div><span class="rrf-checkbox {{ $retention['type'] === 'discretionary' ? 'checked' : '' }}"></span> DISCRETIONARY</div>
                </div>
                <div class="rrf-duration">
                    <h2>DURATION</h2>
                    <div><span>DEDUCTION START:</span><strong>{{ $retention['start_date'] }}</strong></div>
                    <div><span>DEDUCTION END:</span><strong>{{ $retention['end_date'] }}</strong></div>
                    <div><span>COVERAGE:</span><strong>{{ $retention['coverage'] ?? $retention['frequency'] }}</strong></div>
                    @if(!empty($retention['deduction_weeks']))
                        <div><span>DEDUCTION WEEKS:</span><strong>{{ $retention['deduction_weeks'] }}</strong></div>
                    @elseif(!empty($retention['deduction_period_label']))
                        <div><span>DEDUCTION PERIOD:</span><strong>{{ $retention['deduction_period_label'] }}</strong></div>
                    @endif
                </div>
            </section>

            <div class="rrf-employee-signature"><span>EMPLOYEE SIGNATURE:</span><strong>&nbsp;</strong></div>

            <section class="rrf-signatures">
                <div>
                    <h2>APPROVED BY:</h2>
                    <div class="rrf-signature-block">
                        <strong>{{ $signatories['operations_manager'] }}</strong>
                        <div class="rrf-line"></div>
                        <div>DEPARTMENT APPROVER</div>
                        <div>Signature Over Printed Name</div>
                        <div>Status: {{ $signatories['operations_manager_status'] ?: 'Pending' }}</div>
                    </div>
                </div>
                <div>
                    <h2>NOTED BY:</h2>
                    <div class="rrf-signature-block">
                        <strong class="rrf-noted">{{ $signatories['noted_by'] }}</strong>
                        <div class="rrf-line"></div>
                        <div>{{ $signatories['noted_by_position'] }}</div>
                        <div>Signature Over Printed Name</div>
                        <div>Date &amp; Time</div>
                    </div>
                </div>
            </section>
        </section>
    </main>
</body>
</html>
