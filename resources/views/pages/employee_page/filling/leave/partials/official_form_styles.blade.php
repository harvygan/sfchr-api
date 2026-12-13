<style>
@page { size: 612pt 792pt; margin: 0; }
* { box-sizing: border-box; }
body { margin: 0; color: #111; font: 9pt/1.12 Arial, sans-serif; }
.sheet { width: 534pt; margin: 19pt auto 0; }
.institution { height: 45pt; position: relative; text-align: center; }
.institution .name { font: normal 12pt 'Old English Text MT', 'Blackletter', Georgia, serif; letter-spacing: -.2pt; }
.institution .address { font-size: 9pt; }
.institution img { position: absolute; left: 9pt; top: 0; width: 38pt; max-height: 38pt; object-fit: contain; }
.form-title { height: 26pt; margin: 0; text-align: center; font: bold 12pt Georgia, 'Times New Roman', serif; }
table { border-collapse: collapse; table-layout: fixed; width: 100%; }
td, th { border: .8pt solid #111; padding: 1pt 2pt; vertical-align: top; font-weight: normal; }
.date-applied { width: 238pt; height: 15pt; }
.date-applied td:first-child { width: 85pt; }
.person-head th { height: 14pt; text-align: center; font-weight: bold; font-size: 8pt; vertical-align: middle; }
.person-name td { height: 21pt; vertical-align: middle; font-size: 8pt; }
.person-extra .person-values td { height: 18pt; font-size: 8pt; vertical-align: middle; }
.person-extra .person-labels th { height: 14pt; text-align: center; font-weight: bold; font-size: 8pt; vertical-align: middle; }
.form-body { display: table; width: 100%; table-layout: fixed; }
.hr-body { display: grid; grid-template-columns: 44.5% 55.5%; width: 100%; }
.form-left, .hr-left { display: table-cell; width: 44.5%; vertical-align: top; }
.form-right, .hr-right { display: table-cell; width: 55.5%; vertical-align: top; }
.hr-left, .hr-right { display: block; width: 100%; }
.form-left table, .hr-left table, .form-right table, .hr-right table { width: 100%; }
.form-left td { padding: 1pt 2pt; font-size: 8.5pt; }
.vacation-fields .vacation-options { height: 75pt; line-height: 1.25; }
.vacation-fields .cause { height: 45pt; }
.vacation-options div { white-space: normal; }
.vacation-option-columns { display: grid; grid-template-columns: 51% 49%; gap: 1pt; }
.vacation-option-column { min-width: 0; }
.vacation-option { overflow-wrap: anywhere; }
.vacation-option small { display: block; margin-left: 10pt; font-size: 7pt; }
.vacation-child { padding-left: 10pt; overflow-wrap: anywhere; }
.vacation-options .subtype-note { margin-left: 12pt; font-size: 7pt; }
.sick-fields .sick-cause { height: 35pt; }
.sick-fields .medical-services { height: 85pt; position: relative; }
.sick-fields .medical-services .age { float: right; padding-right: 30pt; }
.sick-fields .medical-heading { text-align: center; font-weight: bold; margin: 18pt 0 7pt; }
.birthday-fields .birthday-details { height: 85pt; }
.birthday-fields .cause { height: 35pt; }
.birthday-fields .indent { margin-left: 12pt; }
.line-value { display: inline-block; padding-left: 4pt; font-weight: bold; }
.right-signature td { height: 50pt; padding: 0; vertical-align: bottom; text-align: center; }
.right-signature .name { display: block; min-height: 13pt; font-weight: bold; font-size: 8pt; }
.right-signature .role { display: block; font-style: italic; font-size: 7.5pt; }
.right-signature .sign-date { width: 61pt; font-size: 7pt; font-style: italic; vertical-align: bottom; }
.right-signature .sign-date span { display: block; font-style: normal; font-size: 7pt; }
.hr-heading { height: 14pt; border: .8pt solid #111; border-bottom: 0; text-align: center; font-weight: bold; font-size: 8pt; }
.hr-left td { height: 14pt; font-size: 8pt; }
.hr-left .balance-name { text-align: center; font-weight: bold; height: 14pt; }
.hr-left .balance-value { width: 70pt; text-align: right; }
.printed-pair { margin-top: -.8pt; }
.printed-pair td { width: 50%; height: 48pt; padding: 1pt 2pt; font-size: 7pt; font-style: italic; vertical-align: top; position: relative; }
.printed-pair .signature-bottom { position: absolute; left: 2pt; right: 2pt; bottom: 1pt; }
.printed-pair .sign-name { display: block; border-bottom: .8pt solid #111; text-align: center; font: bold 8pt Arial, sans-serif; min-height: 10pt; }
.printed-pair .position { display: block; text-align: center; font-style: italic; }
.pay-row { margin-top: -.8pt; }
.pay-row td { height: 22pt; font-size: 8pt; vertical-align: middle; }
.pay-quantity { display: inline-block; min-width: 48pt; border-bottom: .8pt solid #111; text-align: center; font-weight: bold; }
.check { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9pt; }
.hr-right .sign-panel { height: 111pt; padding: 1pt 2pt; font-size: 8pt; font-style: italic; vertical-align: top; position: relative; border-left: 0; }
.hr-right .sign-panel .signature-bottom { position: absolute; left: 3pt; right: 3pt; bottom: 2pt; }
.hr-right .sign-panel .printed { display: block; border-bottom: .8pt solid #111; text-align: center; font: bold 9pt Arial, sans-serif; }
.hr-right .sign-panel .position { display: block; text-align: center; font-size: 7pt; }
.hr-right .approval-panel { height: 50pt; }
.validation td { height: 30pt; padding: 1pt 3pt; font-size: 7pt; }
.instructions { margin-top: 3pt; font-size: 7.5pt; line-height: 1.2; }
.instructions ol { margin: 1pt 0; padding-left: 21pt; list-style-position: outside; }
.instructions li { margin: 0 0 1pt; padding-left: 1pt; text-indent: 0; }
.audit-note { margin: 3pt 0 0 22pt; font-size: 6.5pt; }
.biometric { float: right; margin-top: 3pt; width: 98pt; color: #777; font-size: 7pt; }
.toolbar { width: 534pt; margin: 8pt auto; text-align: right; }
.toolbar button { padding: 5pt 10pt; margin-left: 4pt; }
@media print { .toolbar { display: none; } }
</style>
