<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>A&amp;D PEOPLE HUB - Login</title>
  <link rel="icon" href="{{ asset('images/favicon.png') }}" type="image/x-icon">

  <link rel="stylesheet" href="{{ asset('assets/css/bootstrap.min.css') }}">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet" />
  <link rel="stylesheet" href="{{ asset('assets/css/style_login.css') }}">
  <meta name="csrf-token" content="{{ csrf_token() }}">
</head>

<body>

  <!-- Background shapes -->
  <div class="auth-bg">
    <span class="blob blob-a"></span>
    <span class="blob blob-b"></span>
    <span class="blob blob-c"></span>
    <span class="blob blob-d"></span>
    <span class="blob blob-e"></span>
    <span class="blob blob-f"></span>
    <span class="blob blob-g"></span>
    <span class="blob blob-h"></span>
  </div>

  <main class="auth-shell">


    <!-- Card -->
    <section class="auth-card">
      <!-- Left: Login Form -->
      <div class="auth-left">

        <div class="auth-brand">
          <div>
            <span class="brand-mark"><i class="fa-solid fa-layer-group"></i></span>
          </div>
          <div>
            <div class="auth-title">A&amp;D PEOPLE HUB</div>
            <div class="auth-sub">Human Resource Management System</div>
          </div>
        </div>

        <div class="auth-tabs">
          <button class="tab is-active" type="button">Login</button>
        </div>

        <form class="auth-form" onsubmit="return false;">
          <div class="field">
            <label class="form-label">Username</label>
            <div class="input-icon">
              <i class="fa-regular fa-user"></i>
              <input id="username" type="text" class="form-control" placeholder="Enter username">
            </div>
          </div>

          <div class="field">
            <label class="form-label">Password</label>
            <div class="input-icon">
              <i class="fa-solid fa-lock"></i>
              <input id="password" type="password" class="form-control" placeholder="Enter password">
            </div>
          </div>

          <button id="btn-login" type="button" class="btn auth-btn w-100">
            Sign In
          </button>

          <div class="auth-footnote">
            &copy; {{ date('Y') }} Gtechnology
          </div>
        </form>
      </div>

      <!-- Right: Illustration / Promo -->
      <div class="auth-right">
        <div class="promo">
          <h5>People operations, made easier.</h5>
          <p>Manage employee records, attendance, payroll, and HR requests in one connected workspace.</p>
        </div>

        <!-- Simple inline illustration (no image needed) -->
        <div class="illus-wrap">
          <svg class="illus" viewBox="0 0 620 420" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
              <defs>
                <linearGradient id="g1" x1="0" x2="1">
                  <stop offset="0" stop-color="#E7EEF8"/>
                  <stop offset="1" stop-color="#C9D9F2"/>
                </linearGradient>

                <linearGradient id="g2" x1="0" x2="1">
                  <stop offset="0" stop-color="#2B579A"/>
                  <stop offset="1" stop-color="#4472C4"/>
                </linearGradient>
              </defs>

              <!-- Background rings -->
              <circle cx="420" cy="210" r="220" fill="url(#g1)"/>
              <circle cx="420" cy="210" r="170" fill="rgba(43,87,154,.08)"/>
              <circle cx="420" cy="210" r="125" fill="rgba(43,87,154,.12)"/>

              <!-- Laptop -->
              <g transform="translate(180,140)">
                <rect x="40" y="0" width="230" height="150" rx="12" fill="#ffffff" stroke="#2B579A" stroke-width="6"/>
                <rect x="60" y="20" width="190" height="110" rx="10" fill="#F4F7FC"/>
                <rect x="0" y="150" width="310" height="28" rx="12" fill="#1F3C6E" opacity=".10"/>
                <rect x="12" y="152" width="286" height="24" rx="10" fill="#2B579A" opacity=".18"/>
                <rect x="120" y="156" width="70" height="14" rx="7" fill="#2B579A" opacity=".35"/>
                <rect x="75" y="46" width="120" height="12" rx="6" fill="#2B579A" opacity=".25"/>
                <rect x="75" y="70" width="160" height="10" rx="5" fill="#2B579A" opacity=".18"/>
                <rect x="75" y="90" width="140" height="10" rx="5" fill="#2B579A" opacity=".16"/>
              </g>

              <!-- Plant -->
              <g transform="translate(450,250)">
                <path d="M40 10c12 6 22 22 12 42-10-8-24-16-12-42Z" fill="url(#g2)" opacity=".85"/>
                <path d="M20 0c14 6 22 24 8 52-10-12-24-24-8-52Z" fill="url(#g2)" opacity=".75"/>
                <path d="M55 0c14 12 14 30-2 54-10-16-18-28 2-54Z" fill="url(#g2)" opacity=".65"/>
                <rect x="5" y="54" width="80" height="64" rx="14" fill="#ffffff" opacity=".95"/>
                <rect x="15" y="64" width="60" height="10" rx="5" fill="#2B579A" opacity=".20"/>
              </g>

              <!-- Coffee -->
              <g transform="translate(325,260)">
                <rect x="0" y="20" width="60" height="55" rx="14" fill="#ffffff" opacity=".95"/>
                <rect x="8" y="28" width="44" height="18" rx="9" fill="#2B579A" opacity=".9"/>
                <path d="M60 32c18 0 18 28 0 28" fill="none" stroke="#ffffff" stroke-width="10" opacity=".95"/>
              </g>
            </svg>
        </div>
      </div>
    </section>
  </main>

  <!-- Bootstrap JS -->
  <script src="{{ asset('assets/js/bootstrap.bundle.min.js') }}"></script>
  <script src="{{ asset('assets/js/jquery-3.7.1.min.js') }}"></script>
  <script src="{{ asset('assets/js/sweetalert.min.js') }}"></script>
  <script src="{{ asset('assets/js/custom/utils.js') }}"></script>

  <script>
    $.ajaxSetup({
      headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }
    });

    function submitLogin() {
        const username = $('#username').val();
        const password = $('#password').val();

        ajaxRequest({
            method: 'POST',
            url: '{{ route('api-post-login') }}',
            data: { username, password },
            successCallback: function (response) {
                if (response.success) {
                    window.location.href = response.redirect;
                } else {
                    swal("Login Failed", response.message, "error");
                }
            }
        });
    }

    $('#username, #password').on('keyup', function(e) {
      if (e.key === 'Enter' || e.which === 13) submitLogin();
    });

    $('#btn-login').on('click', function() {
      submitLogin();
    });
  </script>

 <script>
