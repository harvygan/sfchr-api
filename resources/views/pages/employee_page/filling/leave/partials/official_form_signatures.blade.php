<table class="right-signature"><colgroup><col><col style="width:61pt"></colgroup>
  <tr><td><span class="name">{{ $employee->full_name }}</span><span class="role">Signature of Applicant</span></td>
    <td class="sign-date">Date<span>{{ $formatted($leave->filingdate) }}</span></td></tr>
  @if($timekeeper_required)
    <tr><td><span class="name">{{ $timekeeper_action['name'] ?? $intended_timekeeper }}</span><span class="role">Department's Timekeeper</span></td>
      <td class="sign-date">Date<span>{{ $timekeeper_action['date'] ?? '' }}</span></td></tr>
  @endif
  <tr><td><span class="name">{{ $head_action['name'] ?? $intended_head }}</span><span class="role">Department Head</span></td>
    <td class="sign-date">Date<span>{{ $head_action['date'] ?? '' }}</span></td></tr>
</table>
