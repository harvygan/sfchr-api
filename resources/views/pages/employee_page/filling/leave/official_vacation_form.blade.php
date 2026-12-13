<!doctype html><html><head><meta charset="utf-8"><title>{{ $form_title }}</title>
@include('pages.employee_page.filling.leave.partials.official_form_styles')
</head><body>
@php
  $formatted = fn ($date) => $date ? \Carbon\CarbonImmutable::parse($date)->format('F j, Y') : '';
  $code = $snapshot['type']['leave_type_code'] ?? '';
  $category = $snapshot['type']['leave_type_name'] ?? 'Leave';
  $printCategory = $snapshot['type']['rules']['print_category'] ?? ($code === 'vacation_leave' ? 'vacation' : 'others');
  $subtype = $snapshot['subtype'] ?? null;
  $subOption = $subtype['print_option'] ?? null;
  $check = fn ($option) => $printCategory === $option ? '☑' : '☐';
  $subCheck = fn ($option) => $printCategory === 'maternity' && $subOption === $option ? '☑' : '☐';
  $paidLimit = $snapshot['type']['rules']['duration_policy']['max_paid_days'] ?? null;
  $notice = $snapshot['filing_requirements']['filing_notice_workdays'] ?? 3;
  $approvalNotice = $snapshot['filing_requirements']['approval_notice_workdays'] ?? 3;
@endphp
@if(empty($pdf_mode) && !request()->boolean('preview'))<div class="toolbar"><button onclick="window.print()">Print</button></div>@endif
<main class="sheet">
@include('pages.employee_page.filling.leave.partials.official_form_header')
<div class="form-body"><div class="form-left"><table class="vacation-fields">
  <tr><td>Inclusive Dates <strong>{{ $formatted($snapshot['from'] ?? null) }}@if(($snapshot['to'] ?? null)!==($snapshot['from'] ?? null)) to {{ $formatted($snapshot['to'] ?? null) }}@endif</strong></td></tr>
  <tr><td>Number of Days <strong>{{ number_format((float)($snapshot['days'] ?? 0), 3) }}</strong></td></tr>
  <tr><td class="vacation-options">
    @if(isset($snapshot['print_options']) && is_array($snapshot['print_options']))
      <div class="vacation-option-columns">
        @foreach(['left', 'right'] as $column)
          <div class="vacation-option-column">
            @foreach($snapshot['print_options'] as $option)
              @if(($option['column'] ?? 'left') === $column)
                <div class="vacation-option"><span class="check">{{ $check($option['key']) }}</span> {{ $option['label'] }}
                  @if(!empty($option['paid_limit']))<small>(Max. {{ number_format((float)$option['paid_limit'], 0) }} days with Pay)</small>@endif
                </div>
                @if(!empty($option['children']))
                  @foreach($option['children'] ?? [] as $child)
                    <div class="vacation-child"><span class="check">{{ $printCategory === 'maternity' && ($subtype['code'] ?? null) === ($child['code'] ?? null) ? '☑' : '☐' }}</span> {{ $child['name'] }}</div>
                  @endforeach
                @endif
              @endif
            @endforeach
            @if($column === 'right')<div class="vacation-option"><span class="check">{{ $check('others') }}</span> Others: {{ $printCategory === 'others' ? $category : '' }}@if($printCategory === 'others' && $subtype) / {{ $subtype['name'] }}@endif</div>@endif
          </div>
        @endforeach
      </div>
    @else
    <div><span class="check">{{ $check('vacation') }}</span> Vacation Leave &nbsp; <span class="check">{{ $check('maternity') }}</span> Maternity Leave</div>
    <div><span class="check">{{ $check('emergency') }}</span> Emergency Leave &nbsp; <span class="check">{{ $subCheck('normal') }}</span> Normal &nbsp; <span class="check">{{ $subCheck('caesarian') }}</span> Caesarian</div>
    <div><span class="check">{{ $check('paternity') }}</span> Paternity Leave &nbsp; <span class="check">{{ $subCheck('abortion_miscarriage') }}</span> Abortion/Miscarriage</div>
    <div><span class="check">{{ $check('health_shield') }}</span> Health Shield @if($printCategory === 'health_shield' && $paidLimit) (Max. {{ $paidLimit }} days with Pay) @endif<br><span class="check">{{ $check('death_kin') }}</span> Leave Due to Death of Kin</div>
    <div><span class="check">{{ $check('others') }}</span> Others: {{ $printCategory === 'others' ? $category : '' }}@if($printCategory === 'others' && $subtype) / {{ $subtype['name'] }}@endif</div>
    @endif
    @if($subtype && $printCategory !== 'others' && ($printCategory !== 'maternity' || $subOption === 'other'))<div class="subtype-note">Sub-type: {{ $subtype['name'] }}</div>@endif
  </td></tr>
  <tr><td class="cause">Cause for Leave: @if(!empty($snapshot['emergency']))<small>(Emergency exception claimed)</small>@endif<br><strong>{{ $snapshot['reason'] ?? '' }}</strong></td></tr>
</table></div><div class="form-right">@include('pages.employee_page.filling.leave.partials.official_form_signatures')</div></div>
@include('pages.employee_page.filling.leave.partials.official_form_hr')
<div class="instructions"><strong>INSTRUCTIONS:</strong><ol>
  <li>Application for half day (1/2) or one (1) day or more shall be made with this form and prepared in three (3) copies.</li>
  <li>Applicant should personally secure this form at the HRMDO Office.</li>
  <li>Ordinary vacation leave should be filed at least {{ $notice }} working day(s) before effectivity. The approval target is {{ $approvalNotice }} working day(s) before effectivity; delayed approval requires authorized exception review.</li>
  <li>Late filing for vacation leave or filing upon resumption to work without a valid Emergency Leave exception is subject to the approved attendance and filing rules.</li>
  <li>Emergency Leave should be filed upon actual return, with the employee's Department Head notification and required evidence reviewed.</li>
</ol></div>
<div class="audit-note">Historical filing balance and funding are shown above. Printed signatories are separate from electronic approval actions.</div>
<div class="biometric">Biometric System<br>Date: __________</div>
</main>@if(empty($pdf_mode) && !request()->boolean('preview') && $settings->auto_print)<script>window.addEventListener('load',()=>window.print());</script>@endif
</body></html>
