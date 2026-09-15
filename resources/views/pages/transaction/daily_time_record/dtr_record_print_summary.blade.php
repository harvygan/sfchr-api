<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>DTR Summary</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 8mm;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            color: #000;
            margin: 0;
            font-size: 11px;
            background: #fff;
        }

        .sheet {
            width: 720px;
            margin: 0 auto;
            page-break-after: always;
        }

        .sheet:last-child {
            page-break-after: auto;
        }

        .heading {
            text-align: center;
            margin-bottom: 8px;
        }

        .heading h2 {
            margin: 0 0 3px;
            font-size: 17px;
            letter-spacing: .3px;
        }

        .heading p {
            margin: 0;
            font-size: 11px;
        }

        .employee-line {
            margin: 0 0 8px;
            font-size: 12px;
        }

        .employee-line strong {
            display: inline-block;
            min-width: 60px;
        }

        .summary-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .summary-table th,
        .summary-table td {
            border: 1px solid #222;
            text-align: center;
            vertical-align: middle;
            height: 14px;
            padding: 0 1px;
            font-size: 10px;
            color: #000;
        }

        .summary-table th {
            font-weight: normal;
        }

        .summary-table .date-col { width: 48px; }
        .summary-table .day-col { width: 38px; }
        .summary-table .time-col { width: 58px; }
        .summary-table .remark-col { width: 48px; }

        .summary-table .red-text,
        .summary-table th.red-text {
            color: #ed1c24;
            font-weight: 600;
        }

        .summary-table .exception-text {
            color: #ed1c24;
            font-weight: 600;
        }


        .footer-note {
            margin-top: 8px;
            font-size: 10px;
            color: #000;
        }

        @media print {
            body {
                margin: 0;
            }
        }
    </style>
</head>
<body>
    @foreach($documents as $doc)
        <div class="sheet">
            <div class="heading">
                <h2>DAILY TIME RECORD</h2>
                <p>{{ $doc['month_label'] }}</p>
            </div>

            <div class="employee-line">
                <strong>NAME:</strong> {{ $doc['employee_name_upper'] }}
            </div>

            <table class="summary-table">
                <thead>
                    <tr>
                        <th rowspan="2" class="date-col">DATE</th>
                        <th rowspan="2" class="day-col">DAY</th>
                        <th colspan="2">AM</th>
                        <th colspan="2">PM</th>
                        <th colspan="3">REMARKS</th>
                    </tr>
                    <tr>
                        <th class="time-col">IN</th>
                        <th class="time-col">OUT</th>
                        <th class="time-col">IN</th>
                        <th class="time-col">OUT</th>
                        <th class="remark-col">LATE</th>
                        <th class="remark-col">UT</th>
                        <th class="remark-col">OT</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($doc['days'] as $row)
                        <tr>
                            <td>{{ $row['date_label'] }}</td>
                            <td>{{ $row['weekday'] }}</td>
                            <td class="{{ !empty($row['is_rest_day']) && !empty($row['am_in_is_biometric']) ? 'red-text' : '' }}">{{ $row['am_in'] }}</td>
                            <td class="{{ !empty($row['is_rest_day']) && !empty($row['am_out_is_biometric']) ? 'red-text' : '' }}">{{ $row['am_out'] }}</td>
                            <td class="{{ !empty($row['is_rest_day']) && !empty($row['pm_in_is_biometric']) ? 'red-text' : '' }}">{{ $row['pm_in'] }}</td>
                            <td class="{{ !empty($row['is_rest_day']) && !empty($row['pm_out_is_biometric']) ? 'red-text' : '' }}">{{ $row['pm_out'] }}</td>
                            <td class="red-text">{{ $row['summary_late'] }}</td>
                            <td class="red-text">{{ $row['summary_undertime'] }}</td>
                            <td class="red-text">{{ $row['summary_ot'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

        </div>
    @endforeach
</body>
</html>
