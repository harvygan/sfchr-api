<div class="ot-signature">
    <b>{{ $approval_heading ?? 'APPROVED BY:' }}</b>
    @if(!empty($approval_status_label))
        <small style="display:block;font-size:8pt;font-weight:600;margin:2px 0;">{{ $approval_status_label }}</small>
    @endif
    <strong>{{ $display_name ?? $name }}</strong>
    <span></span>
    <p>{{ $position }}</p>
    <em>Signature Over Printed Name</em>
</div>
@if($settings->footer_notes)<small class="ot-footer-note">{{ $settings->footer_notes }}</small>@endif
