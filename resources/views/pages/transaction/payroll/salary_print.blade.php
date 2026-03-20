<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Generate Salary</title>
  <style>
    body{
      font-family: Arial, Helvetica, sans-serif;
      font-size: 12px;
      color: #111827;
      margin: 18px;
    }

    .top-title{
      font-size: 22px;
      font-weight: 700;
      margin-bottom: 4px;
    }

    .sub{
      margin-bottom: 12px;
      color: #475569;
    }

    .meta{
      width: 100%;
      border-collapse: collapse;
      margin-bottom: 14px;
    }

    .meta td{
      padding: 4px 8px 4px 0;
      vertical-align: top;
    }

    .meta .label{
      font-weight: 700;
      width: 120px;
    }

    table.report{
      width: 100%;
      border-collapse: collapse;
      margin-top: 8px;
    }

    table.report th,
    table.report td{
      border: 1px solid #cbd5e1;
      padding: 6px 8px;
      white-space: nowrap;
    }

    table.report th{
      background: #f1f5f9;
      text-transform: uppercase;
      font-size: 11px;
    }

    .text-end{
      text-align: right;
    }

    .text-center{
      text-align: center;
    }

    .grand{
      margin-top: 14px;
      text-align: right;
      font-size: 14px;
      font-weight: 700;
    }

    @media print {
      body{
        margin: 8px;
      }
    }
  </style>
</head>
<body>
  <div class="top-title">Generate Salary</div>
  <div class="sub">Payroll salary report by period.</div>

  <table class="meta">
    <tr>
      <td class="label">Branch</td>
      <td>{{ $branch_name ?? 'All Branch' }}</td>
      <td class="label">Department</td>
      <td>{{ $department_name ?? 'All Department' }}</td>
    </tr>
    <tr>
      <td class="label">Month</td>
      <td>{{ $month_label ?? '' }}</td>
      <td class="label">Year</td>
      <td>{{ $year ?? '' }}</td>
    </tr>
    <tr>
      <td class="label">Cutoff</td>
      <td>{{ $cutoff_label ?? '' }}</td>
      <td class="label">On Hold</td>
      <td>{{ !empty($on_hold) ? 'Yes' : 'No' }}</td>
    </tr>
    <tr>
      <td class="label">Range</td>
      <td colspan="3">{{ $range_from ?? '' }} to {{ $range_to ?? '' }}</td>
    </tr>
  </table>

  <table class="report">
    <thead>
      <tr>
        <th style="width:60px;">No.</th>
        <th>Name</th>
        @foreach(($columns ?? []) as $column)
          <th class="text-end">{{ $column['label'] }}</th>
        @endforeach
        <th class="text-end">Total</th>
      </tr>
    </thead>
    <tbody>
      @forelse(($rows ?? []) as $row)
        <tr>
          <td class="text-center">{{ $row['no'] }}</td>
          <td>{{ $row['employee_name'] }}</td>
          @foreach(($columns ?? []) as $column)
            <td class="text-end">{{ number_format((float) ($row['amounts'][$column['key']] ?? 0), 2) }}</td>
          @endforeach
          <td class="text-end">{{ number_format((float) ($row['total'] ?? 0), 2) }}</td>
        </tr>
      @empty
        <tr>
          <td colspan="{{ 3 + count($columns ?? []) }}" class="text-center">No salary rows found.</td>
        </tr>
      @endforelse
    </tbody>
  </table>

  <div class="grand">
    Grand Total: {{ $grand_total_text ?? number_format((float) ($grand_total ?? 0), 2) }}
  </div>

  @if(($auto_print ?? true) && empty($download_mode))
    <script>
      window.print();
    </script>
  @endif
</body>
</html>