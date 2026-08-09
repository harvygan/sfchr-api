<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>UB Replenishment - {{ $period_label }}</title>
  <style>
    * { box-sizing: border-box; }
    body { margin: 0; background: #d4d4d4; color: #000; font-family: Calibri, Arial, sans-serif; font-size: 10pt; }
    .print-toolbar { position: sticky; top: 0; z-index: 5; display: flex; justify-content: center; gap: 8px; padding: 10px; background: #fff; border-bottom: 1px solid #bbb; }
    .print-toolbar button { border: 0; border-radius: 4px; padding: 8px 16px; cursor: pointer; font-weight: 600; }
    .print-button { background: #0d6efd; color: #fff; }
    .close-button { background: #e9ecef; color: #222; }
    .sheet { width: 190mm; min-height: 277mm; margin: 12px auto; padding: 8mm 7mm; background: #fff; }
    .register { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .register col:nth-child(1) { width: 11%; }
    .register col:nth-child(2) { width: 18%; }
    .register col:nth-child(3) { width: 21%; }
    .register col:nth-child(4) { width: 17%; }
    .register col:nth-child(5) { width: 15%; }
    .register col:nth-child(6) { width: 9%; }
    .register col:nth-child(7) { width: 9%; }
    .title, .period { border-left: 2px solid #000; border-right: 2px solid #000; text-align: center; font-weight: 700; }
    .title { border-top: 2px solid #000; padding: 8px 4px 4px; font-size: 11pt; }
    .period { padding: 4px 4px 8px; border-bottom: 1px solid #999; }
    .spacer { height: 12px; border-left: 2px solid #000; border-right: 2px solid #000; }
    .register th, .register td { border: 1px solid #666; padding: 3px 4px; vertical-align: middle; }
    .register thead th { height: 42px; text-align: center; font-weight: 700; font-size: 8.5pt; line-height: 1.05; }
    .register tbody td { height: 18px; font-size: 8.5pt; }
    .text-right { text-align: right; }
    .text-center { text-align: center; }
    .amount { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .department-total { font-weight: 700; text-align: right; }
    .summary-label, .summary-amount { font-weight: 700; }
    .summary-label { text-align: right; }
    .summary-amount { text-align: right; font-variant-numeric: tabular-nums; }
    .empty { padding: 18px !important; text-align: center; color: #555; }
    .signatures { width: 100%; margin-top: 18px; border-collapse: collapse; }
    .signatures td { width: 50%; height: 28px; padding-right: 12px; vertical-align: top; }
    .signatures .signature-name { padding-top: 22px; font-weight: 700; text-transform: uppercase; }
    .signatures .signature-position { font-size: 9pt; }
    @page { size: A4 portrait; margin: 8mm; }
    @media print {
      body { background: #fff; }
      .print-toolbar { display: none !important; }
      .sheet { width: auto; min-height: auto; margin: 0; padding: 0; }
      .register thead { display: table-header-group; }
      .register tr { break-inside: avoid; }
      .signatures { break-inside: avoid; }
    }
  </style>
</head>
<body>
  <div class="print-toolbar">
    <button class="print-button" type="button" onclick="window.print()">Print UB Replenishment</button>
    <button class="close-button" type="button" onclick="window.close()">Close</button>
  </div>

  <main class="sheet">
    <table class="register">
      <colgroup><col><col><col><col><col><col><col></colgroup>
      <thead>
        <tr><th class="title" colspan="7">{{ $company_name }}</th></tr>
        <tr><th class="period" colspan="7">{{ $period_label }}</th></tr>
        <tr><th class="spacer" colspan="7"></th></tr>
        <tr>
          <th>AGI NO.</th>
          <th>NAME</th>
          <th>DEPARTMENT</th>
          <th>ACCOUNT NUMBER</th>
          <th>POSITION</th>
          <th>TOTAL SALARY</th>
          <th>TOTAL SALARY AMOUNT PER DEPARTMENT</th>
        </tr>
      </thead>
      <tbody>
        @forelse(collect($rows)->groupBy('department') as $department => $departmentRows)
          @php $departmentTotal = round((float) $departmentRows->sum('total'), 2); @endphp
          @foreach($departmentRows->values() as $index => $row)
            <tr>
              <td>{{ $row['employee_code'] }}</td>
              <td>{{ $row['employee_name'] }}</td>
              <td>{{ $row['department'] }}</td>
              <td class="text-center">{{ $row['acct_no'] }}</td>
              <td>{{ $row['position'] }}</td>
              <td class="amount">{{ number_format((float) $row['total'], 2) }}</td>
              @if($index === 0)
                <td class="department-total" rowspan="{{ $departmentRows->count() }}">{{ number_format($departmentTotal, 2) }}</td>
              @endif
            </tr>
          @endforeach
        @empty
          <tr><td class="empty" colspan="7">No payable employees with a UB account were found for this payroll coverage.</td></tr>
        @endforelse

        <tr>
          <td colspan="3"></td>
          <td class="summary-label">ADGI TOTAL SALARY</td>
          <td colspan="2"></td>
          <td class="summary-amount">{{ number_format((float) $regular_salary_total, 2) }}</td>
        </tr>
        @if($show_hold_salary_row)
          <tr>
            <td colspan="3"></td>
            <td class="summary-label">ADGI HOLD SALARY</td>
            <td colspan="2"></td>
            <td class="summary-amount">{{ number_format((float) $hold_salary_total, 2) }}</td>
          </tr>
        @endif
        <tr>
          <td colspan="3"></td>
          <td class="summary-label">TOTAL</td>
          <td colspan="2"></td>
          <td class="summary-amount">{{ number_format((float) $payroll_total, 2) }}</td>
        </tr>
      </tbody>
    </table>

    <table class="signatures">
      <tr><td>Prepared by:</td><td>Released by:</td></tr>
      <tr><td class="signature-name">{{ $prepared_by_name }}</td><td class="signature-name">{{ $released_by_name }}</td></tr>
      <tr><td class="signature-position">{{ $prepared_by_position }}</td><td class="signature-position">{{ $released_by_position }}</td></tr>
      <tr><td style="height:34px"></td><td></td></tr>
      <tr><td>Reviewed by:</td><td>Approved by:</td></tr>
      <tr><td class="signature-name">{{ $reviewed_by_name }}</td><td class="signature-name">{{ $approved_by_name }}</td></tr>
      <tr><td class="signature-position">{{ $reviewed_by_position }}</td><td class="signature-position">{{ $approved_by_position }}</td></tr>
    </table>
  </main>

  <script>window.addEventListener('load', function () { window.print(); });</script>
</body>
</html>
