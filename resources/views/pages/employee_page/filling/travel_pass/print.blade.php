<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Travel Pass {{ $pass->id }}</title>
    <link rel="stylesheet" href="{{ asset('css/print/travel-pass.css') }}">
</head>
<body>
<main class="sheet">
    <article class="travel-ticket">
        <header class="ticket-header">
            @if($s->show_logo && $logoExists)
                <img class="ticket-logo" src="{{ $logoDataUri }}" alt="Institution logo">
            @endif
            <div class="ticket-brand">
                <h1>{{ $s->company_name ?: 'St. Ferdinand College' }}</h1>
                <div>{{ $s->company_office ?: 'OFFICE OF THE PRESIDENT' }}</div>
                <div>{{ $s->company_address ?: 'Sta. Ana Street, City of Ilagan, Isabela' }}</div>
                <div>{{ $s->company_contact ?: 'Tel. No. 078-624-0667 / 078-662-1969' }}</div>
                @if($s->company_email)
                    <div>{{ $s->company_email }}</div>
                @endif
            </div>
            <div class="file-copy">FILE COPY</div>
        </header>

        <h2>TRIP TICKET</h2>
        <div class="school-year">SY: {{ $schoolYear }}</div>

        <section class="vehicle-details">
            <div><b>VEHICLE TYPE</b><span>:</span><span>{{ $vehicleType ?: '—' }}</span></div>
            <div><b>PLATE NO.</b><span>:</span><span>{{ $plateNumber ?: '—' }}</span></div>
            <div><b>DESIGNATED DRIVER</b><span>:</span><span>{{ $driverDisplayName ?: '—' }}</span></div>
            <div><b>DATE OF TRAVEL</b><span>:</span><span>{{ $pass->travel_date?->format('F j, Y') ?: '—' }}</span></div>
            <div><b>TIME OF TRAVEL</b><span>:</span><span>{{ $pass->time_of_travel ? \Carbon\Carbon::parse($pass->time_of_travel)->format('h:i A') : '—' }}</span></div>
        </section>

        <table class="route-table">
            <thead><tr><th>FROM</th><th>TO</th></tr></thead>
            <tbody><tr><td>{{ $origin ?: '—' }}</td><td>{{ $pass->destination ?: '—' }}</td></tr></tbody>
        </table>

        <div class="purpose"><b>PURPOSE:</b> {{ $pass->purpose ?: '—' }}</div>

        <table class="passenger-table">
            <thead><tr><th>Name</th><th>Name</th></tr></thead>
            <tbody>
                @foreach($passengerRows as $row)
                    <tr><td>{{ $row['left'] ?: '' }}</td><td>{{ $row['right'] ?: '' }}</td></tr>
                @endforeach
            </tbody>
        </table>

        <section class="signatories">
            <div class="signatory">
                <div class="signatory-heading">RECOMMENDING APPROVAL:</div>
                <div class="signatory-name">{{ $recommendingName ?: ' ' }}</div>
                <div class="signatory-position">{{ $recommendingPosition }}</div>
                @if($pass->two_stage_approval && $pass->recommended_at)
                    <div class="signatory-date">{{ $pass->recommended_at->format('F j, Y') }}</div>
                @endif
            </div>
            <div class="signatory">
                <div class="signatory-heading">APPROVED:</div>
                <div class="signatory-name">{{ $approverDisplayName ?: ' ' }}</div>
                <div class="signatory-position">{{ $approvedByPosition }}</div>
                @if($pass->status === 'approved' && $pass->approved_at)
                    <div class="signatory-date">{{ $pass->approved_at->format('F j, Y') }}</div>
                @endif
            </div>
        </section>

        <section class="guard-log">
            <div class="guard-log-note">Date: To be filled in by Security Guard on duty</div>
            <table>
                <tbody>
                    <tr><th>Time Out</th><td>{{ $pass->trip_out_time ? \Carbon\Carbon::parse($pass->trip_out_time)->format('h:i A') : '' }}</td><th>Time In</th><td>{{ $pass->trip_in_time ? \Carbon\Carbon::parse($pass->trip_in_time)->format('h:i A') : '' }}</td></tr>
                    <tr><th>Date Out</th><td>{{ $pass->trip_out_date?->format('F j, Y') ?: '' }}</td><th>Date In</th><td>{{ $pass->trip_in_date?->format('F j, Y') ?: '' }}</td></tr>
                    <tr><th>Meter Reading</th><td>{{ $pass->trip_out_meter_reading ?? '' }}</td><th>Meter Reading</th><td>{{ $pass->trip_in_meter_reading ?? '' }}</td></tr>
                    <tr><th>Amount of Fuel</th><td>{{ $pass->trip_out_fuel_amount !== null ? number_format((float) $pass->trip_out_fuel_amount, 2) : '' }}</td><th>Amount of Fuel</th><td>{{ $pass->trip_in_fuel_amount !== null ? number_format((float) $pass->trip_in_fuel_amount, 2) : '' }}</td></tr>
                    <tr><th>Guard on Duty</th><td>{{ $outGuardName ?: '' }}</td><th>Guard on Duty</th><td>{{ $inGuardName ?: '' }}</td></tr>
                </tbody>
            </table>
        </section>

        <section class="remarks">
            <div>Remarks: {{ $pass->guard_log_remarks ?: '' }}</div>
            <i></i><i></i>
        </section>
    </article>
</main>
</body>
</html>
