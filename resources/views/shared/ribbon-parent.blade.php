<header class="rb">

  {{-- TOP BAR --}}
  <div class="rb-top">
    <a class="rb-brand" href="{{ url('/dashboard') }}">HRMIS PAYROLL SYSTEM</a>

    <nav class="rb-tabs">
       <button class="rb-tab" type="button" data-ribbon="setup">
        <i class="bi bi-gear"></i><span>Setup</span>
      </button>
    
      <button class="rb-tab is-active" type="button" data-ribbon="reports">
        <i class="bi bi-bar-chart"></i><span>Reports</span>
      </button>

      <button class="rb-tab" type="button" data-ribbon="transactions">
        <i class="bi bi-credit-card"></i><span>Transactions</span>
      </button>
    </nav>

    <div class="rb-right">


      <div class="rb-user">
        <button class="rb-userbtn" type="button" id="rbUserBtn" aria-haspopup="true" aria-expanded="false">
          <span class="rb-avatar">A</span>
          <span class="fw-semibold">{{ Auth::user()->fullname }}</span>
          <i class="bi bi-caret-down-fill"></i>
        </button>





        <div class="rb-menu" id="rbUserMenu">
          <a href="#"><i class="bi bi-person"></i> Profile</a>
          <a href="#"><i class="bi bi-lock"></i> Change Password</a>
          <div class="rb-sep"></div>
          <form action="{{ route('api-get-logout') }}" method="POST">
              @csrf
              <button type="submit" class="rb-logout-btn">
                  <i class="bi bi-box-arrow-right"></i> Logout
              </button>
          </form>
        </div>
      </div>
    </div>
  </div>

  {{-- RIBBON (SUB) --}}
  @include('shared.ribbon-sub')

</header>
