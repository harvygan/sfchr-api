@php
  $bucketNames = ['vl' => 'VL', 'sl' => 'SL', 'sil' => 'SIL', 'birthday' => 'Birthday', 'benefit' => $snapshot['type']['leave_type_name'] ?? 'Benefit'];
  if (isset($snapshot['benefit_available_at_filing'])) $snapshot['available_at_filing']['benefit'] = $snapshot['benefit_available_at_filing'];
  $paidBuckets = collect($bucketNames)->filter(fn ($name, $bucket) => (float) ($funding[$bucket] ?? 0) > 0);
  if ($paidBuckets->isEmpty() && $profile === 'birthday') $paidBuckets = collect(['birthday' => 'Birthday']);
@endphp
<div class="hr-heading">FOR HRMDO AND AUTHORIZED SIGNATORIES USE ONLY</div>
<div class="hr-body"><div class="hr-left">
  <table><colgroup><col><col style="width:70pt"></colgroup>
    <tr><td colspan="2" class="balance-name">{{ $credit_title }}</td></tr>
    <tr><td>Current Balance</td><td class="balance-value">@forelse($paidBuckets as $bucket => $name){{ $paidBuckets->count()>1 ? $name.': ' : '' }}{{ isset($snapshot['available_at_filing'][$bucket]) ? number_format($snapshot['available_at_filing'][$bucket]/1000,3) : '—' }}<br>@empty — @endforelse</td></tr>
    <tr><td>Applied this Period</td><td class="balance-value">@forelse($paidBuckets as $bucket => $name){{ $paidBuckets->count()>1 ? $name.': ' : '' }}{{ number_format((float)($funding[$bucket] ?? 0),3) }}<br>@empty 0.000 @endforelse</td></tr>
    <tr><td>New Balance</td><td class="balance-value">@forelse($paidBuckets as $bucket => $name){{ $paidBuckets->count()>1 ? $name.': ' : '' }}{{ isset($snapshot['available_at_filing'][$bucket]) ? number_format(max(0,$snapshot['available_at_filing'][$bucket]/1000-(float)($funding[$bucket] ?? 0)),3) : '—' }}<br>@empty — @endforelse</td></tr>
    <tr><td colspan="2">{{ $previous_filing_label }} <strong>{{ $previous_filing_date ?: '' }}</strong></td></tr>
  </table>
  <table class="printed-pair"><tr><td>Prepared by:<div class="signature-bottom"><span class="sign-name">{{ $settings->prepared_name ?? '' }}</span><span class="position">{{ $settings->prepared_title ?? '' }}</span></div></td>
    <td>Checked/Verified:<div class="signature-bottom"><span class="sign-name">{{ $settings->checked_name ?? '' }}</span><span class="position">{{ $settings->checked_title ?? '' }}</span></div></td></tr></table>
  <table class="pay-row"><tr><td><span class="check">{{ (float)$paid_days>0 ? '☑' : '☐' }}</span> Leave with Pay <span class="pay-quantity">{{ $paid_days }}</span> day(s)</td></tr>
    <tr><td><span class="check">{{ (float)$unpaid_days>0 ? '☑' : '☐' }}</span> Leave without Pay <span class="pay-quantity">{{ $unpaid_days }}</span> day(s)</td></tr></table>
</div><div class="hr-right"><table>
  <tr><td class="sign-panel">Recommending Approval:<div class="signature-bottom"><span class="printed">{{ $settings->recommending_name ?? '' }}</span><span class="position">{{ $settings->recommending_title ?? '' }}</span></div></td></tr>
  <tr><td class="sign-panel approval-panel">Approved:<div class="signature-bottom"><span class="printed">{{ $settings->official_approved_name ?? '' }}</span><span class="position">{{ $settings->official_approved_title ?? '' }}</span></div></td></tr>
</table></div></div>
<table class="validation"><colgroup><col style="width:44.5%"><col style="width:55.5%"></colgroup><tr>
  <td>@if($profile==='sick')<span class="check">☐</span> Zero Leave Credits &nbsp; <span class="check">☐</span> No Service Credit<br><span class="check">☐</span> Insufficient Leave Credits &nbsp; <span class="check">☐</span> Late Filing
      @elseif($profile==='birthday')<span class="check">☐</span> Outside Birthday Window<br><span class="check">☐</span> No Posted Birthday Credit
      @else<span class="check">☐</span> {{ (int)($snapshot['filing_requirements']['filing_notice_workdays'] ?? 0) > 0 ? 'No '.(int)$snapshot['filing_requirements']['filing_notice_workdays'].' Working Days Before Effectivity Date' : 'No Required Advance Notice' }}<br><span class="check">☐</span> Not Valid as Emergency Leave<br><span class="check">☐</span> Zero Credit &nbsp; <span class="check">☐</span> Late Filing
      @endif</td>
  <td>@if($profile!=='sick')<span class="check">☐</span> Subject for BOD Approval &nbsp; <span class="check">☐</span> Approved for _____ day(s)<br>@endif
    Remarks: {{ $submission->state==='reversed' ? 'Final approval reversed.' : '' }}<br>
    <small>Application status: {{ $status }}@if($hr_action) · HR final action: {{ $hr_action['name'] }} ({{ $hr_action['date'] }})@endif</small></td>
</tr></table>
