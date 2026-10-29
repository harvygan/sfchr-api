<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Travel Order Print</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm;
        }

        body {
            font-family: Arial, sans-serif;
            font-size: 12px;
            color: #000;
            margin: 0;
        }

        .print-page {
            width: 100%;
            max-width: 900px;
            margin: 0 auto;
            padding: 6px;
        }

        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .fw-bold { font-weight: 700; }
        .small { font-size: 11px; }

        .mb-4 { margin-bottom: 4px; }
        .mb-6 { margin-bottom: 6px; }
        .mb-8 { margin-bottom: 8px; }
        .mb-10 { margin-bottom: 10px; }
        .mb-14 { margin-bottom: 14px; }
        .mb-18 { margin-bottom: 18px; }
        .mt-10 { margin-top: 10px; }
        .mt-18 { margin-top: 18px; }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            border: 1px solid #000;
            padding: 4px 5px;
            vertical-align: top;
            font-size: 11px;
        }

        .no-border,
        .no-border tr,
        .no-border td,
        .no-border th {
            border: none !important;
        }

        .header-title {
            font-size: 22px;
            font-weight: 700;
            letter-spacing: .4px;
        }

        .travel-title {
            font-size: 20px;
            font-weight: 700;
            margin-top: 12px;
            margin-bottom: 10px;
        }

        .line-fill {
            display: inline-block;
            border-bottom: 1px solid #000;
            min-width: 140px;
            height: 14px;
            vertical-align: bottom;
        }

        .field-line {
            border-bottom: 1px solid #000;
            display: inline-block;
            min-width: 250px;
            width: auto;
            line-height: 14px;
            min-height: 14px;
            padding: 0 2px;
        }

        .field-line-wide {
            border-bottom: 1px solid #000;
            display: inline-block;
            width: 100%;
            line-height: 14px;
            min-height: 14px;
            padding: 0 2px;
        }

        .signature-name {
            font-weight: 700;
            text-transform: uppercase;
            text-decoration: underline;
            display: inline-block;
            min-width: 240px;
        }

        .section-label {
            font-weight: 700;
            margin-bottom: 6px;
        }

        .itinerary-table th,
        .itinerary-table td {
            text-align: center;
            padding: 3px 4px;
            font-size: 10.5px;
        }

        .itinerary-table .left {
            text-align: left;
        }

        .signature-table td {
            border: none !important;
            text-align: center;
            vertical-align: top;
            padding-top: 12px;
        }

        .guard-table td {
            height: 58px;
            vertical-align: top;
        }

        .guard-sign {
            height: 22px;
            border-top: 1px solid #000;
            margin-top: 34px;
            text-align: center;
            font-size: 11px;
            padding-top: 2px;
        }

        .no-print {
            margin-bottom: 12px;
        }

        @media print {
            .no-print {
                display: none !important;
            }

            body {
                margin: 0;
            }
        }
    </style>
