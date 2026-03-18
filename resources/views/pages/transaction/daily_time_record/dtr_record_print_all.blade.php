<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>DTR Print All</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm;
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

        .top-line {
            border-top: 1px solid #111;
            margin-bottom: 4px;
        }

        .header-small {
            font-size: 12px;
            margin-bottom: 2px;
        }

        .title {
            text-align: center;
            font-weight: bold;
            margin-bottom: 12px;
        }

        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 12px;
        }

        .info-table td {
            padding: 0;
            vertical-align: bottom;
        }

        .label {
            white-space: nowrap;
            padding-right: 6px;
        }

        .line-cell {
            border-bottom: 1px solid #888;
            height: 16px;
            padding-left: 6px;
        }

        .line-center {
            text-align: center;
            font-weight: bold;
        }

        .dtr-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .dtr-table th,
        .dtr-table td {
            border: 1px solid #888;
            text-align: center;
            padding: 1px 2px;
            height: 16px;
            font-size: 11px;
        }

        .dtr-table th {
            font-weight: normal;
        }

        .dtr-table .day-col {
            width: 34px;
        }

        .dtr-table .time-col {
            width: 62px;
        }

        .dtr-table .late-col {
            width: 62px;
        }

        .dtr-table .under-col {
            width: 72px;
        }

        .summary {
            margin-top: 6px;
            text-align: center;
            font-size: 12px;
        }

        .certification {
            margin-top: 10px;
            font-style: italic;
            text-align: justify;
            text-indent: 16px;
            font-size: 12px;
        }

        .signature-block {
            margin-top: 26px;
            width: 320px;
            margin-left: auto;
            margin-right: auto;
            text-align: center;
            font-size: 12px;
        }

        .signature-line {
            border-bottom: 1px solid #888;
            height: 18px;
            margin-bottom: 4px;
        }

        .valid-note {
            margin-top: 10px;
            font-style: italic;
            font-size: 12px;
        }

        @media print {
            body {
                margin: 0;
            }
        }
    </style>

    <script>
        window.addEventListener('load', function () {
            setTimeout(function () {
                window.print();
            }, 250);
        });

        window.addEventListener('afterprint', function () {
            try {
                window.close();
            } catch (e) {}
        });
    </script>
</head>
<body>
    @foreach($documents as $doc)
        <div class="sheet">
            <div class="top-line"></div>
            <div class="header-small">C.S. Form 48</div>
            <div class="title">DAILY TIME RECORD</div>

            <table class="info-table">
                <tr>
                    <td class="label" style="width:55px;">Name:</td>
                    <td class="line-cell line-center">{{ $doc['employee_name_upper'] }}</td>
                </tr>
            </table>

            <table class="info-table">
                <tr>
                    <td class="label" style="width:110px;">For the Month of:</td>
                    <td class="line-cell">{{ $doc['month_label'] }}</td>
                </tr>
            </table>

            <table class="info-table">
                <tr>
                    <td class="label" style="width:170px;">Official hours (Reg. Days):</td>
                    <td class="line-cell"></td>
                </tr>
            </table>

            <table class="info-table" style="margin-bottom:12px;">
                <tr>
                    <td class="label" style="width:200px;">Arrival &amp; Departure (Sun &amp; Holiday)</td>
                    <td class="line-cell"></td>
                </tr>
            </table>

            <table class="dtr-table">
                <thead>
                    <tr>
                        <th rowspan="2" class="day-col">Day</th>
                        <th colspan="2">AM</th>
                        <th colspan="2">PM</th>
                        <th colspan="2">LATE/UNDERTIME</th>
                        <th rowspan="2" class="under-col">UNDERTIME<br>HRS./MIN</th>
                    </tr>
                    <tr>
                        <th class="time-col">IN</th>
                        <th class="time-col">OUT</th>
                        <th class="time-col">IN</th>
                        <th class="time-col">OUT</th>
                        <th class="late-col">AM</th>
                        <th class="late-col">OUT</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($doc['days'] as $row)
                        <tr>
                            <td>{{ $row['day'] }}</td>
                            <td>{{ $row['am_in'] }}</td>
                            <td>{{ $row['am_out'] }}</td>
                            <td>{{ $row['pm_in'] }}</td>
                            <td>{{ $row['pm_out'] }}</td>
                            <td>{{ $row['late_am'] }}</td>
                            <td>{{ $row['late_pm'] }}</td>
                            <td>{{ $row['undertime'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="summary">
                No. of late AM: {{ $doc['total_late_am'] }},
                No. of late PM {{ $doc['total_late_pm'] }}
                Total late {{ $doc['total_late'] }}
                &nbsp; Total no. of overtime: {{ $doc['total_ot'] }}
            </div>

            <div class="certification">
                I CERTIFY on my honor that the above is true and correct of the hours of work performed, record of which was made duly at the time of arrival and at departure from the office.
            </div>

            <div class="signature-block">
                <div class="signature-line"></div>
                <div>Signature</div>

                <div style="height:20px;"></div>

                <div class="signature-line"></div>
                <div>In-Charge</div>
            </div>

            <div class="valid-note">
                Valid to the prescribed office hours.
            </div>
        </div>
    @endforeach
</body>
</html>