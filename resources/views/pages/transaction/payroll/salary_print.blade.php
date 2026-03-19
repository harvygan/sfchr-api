<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Generate Salary</title>
    <style>
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 12px;
            color: #111827;
            margin: 24px;
        }

        .header {
            margin-bottom: 18px;
        }

        .title {
            font-size: 20px;
            font-weight: 700;
            margin: 0 0 8px;
        }

        .meta {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }

        .meta td {
            padding: 4px 6px;
            vertical-align: top;
        }

        .meta td:first-child {
            width: 120px;
            color: #4b5563;
            font-weight: 600;
        }

        .payroll-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
        }

        .payroll-table th,
        .payroll-table td {
            border: 1px solid #d1d5db;
            padding: 8px 10px;
        }

        .payroll-table thead th {
            background: #f3f4f6;
            text-transform: uppercase;
            font-size: 11px;
            letter-spacing: .03em;
        }

        .text-end {
            text-align: right;
        }

        .text-center {
            text-align: center;
        }

        .footer-total {
            margin-top: 14px;
            display: flex;
            justify-content: flex-end;
        }

        .footer-total-box {
            min-width: 260px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            padding: 12px 14px;
            text-align: right;
        }

        .footer-total-box .label {
            color: #4b5563;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: .04em;
            display: block;
            margin-bottom: 2px;
        }

        .footer-total-box .amount {
            font-size: 18px;
            font-weight: 700;
        }

        @media print {
            body {
                margin: 12px;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="title">Generate Salary</div>

        <table class="meta">
            <tr>
                <td>Branch</td>
                <td>{{ $branch_name ?? 'All Branch' }}</td>
                <td>Department</td>
                <td>{{ $department_name ?? 'All Department' }}</td>
            </tr>
            <tr>
                <td>Month</td>
                <td>{{ $month_label ?? '' }} {{ $year ?? '' }}</td>
                <td>Cutoff</td>
                <td>{{ $cutoff_label ?? '' }}</td>
            </tr>
            <tr>
                <td>Range</td>
                <td colspan="3">{{ $range_from ?? '' }} to {{ $range_to ?? '' }}</td>
            </tr>
        </table>
    </div>

    <table class="payroll-table">
        <thead>
            <tr>
                <th style="width:70px;" class="text-center">No.</th>
                <th>Name</th>
                <th style="width:160px;" class="text-end">Total</th>
            </tr>
        </thead>
        <tbody>
            @forelse(($rows ?? []) as $row)
                <tr>
                    <td class="text-center">{{ $row['no'] ?? '' }}</td>
                    <td>{{ $row['employee_name'] ?? '' }}</td>
                    <td class="text-end">{{ number_format((float) ($row['total'] ?? 0), 2) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="3" class="text-center">No salary rows found for the selected period.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer-total">
        <div class="footer-total-box">
            <span class="label">Grand Total</span>
            <span class="amount">{{ $grand_total_text ?? number_format((float) ($grand_total ?? 0), 2) }}</span>
        </div>
    </div>

    @if(!($download_mode ?? false) && ($auto_print ?? true))
        <script>
            window.print();
        </script>
    @endif
</body>
</html>
