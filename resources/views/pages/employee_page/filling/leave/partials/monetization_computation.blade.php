@php
  $money = fn ($value) => $value === null || $value === '' ? '' : number_format((float) $value, 2);
  $positions = $snapshot['assignments'] ?? [];
  $show = fn (string $stage) => $completed[$stage]['name'] ?? ($positions[$stage]['name'] ?? '');
  $actionDate = fn (string $stage) => $completed[$stage]['date'] ?? '';
  $actionPosition = fn (string $stage) => $completed[$stage]['position'] ?? ($positions[$stage]['position'] ?? '');
  $monthly = $application->approved_monthly_salary ?: ($snapshot['preliminary_salary']['monthly'] ?? null);
  $divisor = $application->approved_divisor ?: ($snapshot['preliminary_salary']['divisor'] ?? null);
  $daily = $monthly && $divisor ? (float) $monthly / (float) $divisor : null;
  $gross = $application->approved_gross ?: ($snapshot['preliminary_salary']['gross'] ?? null);
  $isPayrollPayment = ($payable?->settlement_source ?? null) === 'payroll';
  $withholding = $isPayrollPayment
    ? 'Via payroll'
    : (isset($taxResult['withholding']) ? $money($taxResult['withholding']) : '');
  $netProceeds = $isPayrollPayment
    ? 'Via payroll'
    : ($payment?->net !== null ? $money($payment->net) : '');
  $availableBefore = $snapshot['balance_at_filing']['available'] ?? '';
  $leaveLabel = $application->bucket === 'vl' ? 'Vacation Leave' : 'Sick Leave';
@endphp

<div class="first-endorsement">
  <div class="section-title">1st Indorsement</div>
  <div class="endorsement-date">Date: {{ $actionDate('head') }}</div>
  <p class="endorsement-text">Respectfully endorsing to the President application for monetization of leave credit of the above-named employee computed as follows</p>
</div>

<table class="computation" aria-label="{{ $leaveLabel }} monetization computation">
  <tbody>
    <tr><td>Date of Last Claim</td><td>{{ $lastClaim }}</td></tr>
    <tr><td>No. of days</td><td>{{ number_format((float) $application->requested_days, 3) }}</td></tr>
    <tr><td>Available {{ $leaveLabel }} Credits Prior to Availment</td><td>{{ $availableBefore }}</td></tr>
    <tr><td>Basic Pay</td><td>{{ $money($monthly) }}</td></tr>
    <tr><td>Divided by</td><td>{{ $divisor }}</td></tr>
    <tr><td>Rate Per Day</td><td>{{ $money($daily) }}</td></tr>
    <tr><td>Multiplied by No. of Days Applied</td><td>{{ number_format((float) $application->requested_days, 3) }}</td></tr>
    <tr class="total-row"><td>Total</td><td>{{ $money($gross) }}</td></tr>
    <tr><td>Less: Withholding Tax</td><td>{{ $withholding }}</td></tr>
    <tr class="net-row"><td>Net Proceeds</td><td>{{ $netProceeds }}</td></tr>
  </tbody>
</table>

<div class="availability-note"><span class="checkbox" aria-hidden="true"></span><em>Subject to Availability of Funds</em></div>

<table class="signatories" aria-label="Monetization endorsements and approvals">
  <tbody>
    <tr class="signatory-captions"><td>Prepared by:</td><td>Verified:</td></tr>
    <tr class="signatory-names">
      <td><span class="signature-rule"></span><strong>{{ $show('prepared') }}</strong><span>{{ $actionPosition('prepared') }}</span><span>{{ $actionDate('prepared') }}</span></td>
      <td><span class="signature-rule"></span><strong>{{ $show('verified') }}</strong><span>{{ $actionPosition('verified') }}</span><span>{{ $actionDate('verified') }}</span></td>
    </tr>
    <tr class="signatory-captions final-captions">
      <td>Recommending Approval:<small>(Availability of Funds){{ $actionDate('funds') !== '' ? ' — ' . $actionDate('funds') : '' }}</small></td>
      <td>Approved:</td>
    </tr>
    <tr class="signatory-names final-names">
      <td><span class="signature-rule"></span><strong>{{ $show('recommended') }}</strong><span>{{ $actionPosition('recommended') }}</span><span>{{ $actionDate('recommended') }}</span></td>
      <td><span class="signature-rule"></span><strong>{{ $show('approved') }}</strong><span>{{ $actionPosition('approved') }}</span><span>{{ $actionDate('approved') }}</span></td>
    </tr>
  </tbody>
</table>
