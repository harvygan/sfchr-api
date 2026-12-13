<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Leave Request Form</title>
    @if(!empty($pdf_mode))
        <style>{!! $pdf_stylesheet !!}</style>
    @else
        <link rel="stylesheet" href="{{ asset('css/print/leave-request-form.css') }}">
    @endif
</head>
<body>
    @if(empty($pdf_mode) && !request()->boolean('preview'))
        <div class="lrf-toolbar">
            <button type="button" class="lrf-button secondary" onclick="window.close()">Close</button>
            <button type="button" class="lrf-button" onclick="window.print()">Print</button>
        </div>
    @endif

    <main class="lrf-page">
        <section class="lrf-form">
            <header class="lrf-header">
                @if($settings->show_logo && $logo_exists && !empty($logo_data_uri))
                    <img class="lrf-logo" src="{{ $logo_data_uri }}" alt="Company Logo">
                @endif
                <div class="lrf-company">
                    <div class="lrf-company-name">{{ $company['name'] }}</div>
                    <div>{{ $company['address'] }}</div>
                    <div>
                        @if($company['contact']) Contact: {{ $company['contact'] }} @endif
                        @if($company['email']) <span class="lrf-email">Email: {{ $company['email'] }}</span> @endif
                    </div>
                </div>
            </header>

            <h1 class="lrf-title">LEAVE REQUEST FORM</h1>

            <div class="lrf-details">
                <div class="lrf-details-left">
                    <div class="lrf-field lrf-field-employee-name"><span>EMPLOYEE NAME:</span><strong>{{ $employee['display_name'] ?? $employee['name'] }}</strong></div>
                    <div class="lrf-field"><span>COMPANY NAME:</span><strong>{{ $employee['company'] }}</strong></div>
                    <div class="lrf-field"><span>POSITION:</span><strong>{{ $employee['position'] }}</strong></div>
                </div>

                <div class="lrf-details-right">
                    <div class="lrf-field"><span>DATE FILED:</span><strong>{{ $dates['filed'] }}</strong></div>
                    <div class="lrf-field"><span>LEAVE START DATE:</span><strong>{{ $dates['start'] }}</strong></div>
                    <div class="lrf-field"><span>LEAVE END DATE:</span><strong>{{ $dates['end'] }}</strong></div>
                    <div class="lrf-field"><span>DURATION:</span><strong>{{ $duration['duration_label'] ?? 'Whole Day' }}</strong></div>
                </div>
            </div>

            <div class="lrf-type-area">
                <div class="lrf-type-left">
                    <label><span class="lrf-check">{{ $leave_type['sick'] ? '/' : '' }}</span> SICK</label>
                    <label><span class="lrf-check">{{ $leave_type['vacation'] ? '/' : '' }}</span> VACATION</label>
                    <label class="lrf-others-line">
                        <span class="lrf-check">{{ $leave_type['others'] ? '/' : '' }}</span>
                        <span>OTHERS:</span>
                        <em>Please Specify</em>
                        <strong>{{ $leave_type['other_text'] }}</strong>
                    </label>
                </div>

                <div class="lrf-type-right">
                    <label>PAID LEAVE <span class="lrf-check">{{ $leave_type['paid'] ? '/' : '' }}</span></label>
                    <label>UNPAID LEAVE <span class="lrf-check">{{ $leave_type['unpaid'] ? '/' : '' }}</span></label>
                </div>
            </div>

            <div class="lrf-midline">
                <div class="lrf-employee-signature">
                    <span>EMPLOYEE SIGNATURE:</span>
                    <strong>{{ $signatories['employee_display_name'] ?? $signatories['employee'] }}</strong>
                </div>

                <div class="lrf-remaining-paid">
                    <span>REMAINING PAID LEAVE</span>
                    <div class="lrf-rem-box">
                        <strong>{{ number_format($remaining['sick'], 2) }}</strong>
                        <small>SICK</small>
                    </div>
                    <div class="lrf-rem-box">
                        <strong>{{ number_format($remaining['vacation'], 2) }}</strong>
                        <small>VACATION</small>
                    </div>
                </div>
            </div>

            <div class="lrf-approved-title">{{ $signatories['operations_manager_approval_heading'] ?? 'APPROVED BY:' }}</div>
            @if(!empty($signatories['operations_manager_approval_status']))
                <div class="lrf-approval-status" style="font-size:8pt;font-weight:600;text-align:center;margin:0 0 3px;">
                    {{ $signatories['operations_manager_approval_status'] }}
                </div>
            @endif

            <div class="lrf-signature-row">
                <div class="lrf-signature-block">
                    <strong>{{ $signatories['operations_manager_display_name'] ?? $signatories['operations_manager'] }}</strong>
                    <div class="lrf-signature-line"></div>
                    <span>{{ $signatories['operations_manager_label'] }}</span>
                    <span>{{ $signatories['operations_manager_signature_label'] }}</span>
                </div>

                <div class="lrf-signature-block">
                    <strong>{{ $signatories['president_display_name'] ?? $signatories['president'] }}</strong>
                    <div class="lrf-signature-line"></div>
                    <span>{{ $signatories['president_label'] }}</span>
                    <span>{{ $signatories['president_signature_label'] }}</span>
                </div>
            </div>

            @if($footer_notes)
                <footer class="lrf-footer">{{ $footer_notes }}</footer>
            @endif
        </section>
    </main>

    @if(empty($pdf_mode) && $settings->auto_print && !request()->boolean('preview'))
        <script>
            window.addEventListener('load', function () {
                window.print();
            });
        </script>
    @endif
</body>
</html>
