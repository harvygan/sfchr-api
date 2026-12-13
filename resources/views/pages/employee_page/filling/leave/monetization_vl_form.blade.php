<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Vacation Leave Monetization #{{ $application->id }}</title>
  @include('pages.employee_page.filling.leave.partials.monetization_form_styles')
</head>
<body>
  <main class="sheet">
    <header class="institution">
      @if($logo)<img src="{{ $logo }}" alt="Institution logo">@endif
      <strong>{{ $settings->institution_name ?? 'St. Ferdinand College' }}</strong>
      <div>{{ $settings->institution_address ?? 'City of Ilagan, Isabela' }}</div>
    </header>

    <section class="letter">
      <p class="recipient"><strong>The President</strong><br>{{ $settings->institution_name ?? 'St. Ferdinand College' }}<br>{{ $settings->institution_address ?? 'City of Ilagan, Isabela' }}</p>
      <p class="salutation">Madam,</p>
      <p class="letter-body">Pursuant to the Revised Policy on Leave approved by the Board on April 12, 2002 I would like to apply for the monetization of my vacation leave to augment some financial undertaking.</p>
      <p class="thanks">Thank you.</p>
      <div class="applicant-signature">
        <div class="closing">Very truly yours,</div>
        <div class="signature-space"></div>
        <strong>{{ strtoupper(trim(implode(' ', array_filter([
          $snapshot['applicant']['first_name'] ?? $employee->fname,
          $snapshot['applicant']['middle_name'] ?? $employee->mname,
          $snapshot['applicant']['last_name'] ?? $employee->lname,
        ], static fn ($part) => trim((string) $part) !== '')))) }}</strong>
        <span class="signature-rule"></span>
        <span class="printed-name">Sign Over Printed Name</span>
        <span class="filed-date">Filed {{ \Carbon\CarbonImmutable::parse($application->created_at)->timezone(config('app.timezone'))->format('F j, Y') }}</span>
      </div>
    </section>

    <div class="double-rule" aria-hidden="true"></div>
    @include('pages.employee_page.filling.leave.partials.monetization_computation')
  </main>
  @include('pages.employee_page.filling.leave.partials.monetization_preview_scale')
</body>
</html>
