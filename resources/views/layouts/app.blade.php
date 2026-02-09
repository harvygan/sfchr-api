<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>@yield('title', 'Dashboard') | HRMIS Payroll</title>
  <meta name="csrf-token" content="{{ csrf_token() }}">

  {{-- =========================
      STYLES (LOAD CSS FIRST)
  ========================== --}}
  <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/js/vendor/DataTables/datatables.min.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/css/style.css') }}">

  {{-- Icons --}}
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">

  {{-- Your ribbon/app css (if you use Vite for ribbon) --}}
  @vite(['resources/css/app.css', 'resources/js/app.js'])

  @stack('styles')
</head>

<body>

  {{-- Ribbon --}}
  @include('shared.ribbon-parent')

  {{-- Content --}}
  <div class="wrapper">
    <main class="content">
      @yield('content')
    </main>
  </div>

  {{-- =========================
      SCRIPTS (LOAD JS LAST)
      IMPORTANT ORDER:
      jQuery -> Bootstrap -> Plugins -> Your utils
  ========================== --}}
  <script src="{{ asset('assets/js/jquery-3.7.1.min.js') }}"></script>
  <script src="{{ asset('assets/js/bootstrap.bundle.min.js') }}"></script>

  <script src="{{ asset('assets/js/vendor/DataTables/datatables.min.js') }}"></script>

  <script src="{{ asset('assets/js/sweetalert.min.js') }}"></script>
  <script src="{{ asset('assets/js/custom/utils.js') }}"></script>

  @stack('scripts')
</body>
</html>