</head>
<body>
<div class="print-page">

    <div class="no-print">
        <button onclick="window.print()">Print</button>
    </div>

    <div class="text-center">
        <div class="header-title">{{ config('app.company_name') }}</div>
        <div class="small">{{ config('app.company_address') }}</div>
        {{-- <div class="small mb-10">Tel Nos.: (078) 652-1016, (078) 652-1928</div> --}}
        <div class="travel-title">TRAVEL ORDER</div>
    </div>

    <table class="no-border mb-8">
        <tr>
            <td width="70%"></td>
            <td width="30%" class="text-right">
                <div class="mb-4">
                    <strong>Date:</strong>
                    <span class="field-line">{{ optional($travelOrder->filingdate)->format('M d, Y') }}</span>
                </div>
                <div>
                    <strong>No.:</strong>
                    <span class="line-fill"></span>
                </div>
            </td>
        </tr>
    </table>

    <table class="no-border mb-10">
        <tr>
            <td width="18%"><strong>NAME:</strong></td>
            <td width="82%"><span class="field-line-wide">{{ $travelOrder->employee?->full_name ?? '' }}</span></td>
        </tr>
        <tr>
            <td><strong>POSITION:</strong></td>
            <td><span class="field-line-wide">{{ $travelOrder->employee?->position?->title ?? ($travelOrder->employee?->designation ?? '') }}</span></td>
        </tr>
        <tr>
            <td><strong>OFFICIAL STATION:</strong></td>
            <td>
                <span class="field-line-wide">
                    {{ $travelOrder->employee?->department?->name ?? '' }}{{ ($travelOrder->employee?->department?->name ?? '') && ($travelOrder->employee?->branchDetail?->name ?? '') ? ', ' : '' }}{{ $travelOrder->employee?->branchDetail?->name ?? '' }}
                </span>
            </td>
        </tr>
        <tr>
            <td><strong>RESIDENCE:</strong></td>
            <td><span class="field-line-wide"></span></td>
        </tr>
        <tr>
            <td><strong>PURPOSE OF TRAVEL:</strong></td>
            <td><span class="field-line-wide">{{ $travelOrder->lpurpos ?? '' }}</span></td>
        </tr>
    </table>

    <table class="itinerary-table mb-8">
        <thead>
            <tr>
                <th rowspan="2" width="10%">TRAVEL<br>DATE</th>
                <th rowspan="2" width="25%">PLACES VISITED</th>
                <th colspan="2" width="20%">TIME FRAME</th>
                <th rowspan="2" width="15%">MEANS OF<br>TRANSPORTATION</th>
                <th colspan="3" width="30%">ALLOWABLE EXPENSES</th>
            </tr>
            <tr>
                <th width="10%">DEPARTURE</th>
                <th width="10%">ARRIVAL</th>
                <th width="10%">TRANSPORTATION</th>
                <th width="10%">DAILY ALLOWANCE</th>
                <th width="10%">TOTAL AMOUNT</th>
            </tr>
        </thead>
        <tbody>
            @php
                $itineraries = $travelOrder->travelItineraries ?? collect();
                $rowCount = max($itineraries->count(), 12);

                $safeTime = function ($value) {
                    if (blank($value)) {
                        return '';
                    }

                    $value = trim((string) $value);

                    if (preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $value)) {
                        return substr($value, 0, 5);
                    }

                    return $value;
                };

                $totalTransportation = 0;
                $totalAllowance = 0;
                $grandTotal = 0;
            @endphp

            @for ($i = 0; $i < $rowCount; $i++)
                @php
                    $row = $itineraries[$i] ?? null;

                    $transportation = (float) ($row->transportation ?? 0);
                    $allowance = (float) ($row->allowance ?? 0);
                    $totalamnt = (float) ($row->totalamnt ?? 0);

                    if ($row) {
                        $totalTransportation += $transportation;
                        $totalAllowance += $allowance;
                        $grandTotal += $totalamnt;
                    }
                @endphp
                <tr>
                    <td>{{ $row?->datetravel ? \Carbon\Carbon::parse($row->datetravel)->format('m/d/Y') : '' }}</td>
                    <td class="left">{{ $row->placevisit ?? '' }}</td>
                    <td>{{ $row ? $safeTime($row->departime ?? '') : '' }}</td>
                    <td>{{ $row ? $safeTime($row->arrivaltime ?? '') : '' }}</td>
                    <td class="left">{{ $row->meanstransport ?? '' }}</td>
                    <td class="left">{{ $row->transportation ?? '' }}</td>
                    <td class="left">{{ $row->allowance ?? '' }}</td>
                    <td class="left">{{ $row->totalamnt ?? '' }}</td>
                </tr>
            @endfor

            <tr>
                <td colspan="7" class="text-right fw-bold">Total</td>
                <td class="fw-bold">{{ number_format($grandTotal, 2) }}</td>
            </tr>
        </tbody>
    </table>

    <table class="mb-10">
        <tr>
            <td width="35%">Speedometer Reading:</td>
            <td width="35%">Beginning:</td>
            <td width="30%">Ending:</td>
        </tr>
    </table>

    <div class="text-center mb-18" style="line-height: 1.5;">
        This is to certify that I have reviewed the foregoing itinerary, the travel is necessary to the service, and the period<br>
        applied is reasonable to travel.
    </div>

    <table class="signature-table mb-10">
        <tr>
            <td width="33%">
                <div class="section-label text-left">Prepared by:</div>
                <div class="signature-name">{{ $travelOrder->employee?->full_name ?? '' }}</div>
                <div>{{ \App\Services\PrintApproverPosition::label($travelOrder->employee, 'Name/Position') }}</div>
            </td>
            <td width="33%">
                <div class="section-label text-left">Checked by Department Approver:</div>
                <div class="signature-name">{{ $travelOrder->notedEmployee?->full_name ?? '' }}</div>
                <div>{{ \App\Services\PrintApproverPosition::label($travelOrder->notedEmployee, 'Name/Position') }}</div>
            </td>
            <td width="34%">
                <div class="section-label text-left">Approved by Manager / GM:</div>
                <div class="signature-name">{{ $travelOrder->approvedBy?->full_name ?? '' }}</div>
                <div>{{ \App\Services\PrintApproverPosition::label($travelOrder->approvedBy, 'Name/Position') }}</div>
            </td>
        </tr>
    </table>

    <table class="guard-table">
        <tr>
            <td width="25%">
                Dispatcher/Guard (out)
                <div class="guard-sign">Name/Signature</div>
            </td>
            <td width="25%">
                Date/Time:
                <div class="guard-sign">&nbsp;</div>
            </td>
            <td width="25%">
                Dispatcher/Guard (in)
                <div class="guard-sign">Name/Signature</div>
            </td>
            <td width="25%">
                Date/Time:
                <div class="guard-sign">&nbsp;</div>
            </td>
        </tr>
    </table>
</div>
</body>
</html>
