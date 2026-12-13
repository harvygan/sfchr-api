<style>
  @page { size: letter portrait; margin: 1in 1.166in; }
  *, *::before, *::after { box-sizing: border-box; }
  html, body { margin: 0; padding: 0; color: #111; font-family: Arial, Helvetica, sans-serif; font-size: 10pt; }
  body { width: auto; }
  .sheet { width: 6.168in; max-width: 100%; margin: 0 auto; break-inside: avoid; page-break-inside: avoid; }
  .institution { min-height: 0; margin: 0 0 .13in; text-align: center; line-height: 1.05; }
  .institution img { display: block; position: static; width: .46in; height: .46in; margin: 0 auto .025in; object-fit: contain; }
  .institution strong { display: block; font-family: 'Old English Text MT', 'Engravers Old English', 'Times New Roman', serif; font-size: 13.32pt; line-height: 1.05; }
  .institution div { margin-top: .025in; font-size: 9.96pt; }

  .letter { margin: .16in 0 .12in; }
  .letter p { margin: 0; line-height: 1.18; }
  .recipient { margin-bottom: .15in !important; }
  .salutation { margin-bottom: .14in !important; }
  .letter-body { padding-left: .48in; text-align: justify; text-indent: .48in; }
  .thanks { margin-top: .15in !important; }
  .applicant-signature { width: 2.65in; margin: .24in 0 .02in auto; text-align: center; line-height: 1.1; }
  .closing { margin-bottom: .12in; }
  .signature-space { height: .3in; }
  .signature-rule { display: block; width: 100%; margin: 0 auto .025in; border-top: .7pt solid #111; }
  .applicant-signature strong { display: block; font-size: 9.5pt; line-height: 1.1; }
  .printed-name { display: block; font-size: 8pt; font-style: italic; }
  .filed-date { display: block; margin-top: .015in; font-size: 8pt; }
  .double-rule { margin: .11in 0 .1in; border-top: 3px double #111; }

  .section-title { margin: 0 0 .34in; text-align: center; font-size: 10pt; font-weight: normal; }
  .endorsement-date { margin: 0 0 .18in; text-align: center; font-size: 9pt; }
  .endorsement-text { margin: 0 0 .04in; text-indent: .48in; text-align: justify; line-height: 1.15; }

  .computation { width: 4.31in; max-width: 100%; margin: .02in auto 0; border-collapse: collapse; table-layout: fixed; font-size: 9.96pt; line-height: 1.05; }
  .computation td { height: .17in; padding: 1px 4px; border: .7pt solid #111; vertical-align: middle; }
  .computation td:first-child { width: 78%; text-align: left; }
  .computation td:last-child { width: 22%; text-align: right; overflow-wrap: anywhere; }
  .computation .total-row td, .computation .net-row td { font-weight: normal; }
  .availability-note { width: 4.31in; max-width: 100%; min-height: .16in; margin: .025in auto 0; font-size: 8pt; line-height: 1.1; }
  .checkbox { display: inline-block; width: .105in; height: .105in; margin: 0 .055in 0 .03in; border: .7pt solid #111; vertical-align: -1px; }

  .signatories { width: 100%; margin: .02in 0 0; border-collapse: collapse; table-layout: fixed; }
  .signatories td { width: 50%; padding: 0 .03in; vertical-align: top; }
  .signatory-captions td { height: .17in; font-size: 9.5pt; line-height: 1.05; }
  .signatory-names td { height: .43in; padding-top: .15in; text-align: center; line-height: 1.05; }
  .signatory-names:not(.final-names) .signature-rule { display: none; }
  .signatory-names strong, .signatory-names span:not(.signature-rule) { display: block; }
  .signatory-names strong { font-size: 9.4pt; text-decoration: underline; text-underline-offset: 1px; }
  .signatory-names span:not(.signature-rule) { font-size: 8pt; font-style: italic; }
  .final-captions td { height: .23in; padding-top: .025in; border-top: 1pt solid #111; }
  .final-captions small { display: block; font-size: 7.8pt; font-style: italic; }
  .final-names td { height: .56in; padding-top: 0; vertical-align: bottom; padding-bottom: .03in; }
  .final-names .signature-rule { display: none; }

  @media screen {
    html, body { min-width: 0; min-height: 100%; }
    body {
      display: flex;
      align-items: flex-start;
      justify-content: center;
      width: auto;
      padding: 16px;
      overflow: auto;
      background: #e9edf2;
    }
    .sheet {
      flex: 0 0 auto;
      width: 8.5in;
      height: 11in;
      min-height: 11in;
      max-width: none;
      margin: 0;
      padding: 1in 1.166in;
      outline: 1px solid #d5dce5;
      background: #fff;
      box-shadow: 0 2px 10px rgba(24, 39, 58, .16);
      zoom: var(--monetization-paper-scale, 1);
    }
  }
  @media print {
    html, body { width: auto; height: auto; min-width: 0; background: #fff; }
    .sheet { width: 100%; max-width: none; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
  }
</style>
