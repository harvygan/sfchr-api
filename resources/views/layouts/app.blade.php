<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Dashboard') | HRMIS Payroll</title>

    {{-- Bootstrap CSS (optional, ok to keep for forms/buttons) --}}
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    {{-- Bootstrap Icons --}}
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">

    {{-- Your Vite CSS/JS --}}
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @stack('styles')
</head>

<body>
    <div class="app-shell">
        @include('shared.sidebar')
        @include('shared.header')
s
        <main class="app-main">
            <div class="page-card">
                @yield('content')
            </div>
        </main>
    </div>

    @stack('scripts')
</body>
</html>
