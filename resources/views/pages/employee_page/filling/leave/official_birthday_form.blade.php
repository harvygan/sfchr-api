<!doctype html><html><head><meta charset="utf-8"><title>{{ $form_title }}</title>
@include('pages.employee_page.filling.leave.partials.official_form_styles')
</head><body>
@php $formatted = fn ($date) => $date ? \Carbon\CarbonImmutable::parse($date)->format('F j, Y') : ''; @endphp
@if(empty($pdf_mode) && !request()->boolean('preview'))<div class="toolbar"><button onclick="window.print()">Print</button></div>@endif
<main class="sheet">
@include('pages.employee_page.filling.leave.partials.official_form_header')
<div class="form-body"><div class="form-left"><table class="birthday-fields">
  <tr><td>Inclusive Dates <strong>{{ $formatted($snapshot['from'] ?? null) }}@if(($snapshot['to'] ?? null)!==($snapshot['from'] ?? null)) to {{ $formatted($snapshot['to'] ?? null) }}@endif</strong></td></tr>
  <tr><td>Number of Days <strong>{{ number_format((float)($snapshot['days'] ?? 0),3) }}</strong></td></tr>
  <tr><td class="birthday-details"><span class="check">☑</span> Birthday Leave<br>
    <span class="indent">Date of Birth: <strong>{{ $birth_date ?: '' }}</strong></span><br>
    <span class="indent">Age: <strong>{{ $age_at_filing ?? '' }}</strong></span><br>
    <span class="indent">No. of Months from Actual Birthday: <strong>{{ $birthday_month_offset !== null ? abs($birthday_month_offset) : '' }}</strong></span>
  </td></tr>
  <tr><td class="cause">Cause for Leave:<br><strong>{{ $snapshot['reason'] ?? '' }}</strong></td></tr>
</table></div><div class="form-right">@include('pages.employee_page.filling.leave.partials.official_form_signatures')</div></div>
@include('pages.employee_page.filling.leave.partials.official_form_hr')
<div class="instructions"><strong>INSTRUCTIONS:</strong><ol>
  <li>Birthday Leave must fall within the approved permitted dates for the saved policy and leave type.</li>
  <li>Advance filing may be provisional when the approved Birthday credit has not yet been posted.</li>
  <li>Final funded approval requires actual posted Birthday credit and a valid reservation.</li>
  <li>Birthday Leave uses Birthday credits only and cannot use VL, SL or SIL as substitute funding.</li>
</ol></div>
<div class="audit-note">Historical filing balance and funding are shown above. Printed signatories are separate from electronic approval actions.</div>
<div class="biometric">Biometric System<br>Date: __________</div>
</main>@if(empty($pdf_mode) && !request()->boolean('preview') && $settings->auto_print)<script>window.addEventListener('load',()=>window.print());</script>@endif
</body></html>
