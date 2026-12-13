<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Locator Slip</title>
  <style>
    *{box-sizing:border-box}
    body{margin:0;padding:24px;background:#e9edf2;color:#111;font:10pt/1.3 Arial,Helvetica,sans-serif}
    .locator-print-toolbar{display:flex;justify-content:flex-end;gap:8px;width:min(8.5in,100%);margin:0 auto 14px}
    .locator-print-toolbar a,.locator-print-toolbar button{display:inline-flex;align-items:center;justify-content:center;min-height:38px;padding:8px 14px;border:1px solid #aab4c0;border-radius:6px;background:#fff;color:#263449;text-decoration:none;font:600 14px Arial,Helvetica,sans-serif;cursor:pointer}
    .locator-print-toolbar .print-action{border-color:#0d6efd;background:#0d6efd;color:#fff}
    .locator-print-sheet{width:8.5in;max-width:100%;min-height:11in;margin:0 auto;padding:.45in;background:#fff;box-shadow:0 4px 18px rgba(20,35,55,.16)}
    .locator-print-head{display:flex;align-items:center;gap:16px}
    .locator-print-head img{width:17mm;height:17mm;flex:0 0 17mm;object-fit:contain}
    .locator-brand-copy{flex:1;min-width:0;padding-bottom:5px;border-bottom:1px solid #222;overflow-wrap:anywhere}
    .locator-school-name{font:700 17pt/1.05 "Old English Text MT","Times New Roman",serif}
    .locator-office-name{margin-top:3px;font:italic 700 11.5pt/1.12 "Cooper Black",Georgia,"Times New Roman",serif}
    .locator-address{margin-top:2px;font-size:9pt}
    .locator-title{margin:12px 0 1px;text-align:center;font:italic 700 21pt/1.1 "Cooper Black",Georgia,"Times New Roman",serif;letter-spacing:.22em}
    .locator-applied{display:flex;justify-content:center;align-items:baseline;gap:5px}
    .locator-applied .locator-field-value{flex:0 1 13rem;text-align:center}
    .locator-type{text-align:center;margin-top:5px}
    .locator-type-options{display:flex;flex-wrap:wrap;justify-content:center;align-items:center;gap:6px 14px}
    .locator-option{display:inline-flex;align-items:center;gap:5px}
    .locator-check{display:inline-flex;width:17px;height:17px;flex:0 0 17px;align-items:center;justify-content:center;border:1px solid #111;font-weight:700;line-height:1}
    .locator-type-hint{display:block;margin-top:1px;font:italic 8pt/1.2 "Times New Roman",serif}
    .locator-fields{display:grid;gap:9px;margin-top:13px}
    .locator-field-row{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:10px;align-items:start}
    .locator-trip-row{display:grid;grid-template-columns:max-content max-content minmax(0,1fr);gap:10px;align-items:start}
    .locator-field{display:flex;align-items:baseline;gap:5px;min-width:0}
    .locator-field-label{flex:0 0 auto;white-space:nowrap}
    .locator-field-value{display:block;flex:1 1 auto;min-width:0;min-height:1.4em;padding:0 4px 1px;border-bottom:1px solid #222;overflow-wrap:anywhere}
    .locator-date-value{min-width:7.5rem;white-space:nowrap}
    .locator-time-field{gap:4px}
    .locator-time-field i{font-size:8pt}
    .locator-time-field .locator-field-value{min-width:3.6rem;text-align:center;white-space:nowrap}
    .locator-purpose-value{white-space:pre-wrap}
    .locator-bottom{display:grid;grid-template-columns:minmax(0,1.45fr) minmax(0,1fr);gap:24px;margin-top:17px;align-items:start}
    .locator-notes{padding-top:6px;font-size:9pt;font-style:italic;line-height:1.25}
    .locator-notes strong{font-weight:800}
    .locator-notes ol{margin:2px 0 0;padding-left:20px}
    .locator-cc{margin-top:5px;font-style:normal}
    .locator-approval{text-align:center}
    .locator-approval-title{text-align:left}
    .locator-approval-line{display:flex;align-items:flex-end;justify-content:center;min-height:36px;padding:14px 4px 2px;border-bottom:1px solid #222}
    .locator-approval-name{font-size:9pt;font-weight:700;line-height:1.2;overflow-wrap:anywhere}
    .locator-approval-role{display:block;margin-top:2px;font-size:10pt;font-style:italic}
    .locator-approval-note{display:block;font-size:8.5pt;font-style:italic}
    .locator-rejection-note{margin-top:12px;color:#a61b1b;text-align:left;font-size:12px}
    @media screen and (max-width:700px){
      body{padding:12px}
      .locator-print-sheet{min-height:0;padding:20px}
      .locator-print-head{gap:10px}
      .locator-print-head img{width:44px;height:44px;flex-basis:44px}
      .locator-school-name{font-size:15pt}
      .locator-office-name{font-size:10pt}
      .locator-title{font-size:17pt;letter-spacing:.16em}
      .locator-field-row,.locator-trip-row,.locator-bottom{grid-template-columns:minmax(0,1fr)}
      .locator-time-field .locator-field-value{flex:0 1 4rem}
    }
    @page{size:letter portrait;margin:.45in}
    @media print{
      body{padding:0;background:#fff}
      .locator-print-toolbar{display:none!important}
      .locator-print-sheet{width:auto;max-width:none;min-height:0;margin:0;padding:0;box-shadow:none}
      .locator-bottom{break-inside:avoid}
    }
  </style>
</head>
<body>
  @unless(request()->boolean('preview'))
  <nav class="locator-print-toolbar" aria-label="Print actions">
    <a href="javascript:history.back()">Back</a>
    <button type="button" class="print-action" onclick="window.print()">Print Locator Slip</button>
  </nav>
  @endunless

  <main class="locator-print-sheet">
    <header class="locator-print-head">
      @if($settings['show_logo'])
        <img src="{{ $settings['logo_url'] ?? asset('images/company-logo/sfclogo.png') }}" alt="">
      @endif
      <div class="locator-brand-copy">
        <div class="locator-school-name">{{ $settings['company_name'] }}</div>
        @if($settings['office_name'])<div class="locator-office-name">{{ mb_strtoupper($settings['office_name']) }}</div>@endif
        @if($settings['address'])<div class="locator-address">{{ $settings['address'] }}</div>@endif
      </div>
    </header>

    <h1 class="locator-title">LOCATOR SLIP</h1>
    <div class="locator-applied">
      <span class="locator-field-label">Date Applied:</span>
      <span class="locator-field-value">{{ $slip->date_applied?->format('F j, Y') }}</span>
    </div>
    <div class="locator-type">
      <div class="locator-type-options">
        <span class="locator-option"><span class="locator-check">{{ $slip->slip_type === 'personal' ? 'X' : '' }}</span> Personal <small><i>(Valid for 2 hrs. only)</i></small></span>
        <span class="locator-option"><span class="locator-check">{{ $slip->slip_type === 'official' ? 'X' : '' }}</span> Official</span>
      </div>
      <small class="locator-type-hint">Please check appropriate box</small>
    </div>

    <section class="locator-fields" aria-label="Locator Slip details">
      <div class="locator-field-row">
        <div class="locator-field"><span class="locator-field-label">Name of Employee:</span><span class="locator-field-value">{{ $slip->employee_name_snapshot }}</span></div>
        <div class="locator-field"><span class="locator-field-label">Department:</span><span class="locator-field-value">{{ $slip->department_name_snapshot }}</span></div>
      </div>
      <div class="locator-trip-row">
        <div class="locator-field"><span class="locator-field-label">Date:</span><span class="locator-field-value locator-date-value">{{ $slip->slip_date?->format('M j, Y') }}</span></div>
        <div class="locator-field locator-time-field">
          <span class="locator-field-label">Time:</span>
          <i>From</i><span class="locator-field-value">{{ \Carbon\Carbon::parse($slip->time_from)->format('g:i A') }}</span>
          <i>to</i><span class="locator-field-value">{{ \Carbon\Carbon::parse($slip->time_to)->format('g:i A') }}</span>
        </div>
        <div class="locator-field"><span class="locator-field-label">Place of Destination:</span><span class="locator-field-value">{{ $slip->destination }}</span></div>
      </div>
      <div class="locator-field"><span class="locator-field-label">Purpose:</span><span class="locator-field-value locator-purpose-value">{{ $slip->purpose }}</span></div>
    </section>

    <section class="locator-bottom">
      <div class="locator-notes">
        <strong>NOTE:</strong>
        <ol>
          <li>Applicant should personally secure this form at the HMRD Office.</li>
          <li>Locator slip should be filled-up, signed and filed at the HRMDO before departure.</li>
        </ol>
        <div class="locator-cc">CC: HRMDO</div>
      </div>
      <div class="locator-approval">
        <div class="locator-approval-title">Approved:</div>
        <div class="locator-approval-line">
          @if($slip->status === 'approved')
            <span class="locator-approval-name">{{ $slip->departmentDecider?->full_name }}</span>
          @endif
        </div>
        <span class="locator-approval-role">Department Head</span>
        <span class="locator-approval-note">(Sign Over Printed Name)</span>
        @if($slip->status === 'rejected')<div class="locator-rejection-note">Not approved: {{ $slip->department_approval_remarks }}</div>@endif
      </div>
    </section>
  </main>
</body>
</html>
