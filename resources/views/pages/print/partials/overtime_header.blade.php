<header class="ot-head">
    @if($settings->show_logo)
    <img src="{{ asset('images/company-logo/dgi logo.png') }}" alt="Company Logo">
    @endif
    <div>
        <h1>{{ $settings->company_name ?: 'A&D GROUP INC.' }}</h1>
        <p>Office: {{ $settings->company_address }}</p>
        <p>Contact: {{ $settings->company_contact }} &nbsp; Email: <u>{{ $settings->company_email }}</u></p>
    </div>
</header>
