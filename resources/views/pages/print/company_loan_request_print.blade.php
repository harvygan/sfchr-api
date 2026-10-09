<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Company Loan Request #{{ $loan->id }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; color: #172033; font: 14px/1.5 Arial, sans-serif; background: #f1f5f9; }
        .toolbar { display:flex; justify-content:flex-end; gap:8px; max-width:850px; margin:0 auto 14px; }
        .toolbar button { border:1px solid #cbd5e1; border-radius:6px; padding:8px 14px; background:#fff; color:#172033; cursor:pointer; }
        .sheet { max-width:850px; margin:0 auto; padding:42px; background:#fff; border:1px solid #dbe3ed; }
        header { display:flex; justify-content:space-between; align-items:flex-start; gap:24px; padding-bottom:20px; border-bottom:2px solid #1f4e85; }
        header h1 { margin:0; color:#1f4e85; font-size:24px; }
        header p { margin:5px 0 0; color:#64748b; }
        .ref { text-align:right; color:#64748b; }
        h2 { margin:26px 0 6px; text-align:center; font-size:20px; letter-spacing:.06em; }
        .sub { margin:0 0 22px; text-align:center; color:#64748b; }
        .grid { display:grid; grid-template-columns:1fr 1fr; border-top:1px solid #cbd5e1; border-left:1px solid #cbd5e1; }
        .field { min-height:72px; padding:12px 14px; border-right:1px solid #cbd5e1; border-bottom:1px solid #cbd5e1; }
        .field span { display:block; margin-bottom:4px; color:#64748b; font-size:11px; font-weight:bold; text-transform:uppercase; }
        .field strong { display:block; white-space:pre-wrap; overflow-wrap:anywhere; }
        .authorization { margin-top:22px; padding:14px; border:1px solid #cbd5e1; border-radius:6px; }
        .authorization strong { display:block; margin-bottom:5px; }
        .signatures { display:grid; grid-template-columns:1fr 1fr; gap:32px; margin-top:68px; }
        .signature { padding-top:8px; border-top:1px solid #334155; text-align:center; }
        .signature small { color:#64748b; }
        @media print { body { padding:0; background:#fff; } .toolbar { display:none; } .sheet { max-width:none; border:0; padding:20mm 18mm; } }
        @media (max-width:600px) { body { padding:8px; } .sheet { padding:20px; } .grid,.signatures { grid-template-columns:1fr; } header { display:block; } .ref { margin-top:10px; text-align:left; } }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.close()">Close</button><button type="button" onclick="window.print()">Print Company Loan Request</button></div>
    <main class="sheet">
        <header>
            <div><h1>HR MANAGEMENT</h1><p>Company Loan application and approval record</p></div>
            <div class="ref">Request #{{ $loan->id }}<br>Filed {{ optional($loan->created_at)->format('F d, Y') }}</div>
        </header>
        <h2>COMPANY LOAN REQUEST</h2>
        <p class="sub">For Department Approver and HR review</p>
        <section class="grid">
            <div class="field"><span>Employee name</span><strong>{{ $loan->employee?->full_name ?? '—' }}</strong></div>
            <div class="field"><span>Employee ID</span><strong>{{ $loan->employee?->ecode ?? '—' }}</strong></div>
            <div class="field"><span>Department</span><strong>{{ $loan->employee?->department?->name ?? '—' }}</strong></div>
            <div class="field"><span>Requested amount</span><strong>PHP {{ number_format((float) $loan->requested_amount, 2) }}</strong></div>
            <div class="field"><span>Preferred repayment term</span><strong>{{ (int) $loan->requested_term_months }} months</strong></div>
            <div class="field"><span>Purpose / reason</span><strong>{{ $loan->purpose ?: '—' }}</strong></div>
            <div class="field"><span>Department approver</span><strong>{{ $loan->departmentApprover?->full_name ?? '—' }}</strong></div>
            <div class="field"><span>Department decision</span><strong>{{ ucfirst((string) ($loan->department_approval_status ?: 'pending')) }}{{ $loan->department_approved_at ? ' · '.$loan->department_approved_at->format('F d, Y') : '' }}</strong></div>
            <div class="field"><span>Approved amount</span><strong>{{ $loan->approved_amount !== null ? 'PHP '.number_format((float) $loan->approved_amount, 2) : 'For HR review' }}</strong></div>
            <div class="field"><span>Approved term</span><strong>{{ $loan->approved_term_months ? $loan->approved_term_months.' months' : 'For HR review' }}</strong></div>
        </section>
        <section class="authorization"><strong>Payroll deduction authorization</strong>Employee authorizes the approved Company Loan to be repaid through payroll deductions based on the schedule set by HR. <br><br>Recorded: {{ $loan->authorized_for_deduction ? 'Yes' : 'No' }}{{ $loan->authorized_at ? ' · '. $loan->authorized_at->format('F d, Y h:i A') : '' }}</section>
        <section class="signatures">
            <div class="signature"><strong>{{ $loan->employee?->full_name ?? '' }}</strong><br><small>Employee signature / date</small></div>
            <div class="signature"><strong>{{ $loan->departmentApprovedBy?->full_name ?? '' }}</strong><br><small>Department approver / date</small></div>
        </section>
    </main>
</body>
</html>
