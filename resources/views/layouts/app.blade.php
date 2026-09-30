<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>@yield('title', 'Dashboard') | {{ config('app.name', 'HR Management') }}</title>
  <link rel="icon" href="{{ asset('images/favicon.png') }}" type="image/x-icon">
  <meta name="csrf-token" content="{{ csrf_token() }}">

  {{-- =========================
      STYLES (LOAD CSS FIRST)
  ========================== --}}
  <script src="{{ asset('assets/js/jquery-3.7.1.min.js') }}"></script>
  <script src="{{ asset('assets/js/bootstrap.bundle.min.js') }}"></script>
  <script src="{{ asset('assets/js/custom/utils.js') }}?v={{ filemtime(public_path('assets/js/custom/utils.js')) }}"></script>
  <script src="{{ asset('/assets/js/vendor/DataTables/datatables.min.js') }}"></script>
  <script src="{{ asset('assets/js/sweetalert.min.js') }}"></script>
  <script src="{{ asset('theme/js/select2.min.js') }}"></script>
{{-- FOR DESIGN --}}
    <link href="{{ asset('assets/js/vendor/DataTables/datatables.min.css') }}" rel="stylesheet">
    <link href="{{ asset('theme/css/bootstrap.min.css') }}" rel="stylesheet" />
    <link href="{{ asset('theme/css/dataTables.bootstrap5.min.css') }}" rel="stylesheet" />
    <link href="{{ asset('theme/css/responsive.bootstrap5.min.css') }}" rel="stylesheet" />
    <script src="{{ asset('theme/js/dataTables.responsive.min.js') }}"></script>
    <script src="{{ asset('theme/js/responsive.bootstrap5.min.js') }}"></script>
    <link href="{{ asset('theme/css/fixedHeader.dataTables.min.css') }}" rel="stylesheet" />
    <script src="{{ asset('theme/js/dataTables.fixedHeader.min.js') }}"></script>
     <link href="{{ asset('theme/css/select2.min.css') }}" rel="stylesheet" />
   <link href="{{ asset('theme/css/all.min.css') }}" rel="stylesheet" />
   <link href="{{ asset('theme/css/bootstrap-icons.css') }}" rel="stylesheet" />
  <link rel="stylesheet" href="{{ asset('assets/css/style.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/css/report/payslip.css') }}">
  <link rel="stylesheet" href="{{ asset('css/shared/print-preview-modal.css') }}">

  {{-- <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script> --}}
  <!-- Bootstrap 5 CSS -->
  {{-- <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet"> --}}
  <!-- DataTables CSS -->
  {{-- <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet"> --}}

  {{-- <link href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css" rel="stylesheet"> --}}
  {{-- <script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script> --}}
  {{-- <script src="https://cdn.datatables.net/responsive/2.5.0/js/responsive.bootstrap5.min.js"></script> --}}
  <!--  FixedHeader extension -->
{{-- <link rel="stylesheet" href="https://cdn.datatables.net/fixedheader/3.4.0/css/fixedHeader.dataTables.min.css"> --}}
{{-- <script src="https://cdn.datatables.net/fixedheader/3.4.0/js/dataTables.fixedHeader.min.js"></script> --}}
    <!-- Dropdown Select -->
   {{-- <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" /> --}}
 {{-- <link href="{{ asset('theme/css/font-awesome.min.css') }}" rel="stylesheet" /> --}}
  <!-- Font Awesome & Bootstrap Icons -->
  {{-- <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet"> --}}
  {{-- <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet"> --}}

  <!-- Custom CSS -->

  {{-- Your Vite assets --}}
  @vite(['resources/css/app.css', 'resources/js/app.js'])

  @stack('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/employee_page/approval-actions.css') }}?v={{ filemtime(public_path('assets/css/employee_page/approval-actions.css')) }}">
  <link rel="stylesheet" href="{{ asset('assets/css/theme-customizer.css') }}?v={{ filemtime(public_path('assets/css/theme-customizer.css')) }}">
  <script src="{{ asset('assets/js/theme-customizer.js') }}?v={{ filemtime(public_path('assets/js/theme-customizer.js')) }}"></script>
</head>

<body>

  {{-- Ribbon --}}
  @unless(request()->routeIs('employee_page.account-restricted'))
    @include('shared.ribbon-parent')
  @endunless

  {{-- Main Content --}}
  <div class="wrapper">
    <main class="content">
      @yield('content')
    </main>
  </div>




  <!-- CSRF setup for AJAX -->
  <script>
  $.ajaxSetup({
      headers: {
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
      }
  });
</script>

  <div class="modal fade" id="changePasswordModal" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
          <form id="changePasswordForm" class="modal-content border-0 shadow-lg">
              @csrf
              <div class="modal-header">
                  <h5 class="modal-title">
                      <i class="bi bi-lock me-2"></i>Change Password
                  </h5>
                  <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
              </div>

              <div class="modal-body">
                  <div class="mb-3">
                      <label for="current_password" class="form-label">Current Password</label>
                      <input type="password" class="form-control" id="current_password" name="current_password" required>
                  </div>

                  <div class="mb-3">
                      <label for="new_password" class="form-label">New Password</label>
                      <input type="password" class="form-control" id="new_password" name="new_password" required>
                  </div>

                  <div class="mb-2">
                      <label for="new_password_confirmation" class="form-label">Confirm New Password</label>
                      <input type="password" class="form-control" id="new_password_confirmation" name="new_password_confirmation" required>
                  </div>

                  <small class="text-muted">
                      Password must be at least 8 characters.
                  </small>
              </div>

              <div class="modal-footer">
                  <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                  <button type="submit" class="btn btn-primary" id="changePasswordSubmitBtn">
                      <i class="bi bi-check-circle me-1"></i> Update Password
                  </button>
              </div>
          </form>
      </div>
  </div>
  @include('shared.print-preview-modal')
  @include('shared.theme-customizer')
  <script src="{{ asset('js/shared/print-preview-modal.js') }}"></script>
  {{-- Page-specific JS --}}
  <script src="{{ asset('js/approval/department_approver_preview.js') }}"></script>
  @stack('scripts')

   @yield('scripts')
</body>
</html>
