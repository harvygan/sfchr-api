<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Official Business - OB #{{ $officialBusiness->id }}</title>
    <link rel="stylesheet" href="{{ asset('css/print/field-work-form.css') }}">
</head>
<body>
    @unless(($pdf_mode ?? false) || request()->boolean('preview'))
        <div class="fwf-toolbar">
            <button type="button" class="fwf-button secondary" onclick="window.close()">Close</button>
            <button type="button" class="fwf-button" onclick="window.print()">Print Official Business</button>
        </div>
    @endunless

    <main class="fwf-page">
        <section class="fwf-form">
            <header class="fwf-header">
                @if($settings->show_logo && $logo_exists && !empty($logo_data_uri))
                    <img class="fwf-logo" src="{{ $logo_data_uri }}" alt="Company Logo">
                @endif

                <div class="fwf-company">
                    <div class="fwf-company-name">{{ $company['name'] }}</div>
                    @if(!empty($company['address']))
                        <div>{{ $company['address'] }}</div>
                    @endif
                    <div>
                        @if(!empty($company['contact']))
                            <span>Contact: {{ $company['contact'] }}</span>
                        @endif
                        @if(!empty($company['email']))
                            <span class="fwf-email">Email: {{ $company['email'] }}</span>
                        @endif
                    </div>
                </div>
            </header>

            <h1 class="fwf-title"><span>OFFICIAL BUSINESS</span></h1>

            <section class="fwf-employee-grid">
                <div class="fwf-field">
                    <span>EMPLOYEE NAME:</span>
                    <strong>{{ $employee['display_name'] ?? $employee['name'] }}</strong>
                </div>
                <div class="fwf-field">
                    <span>COMPANY:</span>
                    <strong>{{ $employee['company'] }}</strong>
                </div>
                <div class="fwf-field">
                    <span>DEPARTMENT:</span>
                    <strong>{{ $employee['department'] }}</strong>
                </div>
                <div class="fwf-field">
                    <span>POSITION:</span>
                    <strong>{{ $employee['position'] }}</strong>
                </div>
            </section>

            <table class="fwf-table">
                <colgroup>
                    <col class="fwf-date-col">
                    <col class="fwf-destination-col">
                    <col class="fwf-destination-col">
                    <col class="fwf-time-col">
                    <col class="fwf-time-col">
                    <col class="fwf-time-col">
                    <col class="fwf-time-col">
                    <col class="fwf-remarks-col">
                </colgroup>
                <thead>
                    <tr>
                        <th rowspan="2">Date</th>
                        <th colspan="2">Destination</th>
                        <th colspan="2">AM</th>
                        <th colspan="2">PM</th>
                        <th rowspan="2">Remarks</th>
                    </tr>
                    <tr>
                        <th>From</th>
                        <th>To</th>
                        <th>In</th>
                        <th>Out</th>
                        <th>In</th>
                        <th>Out</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                        <tr>
                            <td>{{ $row['date'] }}</td>
                            <td>{{ $row['destination_from'] }}</td>
                            <td>{{ $row['destination_to'] }}</td>
                            <td>{{ $row['am_in'] }}</td>
                            <td>{{ $row['am_out'] }}</td>
                            <td>{{ $row['pm_in'] }}</td>
                            <td>{{ $row['pm_out'] }}</td>
                            <td>{{ $row['remarks'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <section class="fwf-approved">
                <div class="fwf-approved-title">{{ $approval_heading ?? 'APPROVED BY:' }}</div>
                @if(!empty($approval_status_label))
                    <div class="fwf-approval-status" style="font-size:8pt;font-weight:600;text-align:center;margin:0 0 3px;">
                        {{ $approval_status_label }}
                    </div>
                @endif
                <div class="fwf-signature">
                    <strong>{{ $approved_by_display_name ?? ($operations_manager ?: $approved_by) }}</strong>
                    <div class="fwf-signature-line"></div>
                    <div>{{ $approved_by_role_label }}</div>
                    <div>{{ $approved_by_signature_caption }}</div>
                </div>
            </section>

            @if(!empty($footer_notes))
                <footer class="fwf-footer">{{ $footer_notes }}</footer>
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