(() => {
  const blobs = document.querySelectorAll('.blob');
  if (!blobs.length) return;

  const mouse = { x: window.innerWidth/2, y: window.innerHeight/2 };

  window.addEventListener('mousemove', e => {
    mouse.x = e.clientX;
    mouse.y = e.clientY;
  });

  blobs.forEach((blob, i) => {
    const speed = 0.15 + Math.random() * 0.25;
    const floatRange = 18 + Math.random() * 35;

    let angle = Math.random() * Math.PI * 2;

    function animate(){
      angle += speed * 0.01;

      const floatX = Math.cos(angle) * floatRange;
      const floatY = Math.sin(angle) * floatRange;

      const rect = blob.getBoundingClientRect();
      const bx = rect.left + rect.width / 2;
      const by = rect.top + rect.height / 2;

      const dx = bx - mouse.x;
      const dy = by - mouse.y;
      const dist = Math.sqrt(dx*dx + dy*dy);

      let repelX = 0;
      let repelY = 0;

      const repelRadius = 160;

      if (dist < repelRadius){
        const force = (repelRadius - dist) / repelRadius;
        repelX = (dx / dist) * force * 45;
        repelY = (dy / dist) * force * 45;
      }

      blob.style.transform =
        `translate(${floatX + repelX}px, ${floatY + repelY}px)`;

      requestAnimationFrame(animate);
    }

    animate();
  });
})();
</script>


</body>
</html>
