<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $typeLabel }} - Other Benefits</title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #111827; }
        .wrapper { width: 100%; }
        h2 { margin: 0 0 4px; }
        .meta { margin: 0 0 16px; color: #4b5563; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #111827; padding: 6px 8px; }
        th { background: #f3f4f6; text-transform: uppercase; font-size: 11px; }
        .text-end { text-align: right; }
        .text-center { text-align: center; }
        .grand-total td { font-weight: 700; }
        @media print {
            .no-print { display: none; }
            body { margin: 0; }
        }
    </style>
</head>
<body>
<div class="wrapper">
    <div class="no-print" style="margin-bottom:12px;">
        <button type="button" id="btnPrintNow">Print</button>
    </div>

    <h2>{{ $typeLabel }}</h2>
    <p class="meta">
        Post Period: {{ date('F', mktime(0, 0, 0, (int) $filters['month'], 1)) }} {{ $filters['year'] }}
        &nbsp;|&nbsp; Payroll Schedule: {{ $filters['payroll_schedule_label'] }}
        &nbsp;|&nbsp; Payroll Period: {{ $filters['payroll_period_label'] }}
        &nbsp;|&nbsp; On Hold: {{ (int) $filters['on_hold'] === 1 ? 'Yes' : 'No' }}
    </p>

    <table>
        <thead>
        <tr>
            <th style="width:70px;" class="text-center">No.</th>
            <th>Name</th>
            @foreach($columns as $column)
                <th style="width:140px;" class="text-end">{{ $column['label'] }}</th>
            @endforeach
            <th style="width:150px;" class="text-end">Total</th>
        </tr>
        </thead>
        <tbody>
        @forelse($rows as $row)
            <tr>
                <td class="text-center">{{ $row['no'] }}</td>
                <td>{{ $row['employee_name'] }}</td>
                @foreach($columns as $column)
                    <td class="text-end">{{ number_format((float) ($row['cells'][$column['key']]['amount'] ?? 0), 2) }}</td>
                @endforeach
                <td class="text-end">{{ number_format((float) $row['total'], 2) }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ count($columns) + 3 }}" class="text-center">No records found.</td>
            </tr>
        @endforelse
        </tbody>
        <tfoot>
        <tr class="grand-total">
            <td colspan="{{ count($columns) + 2 }}" class="text-end">Grand Total</td>
            <td class="text-end">{{ $grandTotal }}</td>
        </tr>
        </tfoot>
    </table>
</div>

<script>
window.pageConfig = {
    routes: {},
    csrfToken: '',
    permissions: {
        view: true,
        create: false,
        edit: false,
        delete: false,
        download: false
    }
};
</script>
<script src="{{ asset('js/transaction/payroll/other_benefits_print.js') }}"></script>
</body>
</html>
