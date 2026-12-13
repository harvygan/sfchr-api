<header class="ot-head">
    @if($settings->show_logo && (!isset($logo_exists) || $logo_exists))
    <img src="{{ $logo_data_uri ?? asset('images/company-logo/sfclogo.png') }}" alt="Company Logo">
    @endif
    <div>
        <h1>{{ $settings->company_name ?: 'St. Ferdinand College' }}</h1>
        <p>Office: {{ $settings->company_address }}</p>
        <p>Contact: {{ $settings->company_contact }} &nbsp; Email: <u>{{ $settings->company_email }}</u></p>
    </div>
</header>
