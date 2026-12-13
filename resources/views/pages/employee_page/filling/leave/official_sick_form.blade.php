<!doctype html><html><head><meta charset="utf-8"><title>{{ $form_title }}</title>
@include('pages.employee_page.filling.leave.partials.official_form_styles')
</head><body>
@php
  $formatted = fn ($date) => $date ? \Carbon\CarbonImmutable::parse($date)->format('F j, Y') : '';
  $threshold = $snapshot['filing_requirements']['certificate_over_days'] ?? '2.000';
@endphp
@if(empty($pdf_mode) && !request()->boolean('preview'))<div class="toolbar"><button onclick="window.print()">Print</button></div>@endif
<main class="sheet">
@include('pages.employee_page.filling.leave.partials.official_form_header')
<div class="form-body"><div class="form-left"><table class="sick-fields">
  <tr><td>Inclusive Dates <strong>{{ $formatted($snapshot['from'] ?? null) }}@if(($snapshot['to'] ?? null)!==($snapshot['from'] ?? null)) to {{ $formatted($snapshot['to'] ?? null) }}@endif</strong></td></tr>
  <tr><td>Number of Days <strong>{{ number_format((float)($snapshot['days'] ?? 0),3) }}</strong></td></tr>
  <tr><td class="sick-cause">Cause for Leave:<br><strong>{{ $snapshot['reason'] ?? '' }}</strong></td></tr>
  <tr><td class="medical-services">Noted: <span class="age">Age: {{ $age_at_filing ?? '' }}</span>
    <div class="medical-heading">MEDICAL SERVICES</div>
    <div>Claimed return: {{ $formatted($snapshot['claimed_return_date'] ?? null) }}</div>
    <div>Remarks: </div>
  </td></tr>
</table></div><div class="form-right">@include('pages.employee_page.filling.leave.partials.official_form_signatures')</div></div>
@include('pages.employee_page.filling.leave.partials.official_form_hr')
<div class="instructions"><strong>INSTRUCTIONS:</strong><ol>
  <li>Application for half day (1/2) or one (1) day or more shall be made with this form and prepared in four (4) copies.</li>
  <li>Applicant should personally secure this form at the HRMDO Office and submit it to the Clinic upon completion.</li>
  <li>Application for Sick Leave should be filed on the day the applicant reports back to work. Actual return and attendance require authorized verification.</li>
  <li>For Sick Leave exceeding {{ $threshold }} working day(s), attach the required medical certificate. For confinement or operation, submit the applicable hospital records and fitness-to-return documentation when required.</li>
  <li>Insufficient Sick Leave credits are handled under the approved leave type's funding rule.</li>
</ol></div>
<div class="audit-note">Historical filing balance and funding are shown above. A claimed return date is not verified attendance.</div>
<div class="biometric">Biometric System<br>Date: __________</div>
</main>@if(empty($pdf_mode) && !request()->boolean('preview') && $settings->auto_print)<script>window.addEventListener('load',()=>window.print());</script>@endif
</body></html>
