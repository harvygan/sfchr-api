{{-- /resources/views/pages/transaction/payroll/payroll_sheet_print.blade.php --}}
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Payroll Sheet</title>
  <style>
    @page {
      size: A3 landscape;
      margin: 10mm;
    }

    body{
      font-family: Arial, Helvetica, sans-serif;
      font-size: 11px;
      color:#000;
      margin:0;
      padding:0;
    }

    .report-wrap{
      width:100%;
    }

    .report-title{
      text-align:center;
      font-weight:700;
      font-size:22px;
      margin-top:2px;
    }

    .report-subtitle{
      text-align:center;
      font-size:13px;
      margin-top:2px;
    }

    .report-filter-line{
      text-align:center;
      font-size:14px;
      font-weight:700;
      margin-top:10px;
    }

    .report-period-line{
      text-align:center;
      font-size:14px;
      font-weight:700;
      margin-top:4px;
      margin-bottom:12px;
    }

    table.report{
      width:100%;
      border-collapse:collapse;
      table-layout:auto;
    }

    table.report th,
    table.report td{
      border:1px solid #000;
      padding:5px 6px;
      white-space:nowrap;
      vertical-align:middle;
    }

    table.report th{
      text-align:center;
      font-weight:700;
      font-size:11px;
    }

    .text-end{ text-align:right; }
    .text-center{ text-align:center; }
    .text-left{ text-align:left; }
    .total-row td{ font-weight:700; }
  </style>
</head>
<body>
@php
  $branchDisplay = ($branch_name ?? 'All Branch') === 'All Branch' ? '' : ($branch_name ?? '');
  $departmentDisplay = ($department_name ?? 'All Department') === 'All Department' ? '' : ($department_name ?? '');
  $filterLine = trim($branchDisplay . ' ' . $departmentDisplay);
  $filterLine = $filterLine !== '' ? $filterLine : 'All Branch / All Department';
@endphp

<div class="report-wrap">
  <div class="report-title">{{ config('app.company_name') }}</div>
  <div class="report-subtitle">{{ config('app.company_address') }}</div>
  <div class="report-filter-line">{{ $filterLine }}</div>
  <div class="report-period-line">
    Payroll Sheet {{ $coverage_label ?? 'Regular Cut-Off' }} / {{ $cutoff_label ?? '' }} {{ strtoupper($month_label ?? '') }} {{ $year ?? '' }}
    @if(!empty($range_from) && !empty($range_to))
      ({{ $range_from }} to {{ $range_to }})
    @endif
  </div>

  <table class="report">
    <thead>
      <tr>
        <th style="width:40px;">No</th>
        <th style="width:110px;">ID</th>
        <th style="width:140px;">Acct #</th>
        <th style="width:260px;">Name</th>
        @foreach(($columns ?? []) as $column)
          <th>{{ $column['label'] }}</th>
        @endforeach
        <th style="width:110px;">Total Deduction</th>
        <th style="width:110px;">Total</th>
      </tr>
    </thead>
    <tbody>
      @forelse(($rows ?? []) as $row)
        <tr>
          <td class="text-center">{{ $row['no'] }}</td>
          <td class="text-left">{{ $row['employee_code'] }}</td>
          <td class="text-left">{{ $row['acct_no'] }}</td>
          <td class="text-left">{{ $row['employee_name'] }}</td>
          @foreach(($columns ?? []) as $column)
            @php $amount = (float) ($row['cells'][$column['key']] ?? 0); @endphp
            <td class="text-end">{{ number_format($amount, 2) }}</td>
          @endforeach
          <td class="text-end">{{ number_format((float) ($row['deduction_total'] ?? 0), 2) }}</td>
          <td class="text-end">{{ number_format((float) ($row['total'] ?? 0), 2) }}</td>
        </tr>
      @empty
        <tr>
          <td colspan="{{ 6 + count($columns ?? []) }}" class="text-center">No payroll rows found.</td>
        </tr>
      @endforelse
    </tbody>
    <tfoot>
      <tr class="total-row">
        <td></td>
        <td></td>
        <td></td>
        <td class="text-center">TOTAL</td>
        @foreach(($columns ?? []) as $column)
          <td class="text-end">{{ number_format((float) (($totals ?? [])[$column['key']] ?? 0), 2) }}</td>
        @endforeach
        <td class="text-end">{{ number_format((float) (($totals ?? [])['deduction_total'] ?? 0), 2) }}</td>
        <td class="text-end">{{ number_format((float) (($totals ?? [])['total'] ?? 0), 2) }}</td>
      </tr>
    </tfoot>
  </table>
</div>

<script>
window.pageConfig = {
    routes: {},
    csrfToken: @json(csrf_token()),
    permissions: {
        view: true,
        create: false,
        edit: false,
        delete: false,
        download: @json(!empty($download_mode))
    },
    autoPrint: @json(($auto_print ?? true) && empty($download_mode))
};
</script>
<script src="{{ asset('js/transaction/payroll/payroll_sheet_print.js') }}"></script>
</body>
</html>
