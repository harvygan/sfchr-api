<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Daily Time Record</title>
    <style>
        @page { size: A4 portrait; margin: 8mm; }

        body {
            font-family: Arial, Helvetica, sans-serif;
            color: #111;
            font-size: 10px;
            margin: 0;
        }

        .sheet { width: 100%; }
        .center { text-align: center; }
        .bold { font-weight: 700; }
        .small { font-size: 9px; }
        .mt-1 { margin-top: 2px; }
        .mt-2 { margin-top: 4px; }

        .line-row {
            display: block;
            margin-top: 4px;
        }

        .line-label {
            display: inline-block;
            width: 120px;
            font-size: 10px;
        }

        .line-fill {
            display: inline-block;
            width: 78%;
            border-bottom: 1px solid #000;
            min-height: 14px;
            padding: 1px 4px;
            font-size: 10px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
        }

        th, td {
            border: 1px solid #7a7a7a;
            padding: 3px 4px;
            text-align: center;
            vertical-align: middle;
            font-size: 9.5px;
            line-height: 1.05;
            font-weight: 400;
        }

        th {
            font-weight: 600;
            background: #fff;
        }

        .summary-row {
            width: 100%;
            margin-top: 8px;
        }

        .summary-box {
            display: inline-block;
            width: 47.8%;
            border: 1px solid #000;
            padding: 5px 8px;
            vertical-align: top;
        }

        .summary-label {
            font-size: 8px;
            color: #555;
        }

        .summary-value {
            font-size: 10px;
            font-weight: 700;
            margin-top: 2px;
        }

        .certification {
            margin-top: 14px;
            text-align: center;
            line-height: 1.3;
            font-size: 8.5px;
        }

        .signature-row {
            width: 100%;
            margin-top: 30px;
        }

        .signature-box {
            display: inline-block;
            width: 47.5%;
            text-align: center;
            font-size: 9px;
        }

        .signature-line {
            border-top: 1px solid #000;
            padding-top: 4px;
        }
    </style>
</head>
<body>
    <div class="sheet">
        <div class="center small">C.S. Form 48</div>
        <div class="center bold mt-1" style="font-size:14px;">DAILY TIME RECORD</div>

        <div class="line-row mt-2">
            <span class="line-label">Name:</span>
            <span class="line-fill">{{ $payload['employee']['name'] ?? '' }}</span>
        </div>

        <div class="line-row">
            <span class="line-label">For the Month of:</span>
            <span class="line-fill">{{ $payload['period']['label'] ?? '' }}</span>
        </div>

        <div class="line-row">
            <span class="line-label">Office / Department:</span>
            <span class="line-fill">
                {{ collect([$payload['employee']['department'] ?? null, $payload['employee']['branch'] ?? null])->filter()->implode(' / ') }}
            </span>
        </div>

        <div class="line-row">
            <span class="line-label">Position:</span>
            <span class="line-fill">{{ $payload['employee']['position'] ?? '' }}</span>
        </div>

        <table>
            <thead>
                <tr>
                    <th rowspan="2" style="width:8%;">Day</th>
                    <th colspan="2" style="width:22%;">AM</th>
                    <th colspan="2" style="width:22%;">PM</th>
                    <th colspan="2" style="width:22%;">LATE/UNDERTIME</th>
                    <th rowspan="2" style="width:14%;">UNDERTIME HRS./MIN</th>
                </tr>
                <tr>
                    <th>IN</th>
                    <th>OUT</th>
                    <th>IN</th>
                    <th>OUT</th>
                    <th>AM</th>
                    <th>OUT</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($payload['rows'] as $row)
                    <tr>
                        <td>{{ $row['day_number'] }}</td>
                        <td>{{ $row['amin_display'] }}</td>
                        <td>{{ $row['amout_display'] }}</td>
                        <td>{{ $row['pmin_display'] }}</td>
                        <td>{{ $row['pmout_display'] }}</td>
                        <td>{{ $row['late_am_display'] }}</td>
                        <td>{{ $row['late_pm_display'] }}</td>
                        <td>{{ $row['late_total_display'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="summary-row">
            <div class="summary-box">
                <div class="summary-label">Total Late / Undertime</div>
                <div class="summary-value">{{ $payload['summary']['total_late_display'] }}</div>
            </div>
            <div class="summary-box">
                <div class="summary-label">Total Overtime</div>
                <div class="summary-value">{{ $payload['summary']['total_overtime_display'] }}</div>
            </div>
        </div>

        <div class="certification">
            I CERTIFY on my honor that the above is true and correct of the hours of work performed,
            record of which was made duly at the time of arrival and departure from office.
        </div>

        <div class="signature-row">
            <div class="signature-box">
                <div class="signature-line">Employee Signature</div>
            </div>
            <div class="signature-box" style="margin-left:4%;">
                <div class="signature-line">Immediate Supervisor</div>
            </div>
        </div>
    </div>
</body>
</html>