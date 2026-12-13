<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Retention Request Form - {{ $request->reference_no }}</title>
    <link rel="stylesheet" href="{{ asset('css/print/retention-request-form.css') }}?v={{ filemtime(public_path('css/print/retention-request-form.css')) }}">
</head>
<body>
    @unless(($pdf_mode ?? false) || request()->boolean('preview'))
        <div class="rrf-toolbar">
            <button type="button" onclick="window.close()">Close</button>
            <button type="button" onclick="window.print()">Print</button>
        </div>
    @endunless
    <main class="rrf-sheet">
        <section class="rrf-form">
            <header class="rrf-header">
                @if($settings->show_logo && $logo_exists && !empty($logo_data_uri))
                    <img class="rrf-logo" src="{{ $logo_data_uri }}" alt="Company Logo">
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
                    <div><span>RETENTION AMOUNT:</span><strong>{{ $retention['method'] === 'percentage' ? number_format((float) $retention['percentage'], 4).'%' : number_format($retention['amount'], 2) }}</strong></div>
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
                    <div><span>DEDUCTION START DATE:</span><strong>{{ $retention['start_date'] }}</strong></div>
                    <div><span>DEDUCTION END DATE:</span><strong>{{ $retention['end_date'] }}</strong></div>
                </div>
            </section>

            <div class="rrf-employee-signature"><span>EMPLOYEE SIGNATURE:</span><strong class="{{ $settings->show_signature_lines ? '' : 'rrf-line-hidden' }}">&nbsp;</strong></div>

            <section class="rrf-signatures">
                <div>
                    <h2>{{ $retention['approval_heading'] ?? 'APPROVED BY:' }}</h2>
                    @if(!empty($retention['approval_status_label']))
                        <div style="font-size:8pt;font-weight:600;text-align:center;margin:0 0 3px;">{{ $retention['approval_status_label'] }}</div>
                    @endif
                    <div class="rrf-signature-block">
                        <strong>{{ $signatories['approved_by'] }}</strong>
                        @if($settings->show_signature_lines)<div class="rrf-line"></div>@endif
                        <div>{{ $signatories['approved_by_label'] }}</div>
                        <div>{{ $signatories['approved_by_signature_label'] }}</div>
                    </div>
                </div>
                <div>
                    <h2>NOTED BY:</h2>
                    <div class="rrf-signature-block">
                        <strong class="rrf-noted">{{ $signatories['noted_by'] }}</strong>
                        @if($settings->show_signature_lines)<div class="rrf-line"></div>@endif
                        <div>{{ $signatories['noted_by_label'] }}</div>
                        <div>{{ $signatories['noted_by_signature_label'] }}</div>
                    </div>
                </div>
            </section>
        </section>
    </main>

    @if($settings->auto_print && !request()->boolean('preview'))
        <script>
            window.addEventListener('load', function () {
                window.print();
            });
        </script>
    @endif
</body>
</html>
