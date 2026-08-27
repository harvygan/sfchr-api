<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <title>Travel Pass</title>
    <link rel="stylesheet" href="{{ asset('css/print/travel-pass.css') }}">
</head>
<body>
    <main class="sheet">
        <div class="print-box">
            <header>
                @if($s->show_logo)
                <div class="hd-left">
                    <img src="{{ asset('images/company-logo/dgi logo.png') }}" alt="Company Logo">
                </div>
                @endif
                <div class="hd-body">
                    <h1>{{ $s->company_name ?: 'A&D GROUP INC.' }}</h1>
                    <p>Office: {{ $s->company_address }}</p>
                    <p>Contact: {{ $s->company_contact }} &nbsp;&nbsp; Email: <u>{{ $s->company_email }}</u></p>
                </div>
            </header>

            <h2>TRAVEL PASS</h2>

            <div class="meta-row">
                <div><span>COMPANY:</span><strong>{{ $pass->branch?->name }}</strong></div>
                <div><span>DATE:</span><strong>{{ \Carbon\Carbon::parse($pass->travel_date ?: $pass->created_at)->format('F d, Y') }}</strong></div>
            </div>

            <table class="pax-tbl">
                <thead>
                    <tr>
                        <th class="c-num">No.</th>
                        <th class="c-name">Name</th>
                        <th class="c-pos">Position</th>
                        <th class="c-sig">Signature</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $i => $row)
                    <tr>
                        <td class="c-num">{{ $i + 1 }}.</td>
                        <td class="c-name">{{ $row?->name }}</td>
                        <td class="c-pos">{{ $row?->position }}</td>
                        <td class="c-sig">{{ $row?->signature }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="fields">
                <div class="flx">
                    <span class="lbl">DRIVER:</span>
                    <span class="val">{{ $pass->driver }}</span>
                    <span class="lbl sp">VEHICLE &amp; PLATE #:</span>
                    <span class="val">{{ $pass->vehicle_plate }}</span>
                </div>
                <div class="flx">
                    <span class="lbl">TIME IN:</span>
                    <span class="val">{{ \Carbon\Carbon::parse($pass->time_in)->format('h:i A') }}</span>
                    <span class="lbl sp">TIME OUT:</span>
                    <span class="val">{{ \Carbon\Carbon::parse($pass->time_out)->format('h:i A') }}</span>
                </div>
                <div class="flx purpose-line">
                    <span class="lbl">PURPOSE:</span>
                    <div class="purpose-value">{{ $pass->purpose }}</div>
                </div>
            </div>

            <footer class="sigs {{ $s->template_type }}">
                @if($s->template_type === 'template_b')
                <div class="sig">
                    <b>VERIFIED BY:</b>
                    <div class="sig-name">{{ $s->verified_by_name }}</div>
                    <div class="sig-line"></div>
                    <div class="sig-role">{{ $s->verified_by_position }}</div>
                    <div class="sig-note">Signature Over Printed Name</div>
                </div>
                @endif
                <div class="sig">
                    <b>APPROVED BY:</b>
                    <div class="sig-name">{{ $pass->departmentApprover?->full_name ?: $pass->operationsManager?->full_name ?: $s->approved_by_name }}</div>
                    <div class="sig-line"></div>
                    <div class="sig-role">{{ $pass->department_approver_employee_id ? 'DEPARTMENT HEAD / SUBSTITUTE HEAD' : ($s->approved_by_position ?: 'OPERATIONS MANAGER') }}</div>
                    <div class="sig-note">Signature Over Printed Name</div>
                </div>
                <div class="sig">
                    <b>NOTED BY:</b>
                    <div class="sig-name">{{ $s->noted_by_name }}</div>
                    <div class="sig-line"></div>
                    <div class="sig-role">{{ $s->noted_by_position }}</div>
                    <div class="sig-note">Signature Over Printed Name</div>
                </div>
            </footer>
        </div>
    </main>
</body>
</html>
