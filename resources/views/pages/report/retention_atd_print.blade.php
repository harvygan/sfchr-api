<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Authorization to Deduct - {{ $reference_no }}</title>
    <link rel="stylesheet" href="{{ asset('css/print/retention-atd.css') }}">
</head>
<body>
    @unless(request()->boolean('preview'))
        <div class="atd-toolbar">
            <button type="button" class="atd-button secondary" onclick="window.close()">Close</button>
            <button type="button" class="atd-button" onclick="window.print()">Print Authorization to Deduct</button>
        </div>
    @endunless

    <main class="atd-sheet">
        <section class="atd-form-box">
            <header class="atd-header">
                <div class="atd-company">
                    @if($settings->show_logo && $logo_exists)
                        <img class="atd-logo" src="{{ asset('images/company-logo/dgi logo.png') }}" alt="Company Logo">
                    @endif
                    <div class="atd-company-text">
                        <div class="atd-company-name">{{ $company['name'] }}</div>
                        @if(!empty($company['address']))
                            <div>{{ $company['address'] }}</div>
                        @endif
                        <div>
                            @if(!empty($company['contact']))
                                Contact: {{ $company['contact'] }}
                            @endif
                            @if(!empty($company['email']))
                                <span class="atd-separator">Email: {{ $company['email'] }}</span>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="atd-reference">
                    <div class="atd-line-field">
                        <span>Ref. No.:</span>
                        <strong>{{ $reference_no }}</strong>
                    </div>
                </div>
            </header>

            <h1 class="atd-title">AUTHORIZATION TO DEDUCT (ATD)</h1>

            <div class="atd-date-row">
                <div class="atd-line-field">
                    <span>Date:</span>
                    <strong>{{ $print_date }}</strong>
                </div>
            </div>

            <p class="atd-intro">
                This is to authorize Human Resources and Payroll Department to deduct from my salary the following:
            </p>

            <table class="atd-deduction-table">
                <colgroup>
                    <col class="atd-col-number">
                    <col class="atd-col-particulars">
                    <col class="atd-col-total">
                    <col class="atd-col-schedule">
                    <col class="atd-col-mode">
                    <col class="atd-col-deduction">
                </colgroup>
                <thead>
                    <tr>
                        <th colspan="2">Particulars</th>
                        <th>Total Amount</th>
                        <th>
                            Schedule of Payment
                            <small>(Canonical payroll month/Cut-off)</small>
                        </th>
                        <th>
                            Mode of Payment
                            <small>(Salary Deduction, Cash, etc.)</small>
                        </th>
                        <th>Deduction Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="atd-row-number">1.</td>
                        <td>{{ $retention['particulars'] }}</td>
                        <td>{{ $retention['total_amount'] !== null ? number_format((float) $retention['total_amount'], 2) : 'Open-ended' }}</td>
                        <td>{{ $retention['schedule_of_payment'] }}</td>
                        <td>{{ $retention['mode_of_payment'] }}</td>
                        <td>{{ $retention['deduction_method'] === 'percentage' ? rtrim(rtrim(number_format((float) $retention['deduction_percentage'], 4, '.', ''), '0'), '.').'% of Gross Income' : number_format((float) $retention['deduction_amount'], 2) }}</td>
                    </tr>
                    @for($row = 2; $row <= 5; $row++)
                        <tr>
                            <td class="atd-row-number">{{ $row }}.</td>
                            <td>&nbsp;</td>
                            <td>&nbsp;</td>
                            <td>&nbsp;</td>
                            <td>&nbsp;</td>
                            <td>&nbsp;</td>
                        </tr>
                    @endfor
                </tbody>
            </table>
            <div class="small text-muted">Coverage: {{ $retention['coverage'] ?? $retention['frequency'] }}@if(!empty($retention['deduction_weeks'])) | Deduction Weeks: {{ $retention['deduction_weeks'] }}@elseif(!empty($retention['deduction_period_label'])) | Deduction Period: {{ $retention['deduction_period_label'] }}@endif | Start Period: {{ $retention['start_date'] }} | End Period: {{ $retention['end_date'] }}</div>

            <section class="atd-purpose-box">
                <div class="atd-purpose-label">Purpose:</div>
                <div class="atd-purpose-text">{{ $retention['purpose'] }}</div>
            </section>

            <section class="atd-signature-box">
                <div class="atd-signature-left">
                    <div class="atd-meta-lines">
                        <div><span>Company:</span> {{ $company['name'] }}</div>
                        <div><span>Department &amp; Position:</span> {{ $employee['department'] }} / {{ $employee['position'] }}</div>
                        <div><span>Date Hired:</span> {{ $employee['date_hired'] }}</div>
                    </div>

                    <div class="atd-signature-block atd-employee-signature-block">
                        <strong>{{ $employee['name'] }}</strong>
                        @if($settings->show_signature_lines)
                            <div class="atd-signature-line"></div>
                        @endif
                        <div>{{ $signatories['employee_label'] }}</div>
                        <div>{{ $signatories['employee_signature_label'] }}</div>
                    </div>
                </div>

                <div class="atd-signature-right">
                    <div class="atd-noted-by">
                        <span>Noted by:</span>
                    </div>

                    <div class="atd-signature-block">
                        <strong>{{ $signatories['noted_by'] ?: 'Department Approver' }}</strong>
                        @if($settings->show_signature_lines)
                            <div class="atd-signature-line"></div>
                        @endif
                        <div>{{ $signatories['noted_by_label'] }}</div>
                        <div>{{ $signatories['noted_by_signature_label'] }}</div>
                    </div>
                </div>
            </section>

            @if(!empty($settings->footer_notes))
                <footer class="atd-footer">{{ $settings->footer_notes }}</footer>
            @endif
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
