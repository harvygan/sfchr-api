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

        .dtr-table .time-col {
            width: 58px;
        }

        .dtr-table .date-col {
            width: 48px;
        }

        .dtr-table .day-col {
            width: 38px;
        }

        .dtr-table .remark-col {
            width: 48px;
        }

        .dtr-table .red-text,
        .dtr-table th.red-text {
            color: #ed1c24;
            font-weight: 600;
        }

        .dtr-table .exception-text {
            color: #ed1c24;
            font-weight: 600;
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
                    <td class="label" style="width:110px;">For the Period of:</td>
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

            @include('pages.transaction.daily_time_record.partials.dtr_summary_table', ['days' => $doc['days']])

            <div class="summary">
                No. of late AM: {{ $doc['total_late_am'] }},
                No. of late PM {{ $doc['total_late_pm'] }}
                Total late {{ $doc['total_late'] }}
                &nbsp; Total undertime: {{ $doc['total_undertime'] }}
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

    <script src="{{ asset('js/transaction/daily_time_record/dtr_record_print_all.js') }}"></script>
</body>
</html>
