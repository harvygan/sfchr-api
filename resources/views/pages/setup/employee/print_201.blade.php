<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>201 File - {{ $employee->full_name }}</title>
    <style>
        @page {
            size: A4;
            margin: 8mm;
        }

        :root {
            --ink: #172033;
            --muted: #667085;
            --line: #d7dfeb;
            --soft: #f5f8fc;
            --brand: #1f4fa3;
        }

        @if($isPdf)
        body { color: #172033; }
        .section-title { background-color: #f5f8fc !important; border-left: 4px solid #1f4fa3 !important; color: #1f4fa3; }
        .grid td { border: 1px solid #d7dfeb; }
        .label { color: #667085; }
        .documents th { background-color: #f5f8fc !important; border: 1px solid #d7dfeb; }
        .documents td { border: 1px solid #d7dfeb; }
        @endif

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
            color: var(--ink);
            background: {{ $isPdf ? '#fff' : '#eef3f9' }};
            line-height: 1.2;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        .screen-toolbar {
            max-width: 210mm;
            margin: 18px auto 0;
            display: {{ $isPdf ? 'none' : 'flex' }};
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }

        .screen-toolbar a,
        .screen-toolbar button {
            border: 0;
            border-radius: 999px;
            padding: 10px 16px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
        }

        .screen-toolbar .btn-primary {
            background: var(--brand);
            color: #fff;
        }

        .screen-toolbar .btn-secondary {
            background: #fff;
            color: var(--ink);
            border: 1px solid var(--line);
        }

        .sheet {
            width: {{ $isPdf ? '100%' : '210mm' }};
            margin: {{ $isPdf ? '0' : '10px auto' }};
            background: #fff;
            padding: {{ $isPdf ? '2mm' : '10mm' }};
            box-shadow: {{ $isPdf ? 'none' : '0 18px 50px rgba(15, 23, 42, 0.12)' }};
        }

        .header {
            display: table;
            width: 100%;
            border-bottom: 2px solid var(--brand);
            padding-bottom: 8px;
            margin-bottom: 12px;
        }

        .header-block,
        .photo-block {
            display: table-cell;
            vertical-align: top;
        }

        .header-block {
            width: 75%;
        }

        .photo-block {
            width: 25%;
            text-align: right;
        }

        .brand {
            display: inline-block;
            vertical-align: middle;
            width: 48px;
            height: 48px;
            margin-right: 12px;
        }

        .brand img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .company-copy {
            display: inline-block;
            vertical-align: middle;
        }

        .company-name {
            font-size: 20px;
            font-weight: 800;
            letter-spacing: .02em;
        }

        .form-title {
            margin-top: 2px;
            font-size: 10px;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: .15em;
        }

        .employee-photo {
            width: 1.5in;
            height: 1.5in;
            margin-left: auto;
            border: 1px solid var(--line);
            background: var(--soft);
            overflow: hidden;
        }

        .employee-photo img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .photo-fallback {
            width: 100%;
            height: 100%;
            display: table;
            text-align: center;
            color: var(--muted);
            font-size: 11px;
            font-weight: 700;
        }

        .photo-fallback span {
            display: table-cell;
            vertical-align: middle;
        }

        .section {
            margin-bottom: 12px;
            page-break-inside: avoid;
        }

        .section-title {
            padding: 6px 10px;
            background: var(--soft) !important;
            border-left: 4px solid var(--brand) !important;
            font-size: 12px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .06em;
            margin-bottom: 8px;
            -webkit-print-color-adjust: exact !important;
        }

        .grid {
            width: 100%;
            border-collapse: collapse;
        }

        .grid td {
            width: 50%;
            padding: 6px 8px;
            border: 1px solid var(--line);
            vertical-align: top;
        }

        .label {
            display: block;
            font-size: 9px;
            font-weight: 700;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: .06em;
            margin-bottom: 2px;
        }

        .value {
            font-size: 12px;
            font-weight: 600;
            min-height: 16px;
        }

        .documents {
            width: 100%;
            border-collapse: collapse;
        }

        .documents th,
        .documents td {
            border: 1px solid var(--line);
            padding: 6px 10px;
            font-size: 11px;
            text-align: left;
        }

        .documents th {
            background: var(--soft) !important;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: .08em;
            -webkit-print-color-adjust: exact !important;
        }

        .signature-grid {
            display: table;
            width: 100%;
            margin-top: 15px;
        }

        .signature-box {
            display: table-cell;
            width: 50%;
            padding-right: 18px;
            vertical-align: top;
        }

        .signature-line {
            margin-top: 30px;
            border-top: 1px solid var(--ink);
            padding-top: 4px;
            font-size: 11px;
            font-weight: 700;
            text-align: center;
        }

        .footer-note {
            margin-top: 14px;
            font-size: 10px;
            color: var(--muted);
            text-align: right;
        }

        @media print {
            body {
                background: #fff;
            }

            .screen-toolbar {
                display: none !important;
            }

            .sheet {
                margin: 0;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
    @php
        $info = $employee->eminfo;
        $fullAddress = collect([
            $info?->street,
            $info?->barangay,
            $info?->municipality,
            $info?->province,
            $info?->zipcode,
        ])->filter()->implode(', ');

        $civilStatus = $info?->civilStatus?->name ?: null;
        $sex = $info?->sexDetail?->name ?: null;
    @endphp

    @if (! $isPdf)
        <div class="screen-toolbar">
            <div>
                <strong>201 File Preview</strong>
            </div>
            <div>
                <a href="{{ route('setup.employee.201.pdf', $employee->id) }}" class="btn-secondary">Download PDF</a>
                <button type="button" class="btn-primary" onclick="window.print()">Print 201 File</button>
            </div>
        </div>
    @endif

    <div class="sheet">
        <div class="header">
            <div class="header-block">
                <div class="brand">
                    <img src="{{ $companyLogo }}" alt="Company logo">
                </div>
                <div class="company-copy">
                    <div class="company-name">{{ $companyName }}</div>
                    <div class="form-title">Employee 201 File</div>
                </div>
            </div>
            <div class="photo-block">
                <div class="employee-photo">
                    @if ($photoSource)
                        <img src="{{ $photoSource }}" alt="Employee photo">
                    @else
                        <div class="photo-fallback"><span>2x2 Photo</span></div>
                    @endif
                </div>
            </div>
        </div>

        <div class="section">
            <div class="section-title">Employee Information</div>
            <table class="grid">
                <tr>
                    <td>
                        <span class="label">Full Name</span>
                        <div class="value">{{ trim(collect([$employee->lname . ',', $employee->fname, $employee->mname])->filter()->implode(' ')) ?: 'N/A' }}</div>
                    </td>
                    <td>
                        <span class="label">Employee ID</span>
                        <div class="value">{{ $employee->ecode ?: 'N/A' }}</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <span class="label">Address</span>
                        <div class="value">{{ $fullAddress ?: 'N/A' }}</div>
                    </td>
                    <td>
                        <span class="label">Contact</span>
                        <div class="value">{{ $info?->contactno ?: 'N/A' }}</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <span class="label">Birthdate</span>
                        <div class="value">{{ $info?->bdate ?: $employee->bday ?: 'N/A' }}</div>
                    </td>
                    <td>
                        <span class="label">Civil Status</span>
                        <div class="value">{{ $civilStatus ?: 'N/A' }}</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <span class="label">Email Address</span>
                        <div class="value">{{ $info?->emailadd ?: 'N/A' }}</div>
                    </td>
                    <td>
                        <span class="label">Sex</span>
                        <div class="value">{{ $sex ?: 'N/A' }}</div>
                    </td>
                </tr>
            </table>
        </div>

        <div class="section">
            <div class="section-title">Employment Details</div>
            <table class="grid">
                <tr>
                    <td>
                        <span class="label">Position</span>
                        <div class="value">{{ $employee->position?->title ?: 'N/A' }}</div>
                    </td>
                    <td>
                        <span class="label">Department</span>
                        <div class="value">{{ $employee->department?->name ?: 'N/A' }}</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <span class="label">Date Hired</span>
                        <div class="value">{{ $employee->entrydate ?: 'N/A' }}</div>
                    </td>
                    <td>
                        <span class="label">Status</span>
                        <div class="value">{{ (int) $employee->emrem === 1 ? 'Active' : 'Inactive' }}</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <span class="label">Branch</span>
                        <div class="value">{{ $employee->branchDetail?->name ?: 'N/A' }}</div>
                    </td>
                    <td>
                        <span class="label">Immediate Superior</span>
                        <div class="value">{{ $employee->supervisor?->full_name ?: 'N/A' }}</div>
                    </td>
                </tr>
            </table>
        </div>

        <div class="section">
            <div class="section-title">Government Information</div>
            <table class="grid">
                <tr>
                    <td>
                        <span class="label">SSS</span>
                        <div class="value">{{ $employee->sssno ?: 'N/A' }}</div>
                    </td>
                    <td>
                        <span class="label">PhilHealth</span>
                        <div class="value">{{ $employee->philno ?: 'N/A' }}</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <span class="label">Pag-IBIG</span>
                        <div class="value">{{ $employee->pagibigmid ?: 'N/A' }}</div>
                    </td>
                    <td>
                        <span class="label">TIN</span>
                        <div class="value">{{ $employee->tin ?: 'N/A' }}</div>
                    </td>
                </tr>
            </table>
        </div>

        <div class="section">
            <div class="section-title">Emergency Contact</div>
            <table class="grid">
                <tr>
                    <td>
                        <span class="label">Contact Person</span>
                        <div class="value">{{ $info?->contactpemer ?: 'N/A' }}</div>
                    </td>
                    <td>
                        <span class="label">Contact Number</span>
                        <div class="value">{{ $info?->contactnoemer ?: 'N/A' }}</div>
                    </td>
                </tr>
            </table>
        </div>

        <div class="section">
            <div class="section-title">Attached Documents</div>
            <table class="documents">
                <thead>
                    <tr>
                        <th style="width: 55px;">#</th>
                        <th>File Name</th>
                        <th style="width: 140px;">Type</th>
                        <th style="width: 120px;">Size</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($employee->employee201Documents as $index => $document)
                        <tr>
                            <td>{{ $index + 1 }}</td>
                            <td>{{ $document->original_name }}</td>
                            <td>{{ strtoupper(pathinfo($document->original_name, PATHINFO_EXTENSION) ?: 'FILE') }}</td>
                            <td>{{ $document->formatted_size ?: 'N/A' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">No supporting documents uploaded.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="section" style="margin-bottom: 0; margin-top: 20px;">
            <div class="signature-grid">
                <div class="signature-box">
                    <div class="signature-line">Employee Signature</div>
                </div>
                <div class="signature-box" style="padding-right: 0;">
                    <div class="signature-line">HR Representative</div>
                </div>
            </div>
            <div class="footer-note">
                Generated on {{ now()->format('F d, Y h:i A') }}
            </div>
        </div>
    </div>
</body>
</html>
